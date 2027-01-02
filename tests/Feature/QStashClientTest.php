<?php

namespace Tests\Feature;

use App\Services\QStash\QStashClient;
use App\Services\QStash\QStashException;
use App\Services\QStash\QStashMessage;
use Carbon\CarbonImmutable;
use DateTime;
use DateTimeZone;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class QStashClientTest extends TestCase
{
    private const API = 'https://qstash-us-east-1.upstash.io';

    private const DESTINATION = 'https://agency.example.com/api/qstash/tasks';

    private const PUBLISH = self::API.'/v2/publish/'.self::DESTINATION;

    private const CANCEL = self::API.'/v2/messages/msg_123';

    private const TASK = [
        'task_id' => '01941f38-5c74-7000-8000-000000000001',
        'action' => 'publish',
        'version' => 1,
        'publication_id' => 125,
    ];

    private QStashClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = app(QStashClient::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-30 02:00:00', 'UTC'));
    }

    private function enable(): void
    {
        config([
            'services.publish_task_driver' => 'qstash',
            'services.qstash.enabled' => true,
            'services.qstash.url' => self::API.'/',
            'services.qstash.callback_url' => self::DESTINATION,
            'services.qstash.token' => 'test-only-token',
            'services.qstash.current_signing_key' => 'fake-current',
            'services.qstash.next_signing_key' => 'fake-next',
        ]);
    }

    private function failure(callable $operation, string $reason, ?string $uncertain = null, ?int $status = null): void
    {
        try {
            $operation();
            $this->fail('Expected a QStash exception.');
        } catch (QStashException $exception) {
            $this->assertSame($reason, $exception->reason);
            $this->assertSame($uncertain, $exception->uncertainOperation);
            $this->assertSame($status, $exception->httpStatus);
            $this->assertNull($exception->getPrevious());
            foreach (['test-only-token', 'fake-current', 'fake-next'] as $secret) {
                $this->assertStringNotContainsString($secret, (string) $exception);
            }
        }
    }

    public function test_production_client_rejects_the_development_configuration(): void
    {
        Http::fake();
        $this->enable();
        $this->app->instance('env', 'production');
        $this->assertFalse($this->client->isEnabled());
        $this->failure(fn () => $this->client->cancel('msg_123'), 'configuration');
        Http::assertNothingSent();
    }

    #[TestWith(['production', 'services.qstash.production_enabled', false])]
    #[TestWith(['production', 'services.qstash.production_enabled', 'true'])]
    #[TestWith(['production', 'app.debug', true])]
    #[TestWith(['production', 'services.publish_task_driver', 'database'])]
    #[TestWith(['production', 'services.qstash.enabled', false])]
    #[TestWith(['production', 'services.qstash.token', ''])]
    #[TestWith(['production', 'services.qstash.current_signing_key', null])]
    #[TestWith(['production', 'services.qstash.next_signing_key', 'short'])]
    #[TestWith(['production', 'services.qstash.url', 'https://qstash.upstash.io.example.org'])]
    #[TestWith(['production', 'services.qstash.request_timeout', 0])]
    #[TestWith(['production', 'services.qstash.callback_url', 'http://sosmed.mixasian.com/api/qstash/tasks'])]
    #[TestWith(['production', 'services.qstash.callback_url', 'https://app.internal/api/qstash/tasks'])]
    #[TestWith(['production', 'services.qstash.callback_url', 'https://sosmed.mixasian.com/api/qstash/recovery'])]
    #[TestWith(['production', 'services.qstash.callback_url', 'https://localhost/api/qstash/tasks'])]
    #[TestWith(['production', 'services.qstash.callback_url', 'https://10.0.0.1/api/qstash/tasks'])]
    #[TestWith(['staging', 'app.debug', false])]
    public function test_production_requires_explicit_safe_configuration_and_unknown_environments_are_denied(string $environment, string $name, mixed $value): void
    {
        $this->enable();
        $this->app['env'] = $environment;
        config([
            'app.debug' => false,
            'services.qstash.production_enabled' => true,
            'services.qstash.callback_url' => 'https://sosmed.mixasian.com/api/qstash/tasks',
            'services.qstash.current_signing_key' => str_repeat('A', 32),
            'services.qstash.next_signing_key' => str_repeat('B', 32),
        ]);
        config([$name => $value]);

        $this->assertFalse($this->client->isEnabled());
        $this->failure(fn () => $this->client->publish(QStashMessage::fromArray(self::TASK)), 'configuration');
        $this->failure(fn () => $this->client->cancel('msg_123'), 'configuration');
        Http::assertNothingSent();
    }

    #[TestWith(['local'])]
    #[TestWith(['testing'])]
    public function test_development_client_does_not_require_production_opt_in(string $environment): void
    {
        $this->enable();
        $this->app['env'] = $environment;
        config(['services.qstash.production_enabled' => false, 'app.debug' => true]);
        $this->assertTrue($this->client->isEnabled());
        Http::assertNothingSent();
    }

    public function test_database_remains_the_default_without_any_credentials(): void
    {
        $this->assertSame('database', config('services.publish_task_driver'));
        $this->assertFalse(config('services.qstash.enabled'));
        $this->assertFalse(config('services.qstash.production_enabled'));
        $this->assertFalse($this->client->isEnabled());
        $this->failure(fn () => $this->client->publish(QStashMessage::fromArray(self::TASK)), 'configuration');
        $this->failure(fn () => $this->client->cancel('msg_123'), 'configuration');
        Http::assertNothingSent();
    }

    #[TestWith(['publish_task_driver', 'database'])]
    #[TestWith(['publish_task_driver', 'other'])]
    #[TestWith(['qstash.enabled', false])]
    #[TestWith(['qstash.enabled', 'false'])]
    #[TestWith(['qstash.token', ''])]
    #[TestWith(['qstash.token', "invalid\r\nInjected: true"])]
    #[TestWith(['qstash.url', null])]
    #[TestWith(['qstash.url', 'http://qstash.upstash.io'])]
    #[TestWith(['qstash.url', 'https://qstash.upstash.io.attacker.example'])]
    #[TestWith(['qstash.url', 'https://qstash.upstash.io@attacker.example'])]
    #[TestWith(['qstash.callback_url', ''])]
    #[TestWith(['qstash.callback_url', 'http://agency.example.com'])]
    #[TestWith(['qstash.callback_url', 'https://127.0.0.1/tasks'])]
    #[TestWith(['qstash.callback_url', 'https://user:pass@agency.example.com/tasks'])]
    #[TestWith(['qstash.callback_url', 'https://agency.example.com/tasks?secret=1'])]
    #[TestWith(['qstash.callback_url', 'https://qstash.upstash.io/tasks'])]
    #[TestWith(['qstash.connect_timeout', 0])]
    #[TestWith(['qstash.request_timeout', -1])]
    #[TestWith(['qstash.request_timeout', '10seconds'])]
    #[TestWith(['qstash.max_delay_days', 0])]
    public function test_invalid_configuration_never_sends_a_request(string $key, mixed $value): void
    {
        $this->enable();
        config(['services.'.$key => $value]);
        $this->assertFalse($this->client->isEnabled());
        $this->failure(fn () => $this->client->publish(QStashMessage::fromArray(self::TASK)), 'configuration');
        Http::assertNothingSent();
    }

    #[TestWith([200])]
    #[TestWith([201])]
    public function test_immediate_message_uses_only_the_configured_destination_and_task_contract(int $status): void
    {
        $this->enable();
        config(['services.qstash.connect_timeout' => 2, 'services.qstash.request_timeout' => 9]);
        $this->assertTrue($this->client->isEnabled());
        Http::fake([self::PUBLISH => function (Request $request, array $options) use ($status) {
            $this->assertSame(2, $options['connect_timeout']);
            $this->assertSame(9, $options['timeout']);
            $this->assertFalse($options['allow_redirects']);
            $this->assertTrue($options['verify'] ?? true);

            return Http::response(['messageId' => 'msg_123'], $status);
        }]);

        $message = QStashMessage::fromArray(self::TASK);
        $result = $this->client->publish($message, retries: 2);

        $this->assertSame('msg_123', $result->messageId);
        $this->assertFalse($result->deduplicated);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === self::PUBLISH
            && $request->data() === self::TASK
            && $request->hasHeader('Authorization', 'Bearer test-only-token')
            && $request->hasHeader('Content-Type', 'application/json')
            && $request->hasHeader('Upstash-Retries', '2')
            && $request->hasHeader('Upstash-Deduplication-Id', $message->deduplicationId())
            && ! $request->hasHeader('Upstash-Delay')
            && ! $request->hasHeader('Upstash-Not-Before')
            && ! $request->hasHeader('Upstash-Timeout')
            && ! $request->hasHeader('Upstash-Forward-Authorization')
            && ! $request->hasHeader('Upstash-Callback')
            && ! str_contains(json_encode($request->headers(), JSON_THROW_ON_ERROR), 'fake-'));
    }

    #[TestWith([200])]
    #[TestWith([201])]
    public function test_wita_across_the_new_year_includes_the_exact_six_day_limit_and_preserves_the_input(int $status): void
    {
        $this->enable();
        $at = new DateTime('2027-01-05 10:00:00', new DateTimeZone('Asia/Makassar'));
        Http::fake([self::PUBLISH => Http::response(['messageId' => 'msg_A', 'deduplicated' => true], $status)]);

        $result = $this->client->publishAt(QStashMessage::fromArray(self::TASK), $at);

        $this->assertTrue($result->deduplicated);
        $this->assertSame('msg_A', $result->messageId);
        $this->assertSame('2027-01-05 10:00:00 Asia/Makassar', $at->format('Y-m-d H:i:s e'));
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Upstash-Not-Before', '1799114400')
            && ! $request->hasHeader('Upstash-Delay') && $request->hasHeader('Upstash-Retries', '0'));
    }

    #[TestWith([-1, 'invalid_time'])]
    #[TestWith([0, 'invalid_time'])]
    #[TestWith([518401, 'renewal_required'])]
    public function test_unsuitable_times_never_fall_back_to_immediate_delivery(int $seconds, string $reason): void
    {
        $this->enable();
        $this->failure(fn () => $this->client->publishAt(QStashMessage::fromArray(self::TASK), now()->addSeconds($seconds)), $reason);
        Http::assertNothingSent();
    }

    public function test_deduplication_distinguishes_targets_versions_actions_and_follow_ups_at_the_same_time(): void
    {
        $this->enable();
        Http::fakeSequence(self::PUBLISH)
            ->push(['messageId' => 'msg_1'])
            ->push(['messageId' => 'msg_2']);
        $original = QStashMessage::fromArray(self::TASK);
        $other = QStashMessage::fromArray([...self::TASK, 'publication_id' => 126]);
        $this->assertSame($original->deduplicationId(), QStashMessage::fromArray(array_reverse(self::TASK))->deduplicationId());
        $ids = [$original->deduplicationId(), $other->deduplicationId()];
        foreach ([['version' => 2], ['action' => 'confirm_facebook'], ['task_id' => '01941f38-5c74-7000-8000-000000000002']] as $change) {
            $ids[] = QStashMessage::fromArray([...self::TASK, ...$change])->deduplicationId();
        }
        $this->assertCount(5, array_unique($ids));
        $at = now()->addMinute();
        $this->assertSame('msg_1', $this->client->publishAt($original, $at)->messageId);
        $this->assertSame('msg_2', $this->client->publishAt($other, $at)->messageId);
        Http::assertSentInOrder([
            fn (Request $request): bool => $request->hasHeader('Upstash-Deduplication-Id', $ids[0]),
            fn (Request $request): bool => $request->hasHeader('Upstash-Deduplication-Id', $ids[1]),
        ]);
    }

    #[TestWith(['sync_insights'])]
    #[TestWith(['recover_publication_tasks'])]
    public function test_global_tasks_do_not_require_a_publication(string $action): void
    {
        $payload = ['task_id' => self::TASK['task_id'], 'action' => $action, 'version' => 1];
        $this->assertSame($payload, QStashMessage::fromArray($payload)->toArray());
    }

    #[TestWith(['task_id', 'not-a-uuid'])]
    #[TestWith(['task_id', '00000000-0000-0000-0000-000000000000'])]
    #[TestWith(['version', 0])]
    #[TestWith(['version', '1'])]
    #[TestWith(['publication_id', null])]
    #[TestWith(['publication_id', -1])]
    #[TestWith(['action', 'App\Jobs\PublishClientContent'])]
    #[TestWith(['action', 'artisan:run'])]
    #[TestWith(['destination', 'https://attacker.example/'])]
    #[TestWith(['headers', ['Authorization' => 'test-only-token']])]
    #[TestWith(['caption', 'private'])]
    public function test_invalid_task_data_is_rejected_locally(string $field, mixed $value): void
    {
        $this->enable();
        $this->failure(fn () => $this->client->publish(QStashMessage::fromArray([...self::TASK, $field => $value])), 'invalid_payload');
        Http::assertNothingSent();
    }

    public function test_negative_delivery_retries_are_rejected_locally(): void
    {
        $this->enable();
        $this->failure(fn () => $this->client->publish(QStashMessage::fromArray(self::TASK), retries: -1), 'invalid_payload');
        Http::assertNothingSent();
    }

    public function test_custom_delay_limit_is_not_silently_truncated(): void
    {
        $this->enable();
        config(['services.qstash.max_delay_days' => 1]);
        $this->failure(fn () => $this->client->publishAt(QStashMessage::fromArray(self::TASK), now()->addDay()->addSecond()), 'renewal_required');
        Http::assertNothingSent();
    }

    #[TestWith([''])]
    #[TestWith(['not JSON'])]
    #[TestWith(['{"messageId":""}'])]
    #[TestWith(['{"messageId":"../invalid"}'])]
    #[TestWith(['{"messageId":"first","deduplicated":null}'])]
    #[TestWith(['{"messageId":"first","error":"rejected"}'])]
    #[TestWith(['[{"messageId":"first"}]'])]
    public function test_invalid_created_receipt_is_uncertain(string $body): void
    {
        $this->enable();
        Http::fake([self::PUBLISH => Http::response($body, 201)]);

        $this->failure(fn () => $this->client->publish(QStashMessage::fromArray(self::TASK)), 'invalid_response', 'registration', 201);
        Http::assertSentCount(1);
    }

    #[TestWith([201, '{"0":{"messageId":"first"}}'])]
    #[TestWith([201, '{"messageId":"first"}'])]
    #[TestWith([201, '[]'])]
    #[TestWith([201, '[{"messageId":"first"},{"messageId":"extra"}]'])]
    #[TestWith([202, '[{"messageId":"first"}]'])]
    public function test_ambiguous_batch_or_unexpected_success_status_is_uncertain(int $status, string $body): void
    {
        $this->enable();
        Http::fake([self::API.'/v2/batch' => Http::response($body, $status)]);
        $entries = ['first' => ['message' => QStashMessage::fromArray(self::TASK), 'at' => null]];

        $this->failure(fn () => $this->client->publishBatch($entries), 'invalid_response', 'registration', $status);
        Http::assertSentCount(1);
    }

    public function test_created_is_not_confirmation_of_cancellation_and_accepted_is_not_a_publish_receipt(): void
    {
        $this->enable();
        Http::fake([
            self::CANCEL => Http::response(['cancelled' => 1], 201),
            self::PUBLISH => Http::response(['messageId' => 'msg_123'], 202),
        ]);

        $this->failure(fn () => $this->client->cancel('msg_123'), 'invalid_response', 'cancellation', 201);
        $this->failure(fn () => $this->client->publish(QStashMessage::fromArray(self::TASK)), 'invalid_response', 'registration', 202);
        Http::assertSentCount(2);
    }

    public function test_confirmed_cancellation_requires_the_exact_message_delete_response(): void
    {
        $this->enable();
        Http::fake([self::CANCEL => Http::response(['cancelled' => 1], 202)]);
        $this->client->cancel('msg_123');
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE'
            && $request->url() === self::CANCEL && $request->hasHeader('Authorization', 'Bearer test-only-token'));
    }

    #[TestWith([''])]
    #[TestWith(['../messages'])]
    #[TestWith(['msg_1?token=secret'])]
    #[TestWith(['..'])]
    public function test_invalid_message_ids_are_rejected_before_cancel(string $id): void
    {
        $this->enable();
        $this->failure(fn () => $this->client->cancel($id), 'invalid_payload');
        Http::assertNothingSent();
    }

    #[TestWith([400, 'invalid_payload', false])]
    #[TestWith([401, 'authentication_failure', false])]
    #[TestWith([403, 'authorization_failure', false])]
    #[TestWith([404, 'invalid_endpoint', false])]
    #[TestWith([429, 'rate_limited', false])]
    #[TestWith([500, 'provider_unavailable', true])]
    #[TestWith([503, 'provider_unavailable', true])]
    #[TestWith([504, 'timeout', true])]
    #[TestWith([307, 'invalid_response', true])]
    public function test_provider_errors_are_sanitized_without_redirect_or_retry(int $status, string $reason, bool $uncertain): void
    {
        $this->enable();
        $logger = Log::spy();
        Http::fake([self::PUBLISH => Http::response(
            ['error' => 'test-only-token fake-current fake-next'], $status, ['Location' => 'https://attacker.example/'],
        )]);

        $this->failure(fn () => $this->client->publish(QStashMessage::fromArray(self::TASK)), $reason, $uncertain ? 'registration' : null, $status);

        Http::assertSentCount(1);
        foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency', 'log'] as $level) {
            $logger->shouldNotHaveReceived($level);
        }
    }

    #[TestWith(['{"messageId":"msg_1","error":"conflicting response"}'])]
    #[TestWith(['not JSON'])]
    #[TestWith(['{}'])]
    #[TestWith(['{"messageId":""}'])]
    #[TestWith(['{"messageId":42}'])]
    #[TestWith(['{"messageId":"../unsafe"}'])]
    #[TestWith(['{"messageId":"msg_A","deduplicated":"false"}'])]
    public function test_unverifiable_success_leaves_registration_uncertain(string $body): void
    {
        $this->enable();
        Http::fake([self::PUBLISH => Http::response($body)]);
        $this->failure(fn () => $this->client->publish(QStashMessage::fromArray(self::TASK)), 'invalid_response', 'registration', 200);
        Http::assertSentCount(1);
    }

    #[TestWith([404, 'message_not_found', 'cancellation'])]
    #[TestWith([410, 'message_unavailable', 'cancellation'])]
    #[TestWith([401, 'authentication_failure', null])]
    #[TestWith([429, 'rate_limited', null])]
    #[TestWith([503, 'provider_unavailable', 'cancellation'])]
    #[TestWith([202, 'invalid_response', 'cancellation'])]
    public function test_missing_or_unconfirmed_cancel_does_not_prove_delivery_stopped(int $status, string $reason, ?string $uncertain): void
    {
        $this->enable();
        Http::fake([self::CANCEL => Http::response(['cancelled' => 0], $status)]);
        $this->failure(fn () => $this->client->cancel('msg_123'), $reason, $uncertain, $status);
        Http::assertSentCount(1);
    }

    #[TestWith(['registration', 'connection_failure', 'Connection reset'])]
    #[TestWith(['registration', 'timeout', 'cURL error 28: Operation timed out'])]
    #[TestWith(['cancellation', 'timeout', 'Request timeout'])]
    #[TestWith(['cancellation', 'connection_failure', 'Connection reset'])]
    public function test_lost_responses_are_uncertain_and_never_retried(string $operation, string $reason, string $failure): void
    {
        $this->enable();
        $attempts = 0;
        $url = $operation === 'registration' ? self::PUBLISH : self::CANCEL;
        Http::fake([$url => function (Request $request) use (&$attempts, $failure) {
            $attempts++;

            return Http::failedConnection($failure.' test-only-token')($request);
        }]);

        $this->failure(fn () => $operation === 'registration'
            ? $this->client->publish(QStashMessage::fromArray(self::TASK))
            : $this->client->cancel('msg_123'), $reason, $operation);
        $this->assertSame(1, $attempts);
    }
}
