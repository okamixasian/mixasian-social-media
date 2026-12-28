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

    public function test_weekly_times_are_saved_for_off_days_and_only_active_days_offer_slots(): void
    {
        $client = Client::factory()->create();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $update = route('clients.weekly-schedule.update', $client);
        $agenda = route('clients.show', ['client' => $client, 'tab' => 'publish', 'date' => '2026-12-07']);
        $days = array_fill(0, 7, ['enabled' => true, 'times' => ['12:15']]);
        $days[1]['enabled'] = false;
        $days[2]['times'] = array_map(fn (int $hour): string => sprintf('%02d:15', $hour), range(0, 21));

        $this->put($update, ['days' => $days])->assertSessionHasNoErrors();
        $this->assertEquals($days, $client->refresh()->scheduleDays());
        $this->get($agenda)->assertInertia(fn (Assert $page) => $page
            ->has('agenda.days', 6)
            ->where('agenda.days.0.slots.0.slot', '2026-12-07 12:15')
            ->where('agenda.days.0.slots.0.available', true)
            ->where('agenda.days.1.date', '2026-12-09')
            ->where('agenda.days.5.slots.0.slot', '2026-12-13 12:15'));

        $overflow = $days;
        $overflow[1]['enabled'] = true;
        $overflow[2]['times'][] = '22:15';
        $this->put($update, ['days' => $overflow])->assertSessionHasErrors('days.2.times');
        $this->assertEquals($days, $client->refresh()->scheduleDays());

        $days[1]['enabled'] = true;
        $this->put($update, ['days' => $days])->assertSessionHasNoErrors();
        $this->get($agenda)->assertInertia(fn (Assert $page) => $page
            ->has('agenda.days', 7)
            ->where('agenda.days.1.slots.0.slot', '2026-12-08 12:15')
            ->where('agenda.days.1.slots.0.available', true));
    }

    public function test_admin_sets_weekly_slots_and_can_deactivate_the_client(): void
    {
        $client = Client::factory()->create();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->get(route('clients.show', ['client' => $client, 'tab' => 'detail']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('clients/show')
                ->where('tab', 'detail')
                ->where('canManage', true)
                ->missing('metaAccount')
                ->has('weeklySchedule', 7)
                ->where('weeklySchedule.0.enabled', false));

        $days = $client->scheduleDays();
        $days[0] = ['enabled' => true, 'times' => ['16:00', '09:30', '09:30']];
        $days[1] = ['enabled' => true, 'times' => ['09:30']];

        $this->put(route('clients.weekly-schedule.update', $client), ['days' => $days])
            ->assertRedirect(route('clients.show', ['client' => $client, 'tab' => 'detail']));

        $this->assertSame(['09:30', '16:00'], $client->refresh()->scheduleDays()[0]['times']);

        $this->get(route('clients.show', $client))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tab', 'publish')
                ->where('agenda.start', '2026-12-07')
                ->has('agenda.days', 2)
                ->where('agenda.days.0.slots.0.slot', '2026-12-07 09:30')
                ->where('agenda.days.0.slots.0.available', true)
                ->where('agenda.days.1.slots.0.slot', '2026-12-08 09:30'));

        $this->patch(route('clients.status.update', $client), ['is_active' => '0'])->assertRedirect();
        $this->post(route('clients.content.store', $client), $this->feed())->assertSessionHasErrors('media');

        $this->assertFalse($client->refresh()->is_active);
        $this->get(route('clients.show', $client))
            ->assertInertia(fn (Assert $page) => $page->where('agenda.days.0.slots.0.available', false));
        $this->assertDatabaseCount('client_content_items', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_weekly_schedule_normalizes_seconds_and_rejects_invalid_times(): void
    {
        $client = Client::factory()->create();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $days = $client->scheduleDays();
        $days[0] = ['enabled' => true, 'times' => ['09:30:00', ' 16:45:00 ']];

        $this->put(route('clients.weekly-schedule.update', $client), ['days' => $days])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('clients.show', ['client' => $client, 'tab' => 'detail']));

        $this->assertSame(['09:30', '16:45'], $client->refresh()->scheduleDays()[0]['times']);

        $days[0] = ['enabled' => true, 'times' => ['25:99']];
        $this->put(route('clients.weekly-schedule.update', $client), ['days' => $days])
            ->assertSessionHasErrors('days.0.times.0');
    }

    public function test_team_can_upload_and_schedule_a_private_carousel_in_one_step(): void
    {
        $client = $this->clientWithSlots();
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
        $this->put(route('clients.weekly-schedule.update', $allowed), ['days' => $allowed->scheduleDays()])->assertForbidden();
        $this->patch(route('clients.status.update', $allowed), ['is_active' => false])->assertForbidden();
    }

    public function test_invalid_and_already_occupied_slots_do_not_leave_extra_files(): void
    {
        $client = $this->clientWithSlots();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->post(route('clients.content.store', $client), [
            ...$this->feed(),
            'slot' => '2026-12-07 11:00',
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

        $this->delete(route('clients.destroy', $client))->assertRedirect(route('clients.index'));
        $this->assertDatabaseCount('client_content_items', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_scheduling_validation_fails_without_booking_the_slot_or_leaving_files(): void
    {
        $client = $this->clientWithSlots();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        config(['services.meta.media_base_url' => 'https://media.example.com']);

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
        $client = $this->clientWithSlots();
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
            ->assertInertia(fn (Assert $page) => $page->has('unscheduledDrafts', 0));
        $this->put(route('clients.content.schedule', [$client, $draft]), ['slot' => '2026-12-07 09:30'])
            ->assertSessionHasErrors(['slot' => 'Add media before scheduling this draft.']);

        $this->patch(route('clients.content.update', [$client, $draft]), $this->feed())->assertRedirect();
        $this->get(route('clients.show', $client))
            ->assertInertia(fn (Assert $page) => $page->where('unscheduledDrafts.0.id', $draft->id));
        $this->put(route('clients.content.schedule', [$client, $draft]), ['slot' => '2026-12-07 09:30'])
            ->assertSessionHasNoErrors();
    }

    public function test_the_caption_draft_option_cannot_bypass_validation_when_adding_to_a_slot(): void
    {
        $client = $this->clientWithSlots();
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

    public function test_an_existing_draft_can_be_placed_in_an_open_slot_and_rescheduled_without_uploading_again(): void
    {
        $client = $this->clientWithSlots();
        $days = $client->scheduleDays();
        $days[0] = ['enabled' => true, 'times' => ['09:30', '10:30']];
        $client->weekly_schedule = $days;
        $client->save();

        $member = User::factory()->create();
        $member->assignedClients()->attach($client);
        $this->actingAs($member);

        $this->post(route('clients.content.store', $client), $this->feed())->assertRedirect();
        $draft = $client->contentItems()->sole();

        $this->get(route('clients.show', $client))->assertInertia(fn (Assert $page) => $page
            ->where('unscheduledDrafts.0.id', $draft->id)
            ->where('selectedDraft', null));

        $this->get(route('clients.show', ['client' => $client, 'draft' => $draft->id]))
            ->assertInertia(fn (Assert $page) => $page->where('selectedDraft.id', $draft->id));

        $this->put(route('clients.content.schedule', [$client, $draft]), [
            'slot' => '2026-12-07 09:30',
            'from_unscheduled' => true,
        ])->assertRedirect(route('clients.show', ['client' => $client, 'week' => '2026-12-07']));

        $publication = $draft->publications()->sole();
        $this->assertSame('scheduled', $draft->refresh()->status);
        $this->assertSame('2026-12-07 01:30:00', $publication->available_at->format('Y-m-d H:i:s'));
        $this->get(route('clients.show', ['client' => $client, 'draft' => $draft->id]))
            ->assertInertia(fn (Assert $page) => $page->where('selectedDraft.id', $draft->id));

        $this->put(route('clients.content.schedule', [$client, $draft]), [
            'slot' => '2026-12-07 10:30',
            'from_unscheduled' => true,
        ])->assertSessionHasErrors('slot');

        $this->put(route('clients.content.schedule', [
            'client' => $client,
            'contentItem' => $draft,
            'from_schedule' => 1,
            'date' => '2026-12-13',
            'view' => 'month',
        ]), ['slot' => '2026-12-07 10:30'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('clients.show', ['client' => $client, 'tab' => 'publish', 'date' => '2026-12-07', 'view' => 'month']));

        $this->assertDatabaseHas('client_content_items', [
            'id' => $draft->id,
            'status' => 'scheduled',
            'proposed_at' => '2026-12-07 02:30:00',
        ]);
        $this->assertSame($publication->id, $draft->publications()->sole()->id);
        $this->assertSame('2026-12-07 02:30:00', $publication->refresh()->available_at->format('Y-m-d H:i:s'));
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $this->get(route('clients.show', $client))->assertInertia(fn (Assert $page) => $page
            ->has('unscheduledDrafts', 0)
            ->where('agenda.days.0.slots.0.available', true)
            ->where('agenda.days.0.slots.1.content.id', $draft->id));
    }

    public function test_scheduling_checks_open_slots_and_client_boundaries(): void
    {
        $client = $this->clientWithSlots();
        $other = $this->clientWithSlots();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->post(route('clients.content.store', $client), [...$this->feed(), 'slot' => '2026-12-07 09:30'])->assertRedirect();
        $this->post(route('clients.content.store', $client), [...$this->feed(), 'title' => 'Second draft'])->assertRedirect();
        $draft = $client->contentItems()->where('title', 'Second draft')->sole();

        $this->put(route('clients.content.schedule', [$client, $draft]), ['slot' => '2026-12-07 09:30'])->assertSessionHasErrors('slot');
        $this->put(route('clients.content.schedule', [$client, $draft]), ['slot' => '2026-12-07 11:00'])->assertSessionHasErrors('slot');
        $this->put(route('clients.content.schedule', [$other, $draft]), ['slot' => '2026-12-07 09:30'])->assertNotFound();
        $this->get(route('clients.show', ['client' => $other, 'draft' => $draft->id]))->assertNotFound();
        $this->assertNull($draft->refresh()->proposed_at);
    }

    public function test_edit_keeps_the_legacy_proposed_slot_and_existing_media_until_a_replacement_is_saved(): void
    {
        $client = $this->clientWithSlots();
        $member = User::factory()->create();
        $member->assignedClients()->attach($client);
        $this->actingAs($member);
        $this->post(route('clients.content.store', $client), $this->feed())->assertSessionHasNoErrors();

        $draft = $client->contentItems()->sole();
        $draft->update(['proposed_at' => now()->setTime(1, 30)]);
        $original = $draft->media[0]['path'];
        $metadata = [
            'title' => 'Updated title',
            'format' => 'feed',
            'platforms' => ['instagram'],
            'caption' => 'Updated caption',
        ];

        $this->patch(route('clients.content.update', [$client, $draft]), $metadata)
            ->assertRedirect(route('clients.show', ['client' => $client, 'tab' => 'content']));
        $this->assertSame($original, $draft->refresh()->media[0]['path']);
        $this->assertSame($member->id, $draft->author?->id);
        $this->assertSame('2026-12-07 01:30:00', $draft->proposed_at?->format('Y-m-d H:i:s'));

        $this->patch(route('clients.content.update', [$client, $draft]), [...$metadata, 'format' => 'reels'])
            ->assertSessionHasErrors('media');
        Storage::disk('local')->assertExists($original);

        $this->post(route('clients.content.update', [$client, $draft], absolute: false).'?_method=PATCH', [
            ...$metadata,
            'media' => [$this->image('replacement.png')],
        ])->assertRedirect();
        Storage::disk('local')->assertMissing($original);
        Storage::disk('local')->assertExists($draft->refresh()->media[0]['path']);
        $this->assertSame('replacement.png', $draft->media[0]['name']);
        $this->assertSame('Updated title', $draft->title);
    }

    public function test_only_workspace_managers_can_delete_a_draft_and_the_slot_is_freed(): void
    {
        $client = $this->clientWithSlots();
        $member = User::factory()->create();
        $member->assignedClients()->attach($client);
        $this->actingAs($member);
        $this->post(route('clients.content.store', $client), [...$this->feed(), 'slot' => '2026-12-07 09:30'])->assertRedirect();
        $draft = $client->contentItems()->sole();
        $this->delete(route('clients.content.publication.destroy', [$client, $draft]))->assertSessionHasNoErrors();

        $this->delete(route('clients.content.destroy', [$client, $draft]))->assertForbidden();
        $this->assertModelExists($draft);

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
            ->delete(route('clients.content.destroy', [$client, $draft]))->assertRedirect();
        $this->assertModelMissing($draft);
        Storage::disk('local')->assertMissing($draft->media[0]['path']);

        $this->get(route('clients.show', $client))->assertInertia(fn (Assert $page) => $page
            ->where('agenda.days.0.slots.0.available', true));
    }

    public function test_the_calendar_groups_publications_by_wita_day_across_month_boundaries(): void
    {
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $team = User::factory()->create();
        $team->assignedClients()->attach($client);
        $this->actingAs($team);
        $this->travelTo(now('UTC')->setDate(2026, 12, 31)->setTime(16, 0));

        $content = ['format' => 'feed', 'platforms' => ['facebook'], 'media' => []];
        $december = $client->contentItems()->create([
            ...$content, 'title' => 'December', 'proposed_at' => '2026-12-31 15:59:00',
        ]);
        $january = $client->contentItems()->create([
            ...$content, 'title' => 'January', 'proposed_at' => '2026-12-31 16:00:00',
        ]);
        $january->forceFill(['status' => 'published'])->save();
        $other->contentItems()->create([
            ...$content, 'title' => 'Another client', 'proposed_at' => '2027-01-08 01:00:00',
        ]);

        $this->get(route('clients.show', ['client' => $client, 'tab' => 'publish', 'view' => 'month', 'layout' => 'schedule']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('agenda.layout', 'schedule')
                ->where('agenda.date', '2027-01-01')
                ->where('agenda.today', '2027-01-01')
                ->where('agenda.start', '2027-01-01')
                ->where('agenda.end', '2027-01-31')
                ->where('agenda.previous', '2026-12-01')
                ->where('agenda.next', '2027-02-01')
                ->has('agenda.days', 2)
                ->where('agenda.days.0.date', '2026-12-31')
                ->where('agenda.days.0.slots.0.time', '23:59')
                ->where('agenda.days.0.slots.0.content.id', $december->id)
                ->where('agenda.days.1.date', '2027-01-01')
                ->where('agenda.days.1.slots.0.time', '00:00')
                ->where('agenda.days.1.slots.0.content.id', $january->id)
                ->where('agenda.days.1.slots.0.content.status', 'published')
                ->where('agenda.days.1.slots.0.content.canReschedule', false));

        $this->get(route('clients.show', ['client' => $client, 'date' => '2027-01-01', 'view' => 'month', 'layout' => 'list']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('agenda.layout', 'list')
                ->where('agenda.date', '2027-01-01')
                ->where('agenda.days.1.slots.0.content.id', $january->id));

        $this->get(route('clients.show', ['client' => $client, 'week' => '2027-01-10']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('agenda.view', 'week')
                ->where('agenda.layout', null)
                ->where('agenda.start', '2027-01-04')
                ->where('agenda.end', '2027-01-10')
                ->has('agenda.days', 0));

        $this->get(route('clients.show', ['client' => $other, 'tab' => 'publish', 'view' => 'month']))
            ->assertNotFound();
    }

    public function test_calendar_forms_keep_the_open_period_when_saving_and_queueing_content(): void
    {
        $client = $this->clientWithSlots();
        $member = User::factory()->create();
        $member->assignedClients()->attach($client);
        $this->actingAs($member);

        $context = ['from_schedule' => 1, 'view' => 'month', 'date' => '2026-12-23', 'layout' => 'list'];
        $calendar = ['client' => $client, 'tab' => 'publish', 'date' => '2026-12-23', 'view' => 'month', 'layout' => 'list'];

        $this->post(route('clients.content.store', ['client' => $client, ...$context]), [
            ...$this->feed(),
            'title' => 'Calendar draft',
        ])->assertRedirect(route('clients.show', $calendar));
        $draft = $client->contentItems()->sole();
        $this->assertSame('draft', $draft->status);

        $this->post(route('clients.content.store', ['client' => $client, ...$context]), [
            ...$this->feed(),
            'slot' => '2027-01-04 09:30',
        ])->assertRedirect(route('clients.show', [...$calendar, 'date' => '2027-01-04']));

        $draft->update(['proposed_at' => '2026-12-14 01:30:00']);
        $action = ['client' => $client, 'contentItem' => $draft, ...$context];

        $this->post(route('clients.content.publication.store', $action))
            ->assertRedirect(route('clients.show', $calendar));
        $this->assertSame('scheduled', $draft->refresh()->status);
        $this->assertSame('pending', $draft->publications()->sole()->status);

        $this->delete(route('clients.content.publication.destroy', $action))
            ->assertRedirect(route('clients.show', $calendar));
        $this->assertSame('draft', $draft->refresh()->status);
        $this->assertNull($draft->proposed_at);
        $this->assertSame(0, $draft->publications()->count());

        $this->post(route('clients.content.store', ['client' => $client, ...$context, 'view' => 'invalid']), $this->feed())
            ->assertSessionHasErrors('view');
        $this->post(route('clients.content.store', ['client' => $client, ...$context, 'layout' => 'invalid']), $this->feed())
            ->assertSessionHasErrors('layout');
        $this->assertDatabaseCount('client_content_items', 2);
    }

    public function test_a_draft_link_uses_the_same_clients_wita_slot_and_explains_a_stale_selection(): void
    {
        $client = $this->clientWithSlots();
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin);

        $this->post(route('clients.content.store', $client), [
            ...$this->feed(),
            'slot' => '2026-12-21 09:30',
        ])->assertSessionHasNoErrors();
        $item = $client->contentItems()->sole();
        $draftLink = route('clients.show', ['client' => $client, 'draft' => $item->id]);

        $this->get($draftLink)->assertInertia(fn (Assert $page) => $page
            ->where('agenda.date', '2026-12-21')
            ->where('selectedDraft.id', $item->id)
            ->where('draftUnavailable', false));

        $item->forceFill(['status' => 'publishing'])->save();

        $this->get($draftLink)->assertInertia(fn (Assert $page) => $page
            ->where('agenda.date', '2026-12-21')
            ->where('selectedDraft', null)
            ->where('draftUnavailable', true));
        $this->put(route('clients.content.schedule', [$client, $item]), ['slot' => '2026-12-28 09:30'])
            ->assertSessionHasErrors(['slot' => 'This content can no longer be rescheduled.']);
        $this->assertSame('2026-12-21 01:30:00', $item->refresh()->proposed_at->toDateTimeString());
    }

    private function clientWithSlots(): Client
    {
        $client = Client::factory()->create();
        $days = $client->scheduleDays();
        $days[0] = ['enabled' => true, 'times' => ['09:30']];
        $client->weekly_schedule = $days;
        $client->save();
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
