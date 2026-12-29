<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\User;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BulkScheduleDraftTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $user;

    private string $url;

    private string $resume;

    private string $save;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake();
        Storage::fake('local');
        config([
            'app.dev_unrestricted_workspace' => false, 'inertia.ssr.enabled' => false,
            'services.meta.app_id' => '100', 'services.meta.config_id' => '200', 'services.meta.app_secret' => 'test-secret',
            'services.meta.graph_version' => 'v27.0', 'app.url' => 'https://media.example.com',
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00', ClientContentItem::TIMEZONE));
        $this->client = Client::factory()->create();
        $this->client->metaConnection()->create([
            'facebook_page_id' => '120', 'facebook_page_name' => 'Test Page', 'instagram_account_id' => '230', 'instagram_username' => 'test',
            'access_token' => 'fake', 'checked_at' => now(), 'needs_reconnect' => false,
        ]);
        $this->user = User::factory()->create();
        $this->user->assignedClients()->attach($this->client);
        $this->actingAs($this->user);
        $this->url = route('clients.bulk-schedule.store', $this->client);
        $this->resume = route('clients.bulk-schedule.create', ['client' => $this->client, 'draft' => 1]);
        $this->save = route('clients.bulk-schedule.saveDraft', $this->client);
    }

    private function photo(int $index = 0): UploadedFile
    {
        return UploadedFile::fake()->createWithContent("photo-$index.jpg", file_get_contents(resource_path('test-content/story.jpg')).$index);
    }

    private function row(array $overrides = []): array
    {
        return [...[
            'format' => 'feed', 'title' => 'Private batch', 'caption' => 'Sample caption', 'link_label' => '',
            'platforms' => ['instagram', 'facebook'], 'slot' => '2026-12-16 10:00', 'media' => [0],
            'cover' => null, 'music' => null, 'manualSlot' => true, 'manualPlatforms' => true,
        ], ...$overrides];
    }

    private function batch(array $overrides = []): array
    {
        return [
            'defaults' => ['range' => ['start' => '2026-12-16', 'end' => '2026-12-22'], 'time' => '10:00', 'platforms' => ['facebook']],
            'upload_format' => 'story', 'items' => [$this->row()], 'references' => ['new'], ...$overrides,
        ];
    }

    private function persist(array $batch, array $uploads = []): array
    {
        $this->post($this->save, ['batch' => json_encode($batch), 'uploads' => $uploads])
            ->assertSessionHasNoErrors()->assertRedirect($this->resume)->assertInertiaFlash('toast.message', 'Draf tersimpan');

        return $this->get($this->resume)->assertOk()->viewData('page')['props']['bulkDraft'];
    }

    private function schedule(array $draft, array $overrides = []): array
    {
        $row = $this->row($overrides);
        unset($row['manualSlot'],$row['manualPlatforms']);

        return ['batch' => json_encode(['items' => [$row], 'references' => array_column($draft['files'], 'id'), 'draft_version' => $draft['version']])];
    }

    public function test_partial_draft_restores_order_and_private_media_without_reserving_slots_or_sharing_posts(): void
    {
        $this->client->metaConnection()->delete();
        $batch = $this->batch(['items' => [
            $this->row(['title' => '', 'platforms' => [], 'slot' => null, 'media' => []]),
            $this->row(['media' => [1, 0]]),
        ], 'references' => ['new', 'new']]);
        $draft = $this->persist($batch, [$this->photo(), $this->photo(1)]);
        $this->assertEquals($batch['items'], $draft['items']);
        $this->assertEquals($batch['defaults'], $draft['defaults']);
        $this->assertSame('story', $draft['uploadFormat']);
        $this->assertArrayNotHasKey('path', $draft['files'][0]);
        $this->get($draft['files'][0]['url'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('clients.show', [$this->client, 'tab' => 'content']))->assertInertia(fn (Assert $page) => $page
            ->where('bulkDraftSummary.count', 2)->where('bulkDraftSummary.time', '10:00')
            ->missing('bulkDraftSummary.items')->has('contents.data', 0));
        $this->get(route('clients.show', $this->client))->assertInertia(fn (Assert $page) => $page
            ->where('agenda.days', [])->where('bulkDraftSummary', null));
        $this->assertDatabaseCount('client_content_items', 0);
        $this->assertDatabaseCount('client_content_publications', 0);
        Http::assertNothingSent();
    }

    public function test_r2_receives_private_draft_media_only_after_scheduling(): void
    {
        Storage::fake('r2');
        config(['filesystems.media_disk' => 'r2', 'filesystems.disks.r2.driver' => 's3', 'filesystems.disks.r2.url' => 'https://media.example.com']);
        $draft = $this->persist($this->batch(), [$this->photo()]);
        $this->assertSame([], Storage::disk('r2')->allFiles());
        $this->get($draft['files'][0]['url'])->assertOk();
        $this->post($this->url, $this->schedule($draft, ['slot' => '2026-12-15 08:00']))->assertSessionHasErrors('items.0.slot');
        $this->assertSame([], Storage::disk('r2')->allFiles());
        $this->get($draft['files'][0]['url'])->assertOk();
        $this->post($this->url, $this->schedule($draft))->assertSessionHasNoErrors();
        Storage::disk('r2')->assertExists($this->client->contentItems()->sole()->media[0]['path']);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('bulk_schedule_drafts', 0);
    }

    public function test_removing_an_owner_then_the_client_cleans_only_their_private_media_with_r2_enabled(): void
    {
        Storage::fake('r2');
        config(['filesystems.media_disk' => 'r2', 'filesystems.disks.r2.driver' => 's3']);
        $this->persist($this->batch(), [$this->photo()]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin);
        $other = $this->persist($this->batch(), [$this->photo(1)]);
        $this->actingAs($this->user)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->actingAs($admin)->get($other['files'][0]['url'])->assertOk();
        $this->delete(route('clients.destroy', $this->client))->assertRedirect();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_draft_allows_empty_fields_and_no_uploads(): void
    {
        $draft = $this->persist($this->batch([
            'items' => [$this->row(['format' => 'reels', 'media' => [], 'title' => '', 'slot' => null])],
            'references' => [], 'defaults' => ['range' => ['start' => '2026-12-16', 'end' => '2026-12-22'], 'time' => '', 'platforms' => []],
        ]));
        $this->assertSame([], $draft['files']);
        $this->assertNull($draft['items'][0]['slot']);
    }

    public function test_saving_defaults_after_removing_the_last_row_only_cleans_up_draft_files(): void
    {
        $draft = $this->persist($this->batch(), [$this->photo()]);
        $this->post($this->save, ['batch' => json_encode($this->batch()), 'uploads' => [$this->photo(1)]])->assertSessionHasErrors('batch');
        $this->get($draft['files'][0]['url'])->assertOk();

        $empty = $this->persist($this->batch([
            'draft_version' => $draft['version'], 'references' => [], 'items' => [],
        ]));

        $this->assertSame([], $empty['items']);
        $this->assertSame('10:00', $empty['defaults']['time']);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('bulk_schedule_drafts', 1);
    }

    public function test_mixed_draft_promotes_retained_assets_only_after_every_row_can_be_scheduled(): void
    {
        $video = file_get_contents(resource_path('test-content/reels.mp4'));
        $rows = [
            $this->row(['format' => 'reels', 'cover' => 1, 'platforms' => ['instagram']]),
            $this->row(['format' => 'story', 'slot' => '2026-12-16 07:00', 'platforms' => ['instagram']]),
        ];
        $draft = $this->persist($this->batch([
            'items' => $rows, 'references' => ['new', 'new'],
        ]), [UploadedFile::fake()->createWithContent('clip.mp4', $video)->mimeType('video/mp4'), $this->photo()]);
        $this->get($draft['files'][0]['url'])->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $submission = [
            'draft_version' => $draft['version'], 'references' => array_column($draft['files'], 'id'),
            'items' => array_map(fn ($row) => array_diff_key($row, ['manualSlot' => true, 'manualPlatforms' => true]), $draft['items']),
        ];
        $this->post($this->url, ['batch' => json_encode($submission)])->assertSessionHasErrors('items.1.slot');
        $this->assertDatabaseCount('client_content_items', 0);
        $this->assertDatabaseCount('client_content_publications', 0);
        $this->assertDatabaseCount('video_uploads', 0);
        $this->assertCount(2, Storage::disk('local')->allFiles());

        $submission['items'][1]['slot'] = '2026-12-17 10:00';
        $this->post($this->url, ['batch' => json_encode($submission)])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bulk_schedule_drafts', 0);
        $this->assertDatabaseCount('video_uploads', 1);
        $this->assertDatabaseCount('client_content_publications', 2);
        $this->assertSame(2, $this->client->contentItems()->where('status', 'scheduled')->count());
        $reel = $this->client->contentItems()->where('format', 'reels')->sole();
        $story = $this->client->contentItems()->where('format', 'story')->sole();
        $this->assertNotSame($reel->media[0]['path'], $story->media[0]['path']);
        $this->assertSame($video, Storage::disk('local')->get($story->media[0]['path']));
        $this->assertSame($this->photo()->getContent(), Storage::disk('local')->get($reel->cover['path']));
        $this->assertCount(3, Storage::disk('local')->allFiles());
        Http::assertNothingSent();
    }

    public function test_oversized_files_and_failed_writes_cannot_replace_the_previous_batch(): void
    {
        $draft = $this->persist($this->batch(), [$this->photo()]);
        $originals = Storage::disk('local')->allFiles();
        $batch = $this->batch(['draft_version' => $draft['version']]);
        $this->post($this->save, [
            'batch' => json_encode($batch),
            'uploads' => [$this->photo(1)->size(8193)],
        ])->assertSessionHasErrors('items.0.media.0');

        $batch['items'][0]['media'] = [0, 1];
        $batch['references'] = ['new', 'new'];
        $this->post($this->save, [
            'batch' => json_encode($batch),
            'uploads' => [$this->photo(1), $this->photo(2)->size(100)],
        ])->assertSessionHasErrors('uploads');

        $this->assertSame($originals, Storage::disk('local')->allFiles());
        $this->get($this->resume)->assertInertia(fn (Assert $page) => $page
            ->where('bulkDraft.version', $draft['version'])->has('bulkDraft.files', 1));
        $this->get($draft['files'][0]['url'])->assertOk();
    }

    public function test_only_the_owner_can_detect_and_replace_a_missing_private_file(): void
    {
        $draft = $this->persist($this->batch(), [$this->photo()]);
        $asset = $draft['files'][0];
        $disk = Storage::disk('local');
        $disk->delete($disk->allFiles()[0]);

        $this->get($asset['url'])->assertGone();
        $this->post($this->url, $this->schedule($draft))->assertSessionHasErrors('batch');
        $this->assertDatabaseCount('client_content_items', 0);
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))->get($asset['url'])->assertNotFound();
        $this->actingAs($this->user);
        $updated = $this->persist($this->batch(['draft_version' => $draft['version']]), [$this->photo(1)]);
        $this->get($updated['files'][0]['url'])->assertOk();
    }

    public function test_ownership_and_client_access_are_required_on_every_operation(): void
    {
        $draft = $this->persist($this->batch(), [$this->photo()]);
        $asset = $draft['files'][0];
        $other = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($other);
        $this->get($this->resume)->assertNotFound();
        $this->get($asset['url'])->assertNotFound();
        $this->get(route('clients.show', [$this->client, 'tab' => 'content']))->assertInertia(fn (Assert $page) => $page->where('bulkDraftSummary', null));
        $this->post($this->save, ['batch' => json_encode($this->batch(['draft_version' => $draft['version'], 'references' => [$asset['id']]]))])->assertSessionHasErrors('batch');
        $this->post($this->url, $this->schedule($draft))->assertSessionHasErrors('batch');
        $this->persist($this->batch(), [$this->photo(2)]);
        $this->assertDatabaseCount('bulk_schedule_drafts', 2);
        $this->user->assignedClients()->detach($this->client);
        $this->actingAs($this->user->refresh());
        $this->get($this->resume)->assertNotFound();
        $this->get($asset['url'])->assertNotFound();
        $this->post($this->save)->assertNotFound();
        $this->post($this->url, $this->schedule($draft))->assertNotFound();
        $this->assertDatabaseCount('client_content_items', 0);
    }

    public function test_replace_reuse_and_failed_save_preserve_the_last_successful_files(): void
    {
        $first = $this->persist($this->batch(['items' => [$this->row(['media' => [0, 1]])], 'references' => ['new', 'new']]), [$this->photo(), $this->photo(1)]);
        $params = ['draft_version' => $first['version'], 'references' => [$first['files'][0]['id'], 'new'], 'items' => [$this->row(['media' => [0, 1]])]];
        $this->post($this->save, ['batch' => json_encode($this->batch($params)), 'uploads' => [UploadedFile::fake()->create('bad.txt', 1, 'text/plain')]])->assertSessionHasErrors('items.0.media.1');
        $this->get($first['files'][1]['url'])->assertOk();
        $updated = $this->persist($this->batch($params), [$this->photo(3)]);
        $this->assertSame($first['files'][0]['id'], $updated['files'][0]['id']);
        $this->get($first['files'][1]['url'])->assertNotFound();
        $this->post($this->save, ['batch' => json_encode($this->batch($params)), 'uploads' => [$this->photo(4)]])->assertSessionHasErrors('batch');
        $this->assertDatabaseCount('bulk_schedule_drafts', 1);
        $this->assertCount(2, Storage::disk('local')->allFiles());
    }

    public function test_conflict_expiry_and_unavailable_meta_keep_the_draft_and_a_successful_submission_is_single_use(): void
    {
        $draft = $this->persist($this->batch(), [$this->photo()]);
        $this->client->contentItems()->create(['title' => 'Taken', 'media' => [], 'platforms' => ['facebook'], 'format' => 'feed', 'proposed_at' => '2026-12-16 02:00:00']);
        $this->post($this->url, $this->schedule($draft))->assertSessionHasErrors('items.0.slot');
        $this->post($this->url, $this->schedule($draft, ['slot' => '2026-12-16 07:55']))->assertSessionHasErrors('items.0.slot');
        $payload = $this->schedule($draft, ['slot' => '2026-12-17 09:30']);
        $this->client->metaConnection()->update(['needs_reconnect' => true]);
        $this->post($this->url, $payload)->assertSessionHasErrors('items.0.publication');
        $this->assertDatabaseCount('client_content_publications', 0);
        $this->get($draft['files'][0]['url'])->assertOk();
        $this->client->metaConnection()->update(['needs_reconnect' => false]);
        $this->post($this->url, $payload)->assertSessionHasNoErrors()->assertRedirect(route('clients.show', [$this->client, 'tab' => 'content']));
        $this->assertDatabaseCount('bulk_schedule_drafts', 0);
        $this->get($draft['files'][0]['url'])->assertNotFound();
        $item = $this->client->contentItems()->where('status', 'scheduled')->sole();
        $this->assertSame('2026-12-17 09:30', $item->proposed_at->timezone(ClientContentItem::TIMEZONE)->format('Y-m-d H:i'));
        $this->assertSame($this->photo()->getContent(), Storage::disk('local')->get($item->media[0]['path']));
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->post($this->url, $payload)->assertSessionHasErrors('batch');
        $this->assertDatabaseCount('client_content_publications', 2);
        $this->assertDatabaseCount('client_content_items', 2);
        Http::assertNothingSent();
    }
}
