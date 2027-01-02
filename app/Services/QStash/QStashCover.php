<?php

namespace App\Services\QStash;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\PublicationTask;
use App\PublicationTaskStatus as Status;
use App\Services\FacebookReelCover;
use App\Services\FacebookReelCoverExecution;
use App\Services\MetaContentPublisher;
use App\Services\PublicationTaskManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class QStashCover
{
    public const ACTION = 'apply_facebook_cover';

    public function __construct(
        private PublicationTaskManager $tasks,
        private QStashOutboxDispatcher $outbox,
        private MetaContentPublisher $publisher,
    ) {}

    /** The upload checkpoint belongs to the same attempt, but allows verification only. */
    private static function step(ClientContentPublication $target, ClientContentItem $item): ?string
    {
        $video = FacebookReelCover::videoId($item, $target);
        $progress = $target->coverProgress();
        if (! $video || ! $progress || ! $item->cover || ! ctype_digit($target->account_id)
            || ! in_array($item->status, ['scheduled', 'publishing', 'published', 'partially_published', 'needs_review'], true)
            || FacebookReelCover::revision($item, $target, $video) !== $progress['revision']) {
            return null;
        }

        $attempt = match ($progress['state']) {
            'pending' => $progress['attempt'] === 0 ? 0 : -1,
            'retry' => $progress['attempt'] > 0 ? $progress['attempt'] : -1,
            'uploading' => $progress['attempt'] - 1,
            default => -1,
        };

        return $attempt >= 0 && $attempt <= count(FacebookReelCoverExecution::BACKOFF)
            ? 'cover:'.$progress['revision'].':'.$attempt : null;
    }

    public static function eligible(PublicationTask $task, ClientContentPublication $target, ClientContentItem $item): bool
    {
        $step = self::step($target, $item);

        return $step !== null && $task->action === self::ACTION && $task->provider === 'qstash'
            && $task->publication_id === $target->id && $target->managedByOutbox()
            && $task->logical_key === PublicationTaskManager::logicalKey($target->id, self::ACTION, $task->version, $step);
    }

    /** Caller holds the publication lock. A cover never starts a publication revision. */
    public function plan(ClientContentPublication $target, ClientContentItem $item, bool $dispatch = true): ?PublicationTask
    {
        $step = self::step($target, $item);
        $progress = $target->coverProgress();
        if (! $step || ! $progress) {
            return null;
        }
        $version = $target->tasks()->where('provider', 'qstash')->whereIn('action', QStashOutboxDispatcher::ACTIONS)
            ->orderByDesc('version')->lockForUpdate()->value('version');
        if (! $version) {
            return null;
        }

        $delay = $progress['state'] === 'retry' ? FacebookReelCoverExecution::BACKOFF[$progress['attempt'] - 1] : 0;
        $at = CarbonImmutable::createFromTimestampUTC($progress['at'] + $delay);
        $task = $this->tasks->create($target->id, self::ACTION, $at, $version, $step);
        if ($task->status !== Status::Pending) {
            return null;
        }
        if ($dispatch) {
            $this->outbox->dispatch($task->id);
        }

        return $task;
    }

    /** Called under content and publication locks. Never use the main publication repair path. */
    public function repair(PublicationTask $row, ClientContentPublication $target, ClientContentItem $item): ?PublicationTask
    {
        $task = $this->tasks->lockCurrentTask($row->id, $target);
        if (! $task || $task->status !== Status::ExecutionUncertain || $task->lock_token !== null
            || in_array($target->status, ['cancelling', 'processing'], true)) {
            return null;
        }
        if (! self::eligible($task, $target, $item)) {
            // A crash can leave a durable retry checkpoint but no successor.
            $task->forceFill(['status' => Status::Cancelled, 'cancelled_at' => now('UTC'), 'last_error' => 'cover_step_obsolete'])->saveOrFail();

            return $this->plan($target, $item, dispatch: false);
        }
        if ($task->registration_attempts >= QStashOutboxDispatcher::MAX_ATTEMPTS) {
            $progress = $target->coverProgress();
            if ($progress) {
                FacebookReelCover::checkpoint($item, $target, $progress['revision'],
                    $progress['state'] === 'uploading' ? 'uncertain' : 'failed', $progress['attempt']);
            }
            $task->forceFill(['status' => Status::Failed, 'last_error' => 'cover_recovery_limit'])->saveOrFail();

            return null;
        }
        // Same attempt and task ID. An uploading checkpoint allows only GET /thumbnails.
        $task->forceFill(['status' => Status::RegistrationFailed, 'available_at' => now('UTC'), 'last_error' => 'cover_interrupted'])->saveOrFail();

        return $task;
    }

    public function handle(PublicationTask $task, ClientContentPublication $target, ClientContentItem $item): Status
    {
        $progress = $target->coverProgress();
        if (! $progress || ! self::eligible($task, $target, $item)) {
            throw new QStashException('invalid_task', 'Cover identity changed.');
        }
        $execution = new FacebookReelCoverExecution($target->id, $item->id, $progress['revision'], $task);
        $result = $execution->execute($this->publisher);

        return DB::transaction(function () use ($task, $target, $result): Status {
            $current = $this->tasks->lockTarget($target->id);
            $content = $current?->contentItem;
            if (! $current || ! $content || ! $this->tasks->ownsExecution($task, $current)) {
                throw new QStashException('unavailable', 'Cover lease changed.');
            }

            if ($result && ! $this->plan($current, $content)) {
                throw new QStashException('unavailable', 'Cover retry unavailable.');
            }
            if (! $this->tasks->complete($task->id, (string) $task->lock_token)) {
                throw new QStashException('unavailable', 'Cover completion unavailable.');
            }

            // The outcome, including permanent failure, belongs only to the cover checkpoint.
            return Status::Completed;
        });
    }
}
