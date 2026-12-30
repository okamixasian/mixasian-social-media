<?php

namespace Tests\Feature;

use App\Jobs\ConfirmInstagramPublication;
use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\User;
use App\Services\ConfirmInstagramPublicationAction;
use App\Services\InstagramCarousel;
use App\Services\MetaContentPublisher;
use App\UserRole;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RefreshPublicationStatusTest extends TestCase
{
    use LazilyRefreshDatabase;

    private Client $client;

    private ClientContentItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->freezeSecond();
        config([
            'services.meta.app_id' => '100', 'services.meta.config_id' => '200',
            'services.meta.app_secret' => 'test', 'services.meta.graph_version' => 'v27.0',
            'services.meta.facebook_reel_covers' => true,
        ]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->client = Client::factory()->create();
        $this->client->metaConnection()->create([
            'facebook_page_id' => '120', 'facebook_page_name' => 'Page',
            'instagram_account_id' => '230', 'instagram_username' => 'profile',
            'access_token' => 'test', 'checked_at' => now(), 'needs_reconnect' => false,
        ]);
        $this->item = $this->client->contentItems()->create([
            'user_id' => auth()->id(), 'format' => 'feed', 'platforms' => ['facebook', 'instagram'],
            'media' => [['path' => 'post.jpg', 'name' => 'post.jpg', 'mime' => 'image/jpeg']],
            'proposed_at' => now()->subMinutes(5),
        ]);
    }

    private function target(string $platform = 'instagram'): ClientContentPublication
    {
        $facebook = $platform === 'facebook';
        $target = $this->item->publications()->create([
            'platform' => $platform, 'account_id' => $facebook ? '120' : '230',
            'status' => 'review', 'error' => 'Previous message', 'started_at' => now()->subMinutes(5),
            'delivery_method' => $facebook ? 'facebook' : 'local', 'available_at' => now(),
            'remote_ids' => [$facebook ? '456' : '123'], 'facebook_schedule_id' => $facebook ? '120_789' : null,
        ]);
        $this->item->refreshPublicationStatus();

        return $target;
    }

    private function url(ClientContentPublication $target): string
    {
        return route('clients.content.publication.refresh', [$this->client, $this->item, $target]);
    }

    public function test_checks_only_the_selected_platform_and_never_uses_a_container_as_a_post_id(): void
    {
        $instagram = $this->target();
        $facebook = $this->target('facebook');
        Http::fake([
            '*/123?*' => Http::response(['id' => '123', 'status_code' => 'PUBLISHED']),
            '*/120_789?*' => Http::response(['id' => '120_789', 'is_published' => true]),
        ]);

        $this->postJson($this->url($facebook))->assertOk()->assertExactJson(['message' => null]);
        Http::assertSentCount(1);
        $this->assertSame('120_789', $facebook->refresh()->post_id);
        $this->assertSame('review', $instagram->refresh()->status);
        $this->assertSame('needs_review', $this->item->refresh()->status);

        $this->postJson($this->url($instagram))->assertOk()->assertExactJson(['message' => null]);
        Http::assertSentCount(2);
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
        $this->assertSame('published', $instagram->refresh()->status);
        $this->assertNull($instagram->post_id);
        $this->assertNotNull($instagram->published_at);
        $this->assertNull($instagram->error);
        $this->assertSame('published', $this->item->refresh()->status);
        Queue::assertNothingPushed();
    }

    #[TestWith(['230', 'published'])]
    #[TestWith(['999', 'review'])]
    public function test_an_existing_instagram_media_id_must_match_the_owner(string $owner, string $expected): void
    {
        $target = $this->target();
        $target->update(['post_id' => '567', 'remote_ids' => null]);
        Http::fake(['*/567?*' => Http::response([
            'id' => '567', 'owner' => ['id' => $owner], 'media_product_type' => 'FEED',
        ])]);

        $this->postJson($this->url($target))->assertOk();
        $this->assertSame($expected, $target->refresh()->status);
        $this->assertSame('567', $target->post_id);
        Http::assertSentCount(1);
    }

    public function test_carousel_checks_the_parent_and_never_a_child(): void
    {
        $this->item->update(['media' => [...$this->item->media, ['path' => 'b.jpg', 'name' => 'b.jpg', 'mime' => 'image/jpeg']]]);
        $target = $this->target();
        $target->update(['remote_ids' => null, 'status' => 'waiting']);
        $carousel = new InstagramCarousel($target, $this->item);
        $carousel->verifyConnection($this->client->metaConnection);
        $publisher = $this->createStub(MetaContentPublisher::class);
        $publisher->method('createCarouselChild')->willReturn('111', '222');
        $publisher->method('carouselStatus')->willReturn('FINISHED');
        $publisher->method('createCarouselParent')->willReturn('333');
        for ($step = 0; $step < 5; $step++) {
            $carousel->advance($publisher, 'test', 30);
        }
        $target->save();

        Http::fake(['*/333?*' => Http::response(['id' => '333', 'status_code' => 'PUBLISHED'])]);
        $this->postJson($this->url($target))->assertOk()->assertExactJson(['message' => null]);
        $this->assertSame('published', $target->refresh()->status);
        $this->assertNull($target->post_id);
        Http::assertSentCount(1);
    }

    public function test_facebook_reel_already_published(): void
    {
        $this->item->update(['format' => 'reels']);
        $target = $this->target('facebook');
        $target->update(['facebook_schedule_id' => '456']);
        Http::fake(['*/456?*' => Http::response(['id' => '456', 'status' => ['publishing_phase' => [
            'publish_status' => 'published', 'publish_time' => $this->item->proposed_at->timestamp,
        ]]])]);
        $this->postJson($this->url($target))->assertOk()->assertExactJson(['message' => null]);
        $this->assertSame('published', $target->refresh()->status);
        $this->assertSame('456', $target->post_id);
        $this->assertSame($this->item->proposed_at->timestamp, $target->published_at->timestamp);
        Queue::assertNothingPushed();
    }

    #[TestWith(['feed'])]
    #[TestWith(['reels'])]
    public function test_recognizes_an_active_schedule_without_dispatching_any_upload(string $format): void
    {
        $this->item->update(['format' => $format, 'proposed_at' => now()->addHour(),
            'cover' => ['path' => 'cover.jpg', 'name' => 'cover.jpg', 'mime' => 'image/jpeg']]);
        $target = $this->target('facebook');
        $time = $this->item->proposed_at->timestamp;
        if ($format === 'reels') {
            $target->update(['facebook_schedule_id' => null]);
            Http::fake(['*/456?*' => Http::response(['id' => '456', 'status' => ['publishing_phase' => [
                'publish_status' => 'scheduled', 'publish_time' => $time,
            ]]])]);
        } else {
            Http::fake(['*/120_789?*' => Http::response(['id' => '120_789', 'is_published' => false, 'scheduled_publish_time' => $time])]);
        }

        $this->postJson($this->url($target))->assertOk()->assertExactJson(['message' => null]);
        $this->assertSame('pending', $target->refresh()->status);
        $this->assertSame($format === 'reels' ? '456' : '120_789', $target->facebook_schedule_id);
        $this->assertSame($time, $target->available_at->timestamp);
        $this->assertNull($target->post_id);
        $this->assertSame('scheduled', $this->item->refresh()->status);
        $this->postJson($this->url($target))->assertOk()->assertJsonPath('message', 'This publication is no longer awaiting confirmation.');
        Http::assertSentCount(1);
        Queue::assertNothingPushed();
    }

    #[TestWith(['IN_PROGRESS', 'waiting'])]
    #[TestWith(['FINISHED', 'waiting'])]
    #[TestWith(['ERROR', 'failed'])]
    #[TestWith(['EXPIRED', 'failed'])]
    public function test_waiting_container_only_changes_on_definite_results(string $remote, string $expected): void
    {
        $target = $this->target();
        $target->update(['status' => 'waiting']);
        $this->item->refreshPublicationStatus();
        Http::fake(['*/123?*' => Http::response(['id' => '123', 'status_code' => $remote])]);
        $response = $this->postJson($this->url($target))->assertOk();
        $this->assertSame($expected, $target->refresh()->status);
        $this->assertSame($expected === 'waiting' ? 'publishing' : 'failed', $this->item->refresh()->status);
        if ($expected === 'waiting') {
            $response->assertJsonPath('message', 'Could not confirm the Instagram publication yet.');
            $this->assertSame('Previous message', $target->error);
        }
        Http::assertSentCount(1);
    }

    #[TestWith(['timeout'])]
    #[TestWith(['id'])]
    #[TestWith(['time'])]
    #[TestWith(['expired-token'])]
    public function test_inconclusive_responses_do_not_change_the_target(string $case): void
    {
        $target = $this->target('facebook');
        $before = $target->refresh()->getRawOriginal();
        Http::fake(['*/120_789?*' => match ($case) {
            'timeout' => Http::failedConnection(),
            'id' => Http::response(['id' => '120_111', 'is_published' => true]),
            'time' => Http::response(['id' => '120_789', 'is_published' => false, 'scheduled_publish_time' => now()->addDay()->timestamp]),
            'expired-token' => Http::response(['error' => ['code' => 190]], 400),
        }]);
        $this->postJson($this->url($target))->assertOk()->assertJsonPath('message', $case === 'expired-token'
            ? 'Reconnect the original Facebook account in Setting Account, then try again.'
            : 'Could not confirm the Facebook publication yet.');
        $this->assertSame($before, $target->refresh()->getRawOriginal());
        $this->assertSame('needs_review', $this->item->refresh()->status);
    }

    public function test_a_second_click_and_the_automatic_check_cannot_run_during_the_same_check(): void
    {
        $target = $this->target();
        Http::fake(['*/123?*' => function () use ($target) {
            $this->postJson($this->url($target))->assertOk()->assertJsonPath('message', 'This publication is already being checked.');
            (new ConfirmInstagramPublication($target->id))->handle(app(ConfirmInstagramPublicationAction::class));

            return Http::response(['id' => '123', 'status_code' => 'PUBLISHED']);
        }]);
        $this->postJson($this->url($target))->assertOk();
        Http::assertSentCount(1);
        $this->assertSame('published', $target->refresh()->status);
    }

    #[TestWith(['publication'])]
    #[TestWith(['connection'])]
    public function test_late_confirmation_cannot_overwrite_a_change(string $changed): void
    {
        $target = $this->target();
        Http::fake(['*/123?*' => function () use ($target, $changed) {
            if ($changed === 'publication') {
                $target->update(['post_id' => '555', 'status' => 'published', 'published_at' => now()]);
                $this->item->refreshPublicationStatus();
            } else {
                $this->client->metaConnection()->update(['instagram_account_id' => '888']);
            }

            return Http::response(['id' => '123', 'status_code' => 'ERROR']);
        }]);
        $this->postJson($this->url($target))->assertOk()->assertJsonPath('message', 'The publication changed during verification. No changes made.');
        $this->assertSame($changed === 'publication' ? 'published' : 'review', $target->refresh()->status);
        $this->assertSame($changed === 'publication' ? '555' : null, $target->post_id);
    }

    public function test_scope_and_original_account_are_required(): void
    {
        $target = $this->target();
        $other = Client::factory()->create();
        $otherItem = $this->item->replicate();
        $otherItem->proposed_at = null;
        $otherItem->save();
        $this->postJson(route('clients.content.publication.refresh', [$other, $this->item, $target]))->assertNotFound();
        $this->postJson(route('clients.content.publication.refresh', [$this->client, $otherItem, $target]))->assertNotFound();

        $member = User::factory()->create(['role' => UserRole::Team]);
        $this->actingAs($member)->postJson($this->url($target))->assertNotFound();
        $member->assignedClients()->attach($this->client);
        $this->client->metaConnection()->update(['instagram_account_id' => '999']);
        $this->postJson($this->url($target))->assertOk()->assertJsonPath('message', 'Reconnect the original Instagram account in Setting Account, then try again.');
        Http::assertNothingSent();
        $this->assertSame('review', $target->refresh()->status);
    }

    public function test_workspace_and_server_both_require_a_checkable_reference_and_status(): void
    {
        $target = $this->target();
        $page = route('clients.show', [$this->client, 'tab' => 'content']);
        $this->get($page)->assertInertia(fn (Assert $page) => $page
            ->where('contents.data.0.publications.0.refreshId', $target->id)
            ->missing('contents.data.0.publications.0.remote_ids'));
        foreach ([
            ['status' => 'sending', 'available_at' => now()->addMinute()],
            ['status' => 'processing'],
            ['status' => 'cancelled'],
            ['status' => 'failed'],
            ['status' => 'published'],
            ['status' => 'review', 'remote_ids' => []],
        ] as $invalid) {
            $target->update($invalid);
            $this->get($page)->assertInertia(fn (Assert $page) => $page->where('contents.data.0.publications.0.refreshId', null));
            $this->postJson($this->url($target))->assertOk()->assertJsonPath('message', 'This publication is no longer awaiting confirmation.');
        }
        Http::assertNothingSent();
    }
}
