<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\PublicationTask;
use App\Models\User;
use App\Services\QStash\QStashConfiguration;
use App\Services\QStash\QStashEndpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

class QStashMixasianConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_qstash_endpoints_return_404_when_disabled_by_default(): void
    {
        config([
            'services.publish_task_driver' => 'database',
            'services.qstash.enabled' => false,
            'services.qstash.production_enabled' => false,
        ]);

        foreach (['/api/qstash/tasks', '/api/qstash/recovery', '/api/qstash/insights'] as $uri) {
            $this->postJson($uri, [])->assertNotFound();
        }
    }

    public function test_production_callback_uses_env_domain_instead_of_hardcoded_host(): void
    {
        $originalEnv = $this->app->environment();
        $this->app->detectEnvironment(fn (): string => 'production');

        try {
            config([
                'app.debug' => false,
                'app.key' => 'base64:'.base64_encode(random_bytes(32)),
                'services.publish_task_driver' => 'qstash',
                'services.qstash.enabled' => true,
                'services.qstash.production_enabled' => true,
                'services.qstash.outbox_enabled' => true,
                'services.qstash.url' => 'https://qstash-us-east-1.upstash.io',
                'services.qstash.token' => 'test-token-value',
                'services.qstash.callback_url' => 'https://custom-app.example.com/api/qstash/tasks',
                'services.qstash.current_signing_key' => str_repeat('a', 40),
                'services.qstash.next_signing_key' => str_repeat('b', 40),
                'services.qstash.max_delay_days' => 6,
                'services.qstash.connect_timeout' => 5,
                'services.qstash.request_timeout' => 10,
            ]);

            $this->assertTrue(QStashConfiguration::enabled());
            $this->assertSame([], QStashConfiguration::webhookIssues());
            $this->assertTrue(QStashConfiguration::accepts(
                Request::create('https://custom-app.example.com/api/qstash/tasks', 'POST'),
                QStashEndpoint::Tasks,
            ));
            $this->assertFalse(QStashConfiguration::accepts(
                Request::create('https://sosmed.mixasian.com/api/qstash/tasks', 'POST'),
                QStashEndpoint::Tasks,
            ));

            config(['services.qstash.callback_url' => 'https://internal.local/api/qstash/tasks']);
            $this->assertContains('QSTASH_CALLBACK_URL', QStashConfiguration::webhookIssues());

            config([
                'services.qstash.callback_url' => 'https://custom-app.example.com/api/qstash/tasks',
                'services.qstash.production_enabled' => false,
            ]);
            $this->assertFalse(QStashConfiguration::enabled());
            $this->assertContains('QSTASH_PRODUCTION_ENABLED', QStashConfiguration::activationIssues());
        } finally {
            $this->app->detectEnvironment(fn (): string => $originalEnv);
        }
    }

    public function test_due_and_confirmation_scopes_skip_publications_owned_by_active_qstash_tasks(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create();
        $item = ClientContentItem::query()->forceCreate([
            'client_id' => $client->id,
            'user_id' => $user->id,
            'format' => 'feed',
            'platforms' => ['instagram'],
            'caption' => 'Scope isolation check',
            'media' => [],
            'status' => 'scheduled',
            'proposed_at' => now()->subMinute(),
        ]);

        $secondItem = ClientContentItem::query()->forceCreate([
            'client_id' => $client->id,
            'user_id' => $user->id,
            'format' => 'feed',
            'platforms' => ['instagram'],
            'caption' => 'Scope isolation check 2',
            'media' => [],
            'status' => 'scheduled',
            'proposed_at' => now()->subMinute(),
        ]);

        $databaseOwned = $item->publications()->create([
            'platform' => 'instagram',
            'account_id' => '111111',
            'status' => 'pending',
            'delivery_method' => 'local',
            'available_at' => now()->subMinute(),
        ]);

        $qstashOwned = $secondItem->publications()->create([
            'platform' => 'instagram',
            'account_id' => '222222',
            'status' => 'pending',
            'delivery_method' => 'local',
            'available_at' => now()->subMinute(),
        ]);

        PublicationTask::query()->create([
            'id' => (string) Str::uuid7(),
            'publication_id' => $qstashOwned->id,
            'action' => 'publish',
            'provider' => 'qstash',
            'version' => 1,
            'logical_key' => 'test:qstash-owned:'.$qstashOwned->id,
            'status' => 'registered',
            'scheduled_at' => now()->subMinute(),
            'available_at' => now()->subMinute(),
        ]);

        $dueIds = ClientContentPublication::query()->due()->pluck('id')->all();
        $this->assertContains($databaseOwned->id, $dueIds);
        $this->assertNotContains($qstashOwned->id, $dueIds);

        $databaseOwned->update(['status' => 'review', 'remote_ids' => ['999'], 'started_at' => now()->subMinutes(5)]);
        $qstashOwned->update(['status' => 'review', 'remote_ids' => ['888'], 'started_at' => now()->subMinutes(5)]);

        $confirmIds = ClientContentPublication::query()->instagramConfirmationDue()->pluck('id')->all();
        $this->assertContains($databaseOwned->id, $confirmIds);
        $this->assertNotContains($qstashOwned->id, $confirmIds);
    }
}
