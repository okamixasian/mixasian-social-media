<?php

namespace App\Services\QStash;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\PublicationTask;
use App\PublicationTaskStatus as Status;
use App\Services\PublicationExecutionContext;
use App\Services\PublicationTaskManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class QStashOutboxDispatcher
{
    public const ACTIONS = ['publish', 'schedule_facebook', 'confirm_instagram', 'confirm_facebook', 'renew_schedule'];

    // Cover work is subordinate and must never establish ownership on its own.
    public const DISPATCHABLE = [...self::ACTIONS, QStashCover::ACTION];

    public const MAX_ATTEMPTS = 4;

    public function __construct(
        private PublicationTaskManager $tasks,
        private QStashClient $client,
        private QStashSignatureVerifier $signatures,
        private QStashRenewal $renewals,
        private ?\Closure $nanoseconds = null,
    ) {}

    public static function enabled(): bool
    {
        return QStashConfiguration::enabled()
            && config('services.qstash.outbox_enabled') === true;
    }

    public function ready(): bool
    {
        if (! self::enabled() || ! $this->client->isEnabled()) {
            return false;
        }

        try {
            $this->signatures->assertConfigured();

            return true;
        } catch (QStashException) {
            return false;
        }
    }

    /**
     * Never let a post-commit transport failure invalidate a committed parent.
     *
     * @param  string|list<string>  $id
     */
    public function dispatch(string|array $id): void
    {
        if (! self::enabled()) {
            return;
        }

        DB::afterCommit(function () use ($id): void {
            if (! self::enabled() || DB::transactionLevel() !== 0) {
                return;
            }
            try {
                $this->register(is_array($id) ? array_values(array_unique($id)) : [$id]);
            } catch (Throwable) {
                Log::warning('QStash outbox dispatch interrupted.', ['task_id' => $id]);
            }
        });
    }

    /** @param list<string> $messageIds */
    public function withdraw(array $messageIds): void
    {
        if (! $messageIds || ! self::enabled()) {
            return;
        }

        DB::afterCommit(function () use ($messageIds): void {
            if (! self::enabled() || DB::transactionLevel() !== 0) {
                return;
            }
            $start = hrtime(true);
            foreach (array_unique($messageIds) as $id) {
                $remaining = 5 - (hrtime(true) - $start) / 1e9;
                if ($remaining < 0.05) {
                    Log::warning('QStash cancellation budget exhausted. Obsolete callbacks remain fenced.');
                    break;
                }
                try {
                    $this->client->cancel($id, $remaining);
                } catch (Throwable) {
                    Log::warning('Could not confirm QStash deletion. The task remains invalidated.');
                }
            }
        });
    }

    private function claim(string $id, ?QStashRecovery $run): ?PublicationTask
    {
        return DB::transaction(function () use ($id, $run): ?PublicationTask {
            $identity = PublicationTask::query()->join('client_content_publications as p', 'p.id', '=', 'publication_tasks.publication_id')
                ->whereKey($id)->toBase()->first(['p.id as publication_id', 'p.client_content_item_id']);
            $target = $identity ? $this->tasks->lockTarget($identity->publication_id, $identity->client_content_item_id) : null;
            if (! $target || ! $target->contentItem) {
                return null;
            }
            $task = $this->tasks->lockCurrentTask($id, $target);
            if ($task && $run && $run->canRedeliver($task)
                && QStashPublicationHandler::eligible($task, $target, $target->contentItem, true)) {
                // Never expose a gap between acceptance of a late callback and claiming a retry.
                if ($task->registration_attempts >= self::MAX_ATTEMPTS) {
                    $task->forceFill(['last_error' => 'callback_missing_retry_limit'])->saveOrFail();
                    $run->review++;

                    return null;
                }
                $task->forceFill(['status' => Status::RegistrationFailed, 'available_at' => now('UTC')])->saveOrFail();
            }
            if (! $task || ! in_array($task->action, self::DISPATCHABLE, true)
                || ! in_array($task->status, [Status::Pending, Status::RegistrationFailed], true)
                || ! $task->available_at || $task->available_at->isFuture()
                || $task->registration_attempts >= self::MAX_ATTEMPTS || ($task->provider_message_id !== null && ! $run)
                || ! QStashPublicationHandler::eligible($task, $target, $target->contentItem, true)) {
                return null;
            }

            if (! in_array($task->action, ['renew_schedule', QStashCover::ACTION], true) && $task->status === Status::Pending) {
                $task = $this->renewals->prepare($task);
            }

            $timeout = config('services.qstash.request_timeout');
            $lease = is_int($timeout) && $timeout > 0 && $timeout < 3600 ? $timeout + 20 : 60;

            // A renewal can replace the locked original with a different task.
            return $task->id === $id
                ? $this->tasks->claimLockedRegistration($task, $lease)
                : $this->tasks->claimRegistration($task->id, $lease);
        });
    }

    /** @param list<string> $ids */
    private function register(array $ids, ?QStashRecovery $run = null): void
    {
        $claims = [];
        $entries = [];
        $clock = $this->nanoseconds ?? static fn (): int => hrtime(true);
        $start = $clock();
        foreach ($ids as $index => $id) {
            $elapsed = ($clock() - $start) / 1e9;
            // Reserve time for the HTTP batch and receipts before starting another slow claim.
            if (count($claims) >= 128 || $elapsed >= 5 || ($run && ($run->outOfTime()
                || ($claims && $run->remaining() <= 0.5 + $elapsed / max(1, $index))))) {
                Log::warning('QStash registration deferred.', [
                    'task_id' => $id, 'remaining_tasks' => count($ids) - $index,
                    'source' => $run ? 'recovery' : 'initial', 'reason' => count($claims) >= 128 ? 'limit' : 'deadline',
                ]);
                break;
            }

            try {
                $task = $this->claim($id, $run);
                if ($task && $task->lock_token) {
                    if ($run && $task->registration_attempts > 1) {
                        $run->retries++;
                    }
                    $claims[$task->id] = $task;
                    $entries[$task->id] = ['message' => $task->message(), 'at' => $task->scheduled_at->isFuture() ? $task->scheduled_at : null];
                } else {
                    if ($run) {
                        $run->skipped++;
                    } else {
                        Log::warning('QStash registration skipped.', ['task_id' => $id, 'reason' => 'not_current_or_ineligible']);
                    }
                }
            } catch (Throwable) {
                if ($run) {
                    $run->review++;
                }
                Log::warning('QStash outbox claim interrupted.', ['task_id' => $id]);
            }
        }
        if ($entries === []) {
            return;
        }

        try {
            $this->signatures->assertConfigured();
            if ($run && $run->remaining() < 0.05) {
                // No HTTP started. Keep claims fenced until their leases expire.
                Log::warning('QStash registration deadline before HTTP.', ['claims' => count($claims)]);

                return;
            }
            if (! $run && count($entries) === 1) {
                $id = array_key_first($entries);
                $entry = $entries[$id];
                $results = [$id => $entry['at'] ? $this->client->publishAt($entry['message'], $entry['at'])
                    : $this->client->publish($entry['message'])];
            } else {
                $results = $this->client->publishBatch($entries, $run?->remaining());
            }
        } catch (Throwable $exception) {
            $error = $exception instanceof QStashException ? $exception
                : new QStashException('invalid_response', 'Registration was interrupted.', uncertainOperation: 'registration');
            $results = array_fill_keys(array_keys($claims), $error);
        }

        foreach ($claims as $id => $task) {
            try {
                $this->record($task, $results[$id], $run);
            } catch (Throwable) {
                Log::warning('QStash receipt could not be recorded.', ['task_id' => $id]);
            }
        }
    }

    private function record(PublicationTask $task, QStashPublishResult|QStashException $receipt, ?QStashRecovery $run): void
    {
        $token = (string) $task->lock_token;
        if ($receipt instanceof QStashException) {
            $retry = in_array($receipt->reason, ['rate_limited', 'registration_error'], true) && $task->registration_attempts < self::MAX_ATTEMPTS
                ? now('UTC')->addMinutes(2 ** ($task->registration_attempts - 1)) : null;
            if ($run && ! $retry && (! $receipt->uncertainOperation || $task->registration_attempts >= self::MAX_ATTEMPTS)) {
                $run->review++;
            }
            if (! $this->tasks->registrationFailed($task->id, $token, $receipt, $retry)) {
                $this->tasks->expireLease($task->id, $token);
            }

            return;
        }

        DB::transaction(function () use ($task, $token, $receipt, $run): void {
            $target = $task->publication_id ? $this->tasks->lockTarget($task->publication_id) : null;
            $current = PublicationTask::query()->lockForUpdate()->find($task->id);
            if (! $current || $current->registration_attempts !== $task->registration_attempts) {
                return;
            }

            // A callback may already own the row. Only retire our own obsolete registration.
            if (($current->status === Status::Registering && $current->lock_token === $token)
                || $current->status === Status::RegistrationUncertain) {
                if (! $target || ! $target->contentItem || ! $this->tasks->lockCurrentTask($task->id, $target)
                    || ($target->status !== 'cancelling' && ! QStashPublicationHandler::eligible($current, $target, $target->contentItem, true))) {
                    $this->tasks->cancel($task->id);
                } elseif ($this->tasks->registered($task->id, $token, $receipt)) {
                    if ($run) {
                        $run->recovered++;
                    }

                    return;
                } else {
                    $this->tasks->expireLease($task->id, $token);
                }
            }

            if ($this->tasks->reconcileRegistration($task->id, $task->registration_attempts, $receipt)
                && ! $run && in_array($current->last_error, ['lifecycle_cancelled', 'lifecycle_superseded'], true)) {
                $this->withdraw([$receipt->messageId]);
            }
        });
    }

    /** One bounded keyset page. The caller may pass the returned cursor to the next invocation. */
    public function recover(int $limit = 25, ?string $after = null, ?QStashRecovery $run = null, ?string $through = null): ?string
    {
        if (! self::enabled() || $limit < 1 || $run?->outOfTime() || DB::transactionLevel() !== 0) {
            return null;
        }

        $size = min(100, $limit);
        $rows = PublicationTask::query()->useWritePdo()->where('provider', 'qstash')
            ->whereIn('action', self::DISPATCHABLE)->whereNotNull('publication_id')
            ->where(function ($query) use ($run): void {
                $query->where(fn ($ready) => $ready->readyForRegistration()->where('registration_attempts', '<', self::MAX_ATTEMPTS))
                    ->orWhere(fn ($expired) => $expired->expiredLeases());
                if ($run) {
                    $run->includeCandidates($query);

                    return;
                }
                $query
                    ->orWhere(fn ($lost) => $lost->where('status', Status::ExecutionUncertain)
                        ->whereIn('action', ['publish', 'schedule_facebook'])
                        ->whereIn('last_error', ['execution_uncertain', 'processing_lease_expired'])
                        ->whereHas('publication', fn ($target) => $target
                            ->where(fn ($sending) => $sending->where('status', 'sending')->where('available_at', '<=', now('UTC')))
                            ->orWhere(fn ($review) => $review->where('status', 'review')->whereNotNull('remote_ids'))
                            ->orWhere(fn ($scheduled) => $scheduled->where('status', 'pending')->whereNotNull('facebook_schedule_id')))
                        ->whereNotExists(fn ($child) => $child->selectRaw('1')->from('publication_tasks as child')
                            ->whereColumn('child.publication_id', 'publication_tasks.publication_id')
                            ->whereColumn('child.version', 'publication_tasks.version')
                            ->whereIn('child.action', ['confirm_instagram', 'confirm_facebook'])));
            })
            ->when($after !== null, fn ($query) => $query->where('id', '>', $after))
            ->when($through !== null, fn ($query) => $query->where('id', '<=', $through))
            ->orderBy('id')->limit($size)->get();

        // Send never-attempted destinations before expensive reconciliation.
        // Retain UUID keyset order on subsequent pages so retries also progress.
        if ($run && $after === null && ! $run->outOfTime()) {
            $fresh = $rows->filter(fn (PublicationTask $task) => $task->status === Status::Pending
                && $task->registration_attempts === 0 && $task->provider_message_id === null
                && $task->available_at !== null && ! $task->available_at->isFuture());
            foreach ($fresh as $row) {
                $run->inspect($row);
            }
            $run->flush();
        }

        $cursor = $after;
        foreach ($rows as $row) {
            if ($run && $run->outOfTime()) {
                return $cursor;
            }
            $cursor = $row->id;
            if (isset($fresh) && $fresh->contains($row)) {
                continue;
            }
            if ($run) {
                $run->inspect($row);
            } elseif (in_array($row->status, [Status::Registering, Status::Processing], true)) {
                if ($row->lock_token !== null) {
                    $this->tasks->expireLease($row->id, $row->lock_token);
                }
            } elseif ($row->status === Status::ExecutionUncertain) {
                $this->recoverConfirmation($row);
            } else {
                $this->dispatch($row->id);
            }
        }

        return $rows->count() === $size ? $rows->last()?->id : null;
    }

    /** @param list<string> $ids */
    public function registerRecovery(array $ids, QStashRecovery $run): void
    {
        if ($run->enabled() && DB::transactionLevel() === 0 && $this->ready()) {
            $this->register($ids, $run);
        }
    }

    /** Called under the target and revision locks. Never resurrect a retired check. */
    public function confirmation(ClientContentPublication $target, ClientContentItem $item, int $version): ?PublicationTask
    {
        if ($target->status === 'sending' && ! $target->available_at->isFuture() && ! $target->hasPublished()) {
            $target->update(['status' => 'review', 'error' => 'The worker stopped during publication. Check the Meta account before publishing again.']);
            $item->refreshPublicationStatus();
        }
        if (! QStashPublicationHandler::canConfirm($target, $item)) {
            return null;
        }

        $check = $this->tasks->create($target->id, 'confirm_'.$target->platform, $target->available_at,
            $version, QStashPublicationHandler::continuationStep($target, $item));

        return $check->status === Status::Pending ? $check : null;
    }

    /** Only read back a lost submission. Never re-arm the original execution or a retired check. */
    private function recoverConfirmation(PublicationTask $row): void
    {
        DB::transaction(function () use ($row): void {
            $target = $row->publication_id ? $this->tasks->lockTarget($row->publication_id) : null;
            $item = $target?->contentItem;
            if (! $target || ! $item || ! $item->proposed_at || ! in_array($target->platform, $item->platforms, true)
                || ! in_array($item->status, ['scheduled', 'publishing', 'needs_review', 'partially_published'], true)
                || ! PublicationExecutionContext::connected($target, $item)) {
                return;
            }
            $parent = $this->tasks->lockCurrentTask($row->id, $target);
            if (! $parent || $parent->status !== Status::ExecutionUncertain
                || ! in_array($parent->action, ['publish', 'schedule_facebook'], true)
                || $target->tasks()->where('version', $parent->version)
                    ->whereIn('action', ['confirm_instagram', 'confirm_facebook'])->lockForUpdate()->first()) {
                return;
            }

            if ($check = $this->confirmation($target, $item, $parent->version)) {
                $this->dispatch($check->id);
            }
        });
    }
}
