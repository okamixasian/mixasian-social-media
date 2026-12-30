<?php

namespace Tests\Feature;

use App\Jobs\ApplyFacebookReelCover;
use App\Jobs\PublishClientContent;
use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\User;
use App\Services\ClientContentFiles;
use App\Services\FacebookReelCover;
use App\Services\MetaContentPublisher;
use App\Services\ProcessClientContentPublication;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FacebookScheduleTest extends TestCase
{
    use LazilyRefreshDatabase;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-14 09:00:00', 'Asia/Makassar'));
        config([
            'app.url' => 'https://media.example.com',
            'filesystems.media_disk' => 'local',
            'services.meta.app_id' => '100',
            'services.meta.config_id' => '200',
            'services.meta.app_secret' => 'test',
            'services.meta.graph_version' => 'v27.0',
            'services.meta.facebook_schedule_feed' => true,
            'services.meta.facebook_schedule_reels' => false,
            'services.meta.facebook_reel_covers' => true,
        ]);
        $this->client = Client::factory()->create();
        $this->client->metaConnection()->create([
            'facebook_page_id' => '120',
            'facebook_page_name' => 'Page',
            'instagram_account_id' => '230',
            'instagram_username' => 'profile',
            'access_token' => 'test',
            'checked_at' => now(),
            'needs_reconnect' => false,
        ]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('post.jpg', file_get_contents(resource_path('test-content/story.jpg')));
    }

    private function schedule(string $format = 'feed', int $minutes = 30, bool $both = false): ClientContentItem
    {
        $video = $format === 'reels';
        $path = $video ? 'test.mp4' : 'test.jpg';
        Storage::disk('local')->put($path, 'test');
        $item = $this->client->contentItems()->create([
            'user_id' => auth()->id(),
            'caption' => $video ? "Full caption\n\nSecond paragraph" : null,
            'format' => $format,
            'platforms' => $both ? ['facebook', 'instagram'] : ['facebook'],
            'media' => [['path' => $path, 'name' => $path, 'mime' => $video ? 'video/mp4' : 'image/jpeg']],
            'proposed_at' => now()->addMinutes($minutes),
        ]);
        $this->post(route('clients.content.publication.store', [$this->client, $item]))->assertSessionHasNoErrors();

        return $item->refresh();
    }

    private function runJob(ClientContentPublication $target): void
    {
        (new PublishClientContent($target->id, $target->client_content_item_id))
            ->handle(app(ProcessClientContentPublication::class));
        $target->refresh();
    }

    #[TestWith(['feed', 9, false])]
    #[TestWith(['feed', 10, true])]
    #[TestWith(['feed', 108000, true])]
    #[TestWith(['feed', 108001, false])]
    #[TestWith(['story', 60, false])]
    #[TestWith(['reels', 10, false])]
    #[TestWith(['reels', 11, true])]
    #[TestWith(['reels', 41760, true])]
    #[TestWith(['reels', 41761, false])]
    public function test_each_format_has_its_own_window(string $format, int $minutes, bool $remote): void
    {
        config(['services.meta.facebook_schedule_reels' => true]);
        $target = $this->schedule($format, $minutes)->publications()->sole();
        $this->assertSame($remote ? 'facebook' : 'local', $target->delivery_method);
        if ($remote) {
            Queue::assertPushedOn(PublishClientContent::QUEUE, PublishClientContent::class);
        } else {
            Queue::assertNothingPushed();
        }
        Http::assertNothingSent();
    }

    public function test_local_reels_and_legacy_records_are_not_sent_early(): void
    {
        $this->assertSame('local', $this->schedule('reels')->publications()->sole()->delivery_method);
        $item = $this->client->contentItems()->create(['format' => 'feed', 'media' => [], 'platforms' => ['facebook']]);
        $legacy = $item->publications()->create([
            'platform' => 'facebook',
            'account_id' => '120',
            'status' => 'pending',
            'available_at' => now()->addHour(),
        ]);
        $this->assertSame('legacy', $legacy->refresh()->delivery_method);
        $this->artisan('content:publish-due')->assertSuccessful();
        Queue::assertNothingPushed();
    }

    public function test_add_content_and_bulk_enqueue_only_after_commit_and_never_on_rollback(): void
    {
        $row = ['format' => 'feed', 'platforms' => ['facebook'], 'slot' => '2026-12-14 10:00'];
        $bulk = route('clients.bulk-schedule.store', $this->client);
        $this->post($bulk, [
            'items' => [[...$row, 'media' => [0]], [...$row, 'media' => [0], 'slot' => '2026-12-14 08:00']],
            'uploads' => [$this->photo()],
        ])->assertSessionHasErrors('items.1.slot');
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('client_content_publications', 0);

        $this->post($bulk, ['items' => [[...$row, 'media' => [0]]], 'uploads' => [$this->photo()]])
            ->assertSessionHasNoErrors();
        Queue::assertPushedOn(PublishClientContent::QUEUE, PublishClientContent::class);
        $this->assertSame('facebook', ClientContentPublication::query()->sole()->delivery_method);
    }

    public function test_a_single_feed_and_instagram_share_one_item_and_never_resend(): void
    {
        $item = $this->schedule('feed', 30, both: true);
        $targets = $item->publications()->get()->keyBy('platform');
        $facebook = $targets['facebook'];
        $instagram = $targets['instagram'];

        Http::fake([
            '*/120/photos*' => Http::response(['id' => '501']),
            '*/120/feed*' => Http::response(['id' => '120_789']),
            '*/120_789?*' => Http::response(['id' => '120_789', 'is_published' => true]),
        ]);

        $this->runJob($facebook);
        $this->assertSame('pending', $facebook->status);
        $this->assertSame('120_789', $facebook->facebook_schedule_id);
        $this->assertSame('pending', $instagram->refresh()->status);
        $this->assertSame('scheduled', $item->refresh()->status);

        $this->travel(30)->minutes();
        $this->runJob($facebook);
        $this->assertSame('published', $facebook->status);
        $this->assertSame('120_789', $facebook->post_id);
        $this->assertSame(1, Http::recorded(fn (Request $r) => str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/120/feed'))->count());
    }

    public function test_reel_finish_schedules_the_video_and_only_published_status_confirms_it(): void
    {
        config(['services.meta.facebook_schedule_reels' => true]);
        $item = $this->schedule('reels', 30);
        $target = $item->publications()->sole();
        $due = $item->proposed_at->timestamp;

        Http::fake([
            '*/120/video_reels*' => Http::sequence()
                ->push(['video_id' => '456', 'upload_url' => 'https://rupload.facebook.com/video-upload/456'])
                ->push(['success' => true]),
            'rupload.facebook.com/video-upload/456' => Http::response(['success' => true]),
            '*/456?*' => Http::sequence()
                ->push(['id' => '456', 'status' => ['publishing_phase' => ['publish_status' => 'scheduled', 'publish_time' => $due]]])
                ->push(['id' => '456', 'status' => ['publishing_phase' => ['publish_status' => 'published', 'publish_time' => $due]]]),
        ]);

        $this->runJob($target);
        $this->assertSame('pending', $target->status);
        $this->assertSame('456', $target->facebook_schedule_id);
        $this->assertNull($target->post_id);

        $this->travel(30)->minutes();
        $this->runJob($target);
        $this->assertSame('pending', $target->status);
        $this->assertNull($target->post_id);

        $this->travel(1)->minute();
        $this->runJob($target);
        $this->assertSame('published', $target->status);
        $this->assertSame('456', $target->post_id);
    }

    public function test_apply_facebook_reel_cover_supports_r2_disk(): void
    {
        Storage::fake('r2');
        config([
            'filesystems.media_disk' => 'r2',
            'filesystems.disks.r2' => [
                'driver' => 's3',
                'key' => 'test-key',
                'secret' => 'test-secret',
                'region' => 'auto',
                'bucket' => 'mixasian-test',
                'url' => 'https://media.mixasian.test',
                'endpoint' => 'https://account.r2.cloudflarestorage.com',
                'use_path_style_endpoint' => true,
            ],
            'services.meta.facebook_schedule_reels' => true,
        ]);

        $videoPath = "client-content/{$this->client->id}/reels/clip.mp4";
        $coverPath = "client-content/{$this->client->id}/reels/cover.jpg";
        Storage::disk('r2')->put($videoPath, 'mp4-bytes');
        Storage::disk('r2')->put($coverPath, file_get_contents(resource_path('test-content/story.jpg')));

        $item = $this->client->contentItems()->create([
            'user_id' => auth()->id(),
            'format' => 'reels',
            'platforms' => ['facebook'],
            'media' => [['path' => $videoPath, 'name' => 'clip.mp4', 'mime' => 'video/mp4']],
            'cover' => ['path' => $coverPath, 'name' => 'cover.jpg', 'mime' => 'image/jpeg'],
            'proposed_at' => now()->addMinutes(30),
        ]);
        $target = $item->publications()->create([
            'platform' => 'facebook',
            'account_id' => '120',
            'status' => 'published',
            'delivery_method' => 'facebook',
            'facebook_schedule_id' => '456',
            'post_id' => '456',
            'remote_ids' => ['456'],
            'published_at' => now(),
            'available_at' => now(),
        ]);

        Http::fake([
            '*/456/thumbnails*' => Http::response(['success' => true]),
        ]);

        $revision = FacebookReelCover::revision($item, $target, '456');
        $job = new ApplyFacebookReelCover($target->id, $item->id, $revision);
        $this->assertTrue($job->record('pending', 0));
        $job->handle(app(MetaContentPublisher::class), app(ClientContentFiles::class));

        $target->refresh();
        $this->assertSame('applied', $target->coverProgress()['state'] ?? null);
        Http::assertSentCount(1);
    }

    public function test_cancellation_requires_matching_version_and_supports_explicit_partial_scope(): void
    {
        $item = $this->schedule('feed', 30, both: true);
        $targets = $item->publications()->get()->keyBy('platform');
        $targets['facebook']->update(['facebook_schedule_id' => null, 'remote_ids' => ['456'], 'status' => 'review', 'error' => 'Unverified']);
        $item->refreshPublicationStatus();

        $cancellation = $this->get(route('clients.show', ['client' => $this->client, 'tab' => 'content']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('contents.data.0.cancellation.scope', 'instagram')
                ->whereType('contents.data.0.cancellation.version', 'string'))
            ->inertiaProps('contents.data.0.cancellation');

        $url = route('clients.content.publication.destroy', [$this->client, $item]);
        $this->delete($url, ['scope' => 'all', 'version' => str_repeat('0', 64)])
            ->assertSessionHasErrors('publication');

        $this->delete($url, ['scope' => 'instagram', 'version' => $cancellation['version']])
            ->assertSessionHasNoErrors();

        $this->assertSame('review', $targets['facebook']->refresh()->status);
        $this->assertSame('cancelled', $targets['instagram']->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_reconciliation_is_read_only_by_default_and_repairs_a_lost_reel_confirmation(): void
    {
        config(['services.meta.facebook_schedule_reels' => true]);
        $item = $this->schedule('reels', 30);
        $target = $item->publications()->sole();
        $target->update([
            'status' => 'review',
            'started_at' => now(),
            'remote_ids' => ['456'],
        ]);
        $item->refreshPublicationStatus();

        Http::fake([
            '*/456?*' => Http::response([
                'id' => '456',
                'status' => ['publishing_phase' => ['publish_status' => 'published', 'publish_time' => $item->proposed_at->timestamp]],
            ]),
        ]);

        $this->artisan('content:reconcile', ['publication' => $target->id, '--client' => $this->client->id])
            ->assertSuccessful();
        $this->assertSame('review', $target->refresh()->status);

        $this->artisan('content:reconcile', ['publication' => $target->id, '--client' => $this->client->id, '--apply' => true])
            ->assertSuccessful();
        $this->assertSame('published', $target->refresh()->status);
        $this->assertSame('456', $target->post_id);
    }

    public function test_review_on_facebook_cannot_prevent_the_due_instagram_worker(): void
    {
        $item = $this->schedule('feed', 30, both: true);
        $targets = $item->publications()->get()->keyBy('platform');
        $targets['facebook']->update(['status' => 'review', 'facebook_schedule_id' => '120_789']);
        $item->refreshPublicationStatus();

        Http::fake([
            '*/230/media?*' => Http::response(['id' => '700']),
            '*/700?*' => Http::response(['status_code' => 'FINISHED']),
            '*/230/media_publish*' => Http::response(['id' => '701']),
        ]);

        $this->travel(30)->minutes();
        $this->artisan('content:publish-due')->assertSuccessful();
        $this->runJob($targets['instagram']);
        $this->assertSame('published', $targets['instagram']->refresh()->status);
        $this->assertSame('review', $targets['facebook']->refresh()->status);
    }

    public function test_clear_all_refuses_to_delete_an_unverified_reel_or_its_media(): void
    {
        config(['services.meta.facebook_schedule_reels' => true]);
        $item = $this->schedule('reels', 30);
        $item->publications()->sole()->update(['status' => 'review', 'remote_ids' => ['456']]);
        $item->refreshPublicationStatus();

        $preview = $this->getJson(route('clients.content.clearPreview', $this->client))
            ->assertOk()
            ->json();

        $this->assertNotEmpty($preview['blocked']);
        $this->deleteJson(route('clients.content.clear', $this->client), [
            ...$preview,
            'confirmation' => $this->client->name,
        ])->assertUnprocessable()->assertJsonValidationErrors('version');

        $this->assertModelExists($item);
        Storage::disk('local')->assertExists($item->media[0]['path']);
    }
}
