<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\PublicationTask;
use App\PublicationTaskStatus as Status;
use App\Services\PublicationTaskManager;
use App\Services\QStash\QStashException;
use App\Services\QStash\QStashMessage;
use App\Services\QStash\QStashPublishResult;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class PublicationTaskManagerTest extends TestCase
{
    use LazilyRefreshDatabase;

    private PublicationTaskManager $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-04 23:00:00', 'UTC'));
        $this->manager = app(PublicationTaskManager::class);
    }

    private function target(?ClientContentItem $item = null, string $platform = 'instagram'): ClientContentPublication
    {
        $item ??= Client::factory()->create()->contentItems()->create([
            'format' => 'feed', 'platforms' => ['instagram', 'facebook'], 'caption' => 'Private caption',
            'media' => [['path' => 'private.jpg', 'name' => 'post.jpg', 'mime' => 'image/jpeg']],
            'proposed_at' => now()->addHour(),
        ]);

        return $item->publications()->create([
            'platform' => $platform, 'status' => 'pending', 'account_id' => '123', 'available_at' => now()->addHour(),
        ]);
    }

    private function pending(): PublicationTask
    {
        return $this->manager->create($this->target()->id, 'publish', now());
    }

    private function register(PublicationTask $task, string $messageId = 'msg_1'): void
    {
        $token = $this->manager->claimRegistration($task->id)?->lock_token;
        $this->assertNotNull($token);
        $this->assertTrue($this->manager->registered($task->id, $token, new QStashPublishResult($messageId, false)));
    }

    public function test_migration_preserves_existing_publications_and_indexes_only_task_identity(): void
    {
        $target = $this->target();
        $before = $target->refresh()->getAttributes();
        $migration = require database_path('migrations/2026_12_30_163005_create_publication_tasks_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('publication_tasks'));
        $this->assertSame($before, $target->refresh()->getAttributes());
        $migration->up();
        $this->assertSame($before, $target->refresh()->getAttributes());
        $this->assertDatabaseCount('publication_tasks', 0);
        $this->assertTrue(Schema::hasIndex('publication_tasks', ['id'], 'primary'));
        $this->assertTrue(Schema::hasIndex('publication_tasks', ['logical_key'], 'unique'));
        $this->assertTrue(Schema::hasIndex('publication_tasks', ['provider', 'provider_message_id'], 'unique'));
        $this->assertTrue(Schema::hasIndex('publication_tasks', ['publication_id', 'version', 'status']));
        $this->assertTrue(Schema::hasIndex('publication_tasks', ['status', 'available_at']));
        $this->assertTrue(Schema::hasIndex('publication_tasks', ['status', 'locked_until']));
        $this->assertTrue(Schema::hasForeignKey('publication_tasks', ['publication_id']));
        $foreign = Schema::getForeignKeys('publication_tasks')[0];
        $this->assertSame('client_content_publications', $foreign['foreign_table']);
        $this->assertSame('set null', strtolower($foreign['on_delete'] ?? ''));
    }

    public function test_work_is_atomic_with_the_callers_transaction_and_never_dispatches(): void
    {
        try {
            DB::transaction(function (): void {
                $this->pending();
                $this->assertDatabaseCount('publication_tasks', 1);
                Http::assertNothingSent();
                throw new RuntimeException('abort caller');
            });
        } catch (RuntimeException $error) {
            $this->assertSame('abort caller', $error->getMessage());
        }

        $this->assertDatabaseCount('publication_tasks', 0);
        $this->assertDatabaseCount('client_content_publications', 0);
        $this->assertDatabaseCount('client_content_items', 0);
        $task = DB::transaction(fn () => $this->pending());
        $this->assertDatabaseHas('publication_tasks', ['id' => $task->id, 'status' => 'pending']);
        $this->assertSame('pending', $task->publication()->sole()->status);
        Http::assertNothingSent();
    }

    public function test_tasks_are_per_publication_and_step_with_utc_times_and_minimal_messages(): void
    {
        $ig = $this->target();
        $item = $ig->contentItem()->sole();
        $fb = $this->target($item, 'facebook');
        $another = $this->target($item->client()->sole()->contentItems()->create([
            'format' => 'feed', 'platforms' => ['instagram'], 'media' => [], 'proposed_at' => $item->proposed_at,
        ]));
        $at = CarbonImmutable::parse('2027-01-05 10:00', 'Asia/Makassar');
        $first = $this->manager->create($ig->id, 'publish', $at);
        $same = $this->manager->create($ig->id, 'publish', $at->utc());
        $this->assertSame($first->id, $same->id);
        $this->assertTrue(Str::isUuid($same->id));
        $this->assertSame('2027-01-05 02:00:00', $first->getRawOriginal('scheduled_at'));
        $this->assertSame('qstash', $first->provider);
        $this->assertSame([
            'task_id' => $first->id, 'action' => 'publish', 'version' => 1, 'publication_id' => $ig->id,
        ], $first->message()->toArray());
        $this->assertSame($first->message()->deduplicationId(), $same->message()->deduplicationId());
        $other = $this->manager->create($fb->id, 'publish', $at);
        $this->assertNotSame($first->message()->deduplicationId(), $other->message()->deduplicationId());
        $this->manager->create($another->id, 'publish', $at);
        foreach (['poll-1', 'poll-2', 'poll-2'] as $step) {
            $this->manager->create($ig->id, 'confirm_instagram', $at, step: $step);
        }
        $this->assertSame(3, $ig->tasks()->count());
        $this->assertSame(5, PublicationTask::query()->readyForRegistration()->count());
        Http::assertNothingSent();
    }

    public function test_global_occurrences_have_real_uniqueness_even_with_null_foreign_keys(): void
    {
        $global = $this->manager->createGlobal('sync_insights', 'window-1', now());
        $again = $this->manager->createGlobal('sync_insights', 'window-1', now());
        $this->assertSame($global->id, $again->id);
        $this->assertArrayNotHasKey('publication_id', $global->message()->toArray());
        $this->manager->createGlobal('sync_insights', 'window-2', now());
        $this->manager->createGlobal('recover_publication_tasks', 'window-1', now());
        $this->assertDatabaseCount('publication_tasks', 3);
        $this->assertSame(0, PublicationTask::query()->orphaned()->count());
        $this->register($global);
        $this->assertNotNull($this->manager->claimExecution($global->message()));
        $this->expectException(UniqueConstraintViolationException::class);
        $global->replicate()->save();
    }

    #[TestWith(['App\Jobs\PublishClientContent', false])]
    #[TestWith(['sync_insights', false])]
    #[TestWith(['publish', true])]
    public function test_invalid_action_or_target_is_rejected(string $action, bool $global): void
    {
        $this->expectException(QStashException::class);
        if ($global) {
            $this->manager->createGlobal($action, 'job', now());
        } else {
            $this->manager->create($this->target()->id, $action, now());
        }
    }

    public function test_nonexistent_publication_cannot_be_scheduled(): void
    {
        $this->expectException(ModelNotFoundException::class);
        $this->manager->create(999, 'publish', now());
    }

    public function test_invalid_initial_revision_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->manager->create($this->target()->id, 'publish', now(), 0);
    }

    public function test_only_one_registration_and_one_due_execution_can_be_claimed(): void
    {
        $target = $this->target();
        $task = $this->manager->create($target->id, 'publish', now()->addHour());
        $this->assertNull($this->manager->claimExecution($task->message()));
        $claim = $this->manager->claimRegistration($task->id);
        $this->assertNotNull($claim);
        $this->assertSame(Status::Registering, $claim->status);
        $this->assertNotNull($claim->lock_token);
        $this->assertNull($this->manager->claimRegistration($task->id));
        $result = new QStashPublishResult('msg_42', true);
        $this->assertFalse($this->manager->registered($task->id, 'wrong', $result));
        $this->assertTrue($this->manager->registered($task->id, $claim->lock_token, $result));
        $this->assertFalse($this->manager->registered($task->id, $claim->lock_token, $result));
        $this->assertSame(Status::Registered, $task->refresh()->status);
        $this->assertTrue($task->deduplicated);
        $this->assertSame('msg_42', $task->provider_message_id);
        $this->assertNotNull($task->registered_at);
        $this->assertNull($this->manager->claimExecution($task->message()));
        $this->travel(1)->hour();
        $wrong = QStashMessage::fromArray([...$task->message()->toArray(), 'version' => 2]);
        $this->assertNull($this->manager->claimExecution($wrong));
        $execution = $this->manager->claimExecution($task->message());
        $this->assertNotNull($execution);
        $this->assertNotNull($execution->lock_token);
        $this->assertSame(Status::Processing, $execution->status);
        $this->assertNull($this->manager->claimExecution($task->message()));
        $this->assertFalse($this->manager->complete($task->id, $claim->lock_token));
        $this->assertTrue($this->manager->complete($task->id, $execution->lock_token));
        $this->assertFalse($this->manager->complete($task->id, $execution->lock_token));
        $this->assertFalse($this->manager->cancel($task->id));
        $this->assertSame(Status::Completed, $task->refresh()->status);
        $this->assertSame(1, $task->registration_attempts);
        $this->assertSame(1, $task->execution_attempts);
        $this->assertNotNull($task->completed_at);
        $this->assertSame('pending', $target->refresh()->status);
    }

    public function test_known_failure_retries_only_when_due_and_preserves_identity(): void
    {
        $task = $this->pending();
        $token = $this->manager->claimRegistration($task->id)?->lock_token;
        $this->assertNotNull($token);
        $error = new QStashException('rate_limited', 'Authorization: Bearer secret', 429);
        $this->assertTrue($this->manager->registrationFailed($task->id, $token, $error, now()->addMinute()));
        $this->assertSame(Status::RegistrationFailed, $task->refresh()->status);
        $this->assertSame('rate_limited (HTTP 429)', $task->last_error);
        $this->assertNull($this->manager->claimRegistration($task->id));
        $this->assertSame(0, PublicationTask::query()->readyForRegistration()->count());
        $this->travel(1)->minute();
        $this->assertSame($task->id, PublicationTask::query()->readyForRegistration()->sole()->id);
        $retry = $this->manager->claimRegistration($task->id);
        $this->assertNotNull($retry);
        $this->assertSame(2, $retry->registration_attempts);
        $this->assertSame(0, $retry->execution_attempts);
        $this->assertSame($task->message()->deduplicationId(), $retry->message()->deduplicationId());
        $this->assertNotSame($token, $retry->lock_token);
        $this->assertFalse($this->manager->registrationFailed($task->id, $token, $error));
    }

    public function test_uncertain_registration_is_quarantined_until_independent_confirmation(): void
    {
        $task = $this->pending();
        $token = $this->manager->claimRegistration($task->id)?->lock_token;
        $this->assertNotNull($token);
        $error = new QStashException('untrusted secret', 'token', uncertainOperation: 'registration');
        $this->assertTrue($this->manager->registrationFailed($task->id, $token, $error, now()));
        $this->assertSame(Status::RegistrationUncertain, $task->refresh()->status);
        $this->assertSame('registration_error', $task->last_error);
        $this->assertNull($task->available_at);
        $this->assertSame($task->id, PublicationTask::query()->needsReconciliation()->sole()->id);
        $this->assertNull($this->manager->claimRegistration($task->id));
        $receipt = new QStashPublishResult('msg_A', true);
        $this->assertFalse($this->manager->reconcileRegistration($task->id, 2, $receipt));
        $this->assertTrue($this->manager->reconcileRegistration($task->id, 1, $receipt));
        $this->assertSame(Status::Registered, $task->refresh()->status);
        $this->assertSame('msg_A', $task->provider_message_id);
        $this->assertFalse($this->manager->retryAfterConfirmedAbsence($task->id, 1, now()));
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_a_verified_delivery_before_the_receipt_is_executed_only_once(bool $lost): void
    {
        $task = $this->pending();
        $token = $this->manager->claimRegistration($task->id)?->lock_token;
        $this->assertNotNull($token);
        if ($lost) {
            $error = new QStashException('timeout', 'request timed out', uncertainOperation: 'registration');
            $this->assertTrue($this->manager->registrationFailed($task->id, $token, $error));
        }

        $execution = $this->manager->claimExecution($task->message());
        $this->assertNotNull($execution);
        $this->assertNotNull($execution->lock_token);
        $this->assertNull($this->manager->claimExecution($task->message()));
        $this->assertNull($task->refresh()->provider_message_id);
        $this->assertFalse($this->manager->retryAfterConfirmedAbsence($task->id, 1, now()));
        $receipt = new QStashPublishResult('msg_early', false);
        $this->assertFalse($this->manager->registered($task->id, $token, $receipt));
        $this->assertTrue($this->manager->reconcileRegistration($task->id, 1, $receipt));
        $this->assertSame('msg_early', $task->refresh()->provider_message_id);
        $this->assertSame(Status::Processing, $task->status);
        $this->assertTrue($this->manager->complete($task->id, $execution->lock_token));
    }

    public function test_late_evidence_is_retained_for_remote_cancellation_without_reactivating_a_task(): void
    {
        $task = $this->pending();
        $this->assertNotNull($this->manager->claimRegistration($task->id));
        $this->assertTrue($this->manager->cancel($task->id));
        $receipt = new QStashPublishResult('msg_cancel', false);
        $this->assertTrue($this->manager->reconcileRegistration($task->id, 1, $receipt));
        $this->assertSame('msg_cancel', $task->refresh()->provider_message_id);
        $this->assertSame(Status::Cancelled, $task->status);
        $this->assertNull($this->manager->claimExecution($task->message()));
    }

    public function test_expired_registration_cannot_be_replayed_with_an_old_lease(): void
    {
        $task = $this->pending();
        $first = $this->manager->claimRegistration($task->id, 10)?->lock_token;
        $this->assertNotNull($first);
        $this->assertFalse($this->manager->expireLease($task->id, $first));
        $this->travel(10)->seconds();
        $this->assertSame($task->id, PublicationTask::query()->expiredLeases()->sole()->id);
        $receipt = new QStashPublishResult('msg_B', false);
        $this->assertFalse($this->manager->registered($task->id, $first, $receipt));
        $this->assertTrue($this->manager->expireLease($task->id, $first));
        $this->assertNull($this->manager->claimRegistration($task->id));
        $this->assertTrue($this->manager->retryAfterConfirmedAbsence($task->id, 1, now()));
        $second = $this->manager->claimRegistration($task->id)?->lock_token;
        $this->assertNotNull($second);
        $this->assertNotSame($first, $second);
        $this->assertFalse($this->manager->registered($task->id, $first, $receipt));
        $this->assertTrue($this->manager->registered($task->id, $second, $receipt));
    }

    public function test_expired_execution_requires_review_instead_of_automatic_republication(): void
    {
        $task = $this->pending();
        $this->register($task);
        $token = $this->manager->claimExecution($task->message(), 1)?->lock_token;
        $this->assertNotNull($token);
        $this->travel(2)->seconds();
        $this->assertSame($task->id, PublicationTask::query()->expiredLeases()->sole()->id);
        $this->assertFalse($this->manager->complete($task->id, $token));
        $this->assertTrue($this->manager->expireLease($task->id, $token));
        $this->assertSame(Status::ExecutionUncertain, PublicationTask::query()->needsReconciliation()->sole()->status);
        $this->assertNull($this->manager->claimExecution($task->message()));
        $this->assertNull($this->manager->claimRegistration($task->id));
        $this->assertFalse($this->manager->complete($task->id, $token));
        $this->assertNotNull($task->publication_id);
        $this->expectException(DomainException::class);
        $this->manager->reschedule($task->publication_id, 1, now()->addHour());
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_execution_failure_is_not_a_new_registration(bool $uncertain): void
    {
        $task = $this->pending();
        $this->register($task);
        $token = $this->manager->claimExecution($task->message())?->lock_token;
        $this->assertNotNull($token);
        $this->assertTrue($this->manager->executionFailed($task->id, $token, $uncertain));
        $this->assertSame($uncertain ? Status::ExecutionUncertain : Status::Failed, $task->refresh()->status);
        $this->assertFalse($this->manager->complete($task->id, $token));
        $this->assertNull($this->manager->claimExecution($task->message()));
        $this->assertNull($this->manager->claimRegistration($task->id));
    }

    public function test_supersession_invalidates_all_old_steps_and_concurrent_reschedules(): void
    {
        $target = $this->target();
        $old = $this->manager->create($target->id, 'publish', now());
        $this->register($old);
        $step = $this->manager->create($target->id, 'confirm_instagram', now());
        $token = $this->manager->claimRegistration($step->id)?->lock_token;
        $this->assertNotNull($token);

        $new = $this->manager->reschedule($target->id, 1, now()->addHours(5));
        $this->assertSame(2, $new->version);
        $this->assertNotSame($old->id, $new->id);
        $this->assertSame(2, $target->tasks()->where('status', Status::Superseded)->count());
        $this->assertSame('msg_1', $old->refresh()->provider_message_id);
        $this->assertFalse($this->manager->registered($step->id, $token, new QStashPublishResult('msg_late', false)));
        $this->assertNull($this->manager->claimExecution($old->message()));
        $this->assertFalse($this->manager->cancel($old->id));
        $this->assertSame($new->id, $this->manager->create($target->id, 'publish', now()->addHours(5), 2)->id);
        $this->expectException(DomainException::class);
        $this->manager->reschedule($target->id, 1, now()->addHours(6));
    }

    public function test_reschedule_rolls_back_both_supersession_and_the_replacement(): void
    {
        $target = $this->target();
        $original = $this->manager->create($target->id, 'publish', now());
        $this->register($original);
        try {
            DB::transaction(function () use ($target): void {
                $this->manager->reschedule($target->id, 1, now()->addDay());
                $this->assertSame(2, $target->tasks()->count());
                throw new RuntimeException('abort reschedule');
            });
        } catch (RuntimeException $error) {
            $this->assertSame('abort reschedule', $error->getMessage());
        }

        $restored = $target->tasks()->sole();
        $this->assertSame($original->id, $restored->id);
        $this->assertSame(Status::Registered, $restored->status);
        $this->assertSame('msg_1', $restored->provider_message_id);
        $this->assertSame(1, $restored->version);
        Http::assertNothingSent();
    }

    public function test_recovery_scans_can_page_by_id_without_mixing_retired_and_ready_tasks(): void
    {
        $target = $this->target();
        $old = $this->manager->create($target->id, 'publish', now());
        $new = $this->manager->reschedule($target->id, 1, now()->addDay());
        $cancelled = $this->pending();
        $this->manager->cancel($cancelled->id);
        $global = $this->manager->createGlobal('sync_insights', 'window', now());

        $this->assertEqualsCanonicalizing(
            [$old->id, $cancelled->id],
            PublicationTask::query()->retired()->lazyById(1)->pluck('id')->all(),
        );
        $this->assertEqualsCanonicalizing(
            [$new->id, $global->id],
            PublicationTask::query()->readyForRegistration()->lazyById(1)->pluck('id')->all(),
        );
    }

    public function test_old_follow_up_cannot_be_attached_to_a_new_revision(): void
    {
        $target = $this->target();
        $this->manager->create($target->id, 'publish', now());
        $this->manager->reschedule($target->id, 1, now()->addDay());
        $this->expectException(DomainException::class);
        $this->manager->create($target->id, 'confirm_instagram', now(), 1, 'poll-2');
    }

    #[TestWith(['pending'])]
    #[TestWith(['registering'])]
    #[TestWith(['registered'])]
    #[TestWith(['processing'])]
    public function test_local_cancellation_is_idempotent_and_fences_late_writes(string $phase): void
    {
        $task = $this->pending();
        $claim = null;
        if ($phase === 'registering') {
            $claim = $this->manager->claimRegistration($task->id);
        } elseif ($phase !== 'pending') {
            $this->register($task);
            if ($phase === 'processing') {
                $claim = $this->manager->claimExecution($task->message());
            }
        }

        $this->assertTrue($this->manager->cancel($task->id));
        $at = $task->refresh()->cancelled_at;
        $this->assertNotNull($at);
        $this->travel(1)->second();
        $this->assertFalse($this->manager->cancel($task->id));
        if ($claim !== null) {
            $this->assertNotNull($claim->lock_token);
            $this->assertFalse($this->manager->registered($task->id, $claim->lock_token, new QStashPublishResult('msg_late', false)));
            $this->assertFalse($this->manager->complete($task->id, $claim->lock_token));
        }
        $this->assertSame(Status::Cancelled, $task->refresh()->status);
        $this->assertEquals($at, $task->cancelled_at);
        $this->assertSame(in_array($phase, ['registered', 'processing'], true) ? 'msg_1' : null, $task->provider_message_id);
        $this->assertNull($this->manager->claimRegistration($task->id));
        $this->assertNull($this->manager->claimExecution($task->message()));
        Http::assertNothingSent();
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_deleting_a_publication_or_content_preserves_remote_references_but_blocks_execution(bool $cascade): void
    {
        $target = $this->target();
        $task = $this->manager->create($target->id, 'publish', now());
        $pending = $this->manager->create($target->id, 'confirm_instagram', now());
        $delivery = $task->message();
        $this->register($task);
        $this->manager->createGlobal('sync_insights', 'today', now());
        if ($cascade) {
            $target->contentItem()->delete();
        } else {
            $target->delete();
        }
        $this->assertSame(2, PublicationTask::query()->orphaned()->count());
        $this->assertSame(1, PublicationTask::query()->readyForRegistration()->count());
        $this->assertNull($this->manager->claimRegistration($pending->id));
        $this->assertNull($this->manager->claimExecution($delivery));
        $this->assertNull($task->refresh()->publication_id);
        $this->assertSame('msg_1', $task->provider_message_id);
        $this->assertTrue($this->manager->cancel($task->id));
        $this->expectException(DomainException::class);
        $task->message();
    }

    public function test_a_provider_message_id_cannot_be_shared_by_two_tasks(): void
    {
        $this->register($this->pending());
        $other = $this->pending();
        $this->expectException(UniqueConstraintViolationException::class);
        $this->register($other);
    }
}
