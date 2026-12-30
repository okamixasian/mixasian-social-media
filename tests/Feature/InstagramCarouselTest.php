<?php

namespace Tests\Feature;

use App\Jobs\ConfirmInstagramPublication;
use App\Jobs\PublishClientContent;
use App\Models\ClientContentPublication;
use App\Services\ConfirmInstagramPublicationAction;
use App\Services\ProcessClientContentPublication;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class InstagramCarouselTest extends TestCase
{
    use CreatesPublicationFixtures;
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.meta.facebook_schedule_feed' => false]);
    }

    public function test_instagram_allows_a_slow_photo_fetch_and_checkpoints_before_polling(): void
    {
        [$client, $item] = $this->draftForPublishing(['instagram']);
        $this->schedulePublication($client, $item);
        $polls = 0;
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*/230/media?*' => function (Request $request, array $options) {
                $this->assertSame(35, (int) $options['timeout']);
                $this->assertNotEmpty($request['image_url']);

                return Http::response(['id' => '701']);
            },
            'graph.facebook.com/*/701?*' => function () use ($item, &$polls) {
                $this->assertSame(['701'], $item->publications()->sole()->remote_ids);

                return ++$polls === 1
                    ? Http::response(['error' => ['is_transient' => true]], 503)
                    : Http::response(['status_code' => 'FINISHED']);
            },
            'graph.facebook.com/*/230/media_publish*' => Http::response(['id' => '702']),
        ]);

        $this->travel(30)->minutes();
        $this->attempt($item->publications()->sole());
        $this->assertSame('waiting', $item->publications()->sole()->status);
        $this->travel(2)->minutes();
        $this->attempt($item->publications()->sole());
        $this->assertSame('702', $item->publications()->sole()->post_id);
        Http::assertSentCount(4);
    }

    public function test_instagram_reports_when_container_creation_times_out_before_polling(): void
    {
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/*/230/media?*' => Http::failedConnection()]);
        [$client, $item] = $this->draftForPublishing(['instagram']);
        $this->schedulePublication($client, $item);
        $this->travel(30)->minutes();
        $this->attempt($item->publications()->sole());
        $this->travel(10)->minutes();
        $this->attempt($item->publications()->sole());

        $target = $item->publications()->sole();
        $this->assertSame('failed', $target->status);
        $this->assertStringContainsString('did not return a media container ID', $target->error);
        Http::assertSentCount(1);
    }

    #[TestWith([5])]
    #[TestWith([10])]
    public function test_carousel_uses_signed_urls_in_saved_order_and_only_publishes_the_parent(int $count): void
    {
        [$client, $item] = $this->draftForPublishing(['instagram'], media: array_fill(0, $count, 'image/jpeg'));
        $item->update(['media' => array_reverse($item->media)]);
        $this->schedulePublication($client, $item);
        auth()->guard()->logout();
        $this->travel(30)->minutes();

        $urls = [];
        $ids = array_map('strval', range(901, 902 - $count));
        Http::fake([
            'graph.facebook.com/*/230/media?*' => function (Request $request, array $options) use (&$urls, $ids) {
                if (isset($request['children'])) {
                    $this->assertSame(20, (int) $options['timeout']);
                    $this->assertSame(implode(',', $ids), $request['children']);
                    $this->assertSame('CAROUSEL', $request['media_type']);
                    $this->assertSame('Scheduled caption', $request['caption']);

                    return Http::response(['id' => '950']);
                }

                $this->assertSame(35, (int) $options['timeout']);
                $this->assertSame('true', $request['is_carousel_item']);
                $urls[] = $request['image_url'];

                return Http::response(['id' => $ids[count($urls) - 1]]);
            },
            'graph.facebook.com/*/9*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/8*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/230/media_publish*' => Http::response(['id' => '980']),
        ]);

        $target = $item->publications()->sole();
        $this->attempt($target);
        $this->attempt($target);
        $this->assertSame('published', $item->refresh()->status);
        $this->assertSame('980', $target->refresh()->post_id);
        $this->assertSame(['950'], $target->remote_ids);
        Http::assertSentCount($count * 2 + 3);
        Http::assertSent(fn (Request $request): bool => ($request['creation_id'] ?? null) === '950');
        $this->assertCount($count, array_unique($urls));
        foreach ($urls as $index => $url) {
            $this->assertStringStartsWith("https://media.example.com/publication-media/{$item->id}/$index?", $url);
            $this->assertStringContainsString('signature=', $url);
            $this->assertStringNotContainsString('client-content/test', $url);
            $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
            $this->assertSame(($count - 1 - $index).'.jpg', $response->baseResponse->getFile()->getFilename());
        }
    }

    public function test_carousel_recovers_from_third_photo_and_parent_timeouts_without_repeating_facebook(): void
    {
        [$client, $item] = $this->draftForPublishing(['facebook', 'instagram'], media: array_fill(0, 5, 'image/jpeg'));
        $this->schedulePublication($client, $item);
        $this->travel(30)->minutes();
        $targets = $item->publications()->get()->keyBy('platform');
        $ig = $targets['instagram'];
        Http::fake([
            'graph.facebook.com/*/120/photos*' => Http::sequence()
                ->push(['id' => '101'])->push(['id' => '102'])->push(['id' => '103'])
                ->push(['id' => '104'])->push(['id' => '105']),
            'graph.facebook.com/*/120/feed*' => Http::response(['id' => '120_102']),
            'graph.facebook.com/*/230/media?*' => Http::sequence()
                ->push(['id' => '711'])->push(['id' => '712'])->pushFailedConnection()
                ->push(['id' => '713'])->push(['id' => '714'])->push(['id' => '715'])
                ->pushFailedConnection()->push(['id' => '720']),
            'graph.facebook.com/*/7*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/230/media_publish*' => Http::response(['id' => '721']),
        ]);

        $this->attempt($targets['facebook']);
        $this->attempt($ig);
        $this->assertSame('waiting', $ig->refresh()->status);
        $this->assertSame(['711', '712'], $ig->remote_ids['children']);
        $this->assertSame('published', $targets['facebook']->refresh()->status);
        $this->assertStringNotContainsString('signature', json_encode($ig->remote_ids));
        $this->assertStringNotContainsString('test-page-token', json_encode($ig->remote_ids));
        $this->travel(1)->minute();
        $this->attempt($ig);
        $this->assertSame(5, $ig->refresh()->remote_ids['ready']);
        $this->assertNull($ig->remote_ids['parent']);
        Http::assertNotSent(fn (Request $r): bool => isset($r['creation_id']));
        $this->travel(1)->minute();
        $this->attempt($targets['facebook']);
        $this->attempt($ig);
        $this->assertSame('published', $item->refresh()->status);
        $this->assertSame('721', $ig->refresh()->post_id);
        $this->assertSame('120_102', $targets['facebook']->refresh()->post_id);
        $urls = Http::recorded(fn (Request $r): bool => isset($r['image_url']))->map(fn ($pair) => $pair[0]['image_url'])->values()->all();
        $this->assertSame(['0', '1', '2', '2', '3', '4'], array_map(fn ($url) => basename(parse_url($url, PHP_URL_PATH)), $urls));
        $this->assertNotSame($urls[2], $urls[3]);
        Http::assertSent(fn (Request $r): bool => ($r['children'] ?? '') === '711,712,713,714,715');
        $this->assertCount(1, Http::recorded(fn (Request $r): bool => str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/120/feed')));
        $this->assertCount(1, Http::recorded(fn (Request $r): bool => isset($r['creation_id'])));
        Http::assertSentCount(21);
    }

    public function test_carousel_waits_for_a_child_and_confirms_an_uncertain_send_without_republishing(): void
    {
        $target = $this->scheduledCarousel();
        Http::fake([
            'graph.facebook.com/*/230/media?*' => Http::sequence()->push(['id' => '701'])->push(['id' => '702'])->push(['id' => '703']),
            'graph.facebook.com/*/701?*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/702?*' => Http::sequence()->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/703?*' => Http::sequence()->push(['status_code' => 'FINISHED'])->push(['status_code' => 'PUBLISHED']),
            'graph.facebook.com/*/230/media_publish*' => Http::failedConnection(),
        ]);

        $this->attempt($target);
        $this->assertSame(1, $target->refresh()->remote_ids['ready']);
        $this->assertSame('waiting', $target->status);
        Http::assertSentCount(4);
        Http::assertNotSent(fn (Request $r): bool => isset($r['children']));
        $this->travel(1)->minute();
        $this->attempt($target);
        $this->assertSame('review', $target->refresh()->status);
        $this->assertSame(['703'], $target->remote_ids);
        $this->attempt($target);
        (new ConfirmInstagramPublication($target->id))->handle(app(ConfirmInstagramPublicationAction::class));
        $this->assertSame('published', $target->refresh()->status);
        Http::assertSentCount(9);
    }

    #[TestWith([190, 400, false, 'failed'])]
    #[TestWith([10, 403, false, 'failed'])]
    #[TestWith([4, 429, false, 'waiting'])]
    #[TestWith([1, 503, true, 'waiting'])]
    #[TestWith([1, 400, true, 'waiting'])]
    public function test_carousel_classifies_graph_failures_and_logs_only_safe_fields(int $code, int $http, bool $transient, string $status): void
    {
        $target = $this->scheduledCarousel();
        Log::spy();
        Http::fake([
            'graph.facebook.com/*/230/media?*' => Http::response(['error' => [
                'code' => $code, 'error_subcode' => 1234, 'is_transient' => $transient,
                'message' => 'test-page-token https://media.example.com/?signature=secret',
            ]], $http),
        ]);

        $this->attempt($target);
        $this->assertSame($status, $target->refresh()->status);
        $this->assertStringNotContainsString('secret', (string) $target->error);
        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) use ($code): bool {
            $this->assertSame($code, $context['graph_code']);
            $this->assertSame(1234, $context['graph_subcode']);
            $this->assertSame('child_create', $context['stage']);
            $this->assertDoesNotMatchRegularExpression('/test-page-token|signature|secret/', $message.json_encode($context));

            return true;
        });
        if ($code === 4) {
            $this->travel(4)->minutes();
            $this->attempt($target);
            $this->assertSame('waiting', $target->refresh()->status);
        }
        $this->travel(30)->minutes();
        $this->attempt($target);
        $this->assertSame('failed', $target->refresh()->status);
        Http::assertSentCount(1);
    }

    #[TestWith(['ERROR'])]
    #[TestWith(['EXPIRED'])]
    #[TestWith(['IN_PROGRESS'])]
    public function test_carousel_never_combines_failed_expired_or_stalled_children(string $status): void
    {
        $target = $this->scheduledCarousel();
        Http::fake([
            'graph.facebook.com/*/230/media?*' => Http::sequence()->push(['id' => '701'])->push(['id' => '702']),
            'graph.facebook.com/*/701?*' => Http::response(['status_code' => $status]),
        ]);
        $this->attempt($target);
        $this->travel(6)->minutes();
        $this->attempt($target);
        $this->assertSame('failed', $target->refresh()->status);
        Http::assertSentCount(3);
    }

    #[TestWith(['media'])]
    #[TestWith(['caption'])]
    #[TestWith(['time'])]
    #[TestWith(['account'])]
    #[TestWith(['reconnect'])]
    #[TestWith(['draft'])]
    #[TestWith(['delete'])]
    public function test_carousel_cannot_resume_stale_work(string $change): void
    {
        $target = $this->scheduledCarousel();
        $item = $target->contentItem;
        Http::fake(['graph.facebook.com/*/230/media?*' => Http::sequence()->push(['id' => '701'])->pushFailedConnection()]);
        $this->attempt($target);
        $this->assertSame(['701'], $target->refresh()->remote_ids['children']);

        match ($change) {
            'media' => $item->update(['media' => array_reverse($item->media)]),
            'caption' => $item->update(['caption' => 'Revised']),
            'time' => $item->update(['proposed_at' => now()->addDay()]),
            'account' => $item->client->metaConnection->update(['instagram_account_id' => '999']),
            'reconnect' => $item->client->metaConnection->update(['access_token' => 'reconnected-test-token']),
            'draft' => $item->forceFill(['status' => 'draft'])->save(),
            'delete' => $item->delete(),
        };
        $this->travel(2)->minutes();
        $this->attempt($target);
        Http::assertSentCount(2);
        if ($change === 'delete') {
            $this->assertModelMissing($target);
        } elseif ($change === 'draft') {
            $this->assertSame('draft', $item->refresh()->status);
        } else {
            $this->assertSame('failed', $target->refresh()->status);
        }
    }

    public function test_carousel_resumes_after_a_worker_loses_its_lease_and_ignores_a_stale_response(): void
    {
        $target = $this->scheduledCarousel();
        Http::fake([
            'graph.facebook.com/*/230/media?*' => Http::sequence()
                ->push(['id' => '701'])
                ->pushResponse(function () use ($target) {
                    $this->assertSame(['701'], $target->refresh()->remote_ids['children']);
                    $target->update(['available_at' => now()->addMinutes(4)]);

                    return Http::response(['id' => '799']);
                })
                ->push(['id' => '702'])->push(['id' => '703']),
            'graph.facebook.com/*/7*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/230/media_publish*' => Http::response(['id' => '704']),
        ]);
        $this->attempt($target);
        $this->assertSame(['701'], $target->refresh()->remote_ids['children']);
        $this->assertSame('processing', $target->status);
        $this->attempt($target);
        Http::assertSentCount(2);
        $this->travel(4)->minutes();
        $this->attempt($target);
        Http::assertSent(fn (Request $r): bool => ($r['children'] ?? null) === '701,702');
        $this->assertSame('704', $target->refresh()->post_id);
        Http::assertSentCount(8);
    }

    public function test_carousel_defers_when_the_next_request_would_exceed_the_job_budget(): void
    {
        $target = $this->scheduledCarousel();
        Http::fake();
        $this->attempt($target, 45);
        $this->assertSame('waiting', $target->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_carousel_already_published_parent_goes_to_confirmation_without_another_send(): void
    {
        $target = $this->scheduledCarousel();
        Http::fake([
            'graph.facebook.com/*/230/media?*' => Http::sequence()->push(['id' => '701'])->push(['id' => '702'])->push(['id' => '703']),
            'graph.facebook.com/*/701?*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/702?*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/703?*' => Http::response(['status_code' => 'PUBLISHED']),
        ]);
        $this->attempt($target);
        $this->assertSame('review', $target->refresh()->status);
        $this->assertSame(['703'], $target->remote_ids);
        (new ConfirmInstagramPublication($target->id))->handle(app(ConfirmInstagramPublicationAction::class));
        $this->assertSame('published', $target->refresh()->status);
        Http::assertNotSent(fn (Request $request): bool => isset($request['creation_id']));
    }

    public function test_carousel_legacy_parent_is_not_recreated(): void
    {
        $target = $this->scheduledCarousel();
        $target->update(['status' => 'waiting', 'remote_ids' => ['705']]);
        Http::fake([
            'graph.facebook.com/*/705?*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/230/media_publish*' => Http::response(['id' => '706']),
        ]);
        $this->attempt($target);
        $this->assertSame('706', $target->refresh()->post_id);
        Http::assertSentCount(2);
    }

    public function test_carousel_rejects_a_malformed_saved_child_before_resuming(): void
    {
        $target = $this->scheduledCarousel();
        Http::fake(['graph.facebook.com/*/230/media?*' => Http::sequence()->push(['id' => '701'])->pushFailedConnection()]);
        $this->attempt($target);
        $progress = $target->refresh()->remote_ids;
        $this->assertSame(['701'], $progress['children']);

        $progress['children'] = [['701']];
        $target->update(['remote_ids' => $progress]);
        $this->travel(2)->minutes();
        $this->attempt($target);

        $this->assertSame('failed', $target->refresh()->status);
        $this->assertSame('Invalid Instagram carousel container ID.', $target->error);
        Http::assertSentCount(2);
    }

    public function test_facebook_does_not_publish_a_partial_list_of_upload_ids(): void
    {
        Http::fake();
        [$client, $item] = $this->draftForPublishing(['facebook'], media: ['image/jpeg', 'image/jpeg']);
        $this->schedulePublication($client, $item);
        $target = $item->publications()->sole();
        $target->update(['status' => 'waiting', 'remote_ids' => ['501', ['502']]]);
        $this->travel(30)->minutes();

        $this->attempt($target);

        $this->assertSame('failed', $target->refresh()->status);
        $this->assertSame('Meta did not return an upload ID.', $target->error);
        Http::assertNothingSent();
    }

    public function test_carousel_rejects_duplicate_child_ids_before_parent_creation(): void
    {
        $target = $this->scheduledCarousel();
        Http::fake(['graph.facebook.com/*/230/media?*' => Http::response(['id' => '701'])]);

        $this->attempt($target);
        $this->assertSame('failed', $target->refresh()->status);
        $this->assertSame(['701'], $target->remote_ids['children']);
        Http::assertSentCount(2);
    }

    public function test_carousel_does_not_send_again_if_the_post_id_is_already_known(): void
    {
        $target = $this->scheduledCarousel();
        $target->update(['post_id' => '999']);
        Http::fake();

        $this->attempt($target);
        $this->assertSame('999', $target->refresh()->post_id);
        Http::assertNothingSent();
    }

    public function test_carousel_survives_a_status_timeout_then_rejects_an_expired_parent(): void
    {
        $target = $this->scheduledCarousel();
        Http::fake([
            'graph.facebook.com/*/230/media?*' => Http::sequence()->push(['id' => '701'])->push(['id' => '702'])->push(['id' => '703']),
            'graph.facebook.com/*/701?*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/702?*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/703?*' => Http::sequence()->pushFailedConnection()->push(['status_code' => 'EXPIRED']),
        ]);
        $this->attempt($target);
        $this->assertSame('waiting', $target->refresh()->status);
        $this->assertSame('703', $target->remote_ids['parent']);
        $this->travel(1)->minute();
        $this->attempt($target);
        $this->assertSame('failed', $target->refresh()->status);
        $this->assertStringContainsString('expired', $target->error);
        Http::assertSentCount(7);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_cron_and_worker_share_r2_progress_without_republishing(bool $cronFirst): void
    {
        $target = $this->scheduledCarousel();
        config(['app.cron_token' => 'test-cron', 'filesystems.media_disk' => 'r2', 'filesystems.disks.r2.driver' => 's3', 'filesystems.disks.r2.url' => 'https://media.example.com']);
        $urls = [];
        $timeouts = [];
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*/230/media?*' => function (Request $request, array $options) use (&$urls, &$timeouts) {
                if (isset($request['children'])) {
                    return Http::response(['id' => '703']);
                }
                $urls[] = $request['image_url'];
                $timeouts[] = $options['timeout'];

                return Http::response(['id' => (string) (700 + count($urls))]);
            },
            'graph.facebook.com/*/701?*' => Http::sequence()->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/702?*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/703?*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/230/media_publish*' => Http::response(['id' => '704']),
        ]);
        foreach ([$cronFirst, ! $cronFirst] as $index => $cron) {
            $expected = $index === 0 ? 'waiting' : 'published';
            if ($cron) {
                $this->post(route('cron.run'), [], ['X-Cron-Token' => 'test-cron'])->assertOk()->assertJsonPath('publish.'.$expected, 1);
            } else {
                $this->attempt($target);
            }
            $this->assertSame($expected, $target->refresh()->status);
            $this->travel(1)->minute();
        }
        $this->attempt($target);
        $this->assertSame('704', $target->refresh()->post_id);
        $this->assertSame(['https://media.example.com/client-content/test/0.jpg', 'https://media.example.com/client-content/test/1.jpg'], $urls);
        $this->assertLessThanOrEqual($cronFirst ? 22 : 35, max($timeouts));
        Http::assertSentCount(8);
    }

    private function scheduledCarousel(): ClientContentPublication
    {
        [$client, $item] = $this->draftForPublishing(['instagram'], media: ['image/jpeg', 'image/jpeg']);
        $this->schedulePublication($client, $item);
        $this->travel(30)->minutes();

        return $item->publications()->sole();
    }

    private function attempt(ClientContentPublication $target, int $timeout = 80): void
    {
        $job = new PublishClientContent($target->id, $target->client_content_item_id);
        $job->timeout = $timeout;
        $job->handle(app(ProcessClientContentPublication::class));
    }
}
