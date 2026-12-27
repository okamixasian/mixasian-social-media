<?php

namespace Tests\Feature;

use App\Jobs\PublishClientContent;
use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\User;
use App\Models\VideoUpload;
use App\Services\ProcessClientContentPublication;
use App\UserRole;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ClearClientContentTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.dev_unrestricted_workspace' => false, 'inertia.ssr.enabled' => false]);
        Storage::fake('local');
        Http::fake();
        $this->client = Client::factory()->create(['name' => 'Studio Laut']);
        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($this->admin);
    }

    private function item(Client $client): ClientContentItem
    {
        $dir = $client->contentStorageDirectory().'/'.Str::uuid();
        $item = $client->contentItems()->create([
            'title' => 'Video Laut', 'format' => 'reels', 'platforms' => ['facebook', 'instagram'],
            'media' => [['path' => $dir.'/reels.mp4', 'name' => 'reels.mp4', 'mime' => 'video/mp4']],
            'cover' => ['path' => $dir.'/cover.jpg', 'name' => 'cover.jpg', 'mime' => 'image/jpeg'],
            'music' => ['path' => $dir.'/music.mp3', 'name' => 'music.mp3', 'mime' => 'audio/mpeg'],
        ]);
        foreach ([...$item->media, $item->cover, $item->music, $item->musicVideo()] as $file) {
            Storage::disk('local')->put($file['path'], 'test');
        }

        return $item;
    }

    private function confirmation(): array
    {
        return ['confirmation' => $this->client->name, ...$this->getJson(route('clients.content.clearPreview', $this->client))->assertOk()->json()];
    }

    public function test_only_confirmed_client_content_is_removed_and_upload_activity_survives(): void
    {
        $client = $this->client;
        $days = $client->scheduleDays();
        $days[1] = ['enabled' => true, 'times' => ['08:30']];
        $client->weekly_schedule = $days;
        $client->save();
        $client->metaConnection()->create([
            'facebook_page_id' => '120', 'facebook_page_name' => 'Test', 'instagram_account_id' => '230',
            'instagram_username' => 'test', 'access_token' => 'test-token', 'checked_at' => now(), 'needs_reconnect' => false,
        ]);
        $other = $this->item(Client::factory()->create());
        $other->publications()->create(['platform' => 'facebook', 'status' => 'processing', 'available_at' => now(), 'account_id' => '420']);
        $item = $this->item($client);
        $item->forceFill(['status' => 'scheduled', 'proposed_at' => now()->addDay()])->save();
        VideoUpload::recordVideos($item, $this->admin, $item->media);
        foreach (['facebook', 'instagram'] as $platform) {
            $pending = $item->publications()->create(['platform' => $platform, 'account_id' => '120', 'status' => 'pending', 'available_at' => now()]);
        }
        $published = $this->item($client);
        $published->forceFill(['status' => 'published'])->save();
        $published->publications()->create(['platform' => 'instagram', 'account_id' => '230', 'status' => 'published', 'post_id' => 'post', 'available_at' => now(), 'insight_snapshot' => ['views' => 9]]);
        $this->item($client)->update(['proposed_at' => now()->addHour()]);
        $client->metaPhotoPublications()->create(['request_id' => Str::uuid(), 'facebook_page_id' => '120', 'instagram_account_id' => '230', 'facebook_status' => 'published', 'instagram_status' => 'published']);
        $unrelated = $client->contentStorageDirectory().'/new-upload.mp4';
        Storage::disk('local')->put($unrelated, 'uncommitted');
        $data = $this->confirmation();
        $this->assertSame(4, $data['count']);
        $this->assertSame(1, $data['scheduled']);
        $this->assertSame(1, $data['legacy']);
        $this->deleteJson(route('clients.content.clear', $client), $data)->assertOk()->assertExactJson(['deleted' => 4, 'cancelled' => 1, 'failedFiles' => 0]);
        $this->assertSame(0, $client->contentItems()->count());
        $this->assertDatabaseCount('client_content_publications', 1);
        $this->assertDatabaseCount('client_meta_photo_publications', 0);
        $this->assertModelExists($other);
        $this->assertSame(1, $other->publications()->count());
        Storage::disk('local')->assertExists($other->media[0]['path']);
        $this->assertSame([$unrelated], Storage::disk('local')->allFiles($client->contentStorageDirectory()));
        $this->assertEquals($days, $client->refresh()->weekly_schedule);
        $this->assertSame('120', $client->metaConnection->facebook_page_id);
        (new PublishClientContent($pending->id, $item->id))->handle(app(ProcessClientContentPublication::class));
        Http::assertNothingSent();
        $this->get(route('upload-activity'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('uploads.total', 1)->where('uploads.data.0.title', 'Video Laut')
            ->where('uploads.data.0.detailsUrl', null)->where('uploads.data.0.clientName', $client->name));
    }

    public function test_confirmation_includes_name_counts_and_exact_content_even_if_count_stays_the_same(): void
    {
        $item = $this->item($this->client);
        $data = $this->confirmation();
        $url = route('clients.content.clear', $this->client);
        $this->deleteJson($url, [...$data, 'confirmation' => 'studio laut'])->assertUnprocessable()->assertJsonValidationErrors('confirmation');
        foreach (['count', 'scheduled'] as $field) {
            $this->deleteJson($url, [...$data, $field => 8])->assertUnprocessable()->assertJsonValidationErrors('version');
        }
        $item->update(['title' => 'Edited']);
        $this->deleteJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertModelExists($item);
        Storage::disk('local')->assertExists($item->media[0]['path']);
    }

    public function test_an_assigned_team_member_cannot_preview_or_delete(): void
    {
        $item = $this->item($this->client);
        $data = $this->confirmation();
        $team = User::factory()->create(['role' => UserRole::Team]);
        $team->assignedClients()->attach($this->client);
        $this->actingAs($team);
        $this->getJson(route('clients.content.clearPreview', $this->client))->assertForbidden();
        $this->deleteJson(route('clients.content.clear', $this->client), $data)->assertForbidden();
        $this->assertModelExists($item);
    }

    #[TestWith(['processing'])]
    #[TestWith(['sending'])]
    public function test_worker_starting_after_preview_blocks_the_whole_operation(string $status): void
    {
        $this->item($this->client);
        $item = $this->item($this->client);
        $target = $item->publications()->create(['platform' => 'instagram', 'status' => 'pending', 'account_id' => '230', 'available_at' => now()]);
        $data = $this->confirmation();
        $target->update(['status' => $status]);
        $this->assertTrue($this->confirmation()['busy']);
        $this->deleteJson(route('clients.content.clear', $this->client), $data)->assertUnprocessable()->assertJsonPath('errors.version.0', 'Publikasi sedang diproses. Tunggu hingga selesai lalu coba lagi.');
        $this->assertDatabaseCount('client_content_items', 2);
        $this->assertModelExists($target);
        Storage::disk('local')->assertExists($item->media[0]['path']);
    }

    public function test_waiting_publication_is_cancelled_and_file_failure_is_reported_after_commit(): void
    {
        $item = $this->item($this->client);
        $item->forceFill(['status' => 'publishing'])->save();
        $item->publications()->create(['platform' => 'instagram', 'status' => 'waiting', 'account_id' => '230', 'available_at' => now()]);
        $data = $this->confirmation();

        $disk = \Mockery::mock(Filesystem::class);
        $disk->shouldReceive('delete')->once()->with($item->media[0]['path'])->andReturnUsing(function () use ($item) {
            $this->assertModelMissing($item);

            return false;
        });
        $disk->shouldReceive('delete')->times(3)->andReturnTrue();
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        $this->deleteJson(route('clients.content.clear', $this->client), $data)->assertOk()->assertJson(['deleted' => 1, 'cancelled' => 1, 'failedFiles' => 1]);
        $this->assertDatabaseCount('client_content_publications', 0);
    }
}
