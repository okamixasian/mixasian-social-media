<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ClientTestContentTest extends TestCase
{
    use RefreshDatabase;

    private const RANGE = ['start' => '2026-12-14', 'end' => '2026-12-15'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        config(['inertia.ssr.enabled' => false, 'app.dev_unrestricted_workspace' => false]);
        $this->app->instance('env', 'local');
        $this->travelTo(CarbonImmutable::parse('2026-12-14 00:00:00 UTC'));
        $this->withSession(['_token' => 'generator-token']);
    }

    public function test_mixed_batch_schedules_edited_wita_slots_and_saves_overflow_as_drafts(): void
    {
        Storage::fake('local');
        $client = $this->clientWithSchedule();
        $this->connectMeta($client);
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->get(route('clients.show', ['client' => $client, 'tab' => 'content']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('testGenerator.today', '2026-12-14'));

        $this->getJson(route('clients.test-content.preview', ['client' => $client, ...self::RANGE, 'feed' => 1, 'reels' => 2, 'story' => 2]))
            ->assertOk()->assertJsonCount(5, 'items')
            ->assertJsonPath('slots', ['2026-12-14 09:00', '2026-12-14 11:00', '2026-12-15 00:15'])
            ->assertJsonPath('items.0.title', 'TEST Feed 01')
            ->assertJsonPath('items.1.slot', '2026-12-14 11:00')
            ->assertJsonPath('items.2.title', 'TEST Reels 02')
            ->assertJsonPath('items.3.slot', null);
        $this->assertDatabaseCount('client_content_items', 0);
        Storage::disk('local')->assertDirectoryEmpty('/');

        $this->post(route('clients.test-content.store', $client), [
            '_token' => 'generator-token', ...self::RANGE,
            'items' => [
                ['format' => 'feed', 'target' => 'instagram', 'slot' => '2026-12-14 11:00'],
                ['format' => 'reels', 'target' => 'both', 'slot' => '2026-12-14 09:00'],
                ['format' => 'reels', 'target' => 'facebook', 'slot' => '2026-12-15 00:15'],
                ['format' => 'story', 'target' => 'both', 'slot' => null],
                ['format' => 'story', 'target' => 'both', 'slot' => null],
            ],
        ])->assertSessionHasNoErrors()
            ->assertRedirect(route('clients.show', ['client' => $client, 'tab' => 'content']))
            ->assertInertiaFlash('testDrafts.0.status', 'scheduled')
            ->assertInertiaFlash('testDrafts.4.status', 'draft')
            ->assertInertiaFlash('testDrafts.0.slot', '2026-12-14 11:00')
            ->assertInertiaFlash('testDrafts.4.title', 'TEST Story 02');

        Http::assertNothingSent();
        $this->assertDatabaseCount('client_content_publications', 4);
        $reel = $client->contentItems()->where('title', 'TEST Reels 01')->firstOrFail();
        foreach (['facebook' => '120', 'instagram' => '230'] as $platform => $account) {
            $this->assertDatabaseHas('client_content_publications', [
                'client_content_item_id' => $reel->id, 'platform' => $platform, 'account_id' => $account,
                'status' => 'pending', 'available_at' => '2026-12-14 01:00:00',
            ]);
        }
        $this->assertSame(3, $client->contentItems()->where('status', 'scheduled')->count());
        $this->assertDatabaseCount('video_uploads', 0);
        $this->assertSame(2, $client->contentItems()->where('status', 'draft')->count());
        $this->assertDatabaseHas('client_content_items', ['title' => 'TEST Reels 02', 'proposed_at' => '2026-12-14 16:15:00']);
        $this->get(route('clients.show', ['client' => $client, 'tab' => 'content']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('contents.data', 5)
            ->where('contents.data.0.title', 'TEST Story 02')
            ->where('contents.data.0.status', 'draft')
            ->where('contents.data.0.proposedAt', null)
            ->where('contents.data.0.media.0.video', false)
            ->where('contents.data.2.media.0.video', true)
            ->where('contents.data.4.platforms', ['instagram']));
        $this->get(route('clients.show', ['client' => $client, 'tab' => 'publish', 'date' => '2026-12-15']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('unscheduledDrafts', 2)
            ->where('agenda.days.0.slots.1.content.title', 'TEST Reels 01')
            ->where('agenda.days.0.slots.1.content.platforms', ['facebook', 'instagram'])
            ->where('agenda.days.0.slots.2.content.title', 'TEST Feed 01')
            ->where('agenda.days.1.slots.0.content.status', 'scheduled')
            ->where('agenda.days.1.slots.0.content.canPublish', false));
        foreach ($client->contentItems()->get() as $item) {
            Storage::disk('local')->assertExists($item->media[0]['path']);
            $this->get(route('clients.content.media', [$client, $item, 0]))
                ->assertOk()->assertHeader('Content-Type', $item->format === 'reels' ? 'video/mp4' : 'image/jpeg');
        }
    }

    public function test_a_full_batch_uses_only_the_current_clients_calendar_and_content(): void
    {
        Storage::fake('local');
        $client = $this->clientWithSchedule();
        $this->connectMeta($client);
        $other = $this->clientWithSchedule();
        $other->contentItems()->create([
            'format' => 'feed', 'platforms' => ['instagram'], 'title' => 'Other client',
            'media' => [], 'proposed_at' => '2026-12-14 01:00:00',
        ]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $preview = $this->getJson(route('clients.test-content.preview', [
            'client' => $client, ...self::RANGE, 'feed' => 10, 'reels' => 10, 'story' => 10,
        ]))->assertOk()->assertJsonCount(30, 'items')
            ->assertJsonPath('items.0.slot', '2026-12-14 09:00')
            ->assertJsonPath('items.29.title', 'TEST Story 10');

        $this->post(route('clients.test-content.store', $client), [
            '_token' => 'generator-token', ...self::RANGE,
            'items' => array_map(fn (array $row): array => [
                'format' => $row['format'], 'slot' => $row['slot'], 'target' => 'both',
            ], $preview->json('items')),
        ])->assertRedirect()->assertSessionHasNoErrors()->assertInertiaFlash('testDrafts.29.title', 'TEST Story 10');

        $this->assertSame(27, $client->contentItems()->where('status', 'draft')->count());
        $this->assertSame(27, $client->contentItems()->whereNull('proposed_at')->count());
        $this->assertSame(1, $other->contentItems()->count());
        $this->assertDatabaseCount('client_content_publications', 6);
        $this->assertDatabaseCount('video_uploads', 0);
    }

    public function test_an_uploaded_video_is_counted_once_and_copies_can_be_deleted_independently(): void
    {
        Storage::fake('local');
        $client = Client::factory()->create();
        $user = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($user);
        $this->getJson(route('clients.test-content.preview', ['client' => $client, ...self::RANGE, 'feed' => 0, 'reels' => 2, 'story' => 0]))
            ->assertOk()->assertJsonCount(0, 'slots')->assertJsonPath('items.0.slot', null);

        $this->post(route('clients.test-content.store', $client), [
            '_token' => 'generator-token', ...self::RANGE,
            'media' => ['reels' => UploadedFile::fake()->create('test.mp4', 128, 'video/mp4')],
            'items' => array_fill(0, 2, ['format' => 'reels', 'target' => 'both']),
        ])->assertRedirect()->assertSessionHasNoErrors();

        [$first, $second] = $client->contentItems()->orderBy('id')->get();
        $this->assertDatabaseCount('video_uploads', 1);
        $this->assertDatabaseHas('video_uploads', ['user_id' => $user->id, 'client_content_item_id' => $first->id, 'client_id' => $client->id]);
        $this->delete(route('clients.content.destroy', [$client, $first]), ['_token' => 'generator-token'])->assertRedirect();
        Storage::disk('local')->assertMissing($first->media[0]['path']);
        Storage::disk('local')->assertExists($second->media[0]['path']);
    }

    public function test_an_occupied_slot_is_excluded_and_a_stale_batch_leaves_no_extra_files_or_activity(): void
    {
        Storage::fake('local');
        $client = $this->clientWithSchedule();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $preview = route('clients.test-content.preview', ['client' => $client, ...self::RANGE, 'feed' => 0, 'reels' => 1, 'story' => 1]);
        $this->getJson($preview)->assertJsonPath('items.0.slot', '2026-12-14 09:00');
        $client->contentItems()->create([
            'format' => 'feed', 'platforms' => ['instagram'], 'title' => 'Occupied',
            'media' => [], 'proposed_at' => '2026-12-14 01:00:00',
        ]);

        $this->post(route('clients.test-content.store', $client), [
            '_token' => 'generator-token', ...self::RANGE,
            'media' => ['reels' => UploadedFile::fake()->create('test.mp4', 128, 'video/mp4')],
            'items' => [
                ['format' => 'reels', 'target' => 'both', 'slot' => '2026-12-14 11:00'],
                ['format' => 'story', 'target' => 'instagram', 'slot' => '2026-12-14 09:00'],
            ],
        ])->assertSessionHasErrors('items.1.slot');

        Storage::disk('local')->assertDirectoryEmpty('/');
        $this->assertDatabaseCount('video_uploads', 0);
        $this->assertDatabaseCount('client_content_items', 1);
        $this->getJson($preview)->assertOk()->assertJsonPath('items.0.slot', '2026-12-14 11:00');
    }

    #[TestWith(['2026-12-14 08:00'])]
    #[TestWith(['2026-12-14 10:00'])]
    #[TestWith(['2026-12-14 09:00'])]
    #[TestWith(['2026-12-21 11:00'])]
    public function test_past_unlisted_duplicate_and_out_of_range_slots_are_rejected(string $slot): void
    {
        Storage::fake('local');
        $client = $this->clientWithSchedule();

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
            ->post(route('clients.test-content.store', $client), [
                '_token' => 'generator-token', ...self::RANGE,
                'items' => [
                    ['format' => 'feed', 'target' => 'both', 'slot' => '2026-12-14 09:00'],
                    ['format' => 'reels', 'target' => 'facebook', 'slot' => $slot],
                ],
            ])->assertSessionHasErrors('items.1.slot');

        Storage::disk('local')->assertDirectoryEmpty('/');
        $this->assertDatabaseCount('client_content_items', 0);
    }

    public function test_media_rules_batch_limits_and_inactive_clients_are_enforced(): void
    {
        Storage::fake('local');
        $client = $this->clientWithSchedule();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $items = [
            ['format' => 'reels', 'target' => 'both'],
            ['format' => 'story', 'target' => 'facebook'],
        ];

        $this->getJson(route('clients.test-content.preview', [
            'client' => $client, ...self::RANGE, 'end' => '2027-09-14', 'feed' => 30, 'story' => 1, 'reels' => 0,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['end', 'items']);
        $this->post(route('clients.test-content.store', $client), [
            '_token' => 'generator-token', ...self::RANGE, 'items' => $items,
            'media' => [
                'reels' => UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg'),
                'story' => UploadedFile::fake()->create('large.png', 8200, 'image/png'),
            ],
        ])->assertSessionHasErrors('media.reels');
        $this->post(route('clients.test-content.store', $client), [
            '_token' => 'generator-token', ...self::RANGE, 'items' => $items,
            'media' => ['story' => UploadedFile::fake()->create('large.png', 8200, 'image/png')],
        ])->assertSessionHasErrors('media.story');
        $client->update(['is_active' => false]);
        $this->post(route('clients.test-content.store', $client), [
            '_token' => 'generator-token', ...self::RANGE, 'items' => $items,
        ])->assertSessionHasErrors('items');

        Storage::disk('local')->assertDirectoryEmpty('/');
        $this->assertDatabaseCount('client_content_items', 0);
    }

    #[TestWith(['production', UserRole::Admin])]
    #[TestWith(['staging', UserRole::Admin])]
    #[TestWith(['local', UserRole::Team])]
    public function test_both_endpoints_and_the_button_are_restricted_to_local_workspace_managers(string $environment, UserRole $role): void
    {
        $this->app->instance('env', $environment);
        $client = Client::factory()->create();
        $user = User::factory()->create(['role' => $role]);
        $user->assignedClients()->attach($client);

        $this->actingAs($user)->get(route('clients.show', ['client' => $client, 'tab' => 'content']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('testGenerator', null));
        $this->getJson(route('clients.test-content.preview', $client))->assertNotFound();
        $this->post(route('clients.test-content.store', $client), ['_token' => 'generator-token'])->assertNotFound();
        $this->assertDatabaseCount('client_content_items', 0);
    }

    public function test_22_one_time_schedules_skip_unavailable_hours_and_keep_an_edited_row_outside_the_weekly_pattern(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $client = Client::factory()->create();
        $client->contentItems()->create([
            'title' => 'Occupied', 'format' => 'feed', 'media' => [], 'platforms' => ['facebook'],
            'proposed_at' => '2026-12-14 04:00:00',
        ]);
        $base = ['mode' => 'once', 'start' => '2026-12-14'];
        $preview = $this->getJson(route('clients.test-content.preview', [
            'client' => $client, ...$base, 'times' => ['18:00', '07:00', '12:00'], 'feed' => 10, 'reels' => 6, 'story' => 6,
        ]))->assertOk()->assertJsonCount(22, 'items')->assertJsonPath('end', '2026-12-21')
            ->assertJsonPath('items.0.slot', '2026-12-14 18:00')
            ->assertJsonPath('items.1.slot', '2026-12-15 07:00')
            ->assertJsonPath('items.21.slot', '2026-12-21 18:00');
        $items = array_map(fn (array $row): array => ['format' => $row['format'], 'slot' => $row['slot'], 'target' => 'facebook'], $preview->json('items'));
        $this->connectMeta($client);
        $items[1]['slot'] = '2026-12-23 14:35';
        $this->post(route('clients.test-content.store', $client), ['_token' => 'generator-token', ...$base, 'items' => $items])
            ->assertSessionHasNoErrors()->assertInertiaFlash('testDrafts.1.slot', '2026-12-23 14:35');
        $scheduled = $client->contentItems()->where('title', 'like', 'TEST %')->where('status', 'scheduled')->get();
        $this->assertCount(22, $scheduled);
        $this->assertCount(22, $scheduled->pluck('proposed_at')->unique());
        $this->assertNull($client->refresh()->weekly_schedule);
        $this->assertDatabaseCount('client_content_publications', 22);
        $edited = $scheduled->firstWhere('title', 'TEST Feed 02');
        $this->assertSame('2026-12-23 06:35', $edited->proposed_at->format('Y-m-d H:i'));
        $this->get(route('clients.show', ['client' => $client, 'tab' => 'publish', 'date' => '2026-12-23']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('agenda.days.1.date', '2026-12-23')
            ->where('agenda.days.1.day', 'Wednesday')
            ->where('agenda.days.1.slots.0.time', '14:35')
            ->where('agenda.days.1.slots.0.content.status', 'scheduled')
            ->where('agenda.days.1.slots.0.content.canPublish', false));

        Http::assertNothingSent();
        $this->assertDatabaseHas('client_content_publications', ['client_content_item_id' => $edited->id, 'status' => 'pending', 'available_at' => '2026-12-23 06:35:00']);
    }

    public function test_one_time_slots_are_rechecked_after_preview_and_invalid_batches_leave_no_media(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $client = Client::factory()->create();
        $base = ['mode' => 'once', 'start' => '2026-12-14'];
        $query = ['client' => $client, ...$base, 'feed' => 2, 'story' => 0, 'reels' => 0];
        $this->getJson(route('clients.test-content.preview', [...$query, 'times' => ['10:00', '10:00']]))->assertUnprocessable()->assertJsonValidationErrors('times.1');
        $this->getJson(route('clients.test-content.preview', [...$query, 'times' => ['10:00']]))->assertJsonPath('items.0.slot', '2026-12-14 10:00');
        $client->contentItems()->create(['format' => 'feed', 'title' => 'New booking', 'media' => [], 'platforms' => ['instagram'], 'proposed_at' => '2026-12-14 02:00:00']);
        $row = ['format' => 'feed', 'target' => 'both'];
        foreach (['2026-12-14 10:00', '2026-12-14 08:00', '2026-12-15 10:00'] as $slot) {
            $this->post(route('clients.test-content.store', $client), ['_token' => 'generator-token', ...$base, 'items' => [
                [...$row, 'slot' => '2026-12-15 10:00'], [...$row, 'slot' => $slot],
            ]])->assertSessionHasErrors('items.1.slot');
        }
        $this->assertDatabaseCount('client_content_items', 1);
        Storage::disk('local')->assertDirectoryEmpty('/');
    }

    public function test_clearing_a_one_time_slot_saves_only_that_row_as_a_draft(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $client = Client::factory()->create();
        $this->connectMeta($client);
        $this->post(route('clients.test-content.store', $client), [
            '_token' => 'generator-token', 'mode' => 'once', 'start' => '2026-12-14',
            'items' => [
                ['format' => 'story', 'target' => 'both', 'slot' => null],
                ['format' => 'story', 'target' => 'instagram', 'slot' => '2026-12-15 00:05'],
            ],
        ])->assertSessionHasNoErrors()->assertInertiaFlash('testDrafts.0.status', 'draft')
            ->assertInertiaFlash('testDrafts.1.status', 'scheduled');

        $this->assertDatabaseCount('client_content_publications', 1);
        $this->assertDatabaseHas('client_content_publications', [
            'client_content_item_id' => $client->contentItems()->where('title', 'TEST Story 02')->firstOrFail()->id,
            'platform' => 'instagram', 'status' => 'pending', 'available_at' => '2026-12-14 16:05:00',
        ]);
        Http::assertNothingSent();
    }

    public function test_missing_meta_reports_each_scheduled_row_but_allows_drafts_without_slots(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $client = Client::factory()->create();
        $url = route('clients.test-content.store', $client);
        $base = ['_token' => 'generator-token', 'mode' => 'once', 'start' => '2026-12-14'];
        $draft = ['format' => 'feed', 'target' => 'both', 'slot' => null];
        $this->post($url, [...$base, 'items' => [
            $draft,
            [...$draft, 'slot' => '2026-12-14 10:00'],
            [...$draft, 'slot' => '2026-12-14 11:00'],
        ]])->assertSessionHasErrors(['items.1.publication', 'items.2.publication'])->assertSessionDoesntHaveErrors('items.0.publication');
        $this->assertDatabaseCount('client_content_items', 0);
        Storage::disk('local')->assertDirectoryEmpty('/');
        $this->post($url, [...$base, 'items' => [$draft]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('client_content_items', ['status' => 'draft', 'proposed_at' => null]);
        $this->assertDatabaseCount('client_content_publications', 0);
        Http::assertNothingSent();
    }

    public function test_instagram_validation_rolls_back_an_earlier_facebook_schedule_and_upload(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $client = $this->clientWithSchedule();
        $this->connectMeta($client);
        config(['services.meta.media_base_url' => 'http://localhost']);
        $this->post(route('clients.test-content.store', $client), [
            '_token' => 'generator-token', ...self::RANGE,
            'media' => ['reels' => UploadedFile::fake()->create('clip.mp4', 50, 'video/mp4')],
            'items' => [
                ['format' => 'reels', 'target' => 'facebook', 'slot' => '2026-12-14 09:00'],
                ['format' => 'story', 'target' => 'instagram', 'slot' => '2026-12-14 11:00'],
            ],
        ])->assertSessionHasErrors(['items.1.publication' => 'Set a public HTTPS media URL before scheduling Instagram content.']);
        $this->assertDatabaseCount('client_content_publications', 0);
        $this->assertDatabaseCount('client_content_items', 0);
        $this->assertDatabaseCount('video_uploads', 0);
        Storage::disk('local')->assertDirectoryEmpty('/');
        Http::assertNothingSent();
    }

    private function connectMeta(Client $client): void
    {
        config(['services.meta.media_base_url' => 'https://media.example.com']);
        config(['services.meta.app_id' => '100', 'services.meta.config_id' => '200', 'services.meta.app_secret' => 'test-secret', 'services.meta.graph_version' => 'v27.0']);
        $client->metaConnection()->create(['facebook_page_id' => '120', 'facebook_page_name' => 'Test', 'instagram_account_id' => '230', 'instagram_username' => 'test', 'access_token' => 'fake', 'checked_at' => now(), 'needs_reconnect' => false]);
    }

    private function clientWithSchedule(): Client
    {
        $client = Client::factory()->create();
        $days = $client->scheduleDays();
        $days[0] = ['enabled' => true, 'times' => ['08:00', '09:00', '11:00']];
        $days[1] = ['enabled' => true, 'times' => ['00:15']];
        $client->weekly_schedule = $days;
        $client->save();

        return $client;
    }
}
