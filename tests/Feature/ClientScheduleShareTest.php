<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientScheduleShareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();
    }

    public function test_admin_can_create_copy_revoke_and_replace_a_single_link_for_the_client(): void
    {
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $manage = route('clients.schedule-share.index', $client);
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->get(route('clients.show', $client))->assertInertia(fn (Assert $page) => $page
            ->where('canShareSchedule', true)
            ->missing('client.schedule_share_token'));
        $this->getJson($manage)->assertExactJson(['url' => null]);

        $link = $this->postJson($manage)->assertOk()->json('url');
        $this->assertSame(route('schedule.shared.show', [$client, $client->refresh()->schedule_share_token]), $link);
        $this->assertNotSame($client->schedule_share_token, $client->getRawOriginal('schedule_share_token'));
        $this->assertArrayNotHasKey('schedule_share_token', $client->toArray());
        $this->postJson($manage)->assertExactJson(['url' => $link]);
        $this->getJson($manage)->assertExactJson(['url' => $link]);
        $this->getJson(route('clients.schedule-share.index', $other))->assertExactJson(['url' => null]);

        $item = $this->content($client);
        $media = route('schedule.shared.media', [$client, $client->schedule_share_token, $item->id, 0]);
        $this->get($link)->assertOk();
        $this->get($media)->assertOk();
        $this->deleteJson($manage)->assertExactJson(['url' => null]);
        $this->get($link)->assertNotFound();
        $this->get($media)->assertNotFound();
        $newLink = $this->postJson($manage)->assertOk()->json('url');
        $this->assertNotSame($link, $newLink);
        $this->get($link)->assertNotFound();
        $this->get($newLink)->assertOk();
    }

    public function test_team_and_guests_cannot_read_or_change_the_sharing_link(): void
    {
        $client = Client::factory()->create();
        $token = Str::random(64);
        $client->forceFill(['schedule_share_token' => $token])->save();
        $url = route('clients.schedule-share.index', $client);
        $this->getJson($url)->assertUnauthorized();
        $this->postJson($url)->assertUnauthorized();
        $this->deleteJson($url)->assertUnauthorized();

        $team = User::factory()->create(['role' => UserRole::Team]);
        $client->teamMembers()->attach($team);
        $this->actingAs($team)->get(route('clients.show', $client))
            ->assertInertia(fn (Assert $page) => $page->where('canShareSchedule', false))
            ->assertDontSee($token);
        $this->getJson($url)->assertForbidden();
        $this->postJson($url)->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
        $this->assertSame($token, $client->refresh()->schedule_share_token);
    }

    public function test_public_schedule_is_read_only_and_limits_calendar_and_media_to_the_shared_client(): void
    {
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $token = Str::random(64);
        $client->forceFill(['schedule_share_token' => $token])->save();
        $visible = $this->content($client);
        $draft = $this->content($client, 'draft');
        $foreign = $this->content($other);
        $link = route('schedule.shared.show', [$client, $token]);
        $media = fn (ClientContentItem $item): string => route('schedule.shared.media', [$client, $token, $item->id, 0], absolute: false);
        $this->get($link.'?date=2026-12-17&layout=list&view=month')
            ->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn (Assert $page) => $page->component('shared-schedule')
                ->missing('auth')->missing('sidebarClients')->missing('clientProfilePictures')
                ->where('client.name', $client->name)->where('agenda.view', 'month')
                ->where('agenda.layout', 'list')->has('agenda.days', 1)
                ->where('agenda.days.0.date', '2026-12-17')
                ->has('agenda.days.0.slots', 1)
                ->where('agenda.days.0.slots.0.time', '00:30')
                ->where('agenda.days.0.slots.0.available', false)
                ->where('agenda.days.0.slots.0.content.id', $visible->id)
                ->where('agenda.days.0.slots.0.content.canReschedule', false)
                ->where('agenda.days.0.slots.0.content.media.0.url', $media($visible))
                ->missing('agenda.days.0.slots.0.content.media.0.path'));
        $this->get($media($visible))->assertOk();
        $this->get($media($draft))->assertNotFound();
        $this->get($media($foreign))->assertNotFound();
        $this->get(route('schedule.shared.show', [$other, $token]))->assertNotFound();
        $this->get(route('schedule.shared.show', [$client, Str::random(64)]))->assertNotFound();
        $this->get($link.'?date=invalid')->assertNotFound();
        $this->post($link)->assertStatus(405);
        $this->getJson(route('clients.show', $client))->assertUnauthorized();
        $visible->forceFill(['status' => 'draft'])->save();
        $this->get($media($visible))->assertNotFound();
    }

    private function content(Client $client, string $status = 'scheduled'): ClientContentItem
    {
        $path = $client->contentStorageDirectory().'/'.$status.'.jpg';
        Storage::disk('local')->put($path, 'preview');
        $content = $client->contentItems()->create([
            'caption' => 'Photo',
            'format' => 'feed',
            'platforms' => ['instagram'],
            'proposed_at' => $status === 'draft' ? '2026-12-16 17:00:00' : '2026-12-16 16:30:00',
            'media' => [['path' => $path, 'name' => 'private.jpg', 'mime' => 'image/jpeg']],
        ]);
        $content->forceFill(['status' => $status])->save();

        return $content;
    }
}
