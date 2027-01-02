<?php

namespace App\Services;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\PublicationTask;
use App\PublicationTaskStatus as Status;
use App\Services\QStash\QStashException;
use App\Services\QStash\QStashMessage;
use App\Services\QStash\QStashPublishResult;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PublicationTaskManager
{
    /** The caller supplies a stable step for each distinct follow-up in the same revision. */
    public function create(
        int $publicationId,
        string $action,
        DateTimeInterface $scheduledAt,
        int $version = 1,
        string $step = 'initial',
    ): PublicationTask {
        return DB::transaction(function () use ($publicationId, $action, $scheduledAt, $version, $step): PublicationTask {
            $target = $this->lockTarget($publicationId);
            $current = $this->lockRevision($publicationId, $target);
            if ($version !== ($current ?? 1)) {
                throw new DomainException('The publication revision has changed.');
            }

            return $this->record($publicationId, $action, $scheduledAt, $version, $step, $target);
        });
    }

    /** Caller holds the target lock and has retired the interrupted cancellation's tasks. */
    public function cancellationCheck(ClientContentPublication $target, int $previousVersion): PublicationTask
    {
        if (DB::transactionLevel() === 0 || $target->status !== 'review' || $target->platform !== 'facebook'
            || ! $target->facebook_schedule_id || $this->lockRevision($target->id, $target) !== $previousVersion
            || $target->tasks()->where('version', $previousVersion)->whereNotIn('status', Status::TERMINAL)->lockForUpdate()->first()) {
            throw new DomainException('Cannot verify this cancellation revision.');
        }

        // A confirmed still-active schedule may need the exact same follow-up time as the retired check.
        return $this->record($target->id, 'confirm_facebook', $target->available_at, $previousVersion + 1, 'initial', $target);
    }

    public function createGlobal(string $action, string $occurrence, DateTimeInterface $scheduledAt): PublicationTask
    {
        return DB::transaction(fn (): PublicationTask => $this->record(null, $action, $scheduledAt, 1, $occurrence));
    }

    public function reschedule(int $publicationId, int $expectedVersion, DateTimeInterface $scheduledAt, ?string $action = null): PublicationTask
    {
        return DB::transaction(function () use ($publicationId, $expectedVersion, $scheduledAt, $action): PublicationTask {
            $target = $this->lockTarget($publicationId);
            $current = $this->lockRevision($publicationId, $target);
            if ($current === null || $expectedVersion < 1 || $current !== $expectedVersion) {
                throw new DomainException('The publication revision has changed.');
            }

            $revision = PublicationTask::query()->where('publication_id', $publicationId)->where('version', $current);
            if ((clone $revision)->whereIn('status', [Status::Processing, Status::ExecutionUncertain])->lockForUpdate()->first()) {
                throw new DomainException('Resolve the execution in progress before rescheduling.');
            }

            $replaced = $revision->whereNotIn('status', Status::TERMINAL)->update([
                'status' => Status::Superseded, 'last_error' => $action ? 'lifecycle_superseded' : null, 'available_at' => null, 'locked_until' => null, 'lock_token' => null,
            ]);

            if ($replaced === 0) {
                throw new DomainException('There are no active tasks to reschedule.');
            }

            return $this->record($publicationId, $action ?? 'publish', $scheduledAt, $current + 1, 'initial', $target);
        });
    }

    /**
     * Serialize revisions on the publication, even before its first task exists.
     * Future retention must keep the latest revision while its publication exists.
     */
    private function lockRevision(int $publicationId, ?ClientContentPublication $lockedTarget): ?int
    {
        // Standalone registration has no locked target. Execution already holds it.
        if ($lockedTarget?->id !== $publicationId) {
            ClientContentPublication::query()->lockForUpdate()->findOrFail($publicationId, ['id']);
        }

        return PublicationTask::query()->where('publication_id', $publicationId)
            ->orderByDesc('version')->lockForUpdate()->value('version');
    }

    public static function logicalKey(?int $publicationId, string $action, int $version, string $step): string
    {
        $scope = $publicationId === null ? 'global:' : "publication:{$publicationId}:";

        return $scope.hash('sha256', json_encode([$version, $action, $step], JSON_THROW_ON_ERROR));
    }

    /** Bind initial work to the original schedule even if an edit reuses the publication ID. */
    public static function initialKey(ClientContentPublication $target, ClientContentItem $item, string $action, int $version): string
    {
        $snapshot = PublicationExecutionContext::snapshot($target, $item);

        return "publication:{$target->id}:start:".hash('sha224', json_encode([$version, $action, $snapshot], JSON_THROW_ON_ERROR));
    }

    private function record(
        ?int $publicationId,
        string $action,
        DateTimeInterface $scheduledAt,
        int $version,
        string $step,
        ?ClientContentPublication $target = null,
    ): PublicationTask {
        if (trim($step) === '') {
            throw new DomainException('Provide a stable task occurrence.');
        }

        $original = null;
        $key = self::logicalKey($publicationId, $action, $version, $step);
        if ($target && $step === 'initial' && in_array($action, ['publish', 'schedule_facebook', 'confirm_instagram', 'confirm_facebook'], true)) {
            $item = $target->contentItem ?? throw new DomainException('Missing content.');
            $key = self::initialKey($target, $item, $action, $version);
            $original = $target->tasks()->where('action', $action)->where('version', $version)
                ->where('logical_key', 'like', "publication:{$target->id}:start:%")->lockForUpdate()->first();
            if ($original && $original->logical_key !== $key) {
                throw new DomainException('Use a new revision to change the publication.');
            }
        }
        $time = CarbonImmutable::instance($scheduledAt)->utc()->startOfSecond();

        // A missing global row has no parent lock. Avoid a gap lock and let the unique key arbitrate.
        $existing = $original ?? PublicationTask::query()->useWritePdo()->where('logical_key', $key)->first();
        $task = $existing ?? PublicationTask::query()->lockForUpdate()->createOrFirst(['logical_key' => $key],
            function () use ($publicationId, $action, $time, $version): array {
                $message = QStashMessage::fromArray([
                    'task_id' => (string) Str::uuid7(), 'action' => $action,
                    'publication_id' => $publicationId, 'version' => $version,
                ]);

                return [
                    'id' => $message->taskId, 'publication_id' => $publicationId, 'action' => $action,
                    'version' => $version, 'scheduled_at' => $time, 'available_at' => now('UTC'),
                ];
            });

        if ($task->scheduled_at->ne($time)) {
            throw new DomainException('Use a new revision to change the scheduled time.');
        }

        return $task->wasRecentlyCreated ? $task->refresh() : $task;
    }

    public function claimRegistration(string $id, int $leaseSeconds = 60): ?PublicationTask
    {
        return $this->claim($id, $leaseSeconds);
    }

    /** Only call with an authenticated delivery. A callback may arrive before the POST response. */
    public function claimExecution(QStashMessage $message, ?int $leaseSeconds = null): ?PublicationTask
    {
        $leaseSeconds ??= match ($message->action) {
            'publish', 'schedule_facebook' => 120,
            'confirm_instagram', 'confirm_facebook' => 45,
            'apply_facebook_cover' => 60,
            'renew_schedule' => 30,
            default => 60,
        };

        return $this->claim($message->taskId, $leaseSeconds, $message);
    }

    private function claim(string $id, int $leaseSeconds, ?QStashMessage $delivery = null): ?PublicationTask
    {
        if ($leaseSeconds < 1) {
            throw new DomainException('The lease duration must be positive.');
        }

        return DB::transaction(function () use ($id, $leaseSeconds, $delivery): ?PublicationTask {
            $publicationId = PublicationTask::query()->whereKey($id)->value('publication_id');
            $target = null;
            if ($delivery && $publicationId !== null) {
                $target = $this->lockTarget($publicationId);
                if (! $target) {
                    return null;
                }
            }
            $version = $publicationId === null ? 1 : $this->lockRevision($publicationId, $target);
            $task = PublicationTask::query()->lockForUpdate()->find($id);
            if (! $task || $task->publication_id !== $publicationId || $task->version !== $version
                || ($publicationId === null && ! str_starts_with($task->logical_key, 'global:'))) {
                return null;
            }

            if ($delivery === null) {
                return $this->claimLockedRegistration($task, $leaseSeconds);
            }

            $now = now('UTC');
            if ($task->message()->toArray() !== $delivery->toArray() || $task->scheduled_at->gt($now)) {
                return null;
            }
            if (! in_array($task->status, [Status::Registering, Status::Registered, Status::RegistrationUncertain], true)) {
                return null;
            }

            $task->registered_at ??= $now;
            $task->last_error = null;
            $task->execution_attempts++;
            $task->status = Status::Processing;

            $this->lease($task, $leaseSeconds);

            return $target ? $task->setRelation('publication', $target) : $task;
        });
    }

    /** Caller holds the current revision and task locks in this transaction. */
    public function claimLockedRegistration(PublicationTask $task, int $leaseSeconds): ?PublicationTask
    {
        if (DB::transactionLevel() === 0 || $leaseSeconds < 1) {
            throw new DomainException('A registration lease requires a locked task and positive duration.');
        }

        $now = now('UTC');
        if (! in_array($task->status, [Status::Pending, Status::RegistrationFailed], true)
            || ! $task->available_at || $task->available_at->gt($now)) {
            return null;
        }

        $task->registration_attempts++;
        $task->status = Status::Registering;
        $task->available_at = null;
        $this->lease($task, $leaseSeconds);

        return $task;
    }

    private function lease(PublicationTask $task, int $leaseSeconds): void
    {
        $task->lock_token = (string) Str::uuid();
        $task->locked_until = now('UTC')->addSeconds($leaseSeconds);
        $task->save();
    }

    /** All execution paths lock content before publication, then revision and task. */
    public function lockTarget(int $publicationId, ?int $contentId = null): ?ClientContentPublication
    {
        $contentId ??= ClientContentPublication::query()->whereKey($publicationId)->value('client_content_item_id');
        $item = ClientContentItem::query()->whereKey($contentId)->lockForUpdate()->first();
        $target = $item?->publications()->lockForUpdate()->find($publicationId);

        return $target?->setRelation('contentItem', $item);
    }

    /** Caller holds the content and publication locks. */
    public function lockCurrentTask(string $id, ClientContentPublication $target): ?PublicationTask
    {
        $version = $this->lockRevision($target->id, $target);

        return $target->tasks()->where('version', $version)->where('provider', 'qstash')
            ->whereKey($id)->lockForUpdate()->first();
    }

    /** Caller holds the content and publication locks. */
    public function ownsExecution(PublicationTask $claim, ClientContentPublication $target): bool
    {
        if ($claim->publication_id !== $target->id || $claim->lock_token === null) {
            return false;
        }

        $task = $this->lockCurrentTask($claim->id, $target);

        return $task && $task->status === Status::Processing && $task->provider === 'qstash'
            && $task->publication_id === $target->id && $task->action === $claim->action
            && $task->version === $claim->version && $task->logical_key === $claim->logical_key
            && $task->scheduled_at->eq($claim->scheduled_at) && ! $task->scheduled_at->isFuture()
            && $task->lock_token === $claim->lock_token && $task->locked_until?->isFuture();
    }

    public function registered(string $id, string $token, QStashPublishResult $result): bool
    {
        return $this->finishLease($id, $token, Status::Registering, $this->receipt($result));
    }

    public function registrationFailed(
        string $id,
        string $token,
        QStashException $error,
        ?DateTimeInterface $retryAt = null,
    ): bool {
        $uncertain = $error->uncertainOperation !== null;
        $reason = match ($error->reason) {
            'configuration', 'invalid_payload', 'invalid_time', 'renewal_required', 'invalid_endpoint',
            'authentication_failure', 'authorization_failure', 'rate_limited', 'provider_unavailable',
            'connection_failure', 'timeout', 'invalid_response' => $error->reason,
            default => 'registration_error',
        };

        return $this->finishLease($id, $token, Status::Registering, [
            'status' => $uncertain ? Status::RegistrationUncertain : Status::RegistrationFailed,
            'last_error' => $reason.($error->httpStatus === null ? '' : ' (HTTP '.$error->httpStatus.')'),
            'available_at' => ! $uncertain && $retryAt ? CarbonImmutable::instance($retryAt)->utc() : null,
        ]);
    }

    /** Only after independent confirmation of the original registration. */
    public function reconcileRegistration(string $id, int $attempt, QStashPublishResult $result): bool
    {
        if ($attempt < 1) {
            return false;
        }

        return DB::transaction(function () use ($id, $attempt, $result): bool {
            $task = PublicationTask::query()->whereKey($id)->where('registration_attempts', $attempt)
                ->whereNull('provider_message_id')->lockForUpdate()->first();
            if (! $task) {
                return false;
            }

            $receipt = $this->receipt($result);
            if ($task->status === Status::RegistrationUncertain) {
                return $task->forceFill($receipt)->save();
            }

            // A verified late receipt must not replace an execution lease or reopen a terminal task.
            if (! in_array($task->status, [Status::Processing, Status::ExecutionUncertain, ...Status::TERMINAL], true)) {
                return false;
            }

            $task->provider_message_id = $result->messageId;
            $task->deduplicated = $result->deduplicated;
            $task->registered_at ??= now('UTC');

            return $task->save();
        });
    }

    /** Only after confirming the provider did not accept this specific attempt. */
    public function retryAfterConfirmedAbsence(string $id, int $attempt, DateTimeInterface $retryAt): bool
    {
        return PublicationTask::query()->whereKey($id)->where('registration_attempts', $attempt)
            ->whereIn('status', [Status::RegistrationUncertain, Status::RegistrationFailed])->update([
                'status' => Status::RegistrationFailed, 'available_at' => CarbonImmutable::instance($retryAt)->utc(),
                'last_error' => 'registration_absent',
            ]) === 1;
    }

    /** @return array<string, mixed> */
    private function receipt(QStashPublishResult $result): array
    {
        if (strlen($result->messageId) > 255 || ! preg_match('/\A[A-Za-z0-9_-][A-Za-z0-9._~-]*\z/', $result->messageId)) {
            throw new DomainException('Invalid provider message ID.');
        }

        return [
            'status' => Status::Registered, 'provider_message_id' => $result->messageId,
            'deduplicated' => $result->deduplicated, 'registered_at' => now('UTC'), 'last_error' => null,
        ];
    }

    public function complete(string $id, string $token): bool
    {
        return $this->finishLease($id, $token, Status::Processing, [
            'status' => Status::Completed, 'completed_at' => now('UTC'), 'last_error' => null,
        ]);
    }

    public function finishCancelled(string $id, string $token): bool
    {
        return $this->finishLease($id, $token, Status::Processing, [
            'status' => Status::Cancelled, 'cancelled_at' => now('UTC'), 'available_at' => null,
        ]);
    }

    /** A competing publisher owns this target. Reconcile, never take over its work. */
    public function recordContention(string $id, string $token, ClientContentPublication $target): bool
    {
        return $this->finishLease($id, $token, Status::Processing, [
            'status' => Status::ExecutionUncertain,
            'last_error' => $target->available_at->isFuture() ? 'publication_in_progress' : 'publication_recovery_required',
        ]);
    }

    public function executionFailed(string $id, string $token, bool $uncertain = true): bool
    {
        return $this->finishLease($id, $token, Status::Processing, [
            'status' => $uncertain ? Status::ExecutionUncertain : Status::Failed,
            'last_error' => $uncertain ? 'execution_uncertain' : 'execution_failed',
        ]);
    }

    /** @param array<string, mixed> $changes */
    private function finishLease(string $id, string $token, Status $expected, array $changes): bool
    {
        return PublicationTask::query()->whereKey($id)->where('status', $expected)
            ->where('lock_token', $token)->where('locked_until', '>', now('UTC'))
            ->update([...$changes, 'locked_until' => null, 'lock_token' => null]) === 1;
    }

    public function expireLease(string $id, string $token): bool
    {
        foreach ([Status::Registering, Status::Processing] as $active) {
            $next = $active === Status::Registering ? Status::RegistrationUncertain : Status::ExecutionUncertain;
            if (PublicationTask::query()->whereKey($id)->where('status', $active)
                ->where('lock_token', $token)->where('locked_until', '<=', now('UTC'))
                ->update([
                    'status' => $next, 'last_error' => $active->value.'_lease_expired',
                    'locked_until' => null, 'lock_token' => null,
                ]) === 1) {
                return true;
            }
        }

        return false;
    }

    public function cancel(string $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $publicationId = PublicationTask::query()->whereKey($id)->value('publication_id');
            $target = $publicationId ? $this->lockTarget($publicationId) : null;
            $task = PublicationTask::query()->lockForUpdate()->find($id);
            if (! $task || $task->status === Status::ExecutionUncertain) {
                return false;
            }
            if ($task->status === Status::Processing && $target && (! $target->isUnstarted() || $target->facebook_schedule_id !== null)) {
                // A local cancellation cannot recall a request already in flight.
                $this->executionFailed($id, (string) $task->lock_token);

                return false;
            }

            return PublicationTask::query()->whereKey($id)->whereNotIn('status', Status::TERMINAL)
                ->update([
                    'status' => Status::Cancelled, 'cancelled_at' => now('UTC'),
                    'available_at' => null, 'locked_until' => null, 'lock_token' => null,
                ]) === 1;
        });
    }
}
