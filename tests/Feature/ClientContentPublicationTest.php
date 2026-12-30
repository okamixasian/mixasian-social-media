<?php

namespace Tests\Feature;

use App\Jobs\PublishClientContent;
use App\Models\User;
use App\Services\MetaContentPublisher;
use App\Services\MetaPublicationException;
use App\UserRole;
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
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ClientContentPublicationTest extends TestCase
{
    use CreatesPublicationFixtures;
    use LazilyRefreshDatabase;

    public function test_a_draft_queues_automatically_when_scheduled_and_only_publishes_when_due(): void
    {
        config(['services.meta.facebook_schedule_feed' => false]);
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*/120/photos*' => Http::response(['id' => '501']),
            'graph.facebook.com/*/120/feed*' => Http::response(['id' => '120_601']),
        ]);
        [$client, $item] = $this->draftForPublishing(['facebook']);
        config(['queue.default' => 'database']);
        $legacy = $client->contentItems()->create([
            'caption' => 'Old agenda item',
            'format' => 'feed',
            'platforms' => ['facebook'],
            'media' => $item->media,
            'proposed_at' => $item->proposed_at->copy()->subHour(),
        ]);

        $item->update(['proposed_at' => null]);
        $this->runScheduler();
        $this->assertDatabaseCount('client_content_publications', 0);

        $this->put(route('clients.content.schedule', [$client, $item]), ['slot' => '2026-12-14 09:30'])
            ->assertSessionHasNoErrors();
        $this->runScheduler();
        Http::assertNothingSent();
        $this->assertSame('scheduled', $item->refresh()->status);
        $this->assertDatabaseCount('jobs', 0);

        $this->travelTo(CarbonImmutable::parse('2026-12-14 09:30', 'Asia/Makassar'));
        $this->runScheduler();
        $this->runScheduler();
        Http::assertNothingSent();
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('queue:work', ['--queue' => PublishClientContent::QUEUE, '--once' => true])->assertSuccessful();
        $this->runScheduler();

        $this->assertSame('published', $item->refresh()->status);
        $this->assertSame('draft', $legacy->refresh()->status);
        $this->assertDatabaseCount('jobs', 0);
        $publication = $item->publications()->sole();
        $this->assertSame('120_601', $publication->post_id);
        $this->assertSame('2026-12-14 01:30:00', $publication->published_at->utc()->toDateTimeString());
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/120/feed')
            && $request['message'] === 'Scheduled caption'
            && $request['attached_media'] === '[{"media_fbid":"501"}]');
        $this->get(route('clients.show', ['client' => $client, 'tab' => 'content']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('contents.data.1.status', 'published')
                ->where('contents.data.1.publications.0.accountName', 'Test Page')
                ->where('contents.data.1.publications.0.postId', '120_601'));
    }

    public function test_instagram_reuses_its_carousel_container_and_publishes_when_it_is_ready(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*/230/media?*' => Http::sequence()->push(['id' => '701'])->push(['id' => '702'])->push(['id' => '703']),
            'graph.facebook.com/*/701?*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/702?*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/703?*' => Http::sequence()->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/230/media_publish*' => Http::response(['id' => '704']),
        ]);
        [$client, $item] = $this->draftForPublishing(['instagram'], media: ['image/jpeg', 'image/jpeg']);
        $this->schedulePublication($client, $item);

        $this->travel(30)->minutes();
        $this->runScheduler();
        $this->assertSame('publishing', $item->refresh()->status);
        $this->assertSame('703', $item->publications()->sole()->remote_ids['parent']);
        $this->runScheduler();
        Http::assertSentCount(6);
        Http::assertSent(fn (Request $request): bool => isset($request['children']) && $request['children'] === '701,702');

        $this->travel(1)->minute();
        $this->runScheduler();
        $this->runScheduler();
        $this->assertSame('published', $item->refresh()->status);
        $this->assertSame('704', $item->publications()->sole()->post_id);
        Http::assertSentCount(8);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'media_publish')
            && $request['creation_id'] === '703');
    }

    #[TestWith(['reels', 'video/mp4', 'video_reels', '802'])]
    #[TestWith(['story', 'video/mp4', 'video_stories', '803'])]
    #[TestWith(['story', 'image/jpeg', 'photo_stories', '804'])]
    public function test_facebook_publishes_each_scheduled_media_format(string $format, string $mime, string $edge, string $postId): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*/120/photos*' => Http::response(['id' => '801']),
            'rupload.facebook.com/video-upload/802' => Http::response(['success' => true]),
            "graph.facebook.com/*/120/$edge*" => $mime === 'video/mp4'
                ? Http::sequence()->push(['video_id' => '802'])->push(['success' => true, 'post_id' => $postId])
                : Http::response(['success' => true, 'post_id' => $postId]),
        ]);
        [$client, $item] = $this->draftForPublishing(['facebook'], $format, [$mime]);
        $this->schedulePublication($client, $item);

        $this->travel(30)->minutes();
        $this->runScheduler();

        $this->assertSame('published', $item->refresh()->status);
        $this->assertSame($postId, $item->publications()->sole()->post_id);
        Http::assertSentCount($mime === 'video/mp4' ? 3 : 2);
    }

    #[TestWith(['reels', 'REELS', 'video/mp4', 'video_url'])]
    #[TestWith(['story', 'STORIES', 'video/mp4', 'video_url'])]
    #[TestWith(['story', 'STORIES', 'image/jpeg', 'image_url'])]
    public function test_instagram_uses_the_media_type_and_temporary_url_for_reels_and_stories(string $format, string $mediaType, string $mime, string $field): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*/230/media?*' => Http::response(['id' => '701']),
            'graph.facebook.com/*/701?*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/230/media_publish*' => Http::response(['id' => '702']),
        ]);
        [$client, $item] = $this->draftForPublishing(['instagram'], $format, [$mime]);
        if ($format === 'reels') {
            $item->update(['cover' => $this->mediaFile('cover', 'image/jpeg')]);
        }
        $this->schedulePublication($client, $item);
        $this->travel(30)->minutes();
        $this->runScheduler();

        $this->assertSame('published', $item->refresh()->status);
        Http::assertSent(function (Request $request) use ($field, $mediaType, $item): bool {
            $prefix = "https://media.example.com/publication-media/{$item->id}/";

            return isset($request[$field]) && str_starts_with($request[$field], $prefix.'0?expires=')
                && $request['media_type'] === $mediaType
                && ($mediaType !== 'REELS' || str_starts_with($request['cover_url'], $prefix.'cover?expires='));
        });
    }

    #[TestWith(['story', 'image/jpeg', 'STORIES', 'video_stories'])]
    #[TestWith(['reels', 'video/mp4', 'REELS', 'video_reels'])]
    public function test_story_and_reels_publish_the_video_with_the_uploaded_music(string $format, string $mime, string $type, string $edge): void
    {
        Process::fake(function (PendingProcess $process) {
            file_put_contents($process->command[array_key_last($process->command)], 'Rendered MP4');

            return Process::result();
        });
        $uploadedVideo = null;
        Http::preventStrayRequests();
        Http::fake([
            "graph.facebook.com/*/120/$edge*" => Http::sequence()->push(['video_id' => '802'])->push(['success' => true, 'post_id' => '803']),
            'rupload.facebook.com/video-upload/802' => function (Request $request) use (&$uploadedVideo) {
                $uploadedVideo = $request->body();

                return Http::response(['success' => true]);
            },
            'graph.facebook.com/*/230/media?*' => Http::response(['id' => '701']),
            'graph.facebook.com/*/701?*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/230/media_publish*' => Http::response(['id' => '702']),
        ]);

        [$client, $item] = $this->draftForPublishing(['facebook', 'instagram'], $format, [$mime]);
        $this->patch(route('clients.content.update', [$client, $item]), [
            'format' => $format,
            'platforms' => $item->platforms,
            'music' => $this->musicTrack(),
        ])->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame('theme.wav', $item->music['name']);
        $this->get(route('clients.content.media', [$client, $item, 'music']))->assertOk();
        $this->get(route('clients.show', ['client' => $client, 'tab' => 'content']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('contents.data.0.music.name', 'theme.wav')
                ->missing('contents.data.0.music.path'));

        $this->schedulePublication($client, $item);
        $this->travel(30)->minutes();
        $this->runScheduler();

        $this->assertSame('published', $item->refresh()->status);
        Process::assertRanTimes(fn (PendingProcess $process): bool => $process->command[0] === 'ffmpeg', 1);
        Http::assertSent(fn (Request $request): bool => ($request['media_type'] ?? null) === $type
            && str_starts_with($request['video_url'] ?? '', 'https://media.example.com/publication-media/'));
        $this->assertSame('Rendered MP4', $uploadedVideo);

        auth()->guard()->logout();
        $this->get(URL::temporarySignedRoute('content.publication-media', now()->addMinute(), [$item, '0'], absolute: false))
            ->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $this->get(URL::temporarySignedRoute('content.publication-media', now()->addMinute(), [$item, 'music'], absolute: false))
            ->assertNotFound();
    }

    public function test_draft_can_remove_uploaded_music_and_rejects_non_audio_files(): void
    {
        [$client, $item] = $this->draftForPublishing(['instagram'], 'story');
        $url = route('clients.content.update', [$client, $item]);
        $attributes = ['format' => $item->format, 'platforms' => $item->platforms];

        $text = UploadedFile::fake()->createWithContent('note.txt', 'plain text');
        $this->patch($url, [
            ...$attributes,
            'music' => new UploadedFile($text->getPathname(), 'theme.mp3', test: true),
        ])->assertSessionHasErrors('music');

        $this->patch($url, [...$attributes, 'music' => $this->musicTrack()])->assertSessionHasNoErrors();
        $item->refresh();
        $audio = $item->music['path'];
        $rendered = $item->musicVideo()['path'];
        Storage::disk('local')->put($rendered, 'Prior render');

        $this->patch($url, [...$attributes, 'remove_music' => true])->assertSessionHasNoErrors();
        $this->assertNull($item->refresh()->music);
        Storage::disk('local')->assertMissing([$audio, $rendered]);
        Storage::disk('local')->assertExists($item->media[0]['path']);
    }

    public function test_success_and_definite_failure_are_recorded_separately_per_platform(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*/120/photos*' => Http::response(['id' => '501']),
            'graph.facebook.com/*/120/feed*' => Http::response(['id' => '120_601']),
            'graph.facebook.com/*/230/media?*' => Http::response(['error' => ['code' => 190]], 400),
        ]);
        [$client, $item] = $this->draftForPublishing(['facebook', 'instagram']);
        $this->schedulePublication($client, $item);

        $this->travel(30)->minutes();
        $this->runScheduler();
        $this->runScheduler();

        $this->assertSame('partially_published', $item->refresh()->status);
        $targets = $item->publications()->get()->keyBy('platform');
        $this->assertSame('120_601', $targets['facebook']->post_id);
        $this->assertSame('failed', $targets['instagram']->status);
        $this->assertSame('The Meta token is invalid or expired. Reconnect the account.', $targets['instagram']->error);
        $this->delete(route('clients.content.publication.destroy', [$client, $item]))->assertSessionHasErrors('publication');
        Http::assertSentCount(3);
    }

    public function test_ambiguous_publish_response_requires_review_instead_of_sending_again(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*/120/photos*' => Http::response(['id' => '501']),
            'graph.facebook.com/*/120/feed*' => Http::failedConnection(),
        ]);
        [$client, $item] = $this->draftForPublishing(['facebook']);
        $this->schedulePublication($client, $item);
        $this->travel(30)->minutes();
        $this->runScheduler();
        $this->travel(10)->minutes();
        $this->runScheduler();

        $this->assertSame('needs_review', $item->refresh()->status);
        $this->assertSame('review', $item->publications()->sole()->status);
        Http::assertSentCount(2);
    }

    public function test_instagram_confirmation_updates_a_reviewed_card_without_publishing_again(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*/120/photos*' => Http::response(['id' => '501']),
            'graph.facebook.com/*/120/feed*' => Http::response(['id' => '120_601']),
            'graph.facebook.com/*/230/media?*' => Http::response(['id' => '700']),
            'graph.facebook.com/*/700?*' => Http::sequence()
                ->push(['status_code' => 'FINISHED'])
                ->push(['status_code' => 'IN_PROGRESS'])
                ->push(['status_code' => 'PUBLISHED']),
            'graph.facebook.com/*/230/media_publish*' => Http::failedConnection(),
        ]);
        [$client, $item] = $this->draftForPublishing(['facebook', 'instagram']);
        $this->schedulePublication($client, $item);
        $this->travel(30)->minutes();
        $this->runScheduler();

        $target = $item->publications()->where('platform', 'instagram')->sole();
        $this->assertSame('needs_review', $item->refresh()->status);
        $this->assertSame('review', $target->status);

        $this->artisan('content:confirm-instagram')->assertSuccessful();
        $this->assertSame('review', $target->refresh()->status);
        $this->artisan('content:confirm-instagram')->assertSuccessful();
        Http::assertSentCount(6);

        $this->travel(1)->minute();
        $this->get(route('clients.show', ['client' => $client, 'tab' => 'content']))
            ->assertInertia(function (AssertableInertia $page): void {
                $page->where('contents.data.0.status', 'needs_review');

                $this->artisan('content:confirm-instagram')->assertSuccessful();

                $page->reloadOnly('contents', fn (AssertableInertia $reloaded) => $reloaded
                    ->missing('weeklySchedule')
                    ->where('contents.data.0.status', 'published')
                    ->where('contents.data.0.publications.1.status', 'published')
                    ->where('contents.data.0.publications.1.error', null));
            });

        $this->assertNull($target->refresh()->post_id);
        $this->assertSame('120_601', $item->publications()->where('platform', 'facebook')->sole()->post_id);
        $this->artisan('content:confirm-instagram')->assertSuccessful();
        $this->runScheduler();
        Http::assertSentCount(7);
    }

    #[TestWith(['ERROR', 'failed'])]
    #[TestWith(['EXPIRED', 'failed'])]
    #[TestWith(['FINISHED', 'review'])]
    public function test_older_review_is_checked_once_and_only_a_definite_failure_leaves_review(string $status, string $expected): void
    {
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/*/700?*' => Http::response(['status_code' => $status])]);
        [$client, $item] = $this->draftForPublishing(['instagram']);
        $this->schedulePublication($client, $item);
        $this->travel(30)->minutes();
        $item->forceFill(['status' => 'needs_review'])->save();
        $target = $item->publications()->sole();
        $target->update([
            'status' => 'review',
            'available_at' => now(),
            'started_at' => now(),
            'remote_ids' => ['700'],
        ]);

        $this->travel(8)->minutes();
        $this->artisan('content:confirm-instagram')->assertSuccessful();
        $this->travel(1)->minute();
        $this->artisan('content:confirm-instagram')->assertSuccessful();

        $this->assertSame($expected, $target->refresh()->status);
        $this->assertSame($expected === 'review' ? 'needs_review' : 'failed', $item->refresh()->status);
        Http::assertSentCount(1);
    }

    public function test_restarting_after_a_lost_worker_does_not_resend_a_publication_in_progress(): void
    {
        config(['services.meta.facebook_schedule_feed' => false]);
        Http::preventStrayRequests();
        Http::fake();
        [$client, $item] = $this->draftForPublishing(['facebook']);
        $this->schedulePublication($client, $item);
        $item->forceFill(['status' => 'publishing'])->save();
        $item->publications()->sole()->update([
            'status' => 'sending',
            'started_at' => $item->proposed_at,
            'available_at' => $item->proposed_at->copy()->addMinutes(3),
            'remote_ids' => ['501'],
        ]);

        $this->travel(34)->minutes();
        $this->runScheduler();

        $this->assertSame('needs_review', $item->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_cancelling_before_the_slot_removes_the_publication_and_restores_editability(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        [$client, $item] = $this->draftForPublishing(['facebook']);
        $this->schedulePublication($client, $item);
        $this->delete(route('clients.content.publication.destroy', [$client, $item]))
            ->assertRedirect(route('clients.show', ['client' => $client, 'tab' => 'content']));

        $this->travel(30)->minutes();
        $this->runScheduler();
        $this->assertSame('draft', $item->refresh()->status);
        $this->assertNull($item->proposed_at);
        $this->assertDatabaseCount('client_content_publications', 0);
        Http::assertNothingSent();
    }

    public function test_replacing_the_connected_page_after_scheduling_never_publishes_to_the_new_page(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        [$client, $item] = $this->draftForPublishing(['facebook']);
        $this->schedulePublication($client, $item);
        $client->metaConnection()->update(['facebook_page_id' => '999']);
        $this->travel(30)->minutes();
        $this->runScheduler();

        $this->assertSame('failed', $item->refresh()->status);
        $this->assertSame('The destination account changed after this content was scheduled.', $item->publications()->sole()->error);
        Http::assertNothingSent();
        $this->get(route('clients.show', ['client' => $client, 'tab' => 'content']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('contents.data.0.publications.0.accountName', null));
    }

    public function test_activation_requires_a_future_slot_an_eligible_client_and_public_media_for_instagram(): void
    {
        [$client, $item] = $this->draftForPublishing(['instagram'], media: ['image/png']);
        $route = route('clients.content.publication.store', [$client, $item]);

        $this->actingAs(User::factory()->create())->post($route)->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        config(['services.meta.media_base_url' => 'https://worker.example.com', 'app.url' => 'http://localhost']);
        $this->post($route)->assertSessionHasErrors(['publication' => 'Set a public HTTPS media URL before scheduling Instagram content.']);
        config(['app.url' => 'https://media.example.com']);
        $this->post($route)->assertSessionHasErrors(['publication' => 'Use JPEG for Instagram photos and Reel covers.']);
        $this->travel(31)->minutes();
        $this->post($route)->assertSessionHasErrors(['publication' => 'An active client and a future agenda slot are required to schedule a draft.']);
        $this->assertDatabaseCount('client_content_publications', 0);
    }

    public function test_media_base_url_uses_app_url_for_local_disk_and_r2_public_url_for_r2_disk(): void
    {
        $publisher = app(MetaContentPublisher::class);

        config([
            'filesystems.media_disk' => 'local',
            'app.url' => 'https://tunnel.example.com',
            'services.meta.media_base_url' => 'https://worker.example.com',
            'filesystems.disks.r2.url' => 'https://r2.example.com',
        ]);
        $this->assertSame('https://tunnel.example.com', $publisher->mediaBaseUrl());

        config([
            'filesystems.media_disk' => 'r2',
            'app.url' => 'https://tunnel.example.com',
            'services.meta.media_base_url' => 'https://worker.example.com',
            'filesystems.disks.r2.url' => 'https://r2.example.com',
        ]);
        $this->assertSame('https://r2.example.com', $publisher->mediaBaseUrl());

        config(['filesystems.disks.r2.url' => null]);
        $this->assertNull($publisher->mediaBaseUrl());
    }

    public function test_instagram_error_messages_include_specific_meta_details_safely(): void
    {
        [$client, $item] = $this->draftForPublishing(['instagram']);
        $publication = $item->publications()->create([
            'platform' => 'instagram',
            'account_id' => $client->metaConnection->instagram_account_id,
            'status' => 'sending',
            'available_at' => now(),
        ]);
        Http::fake([
            'graph.facebook.com/*' => Http::sequence()
                ->push(['error' => ['code' => 36003, 'error_subcode' => 2207009, 'message' => 'Aspect ratio not supported']], 400)
                ->push(['error' => ['code' => 9007, 'error_subcode' => 2207099, 'message' => 'Bad media URL https://x.test?access_token=secret123']], 400),
        ]);

        $publisher = app(MetaContentPublisher::class);

        try {
            $publisher->prepare($publication, $item, 'fake');
            $this->fail('Expected MetaPublicationException for aspect ratio.');
        } catch (MetaPublicationException $e) {
            $this->assertSame('Meta rejected the image aspect ratio. Instagram Feed supports 4:5 to 1.91:1.', $e->getMessage());
        }

        try {
            $publisher->prepare($publication, $item, 'fake');
            $this->fail('Expected MetaPublicationException for redacted fallback.');
        } catch (MetaPublicationException $e) {
            $this->assertStringContainsString('access_token=[redacted]', $e->getMessage());
            $this->assertStringNotContainsString('secret123', $e->getMessage());
            $this->assertStringContainsString('(code 9007/2207099)', $e->getMessage());
        }
    }

    public function test_guest_can_fetch_only_the_media_in_a_valid_unexpired_signed_url(): void
    {
        [, $item] = $this->draftForPublishing(['instagram']);
        auth()->guard()->logout();
        $path = fn (string $asset): string => route('content.publication-media', [$item, $asset], absolute: false);
        $url = URL::temporarySignedRoute('content.publication-media', now()->addMinute(), [$item, '0'], absolute: false);
        $this->get($path('0'))->assertForbidden();
        $this->get(route('content.publication-media', [99999, '0'], absolute: false))->assertForbidden();
        $this->get(str_replace($path('0'), $path('cover'), $url))->assertForbidden();
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');
        $this->travel(2)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_unsupported_facebook_photo_is_rejected_before_it_is_queued(): void
    {
        [$client, $item] = $this->draftForPublishing(['facebook'], media: ['image/webp']);

        $this->post(route('clients.content.publication.store', [$client, $item]))
            ->assertSessionHasErrors(['publication' => 'Use JPEG or PNG for Facebook photos.']);

        $this->assertDatabaseCount('client_content_publications', 0);
    }

    private function musicTrack(): UploadedFile
    {
        $samples = str_repeat("\0", 16000);
        $wave = 'RIFF'.pack('V', 36 + strlen($samples)).'WAVEfmt '
            .pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
            .'data'.pack('V', strlen($samples)).$samples;

        return UploadedFile::fake()->createWithContent('theme.wav', $wave);
    }

    private function runScheduler(): void
    {
        $this->artisan('content:publish-due')->assertSuccessful();
    }
}
