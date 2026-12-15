<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Models\VideoUpload;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use League\Flysystem\UnableToCreateDirectory;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class UploadActivityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
    }

    public function test_one_video_for_two_platforms_is_counted_once_on_the_wita_upload_date(): void
    {
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-31 16:00:00 UTC'));
        $client = Client::factory()->create();
        $member = User::factory()->create();
        $member->assignedClients()->attach($client);

        $this->actingAs($member)->post(route('clients.content.store', $client), [
            ...$this->video(),
            'user_id' => 9999,
            'uploaded_at' => '2025-01-01 00:00:00',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $item = $client->contentItems()->sole();
        Storage::disk('local')->assertExists($item->media[0]['path']);
        $this->assertDatabaseCount('video_uploads', 1);
        $this->assertDatabaseHas('video_uploads', [
            'client_id' => $client->id, 'client_content_item_id' => $item->id,
            'user_id' => $member->id, 'uploaded_at' => '2026-12-31 16:00:00', 'wita_date' => '2027-01-01',
        ]);
        $this->get(route('upload-activity'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('upload-activity')
            ->where('calendar.date', '2027-01-01')
            ->where('calendar.today', '2027-01-01')
            ->where('calendar.previous', '2026-12-01')
            ->where('counts.2027-01-01', 1)
            ->where('uploads.total', 1)
            ->where('uploads.data.0.time', '00:00')
            ->where('uploads.data.0.clientName', $client->name)
            ->where('uploads.data.0.uploaderName', $member->name)
            ->where('uploads.data.0.title', 'Morning')
            ->where('uploads.data.0.format', 'reels')
            ->where('uploads.data.0.detailsUrl', route('clients.show', [
                'client' => $client, 'tab' => 'content', 'preview' => $item->id,
            ], absolute: false)));
    }

    #[TestWith(['reels'])]
    #[TestWith(['story'])]
    public function test_replacing_a_video_records_the_editor_and_preserves_history_after_file_and_draft_deletion(string $replacementFormat): void
    {
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-13 15:59:59 UTC'));
        $client = Client::factory()->create();
        $author = User::factory()->create(['role' => UserRole::Admin]);
        $editor = User::factory()->create();
        $editor->assignedClients()->attach($client);
        $this->actingAs($author)->post(route('clients.content.store', $client), $this->video())
            ->assertSessionHasNoErrors();
        $draft = $client->contentItems()->sole();
        $original = $draft->media[0]['path'];
        $this->travel(1)->second();

        $this->actingAs($editor)->patch(route('clients.content.update', [$client, $draft]), [
            ...$this->video(), 'title' => 'Evening', 'format' => $replacementFormat,
        ])->assertRedirect()->assertSessionHasNoErrors();

        Storage::disk('local')->assertMissing($original);
        $this->assertDatabaseCount('video_uploads', 2);
        $this->get(route('upload-activity'))->assertInertia(fn (Assert $page) => $page
            ->where('counts.2026-12-13', 1)
            ->where('counts.2026-12-14', 1)
            ->where('uploads.total', 1)
            ->where('uploads.data.0.title', 'Evening')
            ->where('uploads.data.0.format', $replacementFormat)
            ->where('uploads.data.0.uploaderName', $editor->name));

        $this->actingAs($author)->delete(route('clients.content.destroy', [$client, $draft]))->assertRedirect();
        $this->get(route('upload-activity', ['date' => '2026-12-13']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts.2026-12-13', 1)
                ->where('uploads.data.0.time', '23:59')
                ->where('uploads.data.0.uploaderName', $author->name)
                ->where('uploads.data.0.title', 'Morning')
                ->where('uploads.data.0.format', 'reels')
                ->where('uploads.data.0.detailsUrl', null));
    }

    public function test_caption_and_schedule_changes_do_not_count_an_existing_video_again(): void
    {
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-13 00:00:00 UTC'));
        config([
            'services.meta.app_id' => '100', 'services.meta.config_id' => '200', 'services.meta.app_secret' => 'secret',
        ]);
        $client = Client::factory()->create();
        $days = $client->scheduleDays();
        $days[0] = ['enabled' => true, 'times' => ['09:30']];
        $client->weekly_schedule = $days;
        $client->save();
        $client->metaConnection()->create([
            'facebook_page_id' => '120', 'facebook_page_name' => 'Test Page',
            'instagram_account_id' => '230', 'instagram_username' => 'test_profile',
            'access_token' => 'test-page-token', 'checked_at' => now(),
        ]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->post(route('clients.content.store', $client), [...$this->video(), 'platforms' => ['facebook']])
            ->assertSessionHasNoErrors();
        $item = $client->contentItems()->sole();

        $this->patch(route('clients.content.update', [$client, $item]), [
            'format' => 'reels', 'title' => 'Morning', 'caption' => 'Revised', 'platforms' => ['facebook'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->put(route('clients.content.schedule', [$client, $item]), ['slot' => '2026-12-14 09:30'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('client_content_items', ['id' => $item->id, 'caption' => 'Revised', 'status' => 'scheduled']);
        $this->assertDatabaseCount('video_uploads', 1);
    }

    public function test_an_image_story_and_an_invalid_video_do_not_record_video_uploads(): void
    {
        Storage::fake('local');
        $client = Client::factory()->create();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $image = UploadedFile::fake()->create('image.png', 8, 'image/png');

        $this->post(route('clients.content.store', $client), [
            'title' => 'Photo', 'format' => 'story', 'platforms' => ['facebook'], 'media' => [$image],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('clients.content.store', $client), [
            ...$this->video(), 'media' => [UploadedFile::fake()->create('invalid.mp4', 1, 'text/plain')],
        ])->assertSessionHasErrors('media.0');

        $this->assertDatabaseCount('client_content_items', 1);
        $this->assertDatabaseCount('video_uploads', 0);
    }

    public function test_a_storage_write_failure_does_not_record_an_upload(): void
    {
        Exceptions::fake();
        $disk = Storage::fake('local');
        $client = Client::factory()->create();
        $disk->put($client->contentStorageDirectory(), 'A file blocks the target directory');

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
            ->post(route('clients.content.store', $client), $this->video())->assertServerError();

        Exceptions::assertReported(UnableToCreateDirectory::class);
        $disk->assertExists($client->contentStorageDirectory());
        $this->assertDatabaseCount('client_content_items', 0);
        $this->assertDatabaseCount('video_uploads', 0);
    }

    public function test_failed_scheduling_rolls_back_the_upload_after_storage(): void
    {
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-13 00:00:00 UTC'));
        $client = Client::factory()->create();
        $days = $client->scheduleDays();
        $days[0] = ['enabled' => true, 'times' => ['09:30']];
        $client->weekly_schedule = $days;
        $client->save();

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
            ->post(route('clients.content.store', $client), [...$this->video(), 'slot' => '2026-12-14 09:30'])
            ->assertSessionHasErrors(['slot' => 'Connect an active Meta account before scheduling publication.']);

        Storage::disk('local')->assertDirectoryEmpty('/');
        $this->assertDatabaseCount('client_content_items', 0);
        $this->assertDatabaseCount('video_uploads', 0);
    }

    public function test_counts_details_and_uploader_choices_are_scoped_to_visible_clients_and_filters(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 01:00:00 UTC'));
        [$first, $second, $private] = Client::factory()->count(3)->create();
        [$member, $colleague, $other] = User::factory()->count(3)->create();
        $member->assignedClients()->attach([$first->id, $second->id]);
        $colleague->assignedClients()->attach($first);
        VideoUpload::factory()->recycle([$first, $member])->create(['title' => 'Own upload']);
        VideoUpload::factory()->recycle([$first, $colleague])->create(['title' => 'Team upload']);
        VideoUpload::factory()->recycle([$second, $member])->create();
        VideoUpload::factory()->recycle([$private, $other])->create();
        VideoUpload::factory()->recycle([$private, $member])->create();
        VideoUpload::factory()->recycle([$first, $member])->create(['uploaded_at' => now()->subDay()]);

        $this->actingAs($member)->get(route('upload-activity'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('clients', 2)->has('uploaders', 2)
                ->where('counts.2026-12-14', 3)->where('uploads.total', 3));
        $this->get(route('upload-activity', ['client' => $first->id, 'uploader' => $member->id]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('filters.client', $first->id)->where('filters.uploader', $member->id)
            ->where('counts.2026-12-13', 1)->where('counts.2026-12-14', 1)
            ->where('uploads.total', 1)->where('uploads.data.0.title', 'Own upload'));

        $this->get(route('upload-activity', ['client' => $private->id]))->assertNotFound();
        $this->get(route('upload-activity', ['uploader' => $other->id]))->assertNotFound();
        $member->assignedClients()->detach();
        $this->get(route('upload-activity'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('clients', 0)->has('uploaders', 0)->has('counts', 0)->where('uploads.total', 0));
    }

    public function test_guests_are_redirected_and_invalid_filters_are_rejected(): void
    {
        $this->get(route('upload-activity'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->from(route('upload-activity'))
            ->get(route('upload-activity', ['date' => '2026-02-30', 'client' => 'other', 'uploader' => '-1']))
            ->assertRedirect(route('upload-activity'))->assertSessionHasErrors(['date', 'client', 'uploader']);
    }

    /** @return array{title: string, format: string, platforms: list<string>, media: list<UploadedFile>} */
    private function video(): array
    {
        return [
            'title' => 'Morning',
            'format' => 'reels',
            'platforms' => ['instagram', 'facebook'],
            'media' => [UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4')],
        ];
    }
}
