<?php

namespace App\Services\QStash;

use App\Models\ClientContentPublication;
use App\Models\PublicationTask;
use App\PublicationTaskStatus as Status;
use App\Services\FacebookReelCover;
use App\Services\PublicationTaskManager;
use Illuminate\Support\Facades\DB;
use Throwable;

final readonly class QStashTaskDelivery
{
    public function __construct(
        private PublicationTaskManager $tasks,
        private ?QStashExecutionHandler $handler = null,
    ) {}

    /** Only acknowledge a completed execution or a delivery that is provably obsolete. */
    public function receive(QStashMessage $message): void
    {
        $task = PublicationTask::query()->useWritePdo()->find($message->taskId);
        if (! $task) {
            throw new QStashException('unavailable', 'Task not found.');
        }

        if ($task->provider !== 'qstash' || $task->action !== $message->action || $task->version !== $message->version) {
            throw new QStashException('invalid_task', 'Task identity mismatch.');
        }

        if ($task->publication_id === null && $message->publicationId !== null
            && str_starts_with($task->logical_key, "publication:{$message->publicationId}:")) {
            return;
        }

        if ($task->publication_id !== $message->publicationId
            || ($task->publication_id === null && ! str_starts_with($task->logical_key, 'global:'))) {
            throw new QStashException('invalid_task', 'Task scope mismatch.');
        }

        if (in_array($task->status, [Status::Completed, Status::Cancelled, Status::Superseded], true)) {
            return;
        }
        if ($task->status === Status::Processing && $task->lock_token !== null && $task->locked_until?->lte(now())) {
            $this->tasks->expireLease($task->id, $task->lock_token);

            throw new QStashException('execution_uncertain', 'Execution lease expired.');
        }
        if ($task->status === Status::Failed) {
            throw new QStashException('invalid_task', 'Task already failed.');
        }

        if (! in_array($task->status, [Status::Registering, Status::Registered, Status::RegistrationUncertain], true)
            || $task->scheduled_at->isFuture() || ! $this->handler?->supports($message->action)) {
            throw new QStashException('unavailable', 'Task is not ready for execution.');
        }

        if (QStashOutboxDispatcher::enabled() && DB::transactionLevel() !== 0) {
            throw new QStashException('unavailable', 'Execution requires a committed task.');
        }

        $claimed = $this->claim($message);
        if (! $claimed) {
            return;
        }
        $token = $claimed->lock_token;
        if ($token === null) {
            throw new QStashException('unavailable', 'Execution lease unavailable.');
        }

        try {
            $status = $this->handler->handle($claimed);
        } catch (Throwable) {
            $this->tasks->executionFailed($claimed->id, $token);
            $this->tasks->expireLease($claimed->id, $token);

            throw new QStashException('execution_uncertain', 'Task outcome is uncertain.');
        }

        if ($status === Status::Failed) {
            throw new QStashException('invalid_task', 'Publication failed.');
        }
        if (! in_array($status, [Status::Completed, Status::Cancelled, Status::Superseded], true)
            || ! PublicationTask::query()->useWritePdo()->whereKey($claimed->id)->where('status', $status)->exists()) {
            throw new QStashException('unavailable', 'Task completion not confirmed.');
        }
    }

    private function claim(QStashMessage $message): ?PublicationTask
    {
        return DB::transaction(function () use ($message): ?PublicationTask {
            $claimed = $this->tasks->claimExecution($message);
            if (! $claimed || $claimed->provider !== 'qstash') {
                throw new QStashException('unavailable', 'Execution claim refused.');
            }

            if ($claimed->publication_id !== null) {
                $publication = $claimed->publication;
                if (! $publication || ! $this->eligible($publication, $claimed)) {
                    if ($publication && $claimed->action === QStashCover::ACTION && QStashOutboxDispatcher::enabled()
                        && ! in_array($publication->status, ['cancelling', 'processing'], true)
                        && $this->tasks->finishCancelled($claimed->id, (string) $claimed->lock_token)) {
                        return null;
                    }

                    throw new QStashException('unavailable', 'Publication is not ready.');
                }
            }

            return $claimed;
        });
    }

    private function eligible(ClientContentPublication $publication, PublicationTask $task): bool
    {
        $action = $task->action;
        $item = $publication->contentItem;
        if (! $item || $item->status === 'draft' || $publication->wasCancelled()
            || ! in_array($publication->platform, $item->platforms, true)) {
            return false;
        }

        if (QStashOutboxDispatcher::enabled()) {
            return QStashPublicationHandler::eligible($task, $publication, $item);
        }

        return match ($action) {
            'publish', 'schedule_facebook' => QStashPublicationHandler::eligible($task, $publication, $item),
            'renew_schedule' => $publication->isUnstarted() && $publication->facebook_schedule_id === null,
            'confirm_instagram', 'confirm_facebook' => $action === 'confirm_'.$publication->platform
                && ($publication->canRefreshStatus($item)
                    || ($publication->platform === 'facebook' && $publication->facebook_schedule_id !== null && $publication->isUnstarted())),
            'apply_facebook_cover' => FacebookReelCover::videoId($item, $publication) !== null,
            default => false,
        };
    }
}
