<?php

namespace Tests\Feature;

use App\Jobs\PublishClientContent;
use App\Models\Client;
use App\Models\User;
use App\Services\QStash\QStashClient;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class QStashIsolationTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://media.example.com',
            'services.publish_task_driver' => 'qstash',
            'services.qstash.enabled' => true,
            'services.qstash.url' => 'https://qstash.upstash.io',
            'services.qstash.callback_url' => 'https://agency.example.com/api/qstash/tasks',
            'services.qstash.token' => 'test-only-token',
        ]);
        $this->assertTrue(app(QStashClient::class)->isEnabled());
    }

    public function test_transport_does_not_replace_the_database_queue_or_scheduled_commands(): void
    {
        $this->assertSame('database', config('queue.connections.database.driver'));
        $this->assertSame('sync', config('queue.default'));
        $events = collect(Schedule::events());
        foreach (['content:publish-due' => '* * * * *', 'content:confirm-instagram' => '*/2 * * * *', 'content:sync-insights' => '*/15 * * * *'] as $name => $expression) {
            $event = $events->sole(fn ($event): bool => str_contains((string) $event->command, $name));
            $this->assertSame($expression, $event->expression);
        }
        Http::assertNothingSent();
    }

    #[TestWith(['single'])]
    #[TestWith(['bulk'])]
    public function test_scheduling_still_uses_the_existing_publication_targets_and_queue(string $source): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-05 08:00', 'Asia/Makassar'));
        // The legacy scheduling contract applies to the database driver even with provider credentials present.
        config(['services.publish_task_driver' => 'database']);
        Queue::fake();
        Storage::fake('local');
        config([
            'services.meta.app_id' => '100', 'services.meta.config_id' => '200',
            'services.meta.app_secret' => 'test', 'services.meta.graph_version' => 'v27.0',
            'services.meta.media_base_url' => 'https://media.example.com',
            'services.meta.facebook_schedule_feed' => true,
        ]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $client = Client::factory()->create();
        $client->metaConnection()->create([
            'facebook_page_id' => '120', 'facebook_page_name' => 'Page',
            'instagram_account_id' => '230', 'instagram_username' => 'profile',
            'access_token' => 'fake', 'checked_at' => now(), 'needs_reconnect' => false,
        ]);
        $bytes = file_get_contents(resource_path('test-content/feed.jpg'));
        $this->assertIsString($bytes);
        $photo = UploadedFile::fake()->createWithContent('post.jpg', $bytes);
        $row = ['format' => 'feed', 'slot' => '2027-01-05 10:00', 'platforms' => ['facebook', 'instagram']];
        $route = route($source === 'bulk' ? 'clients.bulk-schedule.store' : 'clients.content.store', $client);
        $payload = $source === 'bulk'
            ? ['items' => [[...$row, 'media' => [0]]], 'uploads' => [$photo]]
            : [...$row, 'media' => [$photo]];

        $this->post($route, $payload)->assertRedirect()->assertSessionHasNoErrors();

        $item = $client->contentItems()->sole();
        $this->assertSame('scheduled', $item->status);
        $this->assertSame(['facebook' => 'facebook', 'instagram' => 'local'], $item->publications()->orderBy('platform')->pluck('delivery_method', 'platform')->all());
        Queue::assertPushedOn('content-publishing', PublishClientContent::class);
        Queue::assertPushed(PublishClientContent::class, 1);
        $this->assertDatabaseCount('publication_tasks', 0);
        Http::assertNothingSent();
    }
}
