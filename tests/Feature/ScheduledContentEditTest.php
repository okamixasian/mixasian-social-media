<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ScheduledContentEditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        Storage::fake('local');
        $this->travelTo(now('Asia/Makassar')->setDate(2026, 12, 7)->setTime(8, 0));
    }

    public function test_rescheduling_keeps_the_selected_card_and_its_private_preview_outside_the_visible_period(): void
    {
        $client = $this->scheduledReel();
        $item = $client->contentItems()->sole();
        $card = $this->get(route('clients.show', ['client' => $client, 'tab' => 'content']))
            ->inertiaProps('contents.data.0');
        $period = ['client' => $client, 'tab' => 'publish', 'date' => '2027-02-01', 'view' => 'month', 'layout' => 'list'];

        $response = $this->get(route('clients.show', [...$period, 'draft' => $item->id]));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('agenda.date', '2027-02-01')
            ->where('contents', null)
            ->where('selectedDraft', $card)
            ->missing('selectedDraft.publications.0.account_id'));
        $this->get($response->inertiaProps('selectedDraft.coverUrl'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get($response->inertiaProps('selectedDraft.media.0.url'))->assertOk()->assertHeader('Content-Type', 'video/mp4');

        $this->get(route('clients.show', $period))->assertInertia(fn (Assert $page) => $page
            ->where('selectedDraft', null)
            ->where('draftUnavailable', false));
    }

    public function test_scheduled_reel_edits_keep_publications_and_record_only_replacement_uploads(): void
    {
        $client = $this->scheduledReel();
        $item = $client->contentItems()->sole();
        $original = $item->media[0]['path'];
        $cover = $item->cover;
        $music = $item->music;
        $targets = $item->publications()->orderBy('id')->get();
        $this->assertCount(2, $targets);
        $this->get(route('clients.show', ['client' => $client, 'tab' => 'publish']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('agenda.days.0.slots.0.content.canEditScheduled', true)
                ->where('agenda.days.0.slots.0.content.platforms', ['facebook', 'instagram'])
                ->where('agenda.days.0.slots.0.content.music.name', 'track.mp3'));

        $url = route('clients.content.update', [$client, $item]);
        $data = [
            'title' => 'Revised Reel', 'caption' => 'New caption', 'format' => 'reels',
            'platforms' => $item->platforms, 'slot' => '2026-12-07 09:30',
        ];
        $this->travel(1)->minute();
        $this->patch($url, $data)->assertSessionHasNoErrors();
        $this->assertSame('New caption', $item->refresh()->caption);
        foreach ($targets as $target) {
            $this->assertSame($target->getRawOriginal('updated_at'), $target->fresh()->getRawOriginal('updated_at'));
        }
        $card = 'agenda.days.0.slots.0.content';
        $originalPreview = $this->get(route('clients.show', $client))->inertiaProps($card);
        $this->assertSame($original, $item->media[0]['path']);
        $this->assertDatabaseCount('video_uploads', 1);

        $this->patch($url, [...$data,
            'media' => [UploadedFile::fake()->create('replacement.mp4', 10, 'video/mp4')],
        ])
            ->assertSessionHasNoErrors();
        $this->assertSame('scheduled', $item->refresh()->status);
        $this->assertSame('replacement.mp4', $item->media[0]['name']);
        $preview = $this->get(route('clients.show', $client))->inertiaProps($card);
        $this->assertNotSame($originalPreview['media'][0]['url'], $preview['media'][0]['url']);
        $this->assertSame($originalPreview['coverUrl'], $preview['coverUrl']);
        $this->get($preview['media'][0]['url'])->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $this->assertSame($cover, $item->cover);
        $this->assertSame($music, $item->music);
        Storage::disk('local')->assertMissing($original);
        Storage::disk('local')->assertExists([$item->media[0]['path'], $cover['path'], $music['path']]);
        $this->assertDatabaseCount('video_uploads', 2);
        foreach ($targets as $target) {
            $this->assertDatabaseHas('client_content_publications', [
                'id' => $target->id, 'status' => 'pending', 'available_at' => '2026-12-07 01:30:00',
            ]);
        }

        $context = ['date' => '2026-12-07', 'view' => 'month', 'layout' => 'list'];
        $this->post($url.'?'.http_build_query(['_method' => 'PATCH', 'from_schedule' => 1, ...$context]), [
            ...$data, 'title' => 'Moved Reel', 'slot' => '2026-12-14 09:30', 'remove_music' => true,
        ])->assertSessionHasNoErrors()->assertRedirect(route('clients.show', [
            'client' => $client, 'tab' => 'publish', ...$context, 'date' => '2026-12-14',
        ]));
        $this->assertSame('scheduled', $item->refresh()->status);
        $this->assertSame('Moved Reel', $item->title);
        $this->assertSame('2026-12-14 01:30:00', $item->proposed_at->toDateTimeString());
        $this->assertNull($item->music);
        Storage::disk('local')->assertMissing($music['path']);
        $this->assertDatabaseCount('client_content_publications', 2);
        $this->assertDatabaseCount('video_uploads', 2);
        foreach ($targets as $target) {
            $this->assertDatabaseHas('client_content_publications', [
                'id' => $target->id, 'platform' => $target->platform, 'account_id' => $target->account_id,
                'status' => 'pending', 'available_at' => '2026-12-14 01:30:00',
            ]);
        }
        $this->get(route('clients.show', ['client' => $client, 'date' => '2026-12-14']))
            ->assertInertia(fn (Assert $page) => $page->where('agenda.days.0.slots.0.content.title', 'Moved Reel'));

        $this->travelTo(now('Asia/Makassar')->setDate(2026, 12, 7)->setTime(9, 30));
        $this->assertSame(0, $item->publications()->due()->count());
        $this->travel(7)->days();
        $this->assertSame(2, $item->publications()->due()->count());
    }

    public function test_scheduled_edit_rejects_collisions_invalid_media_and_changed_destinations_without_leaking_files(): void
    {
        $client = $this->scheduledReel();
        $item = $client->contentItems()->sole();
        $url = route('clients.content.update', [$client, $item]);
        $before = Storage::disk('local')->allFiles();
        $data = [
            'title' => 'Rejected', 'format' => 'reels', 'platforms' => $item->platforms,
            'slot' => '2026-12-14 09:30', 'media' => [UploadedFile::fake()->create('new.mp4', 10, 'video/mp4')],
        ];
        $this->patch($url, [...$data, 'media' => [$this->image('invalid.png')]])->assertSessionHasErrors('media.0');
        $this->patch($url, [...$data, 'cover' => $this->image('unsupported.png')])->assertSessionHasErrors('media');
        $this->patch($url, [...$data, 'platforms' => ['facebook']])->assertSessionHasErrors('platforms');
        $this->patch($url, [...$data, 'slot' => '2026-12-07 07:00'])->assertSessionHasErrors('slot');
        $this->patch($url, [...$data, 'slot' => '2026-12-08 24:30'])->assertSessionHasErrors('slot');

        $client->contentItems()->create([
            'title' => 'Other item', 'format' => 'feed', 'media' => [], 'platforms' => ['facebook'],
            'proposed_at' => '2026-12-14 01:30:00',
        ]);
        $this->patch($url, $data)->assertSessionHasErrors(['slot' => 'This time slot is already booked. Choose another one.']);
        $client->metaConnection()->update(['instagram_account_id' => '999']);
        $this->patch($url, [...$data, 'slot' => '2026-12-07 09:30'])->assertSessionHasErrors('slot');

        $this->assertSame($before, Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('video_uploads', 1);
        $this->assertSame('Original Reel', $item->refresh()->title);
        $this->assertSame('scheduled', $item->status);
        $this->assertSame('2026-12-07 01:30:00', $item->proposed_at->toDateTimeString());
        $this->assertSame(2, $item->publications()->where('available_at', '2026-12-07 01:30:00')->count());
    }

    public function test_started_publication_blocks_the_entire_scheduled_edit_even_if_the_card_is_stale(): void
    {
        $client = $this->scheduledReel();
        $item = $client->contentItems()->sole();
        $before = Storage::disk('local')->allFiles();
        $target = $item->publications()->where('platform', 'instagram')->sole();
        $target->update(['started_at' => now()]);
        $this->get(route('clients.show', $client))->assertInertia(fn (Assert $page) => $page
            ->where('agenda.days.0.slots.0.content.canEditScheduled', false));
        $data = [
            'title' => 'Too late', 'format' => 'reels', 'platforms' => $item->platforms,
            'slot' => '2026-12-14 09:30', 'media' => [UploadedFile::fake()->create('late.mp4', 10, 'video/mp4')],
        ];
        $url = route('clients.content.update', [$client, $item]);
        $this->patch($url, $data)->assertSessionHasErrors('slot');
        $this->put(route('clients.content.schedule', [$client, $item]), ['slot' => '2026-12-14 09:30'])->assertSessionHasErrors('slot');
        $target->update(['status' => 'processing']);
        $item->forceFill(['status' => 'publishing'])->save();
        $this->patch($url, $data)->assertSessionHasErrors(['slot' => 'Publishing has already started. This content can no longer be edited.']);
        $this->assertSame('Original Reel', $item->refresh()->title);
        $this->assertSame('publishing', $item->status);
        $this->assertSame('2026-12-07 01:30:00', $item->proposed_at->toDateTimeString());
        $this->assertSame(2, $item->publications()->where('available_at', '2026-12-07 01:30:00')->count());
        $this->assertSame($before, Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('video_uploads', 1);
    }

    public function test_scheduled_edit_is_scoped_to_the_client_and_cannot_overwrite_a_returned_draft(): void
    {
        $client = $this->scheduledReel();
        $item = $client->contentItems()->sole();
        $user = auth()->user();
        $other = Client::factory()->create();
        $user->assignedClients()->attach($other);
        $url = route('clients.content.update', [$client, $item]);
        $data = ['title' => 'Stale edit', 'format' => 'reels', 'platforms' => $item->platforms, 'slot' => '2026-12-07 09:30'];
        $this->patch(route('clients.content.update', [$other, $item]), $data)->assertNotFound();
        $this->actingAs(User::factory()->create())->patch($url, $data)->assertNotFound();
        $this->actingAs($user)->delete(route('clients.content.publication.destroy', [$client, $item]))->assertSessionHasNoErrors();
        $this->patch($url, [...$data, 'expected_status' => 'scheduled'])->assertSessionHasErrors('slot');
        $this->assertSame('draft', $item->refresh()->status);
        $this->assertNull($item->proposed_at);
        $this->assertSame('Original Reel', $item->title);
        $this->assertDatabaseCount('client_content_publications', 0);
    }

    private function scheduledReel(): Client
    {
        $client = $this->connectedClient();
        config(['app.url' => 'https://media.example.com']);
        $user = User::factory()->create();
        $user->assignedClients()->attach($client);
        $this->actingAs($user)->post(route('clients.content.store', $client), [
            'title' => 'Original Reel', 'format' => 'reels', 'platforms' => ['facebook', 'instagram'],
            'media' => [UploadedFile::fake()->create('original.mp4', 10, 'video/mp4')],
            'cover' => UploadedFile::fake()->createWithContent('cover.jpg', file_get_contents(resource_path('test-content/story.jpg'))),
            'music' => UploadedFile::fake()->create('track.mp3', 10, 'audio/mpeg'),
            'slot' => '2026-12-07 09:30',
        ])->assertSessionHasNoErrors();

        return $client;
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

    private function image(string $name): UploadedFile
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jXeUAAAAASUVORK5CYII=');

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }
}
