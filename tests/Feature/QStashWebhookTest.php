<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\PublicationTask;
use App\PublicationTaskStatus as Status;
use App\Services\PublicationTaskManager;
use App\Services\QStash\QStashException;
use App\Services\QStash\QStashExecutionHandler;
use App\Services\QStash\QStashPublishResult;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class QStashWebhookTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const URL = 'https://agency.example.com/api/qstash/tasks';

    private const CURRENT = 'testing-only-current-key-0123456789abcdef';

    private const NEXT = 'testing-only-next-key-0123456789abcdef';

    private const BODY = '{"task_id":"01941f38-5c74-7000-8000-000000000001","action":"publish","version":1,"publication_id":125}';

    private PublicationTaskManager $tasks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tasks = app(PublicationTaskManager::class);
        $this->freezeTime();
        Queue::fake();
    }

    protected function tearDown(): void
    {
        try {
            Http::assertNothingSent();
            Queue::assertNothingPushed();
        } finally {
            parent::tearDown();
        }
    }

    private function enable(): void
    {
        config([
            'services.publish_task_driver' => 'qstash',
            'services.qstash.enabled' => true,
            'services.qstash.current_signing_key' => self::CURRENT,
            'services.qstash.next_signing_key' => self::NEXT,
            'services.qstash.callback_url' => self::URL,
            'services.qstash.token' => null,
        ]);
    }

    /** @param array<string, mixed> $claims */
    private function sign(string $body, string $key = self::CURRENT, array $claims = [], string $algorithm = 'HS256'): string
    {
        return JWT::encode([
            'iss' => 'Upstash', 'sub' => self::URL, 'nbf' => time() - 5, 'exp' => time() + 60,
            'body' => strtr(base64_encode(hash('sha256', $body, true)), '+/', '-_'),
            ...$claims,
        ], $key, $algorithm);
    }

    private function sendBody(string $body, ?string $signature = null, string $type = 'application/json'): TestResponse
    {
        return $this->call('POST', self::URL, server: [
            'CONTENT_TYPE' => $type,
            'HTTP_UPSTASH_SIGNATURE' => $signature ?? $this->sign($body),
        ], content: $body);
    }

    private function createTask(string $action = 'publish', int $delay = 0): PublicationTask
    {
        $client = Client::factory()->create();
        $client->metaConnection()->create([
            'facebook_page_id' => '123', 'facebook_page_name' => 'Test page',
            'instagram_account_id' => '123', 'instagram_username' => 'test',
            'access_token' => 'fake', 'checked_at' => now(), 'needs_reconnect' => false,
        ]);
        $item = $client->contentItems()->create([
            'media' => [['path' => 'private.mp4', 'name' => 'clip.mp4', 'mime' => 'video/mp4']],
            'format' => 'reels', 'platforms' => ['instagram', 'facebook'], 'proposed_at' => now()->subMinute(),
        ]);
        $item->forceFill(['status' => 'scheduled'])->save();
        $publication = $item->publications()->create([
            'platform' => str_contains($action, 'facebook') ? 'facebook' : 'instagram',
            'account_id' => '123', 'delivery_method' => 'local', 'status' => 'pending', 'available_at' => now()->subMinute(),
        ]);

        if ($action === 'confirm_instagram') {
            $publication->update(['status' => 'review', 'remote_ids' => ['123456']]);
        }
        if (in_array($action, ['confirm_facebook', 'apply_facebook_cover'], true)) {
            $publication->update(['facebook_schedule_id' => '123456', 'remote_ids' => ['123456']]);
        }

        return $this->tasks->create($publication->id, $action, now()->addSeconds($delay));
    }

    private function complete(PublicationTask $task): Status
    {
        $this->assertTrue($this->tasks->complete($task->id, $task->lock_token));

        return Status::Completed;
    }

    private function register(PublicationTask $task): string
    {
        $lease = $this->tasks->claimRegistration($task->id);
        $this->assertNotNull($lease?->lock_token);
        $this->assertTrue($this->tasks->registered($task->id, $lease->lock_token, new QStashPublishResult('msg_'.$task->id, false)));

        return json_encode($task->message()->toArray(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    }

    #[TestWith(['recovery'])]
    #[TestWith(['insights'])]
    public function test_recurring_callbacks_reject_other_methods_without_a_debug_trace(string $endpoint): void
    {
        config(['app.debug' => true]);
        $this->get('/api/qstash/'.$endpoint)->assertMethodNotAllowed()
            ->assertExactJson(['message' => 'Request rejected.'])->assertHeaderMissing('Set-Cookie');
    }

    public function test_production_cannot_consume_a_signed_task_without_opt_in(): void
    {
        $this->enable();
        $this->app['env'] = 'production';
        $url = 'https://sosmed.mixasian.com/api/qstash/tasks';
        config(['app.debug' => false, 'services.qstash.production_enabled' => false,
            'services.qstash.url' => 'https://qstash.upstash.io', 'services.qstash.token' => 'test-token',
            'services.qstash.outbox_enabled' => true, 'services.qstash.callback_url' => $url]);
        DB::enableQueryLog();
        $this->call('POST', $url, server: ['CONTENT_TYPE' => 'application/json',
            'HTTP_UPSTASH_SIGNATURE' => $this->sign(self::BODY, claims: ['sub' => $url])], content: self::BODY)->assertNotFound();
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_default_returns_404_without_session_or_queries(): void
    {
        $this->assertSame('/api/qstash/tasks', route('qstash.tasks.receive', absolute: false));
        DB::enableQueryLog();

        $this->post('/api/qstash/tasks')->assertNotFound()->assertExactJson(['message' => 'Not found.'])
            ->assertHeaderMissing('Set-Cookie');

        $this->assertSame([], DB::getQueryLog());
    }

    #[TestWith(['GET'])]
    #[TestWith(['PUT'])]
    #[TestWith(['DELETE'])]
    public function test_other_methods_return_405_json(string $method): void
    {
        $this->enable();

        config(['app.debug' => true]);
        $this->call($method, self::URL)->assertMethodNotAllowed()->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Request rejected.']);
    }

    #[TestWith(['services.publish_task_driver', 'database'])]
    #[TestWith(['services.qstash.enabled', false])]
    public function test_both_flags_are_required_even_with_a_signed_request(string $key, mixed $value): void
    {
        $this->enable();
        config([$key => $value]);
        DB::enableQueryLog();

        $this->sendBody(self::BODY)->assertNotFound();

        $this->assertSame([], DB::getQueryLog());
    }

    #[TestWith(['current_signing_key', ''])]
    #[TestWith(['next_signing_key', null])]
    #[TestWith(['callback_url', ''])]
    #[TestWith(['callback_url', 'http://agency.example.com/api/qstash/tasks'])]
    #[TestWith(['callback_url', 'https://agency.example.com/other'])]
    #[TestWith(['token', self::CURRENT])]
    public function test_incomplete_or_unsafe_configuration_returns_503_without_leaking_credentials(string $key, mixed $value): void
    {
        $this->enable();
        config(['services.qstash.'.$key => $value]);
        Log::spy();
        DB::enableQueryLog();

        $this->sendBody(self::BODY)->assertServiceUnavailable()->assertExactJson(['message' => 'Task unavailable.']);

        Log::shouldHaveReceived('error')->once()->with('QStash webhook configuration unavailable.');
        $this->assertSame([], DB::getQueryLog());
    }

    #[TestWith(['missing'])]
    #[TestWith(['wrong key'])]
    #[TestWith(['malformed'])]
    #[TestWith(['expired'])]
    #[TestWith(['future'])]
    #[TestWith(['missing exp'])]
    #[TestWith(['missing nbf'])]
    #[TestWith(['issuer'])]
    #[TestWith(['subject'])]
    #[TestWith(['different callback'])]
    #[TestWith(['body changed'])]
    #[TestWith(['missing body'])]
    #[TestWith(['algorithm'])]
    #[TestWith(['unsigned'])]
    public function test_invalid_signature_returns_401_before_any_task_query(string $case): void
    {
        $this->enable();
        $this->mock(QStashExecutionHandler::class)->shouldNotReceive('handle');
        $body = $this->register($this->createTask());
        if ($case === 'algorithm') {
            config(['services.qstash.current_signing_key' => str_repeat('A', 64)]);
        }
        $signature = match ($case) {
            'missing' => '',
            'wrong key' => $this->sign($body, str_repeat('X', 32)),
            'malformed' => 'not-a-jwt',
            'expired' => $this->sign($body, claims: ['exp' => time() - 1]),
            'future' => $this->sign($body, claims: ['nbf' => time() + 30]),
            'missing exp' => $this->sign($body, claims: ['exp' => null]),
            'missing nbf' => $this->sign($body, claims: ['nbf' => null]),
            'issuer' => $this->sign($body, claims: ['iss' => 'Someone']),
            'subject' => $this->sign($body, claims: ['sub' => self::URL.'/other']),
            'different callback' => $this->sign($body),
            'body changed' => $this->sign($body.' '),
            'missing body' => $this->sign($body, claims: ['body' => null]),
            'algorithm' => $this->sign($body, str_repeat('A', 64), algorithm: 'HS512'),
            'unsigned' => 'eyJhbGciOiJub25lIn0.e30.',
        };
        if ($case === 'different callback') {
            config(['services.qstash.callback_url' => 'https://another.example.com/api/qstash/tasks']);
        }
        DB::enableQueryLog();

        $this->sendBody($body, $signature)->assertUnauthorized()->assertExactJson(['message' => 'Invalid signature.']);

        $this->assertSame([], DB::getQueryLog());
    }

    #[TestWith([''])]
    #[TestWith(['{'])]
    #[TestWith(['[]'])]
    #[TestWith(['{}'])]
    #[TestWith(['null'])]
    #[TestWith(['{"task_id":"bad","action":"publish","version":1,"publication_id":125}'])]
    #[TestWith(['{"action":"phpinfo"}'])]
    #[TestWith(['{"publication_id":0}'])]
    #[TestWith(['{"version":"1"}'])]
    #[TestWith(['{"version":0}'])]
    #[TestWith(['{"caption":"secret"}'])]
    #[TestWith(['{"url":"https://example.org"}'])]
    #[TestWith(['{"publication_id":null}'])]
    public function test_signed_invalid_payload_returns_non_retryable_489(string $input): void
    {
        $this->enable();
        $this->mock(QStashExecutionHandler::class)->shouldNotReceive('handle');
        $body = str_starts_with($input, '{"')
            ? json_encode(array_replace(json_decode(self::BODY, true), json_decode($input, true)), JSON_THROW_ON_ERROR)
            : $input;
        DB::enableQueryLog();

        $this->sendBody($body)->assertStatus(489)->assertHeader('Upstash-NonRetryable-Error', 'true');

        $this->assertSame([], DB::getQueryLog());
    }

    public function test_file_upload_format_is_rejected_even_with_a_valid_body(): void
    {
        $this->enable();

        $this->sendBody(self::BODY, type: 'multipart/form-data')->assertStatus(489);
    }

    public function test_oversized_payload_returns_413_before_querying(): void
    {
        $this->enable();
        DB::enableQueryLog();

        $this->sendBody(str_repeat(' ', 4097))->assertStatus(413);

        $this->assertSame([], DB::getQueryLog());
    }

    public function test_missing_task_returns_503_without_claiming_success(): void
    {
        $this->enable();
        $this->mock(QStashExecutionHandler::class)->shouldNotReceive('handle');

        $this->sendBody(self::BODY)->assertServiceUnavailable();
    }

    public function test_database_failure_returns_503_and_logs_only_a_safe_category(): void
    {
        $this->enable();
        $task = $this->createTask();
        $body = $this->register($task);
        $this->mock(QStashExecutionHandler::class)->shouldNotReceive('handle');
        Log::spy();
        DB::connection()->beforeExecuting(static function (string $query): void {
            if (str_contains($query, 'publication_tasks')) {
                throw new RuntimeException('private database information');
            }
        });

        $this->sendBody($body)->assertServiceUnavailable()->assertExactJson(['message' => 'Task unavailable.']);

        Log::shouldHaveReceived('error')->once()->with('QStash webhook processing failed.');
    }

    public function test_cancellation_between_inspection_and_atomic_claim_prevents_execution(): void
    {
        $this->enable();
        $task = $this->createTask();
        $body = $this->register($task);
        $handler = $this->mock(QStashExecutionHandler::class);
        $handler->shouldReceive('supports')->once()->andReturnUsing(fn (): bool => $this->tasks->cancel($task->id));
        $handler->shouldNotReceive('handle');

        $this->sendBody($body)->assertServiceUnavailable();
        $this->sendBody($body)->assertOk();

        $this->assertSame(Status::Cancelled, $task->refresh()->status);
        $this->assertSame(0, $task->execution_attempts);
    }

    public function test_a_failed_task_returns_489_without_restarting(): void
    {
        $this->enable();
        $task = $this->createTask();
        $body = $this->register($task);
        $lease = $this->tasks->claimExecution($task->message());
        $this->assertNotNull($lease?->lock_token);
        $this->assertTrue($this->tasks->executionFailed($task->id, $lease->lock_token, false));
        $this->mock(QStashExecutionHandler::class)->shouldNotReceive('handle');

        $this->sendBody($body)->assertStatus(489)->assertHeader('Upstash-NonRetryable-Error', 'true');

        $this->assertSame(Status::Failed, $task->refresh()->status);
        $this->assertSame(1, $task->execution_attempts);
    }

    public function test_a_missing_signature_returns_401_without_queries_or_redirects(): void
    {
        $this->enable();
        DB::enableQueryLog();

        $this->postJson(self::URL, [])->assertUnauthorized()->assertHeaderMissing('Location');

        $this->assertSame([], DB::getQueryLog());
    }

    public function test_without_a_production_handler_a_valid_request_returns_503_without_claiming_a_lease(): void
    {
        $this->app->offsetUnset(QStashExecutionHandler::class);
        $this->enable();
        $task = $this->createTask();
        $body = $this->register($task);

        $this->sendBody($body)->assertServiceUnavailable()->assertHeaderMissing('Set-Cookie');

        $this->assertSame(Status::Registered, $task->refresh()->status);
        $this->assertNull($task->lock_token);
        $this->assertSame(0, $task->execution_attempts);
    }

    #[TestWith(['publish', self::CURRENT])]
    #[TestWith(['publish', self::NEXT])]
    #[TestWith(['confirm_instagram', self::CURRENT])]
    #[TestWith(['confirm_facebook', self::CURRENT])]
    #[TestWith(['apply_facebook_cover', self::CURRENT])]
    #[TestWith(['renew_schedule', self::CURRENT])]
    public function test_signed_delivery_runs_a_supported_handler_once_across_replays(string $action, string $key): void
    {
        $this->enable();
        $task = $this->createTask($action);
        $body = $this->register($task);
        $signature = $this->sign($body, $key, ['body' => JWT::urlsafeB64Encode(hash('sha256', $body, true))]);
        $handler = $this->mock(QStashExecutionHandler::class);
        $handler->shouldReceive('supports')->once()->with($action)->andReturnTrue();
        $handler->shouldReceive('handle')->once()->withArgs(fn (PublicationTask $claimed): bool => $claimed->is($task) && $claimed->status === Status::Processing && $claimed->lock_token !== null)->andReturnUsing($this->complete(...));

        $this->sendBody($body, $signature)->assertOk();
        $this->sendBody($body, $signature)->assertOk();

        $this->assertSame(Status::Completed, $task->refresh()->status);
        $this->assertSame(1, $task->execution_attempts);
        $this->assertNull($task->lock_token);
    }

    #[TestWith(['sync_insights'])]
    #[TestWith(['recover_publication_tasks'])]
    public function test_global_tasks_do_not_require_a_publication(string $action): void
    {
        $this->enable();
        $task = $this->tasks->createGlobal($action, 'today', now());
        $body = $this->register($task);
        $handler = $this->mock(QStashExecutionHandler::class);
        $handler->shouldReceive('supports')->with($action)->andReturnTrue();
        $handler->shouldReceive('handle')->once()->andReturnUsing($this->complete(...));

        $this->sendBody($body)->assertOk();

        $this->assertSame(Status::Completed, $task->refresh()->status);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_signed_delivery_can_resolve_a_lost_or_outstanding_registration(bool $lost): void
    {
        $this->enable();
        $task = $this->createTask();
        $lease = $this->tasks->claimRegistration($task->id);
        $this->assertNotNull($lease?->lock_token);
        if ($lost) {
            $this->tasks->registrationFailed($task->id, $lease->lock_token,
                new QStashException('timeout', 'Timeout', uncertainOperation: 'registration'));
        }
        $handler = $this->mock(QStashExecutionHandler::class);
        $handler->shouldReceive('supports')->andReturnTrue();
        $handler->shouldReceive('handle')->once()->andReturnUsing($this->complete(...));

        $this->sendBody(json_encode($task->message()->toArray(), JSON_THROW_ON_ERROR))->assertOk();

        $this->assertSame(Status::Completed, $task->refresh()->status);
        $this->assertSame(1, $task->execution_attempts);
    }

    #[TestWith(['action', 'renew_schedule'])]
    #[TestWith(['version', 2])]
    #[TestWith(['publication_id', 9999])]
    #[TestWith(['provider', 'other'])]
    public function test_mismatched_task_returns_489_and_preserves_registration(string $key, mixed $value): void
    {
        $this->enable();
        $task = $this->createTask();
        $this->register($task);
        $payload = $task->message()->toArray();
        if ($key === 'provider') {
            $task->refresh()->forceFill(['provider' => $value])->save();
        } else {
            $payload[$key] = $value;
        }
        $this->mock(QStashExecutionHandler::class)->shouldNotReceive('handle');

        $this->sendBody(json_encode($payload, JSON_THROW_ON_ERROR))->assertStatus(489)
            ->assertHeader('Upstash-NonRetryable-Error', 'true');

        $this->assertSame(Status::Registered, $task->refresh()->status);
    }

    #[TestWith(['cancel'])]
    #[TestWith(['reschedule'])]
    #[TestWith(['delete'])]
    public function test_retired_delivery_is_acknowledged_without_execution(string $change): void
    {
        $this->enable();
        $task = $this->createTask();
        $body = $this->register($task);
        match ($change) {
            'cancel' => $this->tasks->cancel($task->id),
            'reschedule' => $this->tasks->reschedule($task->publication_id, 1, now()->addDay()),
            'delete' => $task->publication()->delete(),
        };
        $this->mock(QStashExecutionHandler::class)->shouldNotReceive('handle');

        $this->sendBody($body)->assertOk();

        $this->assertSame(0, PublicationTask::query()->sum('execution_attempts'));
    }

    #[TestWith(['early'])]
    #[TestWith(['draft'])]
    #[TestWith(['cancelled'])]
    #[TestWith(['moved'])]
    #[TestWith(['published'])]
    #[TestWith(['unsupported'])]
    public function test_unavailable_work_returns_503_and_retains_no_execution_lease(string $reason): void
    {
        $this->enable();
        $task = $this->createTask(delay: $reason === 'early' ? 60 : 0);
        $body = $this->register($task);
        $publication = $task->publication()->firstOrFail();
        match ($reason) {
            'draft' => $publication->contentItem()->update(['status' => 'draft']),
            'cancelled', 'published' => $publication->update(['status' => $reason]),
            'moved' => $publication->contentItem()->update(['proposed_at' => now()->addDay()]),
            default => null,
        };
        $handler = $this->mock(QStashExecutionHandler::class);
        $handler->shouldReceive('supports')->andReturn($reason !== 'unsupported');
        $handler->shouldNotReceive('handle');

        $this->sendBody($body)->assertServiceUnavailable();

        $this->assertSame(Status::Registered, $task->refresh()->status);
        $this->assertNull($task->lock_token);
        $this->assertSame(0, $task->execution_attempts);
    }

    #[TestWith([0])]
    #[TestWith([61])]
    public function test_processing_or_expired_leases_are_not_reclaimed_by_replay(int $elapsed): void
    {
        $this->enable();
        $task = $this->createTask();
        $body = $this->register($task);
        $claim = $this->tasks->claimExecution($task->message());
        $this->assertNotNull($claim?->lock_token);
        $this->travel($elapsed)->seconds();
        $this->mock(QStashExecutionHandler::class)->shouldNotReceive('handle');

        $this->sendBody($body)->assertServiceUnavailable();

        $this->assertSame($claim->lock_token, $task->refresh()->lock_token);
        $this->assertSame(1, $task->execution_attempts);
    }

    public function test_handler_error_is_uncertain_and_cannot_be_replayed_or_leak_secrets(): void
    {
        $this->enable();
        $task = $this->createTask();
        $body = $this->register($task);
        $signature = $this->sign($body);
        $secrets = [$signature, self::CURRENT, self::NEXT, $body, 'test-only-api-token'];
        config(['services.qstash.token' => 'test-only-api-token']);
        $logs = [];
        Log::listen(function (MessageLogged $event) use (&$logs): void {
            $logs[] = [$event->message, $event->context];
        });
        $handler = $this->mock(QStashExecutionHandler::class);
        $handler->shouldReceive('supports')->once()->andReturnTrue();
        $handler->shouldReceive('handle')->once()->andThrow(new RuntimeException(implode(' ', $secrets)));

        $response = $this->sendBody($body, $signature)->assertServiceUnavailable();
        $this->sendBody($body, $signature)->assertServiceUnavailable();

        $this->assertSame(Status::ExecutionUncertain, $task->refresh()->status);
        $this->assertSame(1, $task->execution_attempts);
        $this->assertNull($task->lock_token);
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, serialize($logs).$response->getContent().$task->last_error);
        }
    }
}
