<?php

namespace App\Models;

use App\PublicationTaskStatus as Status;
use App\Services\QStash\QStashMessage;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property int|null $publication_id
 * @property string $action
 * @property string $logical_key
 * @property string $provider
 * @property string|null $provider_message_id
 * @property bool|null $deduplicated
 * @property int $version
 * @property Status $status
 * @property CarbonImmutable $scheduled_at
 * @property CarbonImmutable|null $available_at
 * @property int $registration_attempts
 * @property int $execution_attempts
 * @property CarbonImmutable|null $registered_at
 * @property CarbonImmutable|null $locked_until
 * @property string|null $lock_token
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $last_error
 */
#[Fillable(['id', 'publication_id', 'action', 'logical_key', 'version', 'scheduled_at', 'available_at'])]
#[Hidden(['lock_token'])]
class PublicationTask extends Model
{
    use HasUuids;

    /** @return BelongsTo<ClientContentPublication, $this> */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(ClientContentPublication::class, 'publication_id');
    }

    public function message(): QStashMessage
    {
        if ($this->publication_id === null && ! str_starts_with($this->logical_key, 'global:')) {
            throw new DomainException('The publication no longer exists.');
        }

        return QStashMessage::fromArray([
            'task_id' => $this->id,
            'action' => $this->action,
            'version' => $this->version,
            'publication_id' => $this->publication_id,
        ]);
    }

    /** @param Builder<PublicationTask> $query */
    #[Scope]
    protected function readyForRegistration(Builder $query): void
    {
        $query->whereIn('status', [Status::Pending, Status::RegistrationFailed])
            ->where('available_at', '<=', now('UTC'))
            ->where(fn (Builder $targets) => $targets->where('logical_key', 'like', 'global:%')
                ->orWhereHas('publication'));
    }

    /** @param Builder<PublicationTask> $query */
    #[Scope]
    protected function orphaned(Builder $query): void
    {
        $query->where('logical_key', 'like', 'publication:%')->whereDoesntHave('publication');
    }

    /** @param Builder<PublicationTask> $query */
    #[Scope]
    protected function expiredLeases(Builder $query): void
    {
        $query->whereIn('status', [Status::Registering, Status::Processing])
            ->where('locked_until', '<=', now('UTC'));
    }

    /** @param Builder<PublicationTask> $query */
    #[Scope]
    protected function needsReconciliation(Builder $query): void
    {
        $query->whereIn('status', [Status::RegistrationUncertain, Status::ExecutionUncertain]);
    }

    /** @param Builder<PublicationTask> $query */
    #[Scope]
    protected function retired(Builder $query): void
    {
        $query->whereIn('status', [Status::Cancelled, Status::Superseded]);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => Status::class,
            'version' => 'integer',
            'publication_id' => 'integer',
            'deduplicated' => 'boolean',
            'registration_attempts' => 'integer',
            'execution_attempts' => 'integer',
            'scheduled_at' => 'immutable_datetime',
            'available_at' => 'immutable_datetime',
            'registered_at' => 'immutable_datetime',
            'locked_until' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }
}
