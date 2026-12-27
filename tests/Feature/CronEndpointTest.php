<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Services\ClientContentFiles;
use App\Services\MusicVideoRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class CronEndpointTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config([
            'app.cron_token' => 'secret-cron-token',
            'services.meta.app_id' => '100',
            'services.meta.config_id' => '200',
            'services.meta.app_secret' => 'test-secret',
            'services.meta.graph_version' => 'v27.0',
            'services.meta.media_base_url' => 'https://media.example.com',
        ]);
    }

    public function test_health_endpoint_returns_ok_without_session_middleware(): void
    {
        $this->get(route('cron.health'))
            ->assertOk()
            ->assertJson(['status' => 'ok'])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_run_endpoint_requires_matching_x_cron_token_header(): void
    {
        $this->post(route('cron.run'))->assertForbidden();
        $this->post(route('cron.run'), [], ['X-Cron-Token' => 'wrong-token'])->assertForbidden();
        $this->post(route('cron.run', ['token' => 'secret-cron-token']))->assertForbidden();

        config(['app.cron_token' => '']);
        $this->post(route('cron.run'), [], ['X-Cron-Token' => ''])->assertForbidden();
    }

    public function test_run_endpoint_skips_when_lock_is_held(): void
    {
        $lock = Cache::lock('cron.run', 55);
        $this->assertTrue($lock->get());

        try {
            $this->post(route('cron.run'), [], ['X-Cron-Token' => 'secret-cron-token'])
                ->assertOk()
                ->assertJson([
                    'status' => 'locked',
                    'has_more' => false,
                    'retry_after_seconds' => 0,
                ]);
        } finally {
            $lock->release();
        }
    }

    public function test_run_endpoint_publishes_due_content_synchronously_and_signals_wait_for_instagram(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*/120/photos*' => Http::response(['id' => '501']),
            'graph.facebook.com/*/120/feed*' => Http::response(['id' => '120_601']),
            'graph.facebook.com/*/120_601/insights*' => Http::response(['data' => []]),
            'graph.facebook.com/*/120_601?*' => Http::response(['permalink_url' => 'https://www.facebook.com/120_601']),
            'graph.facebook.com/*/230/media?*' => Http::response(['id' => '701']),
            'graph.facebook.com/*/701?*' => Http::sequence()
                ->push(['status_code' => 'IN_PROGRESS'])
                ->push(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/230/media_publish*' => Http::response(['id' => '702']),
            'graph.facebook.com/*/702/insights*' => Http::response(['data' => []]),
            'graph.facebook.com/*/702?*' => Http::response(['permalink' => 'https://www.instagram.com/p/702/']),
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-14 09:30', 'Asia/Makassar'));
        $client = Client::factory()->create();
        $client->metaConnection()->create([
            'facebook_page_id' => '120',
            'facebook_page_name' => 'Test Page',
            'instagram_account_id' => '230',
            'instagram_username' => 'test_profile',
            'access_token' => 'test-page-token',
            'checked_at' => now(),
            'needs_reconnect' => false,
        ]);

        $path = "client-content/{$client->id}/photo.jpg";
        Storage::disk('local')->put($path, 'jpeg-bytes');

        $fbItem = $client->contentItems()->create([
            'title' => 'FB Due',
            'format' => 'feed',
            'caption' => 'Hello FB',
            'platforms' => ['facebook'],
            'media' => [['path' => $path, 'name' => 'photo.jpg', 'mime' => 'image/jpeg']],
            'proposed_at' => now()->subMinute(),
        ]);
        $fbItem->forceFill(['status' => 'scheduled'])->save();
        $fbItem->publications()->create([
            'platform' => 'facebook',
            'account_id' => '120',
            'status' => 'pending',
            'available_at' => now()->subMinute(),
        ]);

        $igItem = $client->contentItems()->create([
            'title' => 'IG Due',
            'format' => 'feed',
            'caption' => 'Hello IG',
            'platforms' => ['instagram'],
            'media' => [['path' => $path, 'name' => 'photo.jpg', 'mime' => 'image/jpeg']],
            'proposed_at' => now(),
        ]);
        $igItem->forceFill(['status' => 'scheduled'])->save();
        $igItem->publications()->create([
            'platform' => 'instagram',
            'account_id' => '230',
            'status' => 'pending',
            'available_at' => now(),
        ]);

        // First run publishes Facebook and moves Instagram to waiting with retry_after_seconds.
        $first = $this->post(route('cron.run'), [], ['X-Cron-Token' => 'secret-cron-token'])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('publish.published', 1)
            ->assertJsonPath('publish.waiting', 1)
            ->assertJsonPath('has_more', false);

        $retryAfter = (int) $first->json('retry_after_seconds');
        $this->assertGreaterThan(0, $retryAfter);
        $this->assertLessThanOrEqual(65, $retryAfter);
        $this->assertSame('published', $fbItem->refresh()->status);
        $this->assertSame('publishing', $igItem->refresh()->status);

        // After waiting retryAfter seconds, second run publishes Instagram.
        $this->travel($retryAfter)->seconds();
        $this->post(route('cron.run'), [], ['X-Cron-Token' => 'secret-cron-token'])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('publish.published', 1)
            ->assertJsonPath('has_more', false)
            ->assertJsonPath('retry_after_seconds', 0);

        $this->assertSame('published', $igItem->refresh()->status);
    }

    public function test_run_endpoint_confirms_instagram_review_and_syncs_insights(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*/701?*' => Http::response(['status_code' => 'PUBLISHED']),
            'graph.facebook.com/*/120_601/insights*' => Http::response([
                'data' => [
                    ['name' => 'post_total_media_view_unique', 'values' => [['value' => 10]]],
                ],
            ]),
            'graph.facebook.com/*/120_601?*' => Http::response(['permalink_url' => 'https://www.facebook.com/120_601']),
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Asia/Makassar'));
        $client = Client::factory()->create();
        $client->metaConnection()->create([
            'facebook_page_id' => '120',
            'facebook_page_name' => 'Test Page',
            'instagram_account_id' => '230',
            'instagram_username' => 'test_profile',
            'access_token' => 'test-page-token',
            'checked_at' => now(),
            'needs_reconnect' => false,
        ]);

        $reviewItem = $client->contentItems()->create([
            'title' => 'IG Review',
            'format' => 'feed',
            'platforms' => ['instagram'],
            'media' => [],
            'proposed_at' => now()->subMinutes(5),
        ]);
        $reviewItem->forceFill(['status' => 'needs_review'])->save();
        $reviewPub = $reviewItem->publications()->create([
            'platform' => 'instagram',
            'account_id' => '230',
            'status' => 'review',
            'remote_ids' => ['701'],
            'started_at' => now()->subMinutes(5),
            'available_at' => now()->subMinute(),
        ]);

        $insightItem = $client->contentItems()->create([
            'title' => 'FB Published',
            'format' => 'feed',
            'platforms' => ['facebook'],
            'media' => [],
            'proposed_at' => now()->subHour(),
        ]);
        $insightItem->forceFill(['status' => 'published'])->save();
        $insightPub = $insightItem->publications()->create([
            'platform' => 'facebook',
            'account_id' => '120',
            'status' => 'published',
            'post_id' => '120_601',
            'published_at' => now()->subHour(),
            'available_at' => now()->subHour(),
        ]);

        $this->post(route('cron.run'), [], ['X-Cron-Token' => 'secret-cron-token'])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('confirm', 1)
            ->assertJsonPath('insights', 1);

        $this->assertSame('published', $reviewPub->refresh()->status);
        $this->assertNotNull($insightPub->refresh()->insight_checked_at);
    }

    public function test_pending_renders_requires_token_and_returns_empty_on_local_disk(): void
    {
        $this->post(route('cron.pending-renders'))->assertForbidden();
        $this->post(route('cron.pending-renders'), [], ['X-Cron-Token' => 'secret-cron-token'])
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'renders' => []]);
    }

    public function test_pending_renders_lists_only_unrendered_scheduled_music_items_on_r2(): void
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
        ]);

        $client = Client::factory()->create(['is_active' => true]);
        $mediaPath = "client-content/{$client->id}/a/photo.jpg";
        $musicPath = "client-content/{$client->id}/a/theme.wav";
        Storage::disk('r2')->put($mediaPath, 'jpeg');
        Storage::disk('r2')->put($musicPath, 'wav');

        $pendingItem = $client->contentItems()->create([
            'title' => 'Needs render',
            'format' => 'story',
            'platforms' => ['instagram'],
            'media' => [['path' => $mediaPath, 'name' => 'photo.jpg', 'mime' => 'image/jpeg']],
            'music' => ['path' => $musicPath, 'name' => 'theme.wav', 'mime' => 'audio/wav'],
            'proposed_at' => now()->addMinutes(10),
        ]);
        $pendingItem->forceFill(['status' => 'scheduled'])->save();

        // Already rendered item should be skipped.
        $doneMusicPath = "client-content/{$client->id}/b/theme.wav";
        $doneItem = $client->contentItems()->create([
            'title' => 'Already rendered',
            'format' => 'story',
            'platforms' => ['instagram'],
            'media' => [['path' => $mediaPath, 'name' => 'photo.jpg', 'mime' => 'image/jpeg']],
            'music' => ['path' => $doneMusicPath, 'name' => 'theme.wav', 'mime' => 'audio/wav'],
            'proposed_at' => now()->addMinutes(20),
        ]);
        $doneItem->forceFill(['status' => 'scheduled'])->save();
        Storage::disk('r2')->put($doneItem->musicVideo()['path'], 'mp4-bytes');

        // Draft item should be ignored.
        $client->contentItems()->create([
            'title' => 'Draft music',
            'format' => 'story',
            'platforms' => ['instagram'],
            'media' => [['path' => $mediaPath, 'name' => 'photo.jpg', 'mime' => 'image/jpeg']],
            'music' => ['path' => $musicPath, 'name' => 'theme.wav', 'mime' => 'audio/wav'],
        ]);

        $files = Mockery::mock(ClientContentFiles::class)->makePartial();
        $files->shouldReceive('presignPutObject')
            ->once()
            ->with($pendingItem->musicVideo()['path'], 'video/mp4')
            ->andReturn([
                'upload_url' => 'https://signed.r2.test/put-target',
                'headers' => ['Content-Type' => 'video/mp4'],
            ]);
        $this->app->instance(ClientContentFiles::class, $files);

        $this->post(route('cron.pending-renders'), [], ['X-Cron-Token' => 'secret-cron-token'])
            ->assertOk()
            ->assertJsonCount(1, 'renders')
            ->assertJsonPath('renders.0.item_id', $pendingItem->id)
            ->assertJsonPath('renders.0.photo', true)
            ->assertJsonPath('renders.0.music_mime', 'audio/wav')
            ->assertJsonPath('renders.0.upload_url', 'https://signed.r2.test/put-target');

        $this->assertNotNull($doneItem->refresh()->music_rendered_at);
        $this->assertNull($pendingItem->refresh()->music_rendered_at);
    }

    public function test_rendered_items_skip_remote_exists_checks_and_reset_when_media_or_music_changes(): void
    {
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
        ]);

        $client = Client::factory()->create(['is_active' => true]);
        $item = $client->contentItems()->create([
            'title' => 'Rendered music',
            'format' => 'story',
            'platforms' => ['instagram'],
            'media' => [['path' => "client-content/{$client->id}/a/photo.jpg", 'name' => 'photo.jpg', 'mime' => 'image/jpeg']],
            'music' => ['path' => "client-content/{$client->id}/a/theme.wav", 'name' => 'theme.wav', 'mime' => 'audio/wav'],
            'proposed_at' => now()->subMinute(),
        ]);
        $item->forceFill(['status' => 'scheduled', 'music_rendered_at' => now()])->save();
        $publication = $item->publications()->create([
            'platform' => 'instagram',
            'account_id' => '230',
            'status' => 'pending',
            'available_at' => now()->subMinute(),
        ]);

        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldNotReceive('exists');

        $files = Mockery::mock(ClientContentFiles::class)->makePartial();
        $files->shouldReceive('disk')->andReturn($disk);
        $this->app->instance(ClientContentFiles::class, $files);

        $this->post(route('cron.pending-renders'), [], ['X-Cron-Token' => 'secret-cron-token'])
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'renders' => []]);

        $renderer = Mockery::mock(MusicVideoRenderer::class)->makePartial();
        $renderer->shouldReceive('canRunProcesses')->once()->andReturnFalse();
        $this->app->instance(MusicVideoRenderer::class, $renderer);

        $this->post(route('cron.run'), [], ['X-Cron-Token' => 'secret-cron-token'])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('publish.needs_render', 0);

        $this->assertNotSame('pending', $publication->refresh()->status);

        $this->app->forgetInstance(ClientContentFiles::class);
        $this->app->forgetInstance(MusicVideoRenderer::class);
        config(['filesystems.media_disk' => 'local']);
        $user = User::factory()->create();
        $user->assignedClients()->attach($client);

        $draft = $client->contentItems()->create([
            'title' => 'Draft music',
            'format' => 'story',
            'platforms' => ['instagram'],
            'media' => [['path' => "client-content/{$client->id}/b/photo.jpg", 'name' => 'photo.jpg', 'mime' => 'image/jpeg']],
            'music' => ['path' => "client-content/{$client->id}/b/theme.wav", 'name' => 'theme.wav', 'mime' => 'audio/wav'],
        ]);
        $draft->forceFill(['music_rendered_at' => now()])->save();

        $this->actingAs($user)
            ->patch(route('clients.content.update', [$client, $draft]), [
                'title' => 'Draft music updated',
                'format' => 'story',
                'platforms' => ['instagram'],
                'media' => [UploadedFile::fake()->image('replacement.jpg', 720, 1280)],
            ])
            ->assertRedirect();

        $this->assertNull($draft->refresh()->music_rendered_at);
    }

    public function test_run_endpoint_defers_unrendered_music_item_when_proc_open_is_unavailable(): void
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
        ]);

        $client = Client::factory()->create(['is_active' => true]);
        $item = $client->contentItems()->create([
            'title' => 'Needs external render',
            'format' => 'story',
            'platforms' => ['instagram'],
            'media' => [['path' => "client-content/{$client->id}/photo.jpg", 'name' => 'photo.jpg', 'mime' => 'image/jpeg']],
            'music' => ['path' => "client-content/{$client->id}/theme.wav", 'name' => 'theme.wav', 'mime' => 'audio/wav'],
            'proposed_at' => now()->subMinute(),
        ]);
        $item->forceFill(['status' => 'scheduled'])->save();
        $publication = $item->publications()->create([
            'platform' => 'instagram',
            'account_id' => '230',
            'status' => 'pending',
            'available_at' => now()->subMinute(),
        ]);

        $renderer = Mockery::mock(MusicVideoRenderer::class)->makePartial();
        $renderer->shouldReceive('canRunProcesses')->once()->andReturnFalse();
        $this->app->instance(MusicVideoRenderer::class, $renderer);

        $this->post(route('cron.run'), [], ['X-Cron-Token' => 'secret-cron-token'])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('publish.needs_render', 1)
            ->assertJsonPath('publish.failed', 0)
            ->assertJsonPath('has_more', false);

        $this->assertSame('pending', $publication->refresh()->status);
        $this->assertSame('scheduled', $item->refresh()->status);
    }
}
