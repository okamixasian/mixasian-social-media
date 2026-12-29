<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\User;
use App\Services\ClientContentFiles;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientBulkScheduleTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $user;

    private string $url;

    private const START = '2026-12-16';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake();
        Storage::fake('local');
        config([
            'app.dev_unrestricted_workspace' => false, 'inertia.ssr.enabled' => false,
            'services.meta.app_id' => '100', 'services.meta.config_id' => '200', 'services.meta.app_secret' => 'test-secret',
            'services.meta.graph_version' => 'v27.0', 'app.url' => 'https://media.example.com',
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00', ClientContentItem::TIMEZONE));
        $this->client = Client::factory()->create();
        $this->client->metaConnection()->create([
            'facebook_page_id' => '120', 'facebook_page_name' => 'Test Page', 'instagram_account_id' => '230', 'instagram_username' => 'test',
            'access_token' => 'fake', 'checked_at' => now(), 'needs_reconnect' => false,
        ]);
        $this->user = User::factory()->create();
        $this->user->assignedClients()->attach($this->client);
        $this->actingAs($this->user);
        $this->url = route('clients.bulk-schedule.store', ['client' => $this->client, 'from_schedule' => 1, 'date' => self::START, 'view' => 'month', 'layout' => 'list']);
    }

    private function photo(int $index = 0): UploadedFile
    {
        return UploadedFile::fake()->createWithContent("photo-$index.jpg", file_get_contents(resource_path('test-content/story.jpg')).$index);
    }

    /** @return array<string,mixed> */
    private function row(int $index, string $slot = '2026-12-16 10:00'): array
    {
        return ['title' => "Story $index", 'format' => 'story', 'media' => [$index], 'platforms' => ['instagram'], 'slot' => $slot, 'link_label' => 'Visit us'];
    }

    public function test_seven_stories_match_the_review_and_redirect_to_the_requested_calendar(): void
    {
        $this->get($this->url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('clients/bulk-schedule')
            ->where('context.layout', 'list')->where('context.view', 'month')->where('client.id', $this->client->id)
            ->missing('connection.access_token'));
        $items = $uploads = [];
        foreach (range(0, 6) as $index) {
            $items[] = $this->row($index, now(ClientContentItem::TIMEZONE)->addDays($index)->format('Y-m-d').' 10:00');
            $uploads[] = $this->photo($index);
        }
        $redirect = route('clients.show', ['client' => $this->client, 'tab' => 'publish', 'date' => self::START, 'view' => 'month', 'layout' => 'list']);
        $this->post($this->url, compact('items', 'uploads'))->assertSessionHasNoErrors()->assertRedirect($redirect)
            ->assertInertiaFlash('toast.message', '7 items scheduled.');
        $this->assertDatabaseCount('client_content_items', 7);
        $this->assertDatabaseCount('client_content_publications', 7);
        foreach ($this->client->contentItems()->orderBy('id')->get() as $index => $item) {
            $this->assertSame("Story $index", $item->title);
            $this->assertSame('scheduled', $item->status);
            $this->assertSame($this->user->id, $item->user_id);
            $this->assertSame('Visit us', $item->link_label);
            $this->assertSame($items[$index]['slot'], $item->proposed_at->timezone(ClientContentItem::TIMEZONE)->format('Y-m-d H:i'));
            $this->assertSame($uploads[$index]->getContent(), Storage::disk('local')->get($item->media[0]['path']));
            $this->assertDatabaseHas('client_content_publications', ['client_content_item_id' => $item->id, 'status' => 'pending', 'account_id' => '230', 'platform' => 'instagram', 'available_at' => $item->proposed_at]);
        }
        $this->get($redirect)->assertInertia(fn (Assert $page) => $page->where('agenda.layout', 'list')->where('agenda.view', 'month')
            ->where('agenda.days.0.date', self::START)->where('agenda.days.0.slots.0.content.title', 'Story 0'));
        $this->get(route('clients.show', ['client' => $this->client, 'tab' => 'content']))->assertInertia(fn (Assert $page) => $page->has('contents.data', 7));
        Http::assertNothingSent();
    }

    public function test_mixed_batch_preserves_carousel_order_cover_and_independent_copies_of_reused_video(): void
    {
        $payload = [
            'items' => [
                [...$this->row(0), 'format' => 'feed', 'media' => [1, 0], 'platforms' => ['facebook', 'instagram'], 'caption' => 'Carousel'],
                [...$this->row(2, '2026-12-16 14:00'), 'format' => 'reels', 'cover' => 3],
                [...$this->row(2, '2026-12-17 00:15'), 'platforms' => ['facebook']],
            ],
            'uploads' => [$this->photo(), $this->photo(1), UploadedFile::fake()->create('clip.mp4', 50, 'video/mp4'), $this->photo(3)],
        ];
        $this->post($this->url, $payload)->assertSessionHasNoErrors();
        [$feed,$reel,$story] = $this->client->contentItems()->orderBy('id')->get();
        $this->assertSame(['photo-1.jpg', 'photo-0.jpg'], array_column($feed->media, 'name'));
        $this->assertNull($feed->link_label);
        $this->assertSame('image/jpeg', $reel->cover['mime']);
        Storage::disk('local')->assertExists($reel->cover['path']);
        $this->assertDatabaseHas('client_content_publications', ['client_content_item_id' => $story->id, 'available_at' => '2026-12-16 16:15:00', 'account_id' => '120']);
        $this->assertNotSame($story->media[0]['path'], $reel->media[0]['path']);
        $this->post($this->url, $payload)->assertSessionHasErrors(['items.0.slot', 'items.1.slot', 'items.2.slot']);
        $this->assertDatabaseCount('client_content_items', 3);
        $this->assertDatabaseCount('client_content_publications', 4);
        $this->assertDatabaseCount('video_uploads', 1);
        $this->assertCount(5, Storage::disk('local')->allFiles());
        $this->delete(route('clients.content.publication.destroy', [$this->client, $story]))->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->delete(route('clients.content.destroy', [$this->client, $story]))->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($story->media[0]['path']);
        Storage::disk('local')->assertExists($reel->media[0]['path']);
        Http::assertNothingSent();
    }

    public function test_invalid_media_required_fields_and_duplicate_slots_are_indexed(): void
    {
        $this->post($this->url, ['items' => [$this->row(0), $this->row(1)], 'uploads' => [$this->photo(), $this->photo(1)]])
            ->assertSessionHasErrors([
                'items.0.slot' => 'This time slot is already booked. Choose another one.',
                'items.1.slot' => 'This time slot is already booked. Choose another one.',
            ]);
        $this->post($this->url, [
            'items' => [
                [...$this->row(0), 'title' => '', 'platforms' => ['facebook', 'facebook'], 'media' => [0, 1]],
                [...$this->row(1, '2026-12-17 10:00'), 'format' => 'reels', 'cover' => 8],
                [...$this->row(2, '2026-12-18 10:00'), 'format' => 'feed'],
                [...$this->row(2, '2026-12-19 10:00'), 'music' => 3],
            ],
            'uploads' => [$this->photo(), $this->photo(1), UploadedFile::fake()->create('large.mp4', 49152, 'video/mp4'), UploadedFile::fake()->create('sound.mp3', 100, 'audio/mpeg')],
        ])->assertSessionHasErrors(['items.0.title', 'items.0.platforms.0', 'items.0.media', 'items.1.media.0', 'items.1.cover', 'items.2.media.0', 'items.3.media']);
        $this->assertClean();
    }

    public function test_rechecks_changed_calendar_past_and_occupied_slots_on_save(): void
    {
        $this->get($this->url)->assertOk();
        $this->client->contentItems()->create(['title' => 'Taken', 'format' => 'feed', 'platforms' => ['facebook'], 'media' => [], 'proposed_at' => '2026-12-16 02:00:00']);
        $this->post($this->url, ['items' => [
            $this->row(0), $this->row(0, '2026-12-17 10:00'), $this->row(0, '2026-12-16 00:15'), $this->row(0, '2026-12-18 10:01'),
        ], 'uploads' => [$this->photo()]])->assertSessionHasErrors([
            'items.0.slot' => 'This time slot is already booked. Choose another one.',
            'items.2.slot',
        ]);
        $this->assertDatabaseCount('client_content_items', 1);
        Storage::disk('local')->assertDirectoryEmpty('/');
        $this->post(route('clients.bulk-schedule.store', $this->client), ['items' => [
            $this->row(0, '2026-12-19 10:01'), $this->row(0, '2026-12-20 10:01'),
        ], 'uploads' => [$this->photo()]])->assertSessionHasNoErrors()->assertRedirect(route('clients.show', ['client' => $this->client, 'tab' => 'content']));
        $this->assertSame(2, $this->client->contentItems()->where('status', 'scheduled')->count());
    }

    public function test_later_publication_failure_rolls_back_items_history_and_media(): void
    {
        config(['app.url' => 'http://localhost']);
        $this->post($this->url, ['items' => [
            [...$this->row(0), 'platforms' => ['facebook']], $this->row(1, '2026-12-17 10:00'),
        ], 'uploads' => [UploadedFile::fake()->create('video.mp4', 100, 'video/mp4'), $this->photo()]])->assertSessionHasErrors('items.1.publication');
        $this->assertClean();
    }

    public function test_rejects_wrong_client_inactive_and_disconnected_accounts(): void
    {
        $other = Client::factory()->create();
        $payload = ['items' => [$this->row(0)], 'uploads' => [$this->photo()]];
        $this->get(route('clients.bulk-schedule.create', $other))->assertNotFound();
        $this->post(route('clients.bulk-schedule.store', $other), $payload)->assertNotFound();
        $this->post($this->url, [...$payload, 'destination' => str_repeat('a', 64)])->assertSessionHasErrors('batch');
        $this->client->metaConnection()->update(['needs_reconnect' => true]);
        $this->post($this->url, $payload)->assertSessionHasErrors('items.0.publication');
        $this->client->update(['is_active' => false]);
        $this->post($this->url, $payload)->assertSessionHasErrors('media');
        $this->assertClean();
    }

    public function test_item_and_upload_limits_are_distinct_and_missing_files_never_create_partial_content(): void
    {
        $this->get($this->url)->assertInertia(fn (Assert $page) => $page
            ->where('limits.files', (int) ini_get('max_file_uploads'))
            ->where('limits.items', intdiv((int) ini_get('max_input_vars') - 1, 19)));
        $this->post($this->url, ['items' => [$this->row(0), $this->row(1, '2026-12-17 10:00')], 'uploads' => [$this->photo()]])
            ->assertSessionHasErrors('items.1.media.0');
        $this->post($this->url, ['items' => [0 => $this->row(0), 2 => $this->row(1, '2026-12-17 10:00')], 'uploads' => [$this->photo(), $this->photo(1)]])
            ->assertSessionHasErrors('items');
        $this->post($this->url, ['items' => [$this->row(0)], 'uploads' => array_fill(0, (int) ini_get('max_file_uploads') + 1, $this->photo())])
            ->assertSessionHasErrors('uploads');
        $this->assertClean();
    }

    /** @return array{path:string,name:string,mime:string,size:int} */
    private function remotePhoto(int $owner, string $name): array
    {
        $path = $this->client->contentStorageDirectory().'/bulk-test/'.$name;
        $bytes = $this->photo()->getContent();
        Storage::disk('r2')->put($path, $bytes);
        app(ClientContentFiles::class)->registerPresignedUpload($this->client, $owner, $path);

        return ['path' => $path, 'name' => $name, 'mime' => 'image/jpeg', 'size' => strlen($bytes)];
    }

    private function enableRemote(): void
    {
        Storage::fake('r2');
        config(['filesystems.media_disk' => 'r2', 'filesystems.disks.r2.driver' => 's3', 'filesystems.disks.r2.url' => 'https://media.example.com']);
    }

    public function test_remote_batch_keeps_independent_media_and_cannot_replay_a_reservation(): void
    {
        $this->enableRemote();
        $asset = $this->remotePhoto($this->user->id, 'one.jpg');
        $this->postJson($this->url, ['items' => [$this->row(0), $this->row(0, '2026-12-17 12:22')], 'uploads' => [$asset]])->assertRedirect();
        $items = $this->client->contentItems()->orderBy('id')->get();
        $this->assertNotSame($items[0]->media[0]['path'], $items[1]->media[0]['path']);
        $this->postJson($this->url, ['items' => [$this->row(0, '2026-12-18 09:00')], 'uploads' => [$asset]])->assertJsonValidationErrors('items.0.media.0');
        Storage::disk('r2')->assertExists([$items[0]->media[0]['path'], $items[1]->media[0]['path']]);
    }

    public function test_remote_failure_cleans_only_the_current_users_batch(): void
    {
        $this->enableRemote();
        $own = $this->remotePhoto($this->user->id, 'mine.jpg');
        $other = $this->remotePhoto($this->user->id + 1, 'other.jpg');
        $this->postJson($this->url, ['items' => [$this->row(0), $this->row(1, '2026-12-17 12:22')], 'uploads' => [$own, $other]])
            ->assertJsonValidationErrors('items.1.media.0');
        Storage::disk('r2')->assertMissing($own['path']);
        Storage::disk('r2')->assertExists($other['path']);
        $this->assertClean();
    }

    public function test_cleanup_after_interrupted_upload_only_removes_unused_bulk_reservations(): void
    {
        $this->enableRemote();
        $own = $this->remotePhoto($this->user->id, 'one.jpg');
        $other = $this->remotePhoto($this->user->id + 1, 'two.jpg');
        $used = $this->remotePhoto($this->user->id, 'used.jpg');
        app(ClientContentFiles::class)->forgetPresignedUpload($this->client, $used['path']);
        $this->deleteJson(route('clients.bulk-schedule.release', $this->client), ['paths' => [$own['path'], $other['path'], $used['path']]])->assertNoContent();
        Storage::disk('r2')->assertMissing($own['path']);
        Storage::disk('r2')->assertExists([$other['path'], $used['path']]);
    }

    private function assertClean(): void
    {
        $this->assertDatabaseCount('client_content_items', 0);
        $this->assertDatabaseCount('client_content_publications', 0);
        $this->assertDatabaseCount('video_uploads', 0);
        Storage::disk('local')->assertDirectoryEmpty('/');
        Http::assertNothingSent();
    }
}
