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

class ClientAgendaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        Storage::fake('local');
        $this->travelTo(now('Asia/Makassar')->setDate(2026, 12, 7)->setTime(8, 0));
    }

    public function test_an_existing_draft_can_be_placed_in_an_open_slot_and_rescheduled_without_uploading_again(): void
    {
        $client = $this->connectedClient();

        $member = User::factory()->create();
        $member->assignedClients()->attach($client);
        $this->actingAs($member);

        $this->post(route('clients.content.store', $client), $this->feed())->assertRedirect();
        $draft = $client->contentItems()->sole();

        $this->get(route('clients.show', $client))->assertInertia(fn (Assert $page) => $page
            ->where('selectedDraft', null));

        $this->get(route('clients.show', ['client' => $client, 'draft' => $draft->id]))
            ->assertInertia(fn (Assert $page) => $page->where('selectedDraft.id', $draft->id));

        $this->put(route('clients.content.schedule', [$client, $draft]), [
            'slot' => '2026-12-07 09:30',
            'from_unscheduled' => true,
        ])->assertRedirect(route('clients.show', ['client' => $client, 'tab' => 'content']));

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
            ->where('selectedDraft', null)
            ->has('agenda.days.0.slots', 1)
            ->where('agenda.days.0.slots.0.content.id', $draft->id));
    }

    public function test_scheduling_checks_open_slots_and_client_boundaries(): void
    {
        $client = $this->connectedClient();
        $other = $this->connectedClient();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->post(route('clients.content.store', $client), [...$this->feed(), 'slot' => '2026-12-07 09:30'])->assertRedirect();
        $this->post(route('clients.content.store', $client), [...$this->feed(), 'title' => 'Second draft'])->assertRedirect();
        $draft = $client->contentItems()->where('title', 'Second draft')->sole();

        $this->put(route('clients.content.schedule', [$client, $draft]), ['slot' => '2026-12-07 09:30'])->assertSessionHasErrors('slot');
        $this->put(route('clients.content.schedule', [$client, $draft]), ['slot' => '2026-12-07 08:00'])->assertSessionHasErrors('slot');
        $this->patch(route('clients.content.update', [$client, $draft]), [
            'title' => 'Do not save', 'format' => 'feed', 'platforms' => ['facebook'], 'slot' => '2026-12-07 09:30',
        ])->assertSessionHasErrors(['slot' => 'This time slot is already booked. Choose another one.']);
        $this->assertSame('Second draft', $draft->refresh()->title);
        $this->assertSame(0, $draft->publications()->count());
        $this->put(route('clients.content.schedule', [$other, $draft]), ['slot' => '2026-12-07 09:30'])->assertNotFound();
        $this->get(route('clients.show', ['client' => $other, 'draft' => $draft->id]))->assertNotFound();
        $this->assertNull($draft->refresh()->proposed_at);
    }

    public function test_edit_keeps_the_legacy_proposed_slot_and_existing_media_until_a_replacement_is_saved(): void
    {
        $client = $this->connectedClient();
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
        $client = $this->connectedClient();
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
            ->where('agenda.days', []));
    }

    public function test_workspace_managers_can_delete_failed_content_directly(): void
    {
        $client = $this->connectedClient();
        $member = User::factory()->create();
        $member->assignedClients()->attach($client);
        $this->actingAs($member);
        $this->post(route('clients.content.store', $client), [...$this->feed(), 'slot' => '2026-12-07 09:30'])->assertRedirect();
        $item = $client->contentItems()->sole();
        $publication = $item->publications()->firstOrFail();
        $publication->forceFill(['status' => 'failed', 'error' => 'Publish failed.'])->save();
        $item->forceFill(['status' => 'failed'])->save();

        $this->delete(route('clients.content.destroy', [$client, $item]))->assertForbidden();
        $this->assertModelExists($item);

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
            ->delete(route('clients.content.destroy', [$client, $item]))->assertRedirect();
        $this->assertModelMissing($item);
        $this->assertModelMissing($publication);
        Storage::disk('local')->assertMissing($item->media[0]['path']);

        $published = $client->contentItems()->create([
            'title' => 'Already published',
            'format' => 'feed',
            'platforms' => ['facebook'],
            'media' => [],
        ]);
        $published->forceFill(['status' => 'published'])->save();

        $this->delete(route('clients.content.destroy', [$client, $published]))->assertNotFound();
        $this->assertModelExists($published);
    }

    public function test_workspace_managers_can_delete_unstarted_scheduled_content_directly(): void
    {
        $client = $this->connectedClient();
        $member = User::factory()->create();
        $member->assignedClients()->attach($client);
        $this->actingAs($member);
        $this->post(route('clients.content.store', $client), [...$this->feed(), 'slot' => '2026-12-07 09:30'])->assertRedirect();
        $item = $client->contentItems()->sole();
        $publication = $item->publications()->firstOrFail();

        $this->delete(route('clients.content.destroy', [$client, $item]))->assertForbidden();
        $this->assertModelExists($item);

        $publication->forceFill(['status' => 'processing', 'started_at' => now()])->save();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
            ->delete(route('clients.content.destroy', [$client, $item]))
            ->assertSessionHasErrors('content');
        $this->assertModelExists($item);

        $publication->forceFill(['status' => 'pending', 'started_at' => null])->save();
        $this->delete(route('clients.content.destroy', [$client, $item]))->assertRedirect();
        $this->assertModelMissing($item);
        $this->assertModelMissing($publication);
        Storage::disk('local')->assertMissing($item->media[0]['path']);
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
                ->where('agenda.label', 'Januari 2027')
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
        $client = $this->connectedClient();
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
        $client = $this->connectedClient();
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
            ->where('selectedDraft.caption', 'An upcoming launch.')
            ->where('selectedDraft.proposedAtIso', '2026-12-21T09:30:00+08:00')
            ->missing('selectedDraft.media.0.path')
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
