<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\PublicationTaskStatus as Status;
use App\Services\QStash\QStashOutboxDispatcher;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** One instance per change. Only a confirmed native schedule needs a second transaction. */
final class PublicationLifecycle
{
    /** @var array<int, array{Client, ClientContentItem, ClientContentPublication}> */
    private array $reserved = [];

    /** @var array<int, true> */
    private array $confirmed = [];

    private ?string $cancellationToken = null;

    private bool $revalidated = false;

    private string $field = 'publication';

    private ?bool $hasTasks = null;

    /** @var list<string> */
    private array $withdrawals = [];

    public function __construct(private readonly FacebookSchedule $facebook, private readonly QStashOutboxDispatcher $outbox) {}

    /**
     * The callback must validate and call prepare() before writing any business data.
     * On a remote change it runs again under fresh locks and repeats all validation.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public function run(Closure $change): mixed
    {
        $value = DB::transaction($change);
        if (! $this->reserved) {
            return $value;
        }

        try {
            $started = hrtime(true);
            foreach ($this->reserved as $id => [$client, $item, $target]) {
                if (hrtime(true) - $started > 10_000_000_000) {
                    throw ValidationException::withMessages([$this->field => 'Cancellation paused. Review the remaining schedules and try again.']);
                }
                try {
                    $this->facebook->cancel($client, $item, $target, $this->field);
                } catch (ValidationException $e) {
                    $prefix = $this->confirmed ? 'Facebook already cancelled '.count($this->confirmed).' schedule(s). ' : '';
                    throw ValidationException::withMessages([$this->field => $prefix."Content #{$item->id} (Facebook {$item->format}): ".$e->getMessage()]);
                }
                $this->confirmed[$id] = true;
                // Persist the evidence independently of the caller's second transaction.
                if ($this->cancellationToken !== null && DB::table('client_content_publications')
                    ->where('id', $id)->where('status', 'cancelling')->where('facebook_schedule_id', $target->facebook_schedule_id)
                    ->where('cancellation_token', $this->cancellationToken)
                    ->update(['cancellation_confirmed_at' => now('UTC')]) !== 1) {
                    throw ValidationException::withMessages([$this->field => 'Cancellation ownership changed. Review the Facebook schedule.']);
                }
            }

            return DB::transaction(function () use ($change) {
                $this->release(false);
                $result = $change();
                if (! $this->revalidated) {
                    throw ValidationException::withMessages([$this->field => 'The schedule changed during cancellation. Review the publication results.']);
                }

                return $result;
            });
        } catch (Throwable $exception) {
            // A rollback cannot undo a remote DELETE. Keep its ID and never re-arm that target.
            $this->withdrawals = [];
            DB::transaction(fn () => $this->release(true));
            throw $exception;
        }
    }

    private function release(bool $failed): void
    {
        foreach ($this->reserved as $id => [$client, $item, $target]) {
            Client::query()->whereKey($client->id)->lockForUpdate()->first();
            $current = ClientContentItem::query()->where('client_id', $client->id)->lockForUpdate()->find($item->id);
            $row = $current?->publications()->where('facebook_schedule_id', $target->facebook_schedule_id)
                ->where('status', 'cancelling')
                ->when($this->cancellationToken, fn ($query, $token) => $query->where('cancellation_token', $token))->lockForUpdate()->find($id);
            if (! $row) {
                if ($failed) {
                    continue;
                }
                throw ValidationException::withMessages([$this->field => 'The Facebook schedule changed. Review the publication results.']);
            }
            if ($failed && isset($this->confirmed[$id])) {
                $this->retire($row);
                $row->update(['status' => 'cancelled', 'error' => 'Facebook cancelled this schedule before the local change failed. Review before scheduling again.']);
                $current->refreshPublicationStatus();
            } else {
                // Do not change updated_at: Clear All Content checks the original confirmation snapshot.
                DB::table('client_content_publications')->where('id', $id)->update(['status' => $target->status] +
                    ($this->cancellationToken === null ? [] : ['cancellation_token' => null, 'cancellation_started_at' => null, 'cancellation_confirmed_at' => null]));
            }
        }
    }

    /** @param iterable<ClientContentPublication> $targets */
    public function prepare(Client $client, iterable $targets, string $field, bool $cancelRemote = true): bool
    {
        $this->field = $field;
        $remote = [];
        foreach ($targets as $target) {
            // Legacy cover-only edits have their own revision fence and may replace an uploading cover.
            if ($cancelRemote || $target->managedByOutbox()) {
                $this->guard($target, $field);
            }
            if (! $cancelRemote || ! $target->hasFacebookSchedule() || $target->facebook_schedule_id === null
                || $target->hasPublished() || $target->failedBeforePublication()) {
                continue;
            }
            $item = $target->contentItem;
            if (! $item || $item->client_id !== $client->id || ! $target->canCancel()) {
                throw ValidationException::withMessages([$field => $target->blockReason()]);
            }
            $error = $target->facebookChangeError($item, $client->metaConnection);
            if ($error !== null) {
                throw ValidationException::withMessages([$field => $error]);
            }
            $remote[$target->id] = [$client, $item, $target];
        }

        if ($this->confirmed) {
            foreach ($remote as $id => [, , $target]) {
                if (! isset($this->confirmed[$id]) || $this->reserved[$id][2]->facebook_schedule_id !== $target->facebook_schedule_id) {
                    throw ValidationException::withMessages([$field => 'The schedule changed. Review the latest publication results.']);
                }
            }
            if (count($remote) !== count($this->confirmed)) {
                throw ValidationException::withMessages([$field => 'The publication changed. Review the latest schedule.']);
            }

            $this->revalidated = true;

            return true;
        }
        if (! $remote) {
            return true;
        }

        if (DB::transactionLevel() !== 1 && ! app()->runningUnitTests()) {
            throw ValidationException::withMessages([$field => 'Finish the current operation before changing this schedule.']);
        }

        // The status excludes both queue workers and webhooks while the network request runs.
        $this->reserved = $remote;
        $reservation = ['status' => 'cancelling'];
        if (Schema::hasColumn('client_content_publications', 'cancellation_token')) {
            $this->cancellationToken = (string) Str::uuid();
            $reservation += ['cancellation_token' => $this->cancellationToken, 'cancellation_started_at' => now('UTC'), 'cancellation_confirmed_at' => null];
        }
        DB::table('client_content_publications')->whereIn('id', array_keys($remote))->update($reservation);

        return false;
    }

    public function guard(ClientContentPublication $target, string $field): void
    {
        if (in_array($target->status, ['processing', 'sending', 'cancelling'], true)
            || ($target->coverProgress()['state'] ?? '') === 'uploading') {
            throw ValidationException::withMessages([$field => 'Publishing is in progress. Wait for it to finish, then try again.']);
        }

        if (! ($this->hasTasks ??= Schema::hasTable('publication_tasks'))) {
            return;
        }
        $tasks = $target->tasks()->where('provider', 'qstash')
            ->whereIn('status', [Status::Processing, Status::ExecutionUncertain])->lockForUpdate()->get();
        foreach ($tasks as $task) {
            if ($task->status === Status::Processing || ($field === 'slot' && $task->status === Status::ExecutionUncertain) || (! $target->hasPublished() && ! $target->wasCancelled()
                && ! ($target->facebook_schedule_id && $target->canCancel()))) {
                throw ValidationException::withMessages([$field => 'Publication is in progress or its result is uncertain. Check the publication before trying again.']);
            }
        }
    }

    /** Invalidate under the publication lock. Provider deletion is only a best-effort optimization. */
    public function retire(ClientContentPublication $target, bool $withdraw = true): void
    {
        if (! ($this->hasTasks ??= Schema::hasTable('publication_tasks'))) {
            return;
        }

        $pending = $target->tasks()->where('provider', 'qstash')->whereNotIn('status', Status::TERMINAL);
        if ($withdraw) {
            foreach ((clone $pending)->whereNotNull('provider_message_id')->lockForUpdate()->pluck('provider_message_id') as $messageId) {
                $this->withdrawals[] = $messageId;
                if (count($this->withdrawals) === 1) {
                    DB::afterCommit(fn () => $this->outbox->withdraw($this->withdrawals));
                }
            }
        }
        $pending->update(['status' => Status::Cancelled, 'cancelled_at' => now('UTC'), 'available_at' => null,
            'locked_until' => null, 'lock_token' => null, 'last_error' => 'lifecycle_cancelled']);

    }

    /** @param 'remove'|'disconnect'|'deactivate' $action */
    public function cancelForClient(Client $client, string $field, string $action = 'remove'): bool
    {
        $items = $client->contentItems()
            ->whereHas('publications')
            ->with(['publications' => fn ($query) => $query->orderBy('id')->lockForUpdate()])
            ->lockForUpdate()->orderBy('id')->get();

        $schedules = [];
        foreach ($items as $item) {
            foreach ($item->publications as $target) {
                $this->guard($target, $field);
                if ($target->hasPublished() || $target->failedBeforePublication()) {
                    continue;
                }
                if (! $target->canCancel()) {
                    throw ValidationException::withMessages([$field => "Content #{$item->id}: ".$target->blockReason()]);
                }
                if ($target->hasFacebookSchedule()) {
                    $schedules[] = $target;
                }
            }
        }
        if (! $this->prepare($client, $schedules, $field)) {
            return false;
        }

        foreach ($items as $item) {
            foreach ($item->publications as $target) {
                if ($action === 'remove') {
                    $this->retire($target);

                    continue;
                }
                if (! in_array($target, $schedules, true) && ! ($target->managedByOutbox() && $target->canCancel())) {
                    continue;
                }
                if ($action === 'deactivate' && ! $target->managedByOutbox()) {
                    $target->update(['delivery_method' => 'local', 'facebook_schedule_id' => null, 'remote_ids' => null,
                        'status' => 'pending', 'started_at' => null, 'available_at' => $item->proposed_at ?? $target->available_at]);
                } else {
                    $this->retire($target);
                    $target->update(['status' => 'cancelled', 'error' => 'Scheduling stopped because the client or connection changed.']);
                }
                $item->refreshPublicationStatus();
            }
        }

        return true;
    }
}
