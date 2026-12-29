<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Services\ClientContentFiles;
use App\Services\MusicVideoRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class RemoteMediaStorageTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function enableRemoteDisk(): void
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
            'services.meta.app_id' => '100',
            'services.meta.config_id' => '200',
            'services.meta.app_secret' => 'test-secret',
            'services.meta.graph_version' => 'v27.0',
            'queue.default' => 'sync',
            'inertia.ssr.enabled' => false,
        ]);
    }

    public function test_remote_upload_requires_an_active_client_and_valid_files(): void
    {
        $this->enableRemoteDisk();
        $client = Client::factory()->create(['is_active' => false]);
        $user = User::factory()->create();
        $user->assignedClients()->attach($client);
        $url = route('clients.media.presign', $client);

        $this->actingAs($user)->postJson($url, [])->assertJsonValidationErrors('media');

        $client->update(['is_active' => true]);
        $this->postJson($url, [])->assertJsonValidationErrors(['files', 'format']);
    }

    public function test_presign_endpoint_is_disabled_on_local_disk(): void
    {
        config(['filesystems.media_disk' => 'local']);
        $client = Client::factory()->create();
        $user = User::factory()->create();
        $user->assignedClients()->attach($client);

        $this->actingAs($user)
            ->postJson(route('clients.media.presign', $client), [
                'format' => 'feed',
                'files' => [['purpose' => 'media', 'name' => 'photo.jpg', 'mime' => 'image/jpeg', 'size' => 1024]],
            ])
            ->assertNotFound();
    }

    public function test_remote_media_store_verifies_objects_and_renders_direct_urls(): void
    {
        $this->enableRemoteDisk();
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $user = User::factory()->create();
        $user->assignedClients()->attach($client);
        $this->actingAs($user);

        $validPath = "client-content/{$client->id}/batch-1/photo.jpg";
        $image = UploadedFile::fake()->image('photo.jpg', 100, 100);
        $imageBytes = file_get_contents($image->getPathname());
        Storage::disk('r2')->put($validPath, $imageBytes);
        $size = strlen($imageBytes);

        // Reject path belonging to another client.
        $otherPath = "client-content/{$other->id}/batch-1/photo.jpg";
        Storage::disk('r2')->put($otherPath, $imageBytes);

        $this->post(route('clients.content.store', $client), [
            'title' => 'Remote draft',
            'format' => 'feed',
            'platforms' => ['instagram'],
            'remote_media' => [['path' => $otherPath, 'name' => 'photo.jpg', 'mime' => 'image/jpeg', 'size' => $size]],
        ])->assertSessionHasErrors('media.0');

        $this->assertDatabaseCount('client_content_items', 0);

        // Accept verified object inside the client's prefix when reserved via presign.
        app(ClientContentFiles::class)->registerPresignedUpload($client, $user->id, $validPath);
        $this->post(route('clients.content.store', $client), [
            'title' => 'Remote draft',
            'format' => 'feed',
            'platforms' => ['instagram'],
            'remote_media' => [['path' => $validPath, 'name' => 'photo.jpg', 'mime' => 'image/jpeg', 'size' => $size]],
        ])->assertSessionHasNoErrors();

        $item = $client->contentItems()->sole();
        $this->assertSame($validPath, $item->media[0]['path']);

        $this->get(route('clients.show', ['client' => $client, 'tab' => 'content']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('directMediaUpload', true)
                ->where('contents.data.0.media.0.url', "https://media.mixasian.test/{$validPath}"));

        // Legacy media route redirects to R2 public URL; publication-media is disabled on remote disk.
        $this->get(route('clients.content.media', [$client, $item, '0']))
            ->assertRedirect("https://media.mixasian.test/{$validPath}");

        $this->get(URL::temporarySignedRoute('content.publication-media', now()->addMinute(), [$item, '0'], absolute: false))
            ->assertNotFound();
    }

    public function test_meta_publisher_uses_direct_r2_urls_for_instagram_and_facebook(): void
    {
        $this->enableRemoteDisk();
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*/120/photos*' => Http::response(['id' => '501']),
            'graph.facebook.com/*/120/feed*' => Http::response(['id' => '120_601']),
            'graph.facebook.com/*/120/video_reels*' => Http::sequence()->push(['video_id' => '802'])->push(['success' => true]),
            'rupload.facebook.com/video-upload/802' => Http::response(['success' => true]),
            'graph.facebook.com/*/230/media?*' => Http::response(['id' => '701']),
            'graph.facebook.com/*/701?*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/230/media_publish*' => Http::response(['id' => '702']),
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-14 09:00', 'Asia/Makassar'));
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
        $user = User::factory()->create();
        $user->assignedClients()->attach($client);
        $this->actingAs($user);

        // 1. Feed photo published via remote URL for both FB and IG.
        $photoPath = "client-content/{$client->id}/feed/photo.jpg";
        Storage::disk('r2')->put($photoPath, 'jpeg-bytes');
        $feed = $client->contentItems()->create([
            'user_id' => $user->id,
            'title' => 'R2 Feed',
            'format' => 'feed',
            'caption' => 'From R2',
            'platforms' => ['facebook', 'instagram'],
            'media' => [['path' => $photoPath, 'name' => 'photo.jpg', 'mime' => 'image/jpeg']],
            'proposed_at' => CarbonImmutable::parse('2026-12-14 09:30', 'Asia/Makassar')->utc(),
        ]);

        $this->post(route('clients.content.publication.store', [$client, $feed]))->assertSessionHasNoErrors();
        $this->travel(30)->minutes();
        $this->artisan('content:publish-due')->assertSuccessful();

        $this->assertSame('published', $feed->refresh()->status);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/120/photos')
            && ($request['url'] ?? null) === "https://media.mixasian.test/{$photoPath}");
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/230/media')
            && ($request['image_url'] ?? null) === "https://media.mixasian.test/{$photoPath}");

        // 2. Reels video uploaded to Facebook via file_url header instead of PHP streaming.
        $videoPath = "client-content/{$client->id}/reels/clip.mp4";
        $coverPath = "client-content/{$client->id}/reels/cover.jpg";
        Storage::disk('r2')->put($videoPath, 'mp4-bytes');
        Storage::disk('r2')->put($coverPath, 'cover-bytes');
        $reel = $client->contentItems()->create([
            'user_id' => $user->id,
            'title' => 'R2 Reel',
            'format' => 'reels',
            'caption' => 'Reel from R2',
            'platforms' => ['facebook', 'instagram'],
            'media' => [['path' => $videoPath, 'name' => 'clip.mp4', 'mime' => 'video/mp4']],
            'cover' => ['path' => $coverPath, 'name' => 'cover.jpg', 'mime' => 'image/jpeg'],
            'proposed_at' => CarbonImmutable::parse('2026-12-14 11:00', 'Asia/Makassar')->utc(),
        ]);

        $this->post(route('clients.content.publication.store', [$client, $reel]))->assertSessionHasNoErrors();
        $this->travel(90)->minutes();
        $this->artisan('content:publish-due')->assertSuccessful();

        $this->assertSame('published', $reel->refresh()->status);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://rupload.facebook.com/video-upload/802'
            && $request->hasHeader('file_url', "https://media.mixasian.test/{$videoPath}"));
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/230/media')
            && ($request['video_url'] ?? null) === "https://media.mixasian.test/{$videoPath}"
            && ($request['cover_url'] ?? null) === "https://media.mixasian.test/{$coverPath}");
    }

    public function test_music_video_renderer_downloads_from_r2_and_uploads_rendered_mp4(): void
    {
        $this->enableRemoteDisk();
        $client = Client::factory()->create();
        $mediaPath = "client-content/{$client->id}/story/photo.jpg";
        $musicPath = "client-content/{$client->id}/story/theme.wav";
        Storage::disk('r2')->put($mediaPath, 'jpeg-bytes');
        Storage::disk('r2')->put($musicPath, 'wav-bytes');

        $item = $client->contentItems()->create([
            'title' => 'Story with music',
            'format' => 'story',
            'platforms' => ['instagram'],
            'media' => [['path' => $mediaPath, 'name' => 'photo.jpg', 'mime' => 'image/jpeg']],
            'music' => ['path' => $musicPath, 'name' => 'theme.wav', 'mime' => 'audio/wav'],
        ]);

        $tempOutputUsed = null;
        Process::fake(function (PendingProcess $process) use (&$tempOutputUsed) {
            $tempOutputUsed = $process->command[array_key_last($process->command)];
            file_put_contents($tempOutputUsed, 'rendered-r2-mp4');

            return Process::result();
        });

        app(MusicVideoRenderer::class)->render($item);

        Process::assertRanTimes(fn (PendingProcess $process): bool => $process->command[0] === 'ffmpeg', 1);
        $renderedPath = $item->musicVideo()['path'];
        Storage::disk('r2')->assertExists($renderedPath);
        $this->assertSame('rendered-r2-mp4', Storage::disk('r2')->get($renderedPath));
        $this->assertNotNull($item->refresh()->music_rendered_at);
        $this->assertNotNull($tempOutputUsed);
        $this->assertFileDoesNotExist($tempOutputUsed);
    }

    public function test_presign_validates_format_and_rejects_remote_fields_on_local_disk(): void
    {
        config(['filesystems.media_disk' => 'local']);
        $client = Client::factory()->create();
        $user = User::factory()->create();
        $user->assignedClients()->attach($client);

        $this->actingAs($user)
            ->post(route('clients.content.store', $client), [
                'title' => 'Forbidden remote',
                'format' => 'feed',
                'platforms' => ['facebook'],
                'remote_media' => [['path' => "client-content/{$client->id}/x/a.jpg", 'name' => 'a.jpg', 'mime' => 'image/jpeg', 'size' => 10]],
            ])
            ->assertSessionHasErrors('remote_media');
    }
}
