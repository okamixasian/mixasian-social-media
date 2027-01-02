<?php

namespace App\Services\QStash;

use App\Models\ClientContentPublication;
use App\Models\PublicationTask;
use App\PublicationTaskStatus as Status;
use App\Services\PublicationTaskManager;
use Carbon\CarbonImmutable;

final readonly class QStashRenewal
{
    public function __construct(private PublicationTaskManager $tasks) {}

    /** Keep the terminal row and its exact action and deadline. Only the wake-up is registered. */
    public function prepare(PublicationTask $terminal): PublicationTask
    {
        $days = config('services.qstash.max_delay_days');
        if (! is_int($days) || $days < 1 || ! $terminal->publication_id) {
            return $terminal;
        }

        $at = CarbonImmutable::now('UTC')->startOfSecond()->addDays(min(6, $days));
        if ($terminal->scheduled_at->lte($at)) {
            return $terminal;
        }

        $terminal->forceFill(['available_at' => null])->saveOrFail();

        return $this->tasks->create($terminal->publication_id, 'renew_schedule', $at, $terminal->version,
            self::step($terminal, $at));
    }

    private static function step(PublicationTask $terminal, CarbonImmutable $at): string
    {
        return implode(':', ['renew', $terminal->id, $terminal->action, $terminal->scheduled_at->timestamp, $at->timestamp]);
    }

    /** Called under the publication lock, both at registration and at execution. */
    public static function terminal(PublicationTask $renewal, ClientContentPublication $target): ?PublicationTask
    {
        $item = $target->contentItem;
        if (! $item || $renewal->action !== 'renew_schedule' || $renewal->publication_id !== $target->id) {
            return null;
        }

        $parked = $target->tasks()->where('version', $renewal->version)->where('provider', 'qstash')
            ->where('status', Status::Pending)->whereNull('available_at')->whereNull('provider_message_id')
            ->whereIn('action', ['publish', 'confirm_facebook', 'confirm_instagram', 'schedule_facebook'])
            ->where('scheduled_at', '>', $renewal->scheduled_at)->lockForUpdate()->get();

        foreach ($parked as $terminal) {
            $key = PublicationTaskManager::logicalKey($target->id, 'renew_schedule', $renewal->version,
                self::step($terminal, $renewal->scheduled_at));
            if ($renewal->logical_key === $key && QStashPublicationHandler::eligible($terminal, $target, $item, true)) {
                return $terminal;
            }
        }

        return null;
    }

    /** The caller completes the renewal and releases or replaces the wake-up atomically. */
    public function advance(PublicationTask $renewal, ClientContentPublication $target): PublicationTask
    {
        $terminal = self::terminal($renewal, $target)
            ?? throw new QStashException('unavailable', 'The original task is no longer available.');
        $next = $this->prepare($terminal);
        if ($next->is($terminal)) {
            $terminal->forceFill(['available_at' => now('UTC')])->saveOrFail();
        }

        return $next;
    }
}
