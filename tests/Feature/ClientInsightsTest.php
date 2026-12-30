<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientInsightsTest extends TestCase
{
    use RefreshDatabase;

    public function test_insights_use_publication_dates_in_wita_and_rank_by_interactions_per_platform(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-12 12:00:00', 'Asia/Makassar'));
        $client = $this->connectedClient();
        $this->signInFor($client);
        $this->publication($this->contentItem($client, 'Higher Instagram'), 'instagram', '501', '2026-12-05 16:00:00', 25);
        $this->publication($this->contentItem($client, 'Newer Instagram'), 'instagram', '502', '2026-12-11 02:00:00', 0);
        $this->publication($this->contentItem($client, 'Earlier Instagram'), 'instagram', '503', '2026-12-05 15:59:59', 99);
        $this->publication($this->contentItem($client, 'Facebook post'), 'facebook', '120_601', '2026-12-08 02:00:00', 4);
        $this->publication($this->contentItem($client, 'Missing Instagram data'), 'instagram', '504', '2026-12-10 02:00:00');

        $this->get($this->insights($client))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('insights.period', '30')
            ->has('insights.summaries', 2)
            ->where('insights.summaries.0.platform', 'instagram')
            ->where('insights.summaries.0.published', 4)
            ->where('insights.summaries.1.platform', 'facebook')
            ->where('insights.summaries.1.metrics.interactions.value', 4));

        $this->get($this->insights($client, ['insight_days' => '7', 'insight_platform' => 'instagram']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('insights.period', '7')
            ->has('insights.summaries', 1)
            ->where('insights.summaries.0.published', 3)
            ->where('insights.summaries.0.metrics.interactions.value', 25)
            ->where('insights.summaries.0.metrics.interactions.available', 2)
            ->where('insights.summaries.0.metrics.reach.value', null)
            ->where('insights.summaries.0.top.0.caption', 'Higher Instagram')
            ->missing('insights.summaries.0.top.0.title')
            ->where('insights.summaries.0.top.1.metrics.interactions', 0)
            ->where('insights.summaries.0.top.2.metrics.interactions', null));

        $this->get($this->insights($client, ['insight_platform' => 'facebook']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('insights.summaries', 1)
            ->where('insights.summaries.0.platform', 'facebook'));
    }

    public function test_only_assigned_clients_and_their_published_posts_can_be_opened(): void
    {
        $client = $this->connectedClient();
        $other = Client::factory()->create();
        $this->signInFor($client);
        $post = $this->contentItem($client, 'Assigned content');
        $otherPost = $this->contentItem($other, 'Private content');
        $draft = $this->contentItem($client, 'Unpublished content');
        $this->publication($post, 'facebook', '120_601', now()->subDay()->toDateTimeString());
        $this->publication($otherPost, 'facebook', '120_602', now()->subDay()->toDateTimeString());

        $this->get($this->insights($other))->assertNotFound();
        $this->get($this->insights($client, ['insight_post' => $otherPost->id]))->assertNotFound();
        $this->get($this->insights($client, ['insight_post' => $draft->id]))->assertNotFound();
        $this->get($this->insights($client, ['insight_post' => $post->id]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('insights.detail.id', $post->id)
            ->has('insights.summaries.1.top', 1)
            ->where('insights.summaries.1.top.0.caption', 'Assigned content')
            ->missing('insights.summaries.1.top.0.title'));
    }

    public function test_publish_links_to_both_platform_results_even_without_the_original_media(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-12 12:00:00', 'Asia/Makassar'));
        $client = $this->connectedClient();
        $this->signInFor($client);
        $published = $this->contentItem($client, 'Cross-published content', '2026-12-10 02:00:00');
        $draft = $this->contentItem($client, 'Scheduled content', '2026-12-10 03:00:00');
        $this->publication($published, 'instagram', '501', '2026-12-10 02:00:00', 7);
        $this->publication($published, 'facebook', '120_601', '2026-12-10 02:01:00', 4);
        $target = $this->insights($client, ['insight_post' => $published->id], absolute: false);

        $this->get(route('clients.show', ['client' => $client, 'week' => '2026-12-07']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('agenda.days', fn ($days) => collect($days)->flatMap(fn ($day) => $day['slots'])
                ->contains(fn ($slot) => data_get($slot, 'content.id') === $published->id && data_get($slot, 'content.insightUrl') === $target))
            ->where('agenda.days', fn ($days) => collect($days)->flatMap(fn ($day) => $day['slots'])
                ->contains(fn ($slot) => data_get($slot, 'content.id') === $draft->id && data_get($slot, 'content.insightUrl') === null)));

        $this->get($target.'&insight_platform=facebook')
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'insight')
            ->where('insights.detail.id', $published->id)
            ->has('insights.detail.publications', 2)
            ->where('insights.detail.publications.0.platform', 'facebook')
            ->where('insights.detail.publications.0.permalink', 'https://www.facebook.com/120_601')
            ->where('insights.detail.publications.1.platform', 'instagram')
            ->where('insights.detail.publications.1.metrics.interactions', 7)
            ->missing('insights.detail.publications.0.media'));
    }

    public function test_sync_uses_the_recorded_meta_ids_platform_tokens_and_v27_metrics(): void
    {
        $client = $this->connectedClient();
        $post = $this->contentItem($client, 'Cross-published content');
        $instagram = $this->publication($post, 'instagram', '501', now()->subHour()->toDateTimeString());
        $facebook = $this->publication($post, 'facebook', '120_601', now()->subHour()->toDateTimeString());
        $reelPost = $this->contentItem($client, 'Facebook Reel', format: 'reels');
        $reel = $this->publication($reelPost, 'facebook', '602', now()->subHour()->toDateTimeString());
        $publishedAt = now()->subMinutes(65)->toIso8601String();

        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/v27.0/501/insights?*' => Http::response(['data' => [
                ['name' => 'reach', 'values' => [['value' => 80]]],
                ['name' => 'views', 'total_value' => ['value' => 0]],
            ]]),
            'graph.facebook.com/v27.0/501?*' => Http::response([
                'permalink' => 'https://www.instagram.com/p/example/',
                'thumbnail_url' => 'https://instagram.example.test/example.jpg',
                'timestamp' => $publishedAt,
            ]),
            'graph.facebook.com/v27.0/120_601/insights?*' => Http::response(['data' => [
                ['name' => 'post_media_view', 'values' => [['value' => 100]]],
                ['name' => 'post_reactions_by_type_total', 'values' => [['value' => ['like' => 3, 'love' => 2]]]],
            ]]),
            'graph.facebook.com/v27.0/120_601?*' => Http::response(['permalink_url' => 'https://www.facebook.com/example/posts/601']),
            'graph.facebook.com/v27.0/602/video_insights?*' => Http::response(['data' => [
                ['name' => 'fb_reels_total_plays', 'values' => [['value' => 52]]],
                ['name' => 'post_video_likes_by_reaction_type', 'values' => [['value' => ['like' => 2]]]],
            ]]),
        ]);

        $this->artisan('content:sync-insights')->assertSuccessful();

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/501/insights')
            && $request->hasHeader('Authorization', 'Bearer test-ig-user-token')
            && $request['metric'] === 'reach,views,total_interactions'
            && str_contains($request->url(), 'appsecret_proof='.hash_hmac('sha256', 'test-ig-user-token', 'test-secret')));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/120_601/insights')
            && $request->hasHeader('Authorization', 'Bearer test-page-token')
            && $request['metric'] === 'post_total_media_view_unique,post_media_view,post_reactions_by_type_total');
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/602/video_insights')
            && $request['metric'] === 'post_impressions_unique,fb_reels_total_plays,post_video_likes_by_reaction_type');

        $this->assertSame(['reach' => 80, 'views' => 0, 'interactions' => null], $instagram->refresh()->insight_snapshot['metrics']);
        $this->assertSame($publishedAt, $instagram->published_at->toIso8601String());
        $this->assertSame('https://www.instagram.com/p/example/', $instagram->insight_snapshot['permalink']);
        $this->assertSame(['reach' => null, 'views' => 100, 'interactions' => 5], $facebook->refresh()->insight_snapshot['metrics']);
        $this->assertSame(52, $reel->refresh()->insight_snapshot['metrics']['views']);
        $this->assertSame('https://www.facebook.com/reel/602', $reel->insight_snapshot['permalink']);
        $this->assertNotNull($instagram->insight_snapshot['updatedAt']);
    }

    public function test_sync_distinguishes_empty_data_permission_and_service_errors_without_erasing_snapshots(): void
    {
        $client = $this->connectedClient();
        $this->signInFor($client);
        $date = now()->subHour()->toDateTimeString();
        $empty = $this->publication($this->contentItem($client, 'Waiting for metrics'), 'instagram', '501', $date);
        $unauthorized = $this->publication($this->contentItem($client, 'Token expired'), 'instagram', '502', $date, 12);
        $unreachable = $this->publication($this->contentItem($client, 'Meta temporarily unavailable'), 'instagram', '503', $date, 0);
        $story = $this->publication($this->contentItem($client, 'Story with too few viewers', format: 'story'), 'instagram', '504', $date);
        $oldStory = $this->publication($this->contentItem($client, 'Expired Story snapshot', format: 'story'), 'instagram', '505', now()->subDays(2)->toDateTimeString(), 9);
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/v27.0/me/permissions?*' => Http::response(['data' => [
                ['permission' => 'instagram_basic', 'status' => 'granted'],
                ['permission' => 'instagram_manage_insights', 'status' => 'granted'],
                ['permission' => 'pages_read_engagement', 'status' => 'granted'],
            ]]),
            'graph.facebook.com/v27.0/501/insights?*' => Http::response(['data' => []]),
            'graph.facebook.com/v27.0/501?*' => Http::response(['permalink' => 'https://www.instagram.com/p/example/']),
            'graph.facebook.com/v27.0/502/insights?*' => Http::response(['error' => ['code' => 190]], 400),
            'graph.facebook.com/v27.0/503/insights?*' => Http::response([], 503),
            'graph.facebook.com/v27.0/504/insights?*' => Http::response([
                'error' => ['code' => 10, 'message' => 'Not enough viewers for the media to show insights'],
            ], 400),
            'graph.facebook.com/v27.0/504?*' => Http::response([], 404),
        ]);

        $this->artisan('content:sync-insights')->assertSuccessful();

        $this->assertSame('unavailable', $empty->refresh()->insight_status);
        $this->assertSame('reconnect', $unauthorized->refresh()->insight_status);
        $this->assertSame('error', $unreachable->refresh()->insight_status);
        $this->assertSame('unavailable', $story->refresh()->insight_status);
        $this->assertSame(9, $oldStory->refresh()->insight_snapshot['metrics']['interactions']);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/505/insights'));

        $this->get($this->insights($client, ['insight_post' => $empty->contentItem->id]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('insights.detail.publications.0.metrics.interactions', null)
            ->where('insights.detail.publications.0.updatedAt', null)
            ->where('insights.detail.publications.0.status', 'unavailable'));
        $this->get($this->insights($client, ['insight_post' => $unreachable->contentItem->id]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('insights.detail.publications.0.metrics.interactions', 0)
            ->where('insights.detail.publications.0.status', 'error'));
    }

    public function test_empty_facebook_insights_request_reconnection_when_the_read_scope_is_missing(): void
    {
        $client = $this->connectedClient();
        $post = $this->contentItem($client, 'Facebook feed without read permission');
        $publication = $this->publication($post, 'facebook', '120_601', now()->subHour()->toDateTimeString());
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/v27.0/120_601/insights?*' => Http::response(['data' => []]),
            'graph.facebook.com/v27.0/me/permissions?*' => Http::response(['data' => [
                ['permission' => 'pages_read_engagement', 'status' => 'granted'],
                ['permission' => 'read_insights', 'status' => 'declined'],
            ]]),
            'graph.facebook.com/v27.0/120_601?*' => Http::response(['permalink_url' => 'https://www.facebook.com/example/posts/601']),
        ]);

        $this->artisan('content:sync-insights')->assertSuccessful();

        $this->assertSame('reconnect', $publication->refresh()->insight_status);
        $this->assertSame('https://www.facebook.com/example/posts/601', $publication->insight_snapshot['permalink']);
        $this->assertArrayNotHasKey('metrics', $publication->insight_snapshot);
    }

    public function test_insights_require_the_same_connected_account_and_a_published_id(): void
    {
        $client = $this->connectedClient();
        $this->signInFor($client);
        $post = $this->contentItem($client, 'Confirmed publication');
        $instagram = $this->publication($post, 'instagram', null, now()->subHour()->toDateTimeString());
        $facebook = $this->publication($post, 'facebook', '120_601', now()->subHour()->toDateTimeString());
        $client->metaConnection()->update(['facebook_page_id' => '121']);

        Http::preventStrayRequests();
        Http::fake();
        $this->artisan('content:sync-insights')->assertSuccessful();
        Http::assertNothingSent();

        $this->assertSame('reconnect', $facebook->refresh()->insight_status);
        $this->assertNull($instagram->refresh()->insight_checked_at);
        $this->get($this->insights($client, ['insight_post' => $post->id]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('insights.detail.publications.0.status', 'reconnect')
            ->where('insights.detail.publications.1.status', 'missing_id'));
    }

    public function test_sync_skips_old_already_checked_posts_and_limits_each_batch(): void
    {
        $client = $this->connectedClient();
        $stale = $this->publication($this->contentItem($client, 'Stale post'), 'facebook', '120_601', now()->subDays(91)->toDateTimeString(), 5);
        $stale->update(['insight_checked_at' => now()->subDay()]);
        $unchecked = collect(range(1, 7))->map(fn (int $i) => $this->publication(
            $this->contentItem($client, "Post $i"),
            'facebook',
            "120_70$i",
            now()->subHours($i)->toDateTimeString(),
        ));

        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/v27.0/*/insights?*' => Http::response(['data' => [
                ['name' => 'post_media_view', 'values' => [['value' => 10]]],
            ]]),
            'graph.facebook.com/v27.0/120_70*' => Http::response(['permalink_url' => 'https://www.facebook.com/example/post']),
        ]);

        $this->artisan('content:sync-insights')->assertSuccessful();

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/120_601/'));
        $this->assertSame(5, $unchecked->filter(fn (ClientContentPublication $p) => $p->refresh()->insight_checked_at !== null)->count());
    }

    private function connectedClient(): Client
    {
        config([
            'inertia.ssr.enabled' => false,
            'services.meta.app_id' => '100',
            'services.meta.config_id' => '200',
            'services.meta.app_secret' => 'test-secret',
            'services.meta.graph_version' => 'v27.0',
        ]);
        $client = Client::factory()->create();
        $client->metaConnection()->create([
            'facebook_page_id' => '120',
            'facebook_page_name' => 'Test Page',
            'instagram_account_id' => '230',
            'instagram_username' => 'test_profile',
            'access_token' => 'test-page-token',
            'instagram_user_access_token' => 'test-ig-user-token',
            'checked_at' => now(),
        ]);

        return $client;
    }

    private function signInFor(Client $client): void
    {
        $member = User::factory()->create();
        $member->assignedClients()->attach($client);
        $this->actingAs($member);
    }

    private function contentItem(Client $client, string $caption, ?string $slot = null, string $format = 'feed'): ClientContentItem
    {
        return $client->contentItems()->create([
            'caption' => $caption,
            'format' => $format,
            'platforms' => ['facebook', 'instagram'],
            'media' => [],
            'proposed_at' => $slot,
        ]);
    }

    private function publication(ClientContentItem $item, string $platform, ?string $postId, string $publishedAt, ?int $interactions = null): ClientContentPublication
    {
        return $item->publications()->create([
            'platform' => $platform,
            'account_id' => $platform === 'instagram' ? '230' : '120',
            'status' => 'published',
            'available_at' => $publishedAt,
            'published_at' => $publishedAt,
            'post_id' => $postId,
            'insight_status' => $interactions === null ? null : 'ready',
            'insight_snapshot' => $interactions === null ? null : [
                'metrics' => ['interactions' => $interactions],
                'updatedAt' => now()->subMinute()->toIso8601String(),
            ],
        ]);
    }

    /** @param array<string, int|string> $query */
    private function insights(Client $client, array $query = [], bool $absolute = true): string
    {
        return route('clients.show', ['client' => $client, 'tab' => 'insight', ...$query], $absolute);
    }
}
