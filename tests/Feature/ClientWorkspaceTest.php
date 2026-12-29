<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        Storage::fake('local');
        $this->travelTo(now('Asia/Makassar')->setDate(2026, 12, 7)->setTime(8, 0));
    }

    public function test_empty_calendar_and_inactive_client_do_not_offer_scheduling(): void
    {
        $client = $this->connectedClient();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->get(route('clients.show', ['client' => $client, 'tab' => 'detail']))
            ->assertInertia(fn (Assert $page) => $page->missing('weeklySchedule')->missing('availableSlotDays'));
        $this->get(route('clients.show', $client))
            ->assertInertia(fn (Assert $page) => $page->where('agenda.days', []));
        $this->post(route('clients.content.store', $client), $this->feed())->assertSessionHasNoErrors();
        $draft = $client->contentItems()->sole();
        $this->patch(route('clients.status.update', $client), ['is_active' => '0'])->assertRedirect();
        $this->post(route('clients.content.store', $client), $this->feed())->assertSessionHasErrors('media');
        $this->patch(route('clients.content.update', [$client, $draft]), [
            'format' => 'feed', 'title' => 'Test', 'platforms' => ['facebook'], 'slot' => '2026-12-08 12:12',
        ])->assertSessionHasErrors('slot');
        $this->assertNull($draft->refresh()->proposed_at);
        $this->assertDatabaseCount('client_content_publications', 0);
    }

    public function test_editor_schedules_a_draft_then_moves_its_existing_targets_and_returns_to_content(): void
    {
        $client = $this->connectedClient();
        config(['app.url' => 'https://media.example.com']);
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $content = route('clients.show', ['client' => $client, 'tab' => 'content']);
        $this->post(route('clients.content.store', $client), [
            ...$this->feed(), 'slot' => null,
            'media' => [UploadedFile::fake()->createWithContent('photo.jpg', file_get_contents(resource_path('test-content/story.jpg')))],
        ])->assertRedirect($content);
        $draft = $client->contentItems()->sole();
        $this->assertSame('draft', $draft->status);
        $this->assertNull($draft->proposed_at);
        $media = $draft->media;
        $url = route('clients.content.update', [$client, $draft]);
        $data = ['title' => 'Weekend', 'format' => 'feed', 'platforms' => ['facebook', 'instagram'], 'expected_status' => 'draft'];
        foreach (['2026-12-07 08:00', '2026-12-13 25:15', '2026-02-30 14:00'] as $invalid) {
            $this->patch($url, [...$data, 'slot' => $invalid])->assertSessionHasErrors('slot');
        }
        $this->assertDatabaseCount('client_content_publications', 0);
        $this->patch($url, [...$data, 'slot' => '2026-12-13 00:07'])->assertSessionHasNoErrors()->assertRedirect($content);
        $this->assertSame('scheduled', $draft->refresh()->status);
        $this->assertSame('2026-12-12 16:07:00', $draft->proposed_at->toDateTimeString());
        $targets = $draft->publications()->orderBy('id')->pluck('account_id', 'id')->all();
        $this->assertSame(['120', '230'], array_values($targets));
        $this->patch($url, [...$data, 'slot' => '2026-12-19 15:43'])->assertSessionHasErrors('slot');
        $this->assertSame('2026-12-12 16:07:00', $draft->refresh()->proposed_at->toDateTimeString());
        $this->patch($url, [...$data, 'expected_status' => 'scheduled', 'slot' => '2026-12-19 15:43'])
            ->assertSessionHasNoErrors()->assertRedirect($content);
        $this->assertSame($targets, $draft->publications()->orderBy('id')->pluck('account_id', 'id')->all());
        $this->assertSame(2, $draft->publications()->where('status', 'pending')->where('available_at', '2026-12-19 07:43:00')->count());
        $this->assertSame($media, $draft->refresh()->media);
        Storage::disk('local')->assertExists($media[0]['path']);
    }

    public function test_team_can_upload_and_schedule_a_private_carousel_in_one_step(): void
    {
        $client = $this->connectedClient();
        $team = User::factory()->create();
        $team->assignedClients()->attach($client);
        $this->actingAs($team);

        $this->post(route('clients.content.store', $client), [
            ...$this->feed(),
            'slot' => '2026-12-07 09:30',
            'platforms' => ['facebook'],
            'media' => [$this->image('first.png'), $this->image('second.png')],
            'status' => 'published',
        ])->assertRedirect(route('clients.show', ['client' => $client, 'week' => '2026-12-07']));

        $draft = $client->contentItems()->sole();
        $this->assertDatabaseHas('client_content_items', [
            'id' => $draft->id,
            'user_id' => $team->id,
            'status' => 'scheduled',
            'proposed_at' => '2026-12-07 01:30:00',
        ]);
        $this->assertDatabaseHas('client_content_publications', [
            'client_content_item_id' => $draft->id,
            'platform' => 'facebook',
            'account_id' => '120',
            'status' => 'pending',
            'available_at' => '2026-12-07 01:30:00',
        ]);
        $this->assertCount(2, $draft->media);
        Storage::disk('local')->assertExists($draft->media[0]['path']);

        $this->get(route('clients.show', ['client' => $client, 'tab' => 'content']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', false)
                ->has('contents.data', 1)
                ->where('contents.data.0.status', 'scheduled')
                ->where('contents.data.0.proposedAt', '07 Dec 2026, 09:30')
                ->where('contents.data.0.proposedAtIso', '2026-12-07T09:30:00+08:00')
                ->where('contents.data.0.author', $team->name)
                ->where('contents.data.0.media.0.name', 'first.png')
                ->missing('contents.data.0.media.0.path'));

        $this->get(route('clients.content.media', [$client, $draft, '0']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get(route('clients.show', $client))->assertInertia(fn (Assert $page) => $page
            ->where('agenda.days.0.slots.0.available', false)
            ->where('agenda.days.0.slots.0.content.title', $draft->title)
            ->where('agenda.days.0.slots.0.content.proposedAtIso', '2026-12-07T09:30:00+08:00')
            ->where('agenda.days.0.slots.0.content.status', 'scheduled'));
    }

    public function test_client_and_media_access_are_checked_for_every_request(): void
    {
        $allowed = Client::factory()->create();
        $other = Client::factory()->create();
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $team = User::factory()->create();
        $team->assignedClients()->attach($allowed);

        $this->get(route('clients.show', $allowed))->assertRedirect(route('login'));
        $this->post(route('clients.content.store', $allowed), $this->feed())->assertRedirect(route('login'));

        $this->actingAs($admin)->post(route('clients.content.store', $other), $this->feed())->assertRedirect();
        $draft = $other->contentItems()->sole();

        $this->actingAs($team)->get(route('clients.show', $other))->assertNotFound();
        $this->post(route('clients.content.store', $other), $this->feed())->assertNotFound();
        $this->get(route('clients.content.media', [$other, $draft, '0']))->assertNotFound();
        $this->get(route('clients.content.media', [$allowed, $draft, '0']))->assertNotFound();
        $this->patch(route('clients.status.update', $allowed), ['is_active' => false])->assertForbidden();
    }

    public function test_invalid_and_already_occupied_slots_do_not_leave_extra_files(): void
    {
        $client = $this->connectedClient();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->post(route('clients.content.store', $client), [
            ...$this->feed(),
            'slot' => '2026-12-07 07:59',
        ])->assertSessionHasErrors('slot');
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->post(route('clients.content.store', $client), [
            ...$this->feed(),
            'slot' => '2026-12-07 09:30',
        ])->assertSessionHasNoErrors();

        $this->post(route('clients.content.store', $client), [
            ...$this->feed(),
            'slot' => '2026-12-07 09:30',
        ])->assertSessionHasErrors('slot');
        $this->assertDatabaseCount('client_content_items', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $this->delete(route('clients.destroy', $client))->assertRedirect(route('home'));
        $this->assertDatabaseCount('client_content_items', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_scheduling_validation_fails_without_booking_the_slot_or_leaving_files(): void
    {
        $client = $this->connectedClient();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        config(['app.url' => 'https://media.example.com']);

        $this->post(route('clients.content.store', $client), [
            ...$this->feed(),
            'platforms' => ['instagram'],
            'slot' => '2026-12-07 09:30',
        ])->assertSessionHasErrors(['slot' => 'Use JPEG for Instagram photos and Reel covers.']);
        $this->assertDatabaseCount('client_content_items', 0);
        $this->assertDatabaseCount('client_content_publications', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->post(route('clients.content.store', $client), [
            ...$this->feed(),
            'platforms' => ['instagram'],
        ])->assertSessionHasNoErrors();
        $draft = $client->contentItems()->sole();
        $this->put(route('clients.content.schedule', [$client, $draft]), ['slot' => '2026-12-07 09:30'])
            ->assertSessionHasErrors(['slot' => 'Use JPEG for Instagram photos and Reel covers.']);

        $this->assertSame('draft', $draft->refresh()->status);
        $this->assertNull($draft->proposed_at);
        $this->assertDatabaseCount('client_content_publications', 0);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_upload_validates_format_and_stores_a_story_without_caption(): void
    {
        $client = Client::factory()->create();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->post(route('clients.content.store', $client), [
            ...$this->feed(),
            'format' => 'reels',
        ])->assertSessionHasErrors('media.0');

        $this->post(route('clients.content.store', $client), [
            ...$this->feed(),
            'format' => 'story',
            'link_label' => 'See the collection',
        ])->assertRedirect(route('clients.show', ['client' => $client, 'tab' => 'content']));

        $this->assertDatabaseHas('client_content_items', [
            'client_id' => $client->id,
            'format' => 'story',
            'caption' => null,
            'link_label' => 'See the collection',
            'proposed_at' => null,
        ]);
    }

    public function test_a_caption_can_be_saved_as_an_unscheduled_draft_until_media_is_added(): void
    {
        $client = $this->connectedClient();
        $member = User::factory()->create();
        $member->assignedClients()->attach($client);
        $this->actingAs($member);

        $this->post(route('clients.content.store', $client), [
            'caption' => 'Caption for the upcoming launch.',
            'format' => 'feed',
            'platforms' => ['instagram'],
            'save_incomplete' => true,
        ])->assertRedirect(route('clients.show', ['client' => $client, 'tab' => 'content']));

        $draft = $client->contentItems()->sole();
        $this->assertSame('Untitled draft', $draft->title);
        $this->assertSame([], $draft->media);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertNull($draft->proposed_at);
        $this->get(route('clients.show', ['client' => $client, 'tab' => 'content']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('contents.data.0.caption', 'Caption for the upcoming launch.')
                ->where('contents.data.0.proposedAtIso', null)
                ->where('contents.data.0.status', 'draft')
                ->where('contents.data.0.canPublish', false));
        $this->get(route('clients.show', $client))
            ->assertInertia(fn (Assert $page) => $page->where('agenda.days', []));
        $this->put(route('clients.content.schedule', [$client, $draft]), ['slot' => '2026-12-07 09:30'])
            ->assertSessionHasErrors(['slot' => 'Add media before scheduling this draft.']);

        $this->patch(route('clients.content.update', [$client, $draft]), $this->feed())->assertRedirect();
        $this->put(route('clients.content.schedule', [$client, $draft]), ['slot' => '2026-12-07 09:30'])
            ->assertSessionHasNoErrors();
    }

    public function test_the_caption_draft_option_cannot_bypass_validation_when_adding_to_a_slot(): void
    {
        $client = $this->connectedClient();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->post(route('clients.content.store', $client), [
            'caption' => 'An unfinished caption.',
            'format' => 'reels',
            'platforms' => ['instagram'],
            'slot' => '2026-12-07 09:30',
            'save_incomplete' => true,
        ])->assertSessionHasErrors(['title', 'media']);

        $this->assertDatabaseCount('client_content_items', 0);
    }

    private function connectedClient(): Client
    {
        $client = Client::factory()->create();
        config([
            'services.meta.app_id' => '100',
            'services.meta.config_id' => '200',
            'services.meta.app_secret' => 'test-secret',
        ]);
        $client->metaConnection()->create([
            'facebook_page_id' => '120',
            'facebook_page_name' => 'Test Page',
            'instagram_account_id' => '230',
            'instagram_username' => 'test_profile',
            'access_token' => 'test-page-token',
            'checked_at' => now(),
        ]);

        return $client;
    }

    /** @return array{title: string, format: string, caption: string, platforms: list<string>, media: list<UploadedFile>} */
    private function feed(): array
    {
        return [
            'title' => 'Product launch',
            'format' => 'feed',
            'caption' => 'An upcoming launch.',
            'platforms' => ['facebook'],
            'media' => [$this->image('launch.png')],
        ];
    }

    private function image(string $name): UploadedFile
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jXeUAAAAASUVORK5CYII=');

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }
}
