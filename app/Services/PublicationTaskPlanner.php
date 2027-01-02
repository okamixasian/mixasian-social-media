<?php

namespace App\Services;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\PublicationTask;
use App\PublicationTaskStatus as Status;
use App\Services\QStash\QStashOutboxDispatcher;
use App\Services\QStash\QStashRenewal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

/** One instance per submission, shared by every destination in its transaction. */
final class PublicationTaskPlanner
{
    /** @var list<string> */
    private array $ids = [];

    private ?bool $qstash = null;

    private ?string $warning = null;

    public function __construct(
        public readonly PublicationLifecycle $changes,
        private readonly PublicationTaskManager $tasks,
        private readonly QStashRenewal $renewals,
        private readonly QStashOutboxDispatcher $outbox,
        private readonly FacebookSchedule $facebook,
    ) {}

    public function useOutbox(string $field): bool
    {
        if ($this->qstash !== null) {
            return $this->qstash;
        }
        $driver = config('services.publish_task_driver');
        if ($driver === 'database') {
            return $this->qstash = false;
        }
        if ($driver !== 'qstash' || ! $this->outbox->ready() || ! Schema::hasTable('publication_tasks')
            || ! Schema::hasColumns('client_content_publications', ['cancellation_token', 'cancellation_started_at', 'cancellation_confirmed_at'])) {
            throw ValidationException::withMessages([$field => 'Schedule registration is unavailable. Ask an administrator to check the publishing configuration.']);
        }

        return $this->qstash = true;
    }

    public function plan(ClientContentItem $item, ClientContentPublication $target, string $field): void
    {
        $qstash = $this->useOutbox($field);
        $this->facebook->plan($item, $target, dispatchToQueue: ! $qstash);
        if (! $qstash) {
            return;
        }

        $this->enqueue($target);
    }

    public function ensureReplacementReady(ClientContentPublication $target, string $field): void
    {
        if (! $this->useOutbox($field) || ! $target->tasks()->where('provider', 'qstash')->whereIn('action', QStashOutboxDispatcher::ACTIONS)
            ->whereNotIn('status', Status::TERMINAL)->lockForUpdate()->first()) {
            throw ValidationException::withMessages([$field => 'This schedule needs its original QStash driver and a current task. Review the publication before editing.']);
        }
    }

    public function replace(ClientContentPublication $target): void
    {
        $tasks = $target->tasks()->where('provider', 'qstash')->orderByDesc('version')->lockForUpdate()->get();
        $version = $tasks->firstOrFail()->version;
        $ids = [];
        foreach ($tasks as $task) {
            if ($task->version === $version && ! in_array($task->status, Status::TERMINAL, true) && $task->provider_message_id !== null) {
                $ids[] = $task->provider_message_id;
            }
        }
        $this->outbox->withdraw($ids);
        $this->enqueue($target, $version);
    }

    private function enqueue(ClientContentPublication $target, ?int $version = null): void
    {
        $action = match (true) {
            $target->facebook_schedule_id !== null => 'confirm_facebook',
            $target->delivery_method === 'facebook' => 'schedule_facebook',
            default => 'publish',
        };
        $time = $action === 'schedule_facebook' ? now('UTC') : $target->available_at;
        $terminal = $version === null ? $this->tasks->create($target->id, $action, $time)
            : $this->tasks->reschedule($target->id, $version, $time, $action);
        $this->ids[] = $this->renewals->prepare($terminal)->id;

        if (count($this->ids) === 1) {
            DB::afterCommit($this->register(...));
        }
    }

    private function register(): void
    {
        $this->warning = 'Your content was saved, but schedule registration could not be confirmed. Check Content before retrying.';
        try {
            $this->outbox->dispatch($this->ids);
            $tasks = PublicationTask::query()->useWritePdo()->whereKey($this->ids)->get(['status', 'registered_at']);
            $confirmed = $tasks->filter(fn (PublicationTask $task) => $task->registered_at !== null
                && ! in_array($task->status, [Status::Cancelled, Status::Superseded], true))->count();
            if ($confirmed === count($this->ids)) {
                $this->warning = null;
            } elseif ($confirmed > 0) {
                $this->warning = 'Your content was saved, but some schedules could not be registered. Review the affected items.';
            } elseif ($tasks->count() === count($this->ids) && $tasks->every(fn (PublicationTask $task) => $task->status === Status::RegistrationFailed)) {
                $this->warning = 'Your content was saved, but schedule registration failed. Check Content before retrying.';
            }
        } catch (Throwable) {
            logger()->warning('Unable to verify initial schedule registration.', ['tasks' => count($this->ids)]);
        }
    }

    /** @return array{type:string,message:string} */
    public function toast(string $success): array
    {
        if ($this->warning !== null) {
            return ['type' => 'warning', 'message' => $this->warning];
        }

        return ['type' => 'success', 'message' => $this->ids === [] ? $success : 'Schedule saved in Mixasian.'];
    }
}
