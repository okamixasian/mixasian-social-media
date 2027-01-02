<?php

namespace App\Services\QStash;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\PublicationTask;
use App\PublicationTaskStatus as Status;
use App\Services\InstagramPostIdResolver;
use App\Services\PublicationExecutionContext;
use App\Services\PublicationLifecycle;
use App\Services\PublicationTaskManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** One bounded pass of the existing outbox. No provider I/O while repairing a row. */
final class QStashRecovery
{
    // Older per-message rejections were stored without the batch HTTP status.
    private const BATCH_REJECTIONS = ['registration_error', 'registration_error (HTTP 200)', 'registration_error (HTTP 201)'];

    private int $inspected = 0;

    private int $expired = 0;

    private int $confirmations = 0;

    public int $skipped = 0;

    public int $retries = 0;

    public int $review = 0;

    public int $recovered = 0;

    private int $deadline = 0;

    /** @var array<string, true> */
    private array $registrations = [];

    public function __construct(
        private readonly QStashOutboxDispatcher $outbox,
        private readonly PublicationTaskManager $tasks,
        private readonly PublicationLifecycle $lifecycle,
        private readonly QStashCover $covers,
    ) {}

    public function enabled(): bool
    {
        return QStashOutboxDispatcher::enabled() && config('services.qstash.recovery_enabled') === true;
    }

    public function remaining(): float
    {
        return max(0.001, ($this->deadline - hrtime(true)) / 1e9);
    }

    public function outOfTime(): bool
    {
        return $this->remaining() < 0.25;
    }

    public function run(): void
    {
        if (! $this->enabled() || ! $this->outbox->ready() || DB::transactionLevel() !== 0) {
            throw new QStashException('configuration', 'Recovery unavailable.');
        }

        $start = hrtime(true);
        $this->deadline = $start + max(1, min(5, (int) config('services.qstash.recovery_seconds'))) * 1_000_000_000;
        $limit = max(1, min(25, (int) config('services.qstash.recovery_limit')));
        $this->inspected = $this->expired = $this->confirmations = $this->skipped = 0;
        $this->retries = $this->review = $this->recovered = 0;
        $this->registrations = [];

        // Rotate the first group under pressure. A slow sweep must not always
        // consume the registration window before pending work is considered.
        $first = max(0, min(2, (int) Cache::get('qstash:recovery:first', 1)));
        $share = max(1, intdiv($limit, 4));
        for ($offset = 0; $offset < 3; $offset++) {
            $group = ($first + $offset) % 3;
            $remaining = $limit - $this->inspected;
            if ($remaining <= 0 || $this->outOfTime()) {
                Cache::put('qstash:recovery:first', $group, 86400);
                break;
            }
            match ($group) {
                0 => $this->cancellations(min($remaining, $share)),
                1 => $this->recoverTasks($remaining),
                2 => $this->missingCovers(min($remaining, $share)),
            };
            $this->flush();
        }

        $deadline = $this->outOfTime();
        if ($this->inspected || $deadline) {
            $abnormal = $deadline || $this->review || $this->skipped;
            $level = $abnormal && Cache::add('qstash:recovery:warning', true, 900) ? 'warning' : 'info';
            Log::log($level, 'QStash recovery finished.', [
                'inspected' => $this->inspected, 'registration_retries' => $this->retries,
                'expired_leases' => $this->expired, 'recovered' => $this->recovered,
                'confirmations' => $this->confirmations, 'review' => $this->review, 'skipped' => $this->skipped,
                'duration_ms' => (int) ((hrtime(true) - $start) / 1e6),
                'stop' => $deadline ? 'deadline' : ($this->inspected >= $limit ? 'limit' : 'page_complete'),
            ]);
        }
    }

    public function flush(): void
    {
        if ($this->registrations && ! $this->outOfTime()) {
            $this->outbox->registerRecovery(array_keys($this->registrations), $this);
            $this->registrations = [];
        }
    }

    private function recoverTasks(int $remaining): void
    {
        // Freeze the upper bound of a full page cycle. A steady stream of new
        // UUIDv7 tasks must not prevent us returning to older retries.
        [$after, $through] = Cache::get('qstash:tasks:cursor', [null, null]);
        $cursor = $this->outbox->recover($remaining, $after, $this, $through);
        $this->flush();
        if ($cursor !== null) {
            $through ??= PublicationTask::query()->useWritePdo()->orderByDesc('id')->value('id');
            Cache::put('qstash:tasks:cursor', [$cursor, $through], 86400);
        } elseif ($after !== null) {
            Cache::forget('qstash:tasks:cursor');
        }
    }

    /** @param Builder<PublicationTask> $query */
    public function includeCandidates(Builder $query): void
    {
        $grace = now('UTC')->subMinutes(5);
        $query->orWhere(fn ($receipts) => $receipts->where('action', 'publish')
            ->whereIn('status', [Status::Completed, Status::ExecutionUncertain])
            ->whereIn('publication_id', ClientContentPublication::query()->select('id')->instagramReceiptDue()))
            ->orWhere(fn ($lost) => $lost->whereIn('status', [Status::Registered, Status::RegistrationUncertain])
                ->where(fn ($due) => $due->where('scheduled_at', '<=', $grace)
                    ->orWhere(fn ($early) => $early->where('status', Status::RegistrationUncertain)->where('registration_attempts', 1)))
                ->where('updated_at', '<=', $grace)
                ->where(fn ($error) => $error->whereNull('last_error')->orWhere('last_error', '!=', 'callback_missing_retry_limit')))
            ->orWhere(fn ($partial) => $partial->where('status', Status::RegistrationFailed)
                ->whereIn('last_error', self::BATCH_REJECTIONS)->whereNull('available_at')
                ->where('registration_attempts', '<', QStashOutboxDispatcher::MAX_ATTEMPTS)
                ->where('updated_at', '<=', $grace))
            ->orWhere(fn ($parked) => $parked->where('status', Status::Pending)->whereNull('available_at')
                ->whereNull('provider_message_id')->whereNotIn('action', ['renew_schedule', QStashCover::ACTION])
                ->whereNotExists(fn ($renewal) => $renewal->selectRaw('1')->from('publication_tasks as wake')
                    ->whereColumn('wake.publication_id', 'publication_tasks.publication_id')
                    ->whereColumn('wake.version', 'publication_tasks.version')->where('wake.action', 'renew_schedule')
                    ->where('wake.status', '!=', Status::Completed)))
            // A late delivery can expire the lease before this sweep. The wake-up is due
            // independently of the parked publication, which may still be weeks away.
            ->orWhere(fn ($wake) => $wake->where('status', Status::ExecutionUncertain)
                ->where('action', 'renew_schedule')->where('scheduled_at', '<=', now('UTC'))
                ->whereIn('last_error', ['processing_lease_expired', 'execution_uncertain'])
                ->where('registration_attempts', '<', QStashOutboxDispatcher::MAX_ATTEMPTS))
            ->orWhere(fn ($cover) => $cover->where('status', Status::ExecutionUncertain)->where('action', QStashCover::ACTION))
            ->orWhere(fn ($lost) => $lost->whereIn('status', [Status::ExecutionUncertain, Status::Completed])
                ->whereNotIn('action', ['renew_schedule', QStashCover::ACTION])
                ->where(fn ($error) => $error->whereNull('last_error')->orWhereIn('last_error', [
                    'processing_lease_expired', 'execution_uncertain', 'publication_in_progress', 'publication_recovery_required',
                ]))
                ->whereIn('publication_id', ClientContentPublication::query()->select('id')
                    ->whereIn('status', ['pending', 'processing', 'waiting', 'sending', 'review'])
                    ->where(fn ($due) => $due->where('available_at', '<=', now('UTC'))->orWhereNotNull('facebook_schedule_id')))
                ->whereNotExists(fn ($child) => $child->selectRaw('1')->from('publication_tasks as child')
                    ->whereColumn('child.publication_id', 'publication_tasks.publication_id')
                    ->whereColumn('child.version', 'publication_tasks.version')
                    ->whereColumn('child.id', '!=', 'publication_tasks.id')
                    ->whereNotIn('child.action', ['renew_schedule', QStashCover::ACTION])
                    ->where(fn ($work) => $work->whereColumn('child.id', '>', 'publication_tasks.id')
                        ->orWhere(fn ($active) => $active->whereNotIn('child.status', [...Status::TERMINAL, Status::ExecutionUncertain])
                            ->where(fn ($ready) => $ready->where('child.status', '!=', Status::Pending)->orWhereNotNull('child.available_at'))))));
    }

    // An accepted delivery and a lost receipt share the same signed task identity.
    // Permit one early retry for a lost receipt. After that wait for the deadline and growing grace period.
    public function canRedeliver(PublicationTask $task): bool
    {
        return in_array($task->status, [Status::Registered, Status::RegistrationUncertain], true)
            && $task->last_error !== 'callback_missing_retry_limit'
            && ($task->scheduled_at->lte(now('UTC')->subMinutes(5))
                || ($task->status === Status::RegistrationUncertain && $task->registration_attempts === 1))
            && $task->updated_at->lte(now('UTC')->subMinutes(5 * (2 ** min(3, max(0, $task->registration_attempts - 1)))));
    }

    public function inspect(PublicationTask $row): void
    {
        if (isset($this->registrations[$row->id])) {
            return;
        }
        $this->inspected++;
        try {
            if (in_array($row->status, [Status::Registering, Status::Processing], true)) {
                if (! $row->lock_token || ! $this->tasks->expireLease($row->id, $row->lock_token)) {
                    $this->skipped++;

                    return;
                }
                $this->expired++;
                $row->refresh();
            }

            if ($row->available_at && in_array($row->status, [Status::Pending, Status::RegistrationFailed], true)
                || $this->canRedeliver($row)) {
                $this->registrations[$row->id] = true;

                return;
            }
            $next = DB::transaction(fn () => $this->repair($row));
            if ($next) {
                $this->registrations[$next->id] = true;
            } else {
                $this->skipped++;
            }
        } catch (Throwable) {
            $this->review++;
            Log::warning('QStash task recovery interrupted.', ['task_id' => $row->id]);
        }
    }

    private function repair(PublicationTask $row): ?PublicationTask
    {
        $target = $row->publication_id ? $this->tasks->lockTarget($row->publication_id) : null;
        $item = $target?->contentItem;
        if ($target && $item && $target->platform === 'instagram' && $target->status === 'published') {
            $task = $this->tasks->lockCurrentTask($row->id, $target);
            if ($task && $task->action === 'publish' && in_array($task->status, [Status::Completed, Status::ExecutionUncertain], true)
                && $target->canRefreshStatus($item) && $target->error === null && $target->published_at
                && $target->available_at->gt($target->published_at) && ! $target->available_at->isFuture()
                && PublicationExecutionContext::connected($target, $item)) {
                InstagramPostIdResolver::confirm($target, $item, false);
                $target->saveOrFail();
            }

            return null;
        }
        if ($row->action === QStashCover::ACTION) {
            return $target && $item ? $this->covers->repair($row, $target, $item) : null;
        }
        if (! $target || ! $item || ! $item->proposed_at || ! in_array($target->platform, $item->platforms, true)
            || ! in_array($item->status, ['scheduled', 'publishing', 'needs_review', 'partially_published'], true)
            || ! in_array($target->status, ['pending', 'waiting', 'processing', 'sending', 'review'], true)
            || ! PublicationExecutionContext::connected($target, $item)) {
            return null;
        }
        $task = $this->tasks->lockCurrentTask($row->id, $target);
        if (! $task || $task->status !== $row->status || $task->lock_token !== null) {
            return null;
        }
        $siblings = $target->tasks()->where('action', '!=', QStashCover::ACTION)->where('version', $task->version)->where('id', '!=', $task->id)
            ->where('provider', 'qstash')->whereNotIn('status', [...Status::TERMINAL, Status::ExecutionUncertain]);
        if ($task->status === Status::Pending || $task->status === Status::RegistrationFailed) {
            if ($task->available_at || $task->provider_message_id || $task->registration_attempts >= QStashOutboxDispatcher::MAX_ATTEMPTS
                || ($task->status === Status::RegistrationFailed && ! in_array($task->last_error, self::BATCH_REJECTIONS, true))
                || $siblings->where('action', 'renew_schedule')->lockForUpdate()->first()
                || ! QStashPublicationHandler::eligible($task, $target, $item, true)) {
                return null;
            }
            // The normal claim will park this again if it still needs a renewal.
            $task->forceFill(['available_at' => now('UTC')])->saveOrFail();

            return $task;
        }

        if (! in_array($task->status, [Status::ExecutionUncertain, Status::Completed], true)
            || ($task->action !== 'renew_schedule' && $siblings->lockForUpdate()->first())) {
            return null;
        }

        // Expiry before the first durable transition, or during a read-only check.
        if ($task->status === Status::ExecutionUncertain
            && ($task->last_error === 'processing_lease_expired' || $task->action === 'renew_schedule')
            && $task->registration_attempts < QStashOutboxDispatcher::MAX_ATTEMPTS
            && QStashPublicationHandler::eligible($task, $target, $item, true)) {
            $task->forceFill(['status' => Status::RegistrationFailed, 'available_at' => now('UTC'), 'last_error' => 'interrupted_before_send'])->saveOrFail();

            return $task;
        }

        if ($task->action === 'renew_schedule' || ($target->available_at->isFuture() && ! $target->facebook_schedule_id)) {
            return null;
        }
        // A completed check with an inconclusive result must not restart the confirmation window.
        if (str_starts_with($task->action, 'confirm_') && $task->status === Status::ExecutionUncertain
            && $target->status === 'review' && $task->last_error === 'execution_uncertain') {
            $task->forceFill(['last_error' => 'manual_review_required'])->saveOrFail();
            $this->review++;

            return null;
        }
        // The executor commits "sending" before media_publish. Only a checkpointed
        // single container that is still in preparation can resume this way.
        if ($target->status === 'processing' && ! $target->hasPublished()
            && $task->last_error === 'processing_lease_expired' && $task->action === 'publish'
            && $target->platform === 'instagram' && $target->delivery_method === 'local'
            && $target->facebook_schedule_id === null && $target->started_at?->gt(now()->subMinutes(10))
            && $target->remote_ids && array_is_list($target->remote_ids) && count($target->remote_ids) === 1
            && is_string($target->remote_ids[0]) && ctype_digit($target->remote_ids[0])) {
            $target->update(['status' => 'waiting']);
        } elseif ($target->status === 'processing' && ! $target->hasPublished()) {
            $target->update(['status' => 'review', 'error' => 'Processing was interrupted. Check the Meta account before trying again.']);
            $item->refreshPublicationStatus();
        }

        // Waiting is committed only before sending. Reuse persisted media and the existing deadline.
        if ($target->status === 'waiting' && $target->started_at && ! $target->hasPublished()
            && $target->facebook_schedule_id === null && in_array($task->action, ['publish', 'schedule_facebook'], true)) {
            $action = $target->delivery_method === 'facebook' ? 'schedule_facebook' : 'publish';
            $next = $this->tasks->create($target->id, $action, $target->available_at, $task->version,
                QStashPublicationHandler::continuationStep($target, $item));

            return $next->status === Status::Pending ? $next : null;
        }

        $check = $this->confirm($target, $item, $task->version);
        if (! $check) {
            $task->forceFill(['last_error' => 'manual_review_required'])->saveOrFail();
            $this->review++;
        }

        return $check;
    }

    private function confirm(ClientContentPublication $target, ClientContentItem $item, int $version): ?PublicationTask
    {
        $check = $this->outbox->confirmation($target, $item, $version);
        if ($check?->wasRecentlyCreated) {
            $this->confirmations++;
        }

        return $check;
    }

    /** Repair missing steps with a small share of the global budget, including published Reels. */
    private function missingCovers(int $limit): void
    {
        $after = Cache::get('qstash:covers:cursor');
        $rows = ClientContentPublication::query()->useWritePdo()
            ->where('platform', 'facebook')->whereIn('status', ['pending', 'published'])
            ->whereIn('remote_ids->cover->state', ['pending', 'retry', 'uploading'])
            ->whereHas('tasks', fn ($tasks) => $tasks->where('provider', 'qstash')->whereIn('action', QStashOutboxDispatcher::ACTIONS))
            ->whereDoesntHave('tasks', fn ($tasks) => $tasks->where('action', QStashCover::ACTION)->whereNotIn('status', Status::TERMINAL))
            ->when($after, fn ($query) => $query->where('id', '>', $after))
            ->orderBy('id')->limit($limit)->pluck('id');
        $cursor = $after;
        foreach ($rows as $id) {
            if ($this->outOfTime()) {
                break;
            }
            $cursor = $id;
            $this->inspected++;
            try {
                $step = DB::transaction(function () use ($id): ?PublicationTask {
                    $target = $this->tasks->lockTarget($id);
                    $item = $target?->contentItem;
                    if (! $target || ! $item || $target->tasks()->where('action', QStashCover::ACTION)
                        ->whereNotIn('status', Status::TERMINAL)->lockForUpdate()->first()) {
                        return null;
                    }

                    return $this->covers->plan($target, $item, dispatch: false);
                });
                if ($step) {
                    $this->registrations[$step->id] = true;
                } else {
                    $this->skipped++;
                }
            } catch (Throwable) {
                $this->review++;
                Log::warning('QStash cover recovery interrupted.', ['publication_id' => $id]);
            }
        }
        if ($rows->count() < $limit && ! $this->outOfTime()) {
            $cursor = null;
        }
        if ($cursor !== $after) {
            Cache::put('qstash:covers:cursor', $cursor, 86400);
        }
    }

    private function cancellations(int $limit): void
    {
        $after = Cache::get('qstash:cancellations:cursor');
        $rows = ClientContentPublication::query()->useWritePdo()->where('status', 'cancelling')
            ->where('cancellation_started_at', '<=', now('UTC')->subMinutes(5))
            ->whereNotNull('cancellation_token')->whereNotNull('facebook_schedule_id')
            ->where('platform', 'facebook')->whereNull('published_at')->whereNull('post_id')
            ->when($after, fn ($query) => $query->where('id', '>', $after))
            ->orderBy('id')->limit($limit)->get(['id', 'cancellation_token', 'facebook_schedule_id']);
        $cursor = $after;
        foreach ($rows as $row) {
            if ($this->outOfTime()) {
                break;
            }
            $this->inspected++;
            $cursor = $row->id;
            try {
                $check = DB::transaction(fn () => $this->recoverCancellation($row));
                if ($check) {
                    $this->registrations[$check->id] = true;
                }
            } catch (Throwable) {
                $this->review++;
                Log::warning('Facebook cancellation recovery interrupted.', ['publication_id' => $row->id]);
            }
        }
        if ($rows->count() < $limit && ! $this->outOfTime()) {
            $cursor = null;
        }
        if ($cursor !== $after) {
            Cache::put('qstash:cancellations:cursor', $cursor, 86400);
        }
    }

    private function recoverCancellation(ClientContentPublication $row): ?PublicationTask
    {
        $target = $this->tasks->lockTarget($row->id);
        $item = $target?->contentItem;
        if (! $target || ! $item || $item->status === 'draft' || $target->status !== 'cancelling'
            || $target->hasPublished() || $target->platform !== 'facebook'
            || $target->facebook_schedule_id !== $row->facebook_schedule_id
            || $target->getRawOriginal('cancellation_token') !== $row->getRawOriginal('cancellation_token')
            || ! $target->newQuery()->whereKey($target->id)->where('cancellation_started_at', '<=', now('UTC')->subMinutes(5))->exists()
            || $target->tasks()->where('status', Status::Processing)->lockForUpdate()->first()) {
            $this->skipped++;

            return null;
        }

        // A timeout, a missing object or an HTTP 404 is not evidence of a successful DELETE.
        $confirmed = $target->getRawOriginal('cancellation_confirmed_at') !== null;
        $version = $target->tasks()->where('provider', 'qstash')->whereIn('action', QStashOutboxDispatcher::ACTIONS)
            ->orderByDesc('version')->lockForUpdate()->value('version');
        $this->lifecycle->retire($target, withdraw: false);
        $target->forceFill([
            'status' => $confirmed ? 'cancelled' : 'review',
            'error' => $confirmed ? 'Facebook confirmed cancellation. Review the unfinished local change.'
                : 'Facebook cancellation could not be confirmed. Check the Page before making changes.',
            'available_at' => now('UTC'),
            'cancellation_token' => null,
        ])->saveOrFail();
        $item->refreshPublicationStatus();

        if ($confirmed) {
            $this->recovered++;

            return null;
        }
        $this->review++;

        if (! $version || ! PublicationExecutionContext::connected($target, $item)
            || ! QStashPublicationHandler::canConfirm($target, $item)) {
            return null;
        }
        $this->confirmations++;

        return $this->tasks->cancellationCheck($target, $version);
    }
}
