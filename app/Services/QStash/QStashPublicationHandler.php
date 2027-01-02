<?php

namespace App\Services\QStash;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\PublicationTask;
use App\PublicationExecutionResult as Result;
use App\PublicationTaskStatus as Status;
use App\Services\PublicationConfirmationService;
use App\Services\PublicationExecutionContext;
use App\Services\PublicationExecutionService;
use App\Services\PublicationTaskManager;
use Illuminate\Support\Facades\DB;

final readonly class QStashPublicationHandler implements QStashExecutionHandler
{
    private const BUDGET_SECONDS = 80;

    public function __construct(
        private PublicationExecutionService $execution,
        private PublicationTaskManager $tasks,
        private PublicationConfirmationService $confirmation,
        private QStashOutboxDispatcher $outbox,
        private QStashRenewal $renewals,
        private QStashCover $covers,
    ) {}

    public function supports(string $action): bool
    {
        if (QStashOutboxDispatcher::enabled()) {
            return $this->outbox->ready() && in_array($action, QStashOutboxDispatcher::DISPATCHABLE, true);
        }

        // The isolated executor tests can still exercise publication without provider registration.
        return app()->runningInConsole() && app()->runningUnitTests() && DB::transactionLevel() > 0
            && QStashConfiguration::enabled()
            && in_array($action, ['publish', 'schedule_facebook'], true);
    }

    public static function eligible(PublicationTask $task, ClientContentPublication $target, ClientContentItem $item, bool $registration = false): bool
    {
        if ($task->action === QStashCover::ACTION) {
            return QStashCover::eligible($task, $target, $item);
        }

        if ($task->publication_id !== $target->id || $target->client_content_item_id !== $item->id
            || ! in_array($item->status, ['scheduled', 'publishing', 'needs_review', 'partially_published'], true)
            || ! in_array($item->format, ['feed', 'story', 'reels'], true) || $item->media === []
            || ! in_array($target->platform, ['facebook', 'instagram'], true)
            || ! in_array($target->platform, $item->platforms, true)
            || $item->proposed_at === null || $target->published_at !== null || $target->wasCancelled()
            || ! PublicationExecutionContext::connected($target, $item)) {
            return false;
        }

        if ($task->action === 'renew_schedule') {
            return QStashRenewal::terminal($task, $target) !== null;
        }

        $due = $registration && $task->scheduled_at->isFuture() ? $task->scheduled_at : now('UTC');
        $resume = $task->scheduled_at->eq($target->available_at)
            && $task->logical_key === PublicationTaskManager::logicalKey(
                $target->id, $task->action, $task->version, self::continuationStep($target, $item)
            );
        $original = $task->logical_key === PublicationTaskManager::initialKey($target, $item, $task->action, $task->version);
        if ($task->action === 'confirm_'.$target->platform) {
            return ($resume || $original) && $target->available_at->lte($due)
                && self::canConfirm($target, $item);
        }
        if ($target->hasPublished() || $target->facebook_schedule_id !== null) {
            return false;
        }

        $initial = $target->isUnstarted() && $target->remote_ids === null && ($resume || $original);
        $continuation = $resume && $target->status === 'waiting' && $target->started_at !== null
            && $target->available_at->lte($due);

        return match ($task->action) {
            'schedule_facebook' => $target->platform === 'facebook' && $target->delivery_method === 'facebook'
                && in_array($item->format, ['feed', 'reels'], true) && ($target->remote_ids === null || $target->preparingPhotos())
                && ($initial || $continuation),
            'publish' => $target->delivery_method === 'local' && $target->available_at->lte($due)
                && $item->proposed_at->lte($due) && ($initial || ($continuation
                    && ($target->platform === 'instagram' || $target->remote_ids === null || $target->preparingPhotos()))),
            default => false,
        };
    }

    public static function canConfirm(ClientContentPublication $target, ClientContentItem $item): bool
    {
        if ($target->status === 'review' && $target->canRefreshStatus($item)) {
            return $target->platform === 'facebook' || $target->started_at?->gt(now()->subDay());
        }

        $id = $target->facebook_schedule_id;
        if ($target->platform !== 'facebook' || $target->delivery_method !== 'facebook'
            || ! $id || ! ctype_digit($target->account_id) || ! $target->isUnstarted()
            || ! $item->proposed_at || $target->available_at->lt($item->proposed_at)) {
            return false;
        }

        return match ($item->format) {
            'reels' => ctype_digit($id) && in_array($target->uploadIds(), [null, [$id]], true),
            'feed' => ctype_digit($id) || preg_match('/^'.$target->account_id.'_\d+$/D', $id) === 1,
            default => false,
        };
    }

    public static function continuationStep(ClientContentPublication $target, ClientContentItem $item): string
    {
        return 'resume:'.PublicationExecutionContext::snapshot($target, $item);
    }

    public function handle(PublicationTask $task): Status
    {
        $target = $task->relationLoaded('publication') ? $task->publication : null;
        $item = $target?->contentItem;
        if (! $this->supports($task->action) || ! $target || ! $item || $task->status !== Status::Processing
            || $task->scheduled_at->isFuture() || ($task->action !== 'renew_schedule' && ! self::eligible($task, $target, $item))) {
            throw new QStashException('unavailable', 'Publication execution refused.');
        }

        if ($task->action === 'renew_schedule') {
            return $this->renew($task, $target);
        }
        if ($task->action === QStashCover::ACTION) {
            return $this->covers->handle($task, $target, $item);
        }

        $confirm = str_starts_with($task->action, 'confirm_');
        $context = new PublicationExecutionContext($this->tasks, $task, $confirm ? 30 : self::BUDGET_SECONDS);
        $result = $confirm
            ? $this->confirmation->confirm($target->id, $context)
            : $this->execution->withContext($context)->execute($target->id, $item->id, self::BUDGET_SECONDS);

        return DB::transaction(function () use ($task, $target, $result, $context): Status {
            $current = $this->tasks->lockTarget($target->id);
            $content = $current?->contentItem;
            if (! $current || ! $content || ! $this->tasks->ownsExecution($task, $current)) {
                throw new QStashException('unavailable', 'Execution changed before confirmation.');
            }

            $disposition = self::disposition($result);
            if ($result === Result::InProgress) {
                if (! $this->tasks->recordContention($task->id, (string) $task->lock_token, $current)) {
                    throw new QStashException('unavailable', 'Execution lease changed.');
                }

                return Status::ExecutionUncertain;
            }
            if ($disposition === Status::Pending) {
                if (! $context->matches($current, $content)) {
                    return $this->fail($task, true);
                }
                $action = $this->nextAction($result, $current);
                if ($action === null) {
                    return $this->fail($task, true);
                }
                $this->followUp($task, $current, $content, $action);
            } elseif ($disposition === Status::Cancelled) {
                if (! $current->wasCancelled() && $content->status !== 'draft') {
                    return $this->fail($task, true);
                }
                if (! $this->tasks->finishCancelled($task->id, (string) $task->lock_token)) {
                    throw new QStashException('unavailable', 'Cancellation not confirmed.');
                }

                return Status::Cancelled;
            } elseif ($disposition === Status::Failed) {
                return $this->fail($task, $current->status !== 'failed');
            } elseif ($disposition === Status::ExecutionUncertain || $current->status !== 'published'
                || $current->published_at === null) {
                if ($result === Result::Uncertain && QStashOutboxDispatcher::enabled()
                    && in_array($task->action, ['publish', 'schedule_facebook'], true)
                    && $context->matches($current, $content) && self::canConfirm($current, $content)) {
                    $this->followUp($task, $current, $content, 'confirm_'.$current->platform);
                }

                return $this->fail($task, true);
            }

            if (! $this->tasks->complete($task->id, (string) $task->lock_token)) {
                throw new QStashException('unavailable', 'Could not confirm completion.');
            }

            return Status::Completed;
        });
    }

    private function followUp(PublicationTask $task, ClientContentPublication $target, ClientContentItem $item, string $action): void
    {
        $next = $this->tasks->create($target->id, $action, $target->available_at,
            $task->version, self::continuationStep($target, $item));
        if ($next->id === $task->id || $next->status !== Status::Pending) {
            throw new QStashException('unavailable', 'Follow-up could not be secured.');
        }

        $this->outbox->dispatch($next->id);
    }

    private function renew(PublicationTask $task, ClientContentPublication $target): Status
    {
        return DB::transaction(function () use ($task, $target): Status {
            $current = $this->tasks->lockTarget($target->id);
            if (! $current || ! $this->tasks->ownsExecution($task, $current)) {
                throw new QStashException('unavailable', 'The renewal is no longer current.');
            }

            $next = $this->renewals->advance($task, $current);
            if (! $this->tasks->complete($task->id, (string) $task->lock_token)) {
                throw new QStashException('unavailable', 'Renewal could not be completed.');
            }
            $this->outbox->dispatch($next->id);

            return Status::Completed;
        });
    }

    /** Pending requires a durable successor before the current step may complete. */
    public static function disposition(Result $result): Status
    {
        return match ($result) {
            Result::Published, Result::AlreadyPublished => Status::Completed,
            Result::FacebookScheduled, Result::ConfirmationRequired, Result::MediaProcessing,
            Result::Waiting, Result::NotDue => Status::Pending,
            Result::Cancelled, Result::NoLongerRelevant => Status::Cancelled,
            Result::Failed => Status::Failed,
            Result::NotFound, Result::InProgress, Result::Uncertain, Result::Stale => Status::ExecutionUncertain,
        };
    }

    private function nextAction(Result $result, ClientContentPublication $target): ?string
    {
        if (! $result->needsFollowUp()) {
            return null;
        }

        if ($target->facebook_schedule_id !== null && $target->status === 'pending') {
            return 'confirm_facebook';
        }

        if ($result === Result::ConfirmationRequired) {
            return 'confirm_'.$target->platform;
        }

        if (in_array($result, [Result::Waiting, Result::NotDue, Result::MediaProcessing], true)
            && in_array($target->status, ['pending', 'waiting'], true)) {
            return $target->delivery_method === 'facebook' ? 'schedule_facebook' : 'publish';
        }

        return null;
    }

    private function fail(PublicationTask $task, bool $uncertain): Status
    {
        if (! $this->tasks->executionFailed($task->id, (string) $task->lock_token, $uncertain)) {
            throw new QStashException('unavailable', 'Could not record execution result.');
        }

        return $uncertain ? Status::ExecutionUncertain : Status::Failed;
    }
}
