<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

trait CreatesPublicationFixtures
{
    /** @param list<string> $platforms
     * @param  list<string>  $media
     * @return array{Client, ClientContentItem}
     */
    private function draftForPublishing(array $platforms, string $format = 'feed', array $media = ['image/jpeg']): array
    {
        Storage::fake('local');
        config([
            'services.meta.app_id' => '100',
            'services.meta.config_id' => '200',
            'services.meta.app_secret' => 'test-secret',
            'services.meta.graph_version' => 'v27.0',
            'app.url' => 'https://media.example.com',
            'queue.default' => 'sync',
            'inertia.ssr.enabled' => false,
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 09:00', 'Asia/Makassar'));
        $client = Client::factory()->create();
        $client->metaConnection()->create([
            'facebook_page_id' => '120',
            'facebook_page_name' => 'Test Page',
            'instagram_account_id' => '230',
            'instagram_username' => 'test_profile',
            'access_token' => 'test-page-token',
            'checked_at' => now(),
            'needs_reconnect' => false,
        ]);
        $user = User::factory()->create();
        $user->assignedClients()->attach($client);
        $this->actingAs($user);
        $item = $client->contentItems()->create([
            'user_id' => $user->id,
            'title' => 'Scheduled content',
            'format' => $format,
            'caption' => 'Scheduled caption',
            'platforms' => $platforms,
            'media' => array_map(fn (string $mime, int $index): array => $this->mediaFile((string) $index, $mime), $media, array_keys($media)),
            'proposed_at' => CarbonImmutable::parse('2026-12-14 09:30', 'Asia/Makassar')->utc(),
        ]);

        return [$client, $item];
    }

    /** @return array{path: string, name: string, mime: string} */
    private function mediaFile(string $stem, string $mime): array
    {
        $extension = match ($mime) {
            'video/mp4' => 'mp4',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
        $name = "$stem.$extension";
        $path = "client-content/test/$name";
        Storage::disk('local')->put($path, 'Test media bytes');

        return ['path' => $path, 'name' => $name, 'mime' => $mime];
    }

    private function schedulePublication(Client $client, ClientContentItem $item): void
    {
        $this->post(route('clients.content.publication.store', [$client, $item]))
            ->assertRedirect(route('clients.show', ['client' => $client, 'tab' => 'content']))
            ->assertSessionHasNoErrors();
    }
}
