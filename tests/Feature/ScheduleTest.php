<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\User;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        $this->travelTo(CarbonImmutable::parse('2026-12-12 05:00:00', ClientContentItem::TIMEZONE));
    }

    public function test_the_schedule_returns_monday_to_sunday_in_wita_and_orders_publications_by_time(): void
    {
        $first = Client::factory()->create(['name' => 'Agency Alpha']);
        $second = Client::factory()->create(['name' => 'Agency Beta']);
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->item($first, 'Previous week', '2026-12-06 15:59:59');
        $lastOnMonday = $this->item($first, 'Late Feed', '2026-12-07 06:30:00');
        $mondayStart = $this->item($second, 'Midnight Reel', '2026-12-06 16:00:00', format: 'reels', status: 'published');
        $secondAtSameTime = $this->item($first, 'Second midnight entry', '2026-12-06 16:00:00', status: 'needs_review');
        $this->item($second, 'Draft with a proposed time', '2026-12-07 01:30:00', status: 'draft');
        $this->item($first, 'Draft without a time', null, status: 'draft');
        $sundayEnd = $this->item($first, 'Sunday Story', '2026-12-13 15:59:59', format: 'story', status: 'failed');
        $nextWeek = $this->item($second, 'Next week', '2026-12-13 16:00:00');

        $this->get(route('schedule'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('schedule')
                ->where('week.start', '2026-12-07')
                ->where('week.previous', '2026-11-30')
                ->where('week.next', '2026-12-14')
                ->where('week.today', '2026-12-12')
                ->where('filters', ['client' => null, 'platform' => 'all'])
                ->has('clients', 2)
                ->has('days', 7)
                ->where('days.0.name', 'Senin')
                ->where('days.6.name', 'Minggu')
                ->has('days.0.items', 3)
                ->where('days.0.items.0.id', $mondayStart->id)
                ->where('days.0.items.0.time', '00:00')
                ->where('days.0.items.0.clientName', $second->name)
                ->where('days.0.items.0.format', 'reels')
                ->where('days.0.items.0.status', 'published')
                ->where('days.0.items.0.detailsUrl', route('clients.show', [
                    'client' => $second, 'tab' => 'content', 'preview' => $mondayStart->id,
                ], absolute: false))
                ->where('days.0.items.1.id', $secondAtSameTime->id)
                ->where('days.0.items.2.id', $lastOnMonday->id)
                ->where('days.0.items.2.time', '14:30')
                ->has('days.6.items', 1)
                ->where('days.6.items.0.id', $sundayEnd->id)
                ->where('days.6.items.0.time', '23:59')
                ->where('days.6.items.0.status', 'failed'));

        $this->get(route('schedule', ['week' => '2026-12-16']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('week.start', '2026-12-14')
                ->has('days.0.items', 1)
                ->where('days.0.items.0.id', $nextWeek->id));
    }

    public function test_the_client_and_platform_filters_narrow_results_to_authorized_clients(): void
    {
        $first = Client::factory()->create(['name' => 'One']);
        $second = Client::factory()->create(['name' => 'Two']);
        $private = Client::factory()->create(['name' => 'Private client']);
        $member = User::factory()->create();
        $member->assignedClients()->attach([$first->id, $second->id]);
        $time = '2026-12-07 03:00:00';

        $instagram = $this->item($first, 'Instagram Feed', $time, platforms: ['instagram']);
        $facebook = $this->item($second, 'Facebook Feed', $time);
        $both = $this->item($second, 'Two platforms', '2026-12-07 03:30:00', platforms: ['facebook', 'instagram']);
        $this->item($private, 'Private publication', $time);

        $this->actingAs($member)->get(route('schedule'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('clients', 2)
                ->where('clients.0.id', $first->id)
                ->where('clients.1.id', $second->id)
                ->has('days.0.items', 3));

        $this->get(route('schedule', ['client' => $second->id, 'platform' => 'facebook']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.client', $second->id)
                ->where('filters.platform', 'facebook')
                ->has('days.0.items', 2)
                ->where('days.0.items.0.id', $facebook->id)
                ->where('days.0.items.1.id', $both->id)
                ->where('days.0.items.1.platforms', ['facebook', 'instagram']));

        $this->get(route('schedule', ['platform' => 'instagram']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('days.0.items', 2)
                ->where('days.0.items.0.id', $instagram->id)
                ->where('days.0.items.1.id', $both->id));

        $this->get(route('schedule', ['client' => $first->id, 'platform' => 'facebook']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('days.0.items', 0));

        $this->get(route('schedule', ['client' => $private->id]))->assertNotFound();
    }

    public function test_the_schedule_detail_link_loads_the_existing_content_preview_outside_the_first_page(): void
    {
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $member = User::factory()->create();
        $member->assignedClients()->attach($client);
        $this->actingAs($member);

        $caption = "Full caption for the scheduled publication.\nAnother line.";
        $item = $this->item($client, 'Scheduled preview', '2026-12-07 01:00:00');
        $item->update(['caption' => $caption]);
        $item->publications()->create([
            'platform' => 'facebook', 'account_id' => '123', 'status' => 'failed',
            'available_at' => '2026-12-07 01:00:00', 'error' => 'Meta temporarily unavailable.',
        ]);
        for ($i = 0; $i < 10; $i++) {
            $this->item($client, 'Other content '.$i, null, status: 'draft');
        }

        $this->get(route('clients.show', ['client' => $client, 'tab' => 'content', 'preview' => $item->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('clients/show')
                ->where('tab', 'content')
                ->has('contents.data', 10)
                ->where('contents.total', 11)
                ->where('selectedPreview.id', $item->id)
                ->where('selectedPreview.caption', $caption)
                ->where('selectedPreview.publications.0.error', 'Meta temporarily unavailable.'));

        $this->get(route('clients.show', [
            'client' => $client, 'tab' => 'content', 'preview' => $this->item($other, 'Private preview', null)->id,
        ]))->assertNotFound();
    }

    public function test_guests_are_redirected_and_invalid_schedule_filters_are_rejected(): void
    {
        $this->get(route('schedule'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
            ->from(route('schedule'))
            ->get(route('schedule', ['week' => '2026-02-30', 'client' => 'all-clients', 'platform' => 'other']))
            ->assertRedirect(route('schedule'))
            ->assertSessionHasErrors(['week', 'client', 'platform']);
    }

    /** @param list<string> $platforms */
    private function item(
        Client $client,
        string $caption,
        ?string $time,
        string $format = 'feed',
        string $status = 'scheduled',
        array $platforms = ['facebook'],
    ): ClientContentItem {
        $item = $client->contentItems()->create([
            'caption' => $caption,
            'format' => $format,
            'platforms' => $platforms,
            'media' => [],
            'proposed_at' => $time,
        ]);
        $item->forceFill(['status' => $status])->save();

        return $item;
    }
}
