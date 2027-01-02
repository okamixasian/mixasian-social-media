<?php

namespace App\Services;

use App\Jobs\PublishClientContent;
use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class FacebookSchedule
{
    public function __construct(private MetaContentPublisher $publisher) {}

    public static function eligible(ClientContentItem $item): bool
    {
        if ($item->proposed_at === null) {
            return false;
        }

        $seconds = $item->proposed_at->getTimestamp() - now()->getTimestamp();

        return match ($item->format) {
            'feed' => config('services.meta.facebook_schedule_feed') && $seconds >= 600 && $seconds <= 75 * 86400,
            'reels' => config('services.meta.facebook_schedule_reels') && $seconds > 600 && $seconds <= 29 * 86400,
            default => false,
        };
    }

    public function plan(ClientContentItem $item, ClientContentPublication $target, bool $dispatchToQueue = true): void
    {
        $remote = $target->platform === 'facebook' && self::eligible($item);
        $target->fill([
            'delivery_method' => $remote ? 'facebook' : 'local',
            'available_at' => $item->proposed_at,
            'facebook_schedule_id' => null, 'remote_ids' => null,
            'started_at' => null, 'error' => null, 'status' => 'pending',
        ]);
        $item->publications()->save($target);

        if ($remote && $dispatchToQueue) {
            DB::afterCommit(static function () use ($target): void {
                // A queue outage must not trigger file cleanup after a successful commit.
                try {
                    PublishClientContent::dispatch($target->id, $target->client_content_item_id)
                        ->onConnection(config('queue.default') === 'sync' ? 'database' : null)
                        ->onQueue(PublishClientContent::QUEUE);
                } catch (Throwable $exception) {
                    Log::warning('Facebook dispatch deferred to the next scheduler pass.', [
                        'publication_id' => $target->id, 'exception_type' => $exception::class,
                    ]);
                }
            });
        }
    }

    /** The caller holds the client, item and publication locks. */
    public function cancel(Client $client, ClientContentItem $item, ClientContentPublication $target, string $field): void
    {
        if (! $target->hasFacebookSchedule() || $target->failedBeforePublication()) {
            return;
        }

        if (! $target->canCancel()) {
            throw ValidationException::withMessages([$field => $target->blockReason()]);
        }

        $id = $target->facebook_schedule_id;
        if ($id === null) {
            return;
        }

        $connection = $client->metaConnection;
        $reason = $target->facebookChangeError($item, $connection);
        if ($reason !== null || ! $connection) {
            throw ValidationException::withMessages([$field => $reason ?? 'Reconnect the original Facebook Page to cancel its schedule.']);
        }

        // available_at is also the worker's next verification time. Compare the original schedule, even during an edit.
        $expected = $item->getOriginal('proposed_at');
        if ($expected === null || $item->client_id !== $client->id || $target->platform !== 'facebook' || $target->client_content_item_id !== $item->id) {
            throw ValidationException::withMessages([$field => 'Could not verify the original Facebook schedule for this content.']);
        }
        try {
            $status = $this->publisher->facebookStatus($target, $item->getOriginal('format') === 'reels', $connection->access_token);
        } catch (MetaPublicationException $error) {
            $this->logFailure($target, $item, 'status', $error);
            throw ValidationException::withMessages([$field => 'Could not verify the Facebook schedule. '.$error->getMessage()]);
        }

        if ($status['published']) {
            throw ValidationException::withMessages([$field => 'Facebook reports that this content has already been published.']);
        }
        if ($status['time'] === null) {
            throw ValidationException::withMessages([$field => 'Facebook did not return the scheduled publish time. Check the schedule on the Page before trying again.']);
        }
        if ($status['time'] !== $expected->getTimestamp()) {
            $facebookTime = now(ClientContentItem::TIMEZONE)->setTimestamp($status['time'])->format('d M Y H:i:s');
            $localTime = $expected->timezone(ClientContentItem::TIMEZONE)->format('d M Y H:i:s');
            throw ValidationException::withMessages([$field => "Facebook shows $facebookTime WITA, but Mixasian has $localTime WITA. Check the schedule on the Page."]);
        }
        if ($status['time'] <= now()->addSeconds(15)->getTimestamp()) {
            throw ValidationException::withMessages([$field => 'The Facebook publish time has passed or is within 15 seconds. Wait for publication status to update.']);
        }

        try {
            $this->publisher->cancelFacebookSchedule($id, $connection->access_token);
        } catch (MetaPublicationException $error) {
            $this->logFailure($target, $item, 'cancel', $error);
            throw ValidationException::withMessages([$field => 'Could not confirm cancellation on Facebook. '.$error->getMessage()]);
        }

        // A later failure (e.g. another deletion in the same batch) cannot undo a confirmed remote cancellation.
        DB::afterRollBack(static function () use ($target, $id): void {
            DB::transaction(static function () use ($target, $id): void {
                $item = ClientContentItem::query()->lockForUpdate()->find($target->client_content_item_id);
                $current = $item?->publications()->whereKey($target->id)->where('facebook_schedule_id', $id)
                    ->whereIn('status', ['pending', 'review', 'waiting', 'failed'])->whereNull('post_id')->whereNull('published_at')->lockForUpdate()->first();
                if ($item && $current) {
                    $current->update(['status' => 'cancelled', 'error' => 'Facebook cancelled this schedule before the local change failed. Review before scheduling again.']);
                    $item->refreshPublicationStatus();
                }
            });
        });
    }

    private function logFailure(ClientContentPublication $target, ClientContentItem $item, string $stage, MetaPublicationException $error): void
    {
        Log::warning('Facebook schedule check failed.', [
            'client_id' => $item->client_id, 'content_id' => $item->id, 'publication_id' => $target->id,
            'format' => $item->format, 'stage' => $stage, 'status' => $target->status,
            'delivery_method' => $target->delivery_method, 'uncertain' => $error->uncertain,
        ] + $error->diagnostics);
    }

    /**
     * The caller holds the client lock. Preflight all targets before the first remote cancellation.
     *
     * @param  'remove'|'disconnect'|'deactivate'  $action
     */
    public function cancelForClient(Client $client, string $field, string $action = 'remove'): void
    {
        $items = $client->contentItems()
            ->whereHas('publications', fn ($query) => $query->whereNotIn('status', ['published', 'cancelled']))
            ->with(['publications' => fn ($query) => $query->lockForUpdate()])
            ->lockForUpdate()->orderBy('id')->get();

        $schedules = [];

        foreach ($items as $item) {
            foreach ($item->publications as $target) {
                if ($target->hasPublished() || $target->failedBeforePublication()) {
                    continue;
                }
                if (! $target->canCancel()) {
                    throw ValidationException::withMessages([$field => "Content #{$item->id}: ".$target->blockReason()]);
                }
                if ($target->hasFacebookSchedule()) {
                    $schedules[] = [$item, $target];
                }
            }
        }

        // Reserve time for the final status check and DELETE (seven seconds each) and the local commit.
        $started = hrtime(true);
        $cancelled = 0;
        foreach ($schedules as [$item, $target]) {
            try {
                if ($target->facebook_schedule_id !== null && hrtime(true) - $started > 10_000_000_000) {
                    throw ValidationException::withMessages([$field => 'Cancellation paused to avoid a timeout. Review the remaining schedules and try again.']);
                }
                $this->cancel($client, $item, $target, $field);
            } catch (ValidationException $error) {
                $previous = $cancelled ? "Facebook already cancelled $cancelled schedule(s). " : '';
                throw ValidationException::withMessages([$field => $previous."Content #{$item->id}: ".$error->getMessage()]);
            }
            if ($target->facebook_schedule_id !== null) {
                $cancelled++;
            }
            if ($action === 'deactivate') {
                $target->update(['delivery_method' => 'local', 'facebook_schedule_id' => null, 'remote_ids' => null,
                    'status' => 'pending', 'started_at' => null, 'available_at' => $item->proposed_at ?? $target->available_at]);
                $item->refreshPublicationStatus();
            } elseif ($action === 'disconnect') {
                $target->update(['status' => 'cancelled', 'error' => 'Facebook scheduling was cancelled when the Page was disconnected.']);
                $item->refreshPublicationStatus();
            }
        }
    }
}
