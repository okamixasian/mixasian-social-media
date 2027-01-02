<?php

namespace App\Models;

use App\PublicationTaskStatus;
use App\Services\QStash\QStashOutboxDispatcher;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * @property int $id
 * @property int $client_content_item_id
 * @property string $platform
 * @property string $account_id
 * @property string $status
 * @property string $delivery_method
 * @property string|null $facebook_schedule_id
 * @property Carbon $available_at
 * @property Carbon|null $started_at
 *
 * @phpstan-import-type Progress from \App\Services\InstagramCarousel
 * @phpstan-import-type ReelProgress from \App\Services\FacebookReelCover
 *
 * @property list<string>|Progress|ReelProgress|array{facebook_photos: list<string>, revision: string}|null $remote_ids
 * @property string|null $post_id
 * @property string|null $error
 * @property Carbon|null $published_at
 * @property string|null $cancellation_token
 * @property Carbon|null $cancellation_started_at
 * @property Carbon|null $cancellation_confirmed_at
 * @property Carbon|null $insight_checked_at
 * @property string|null $insight_status
 * @property array<string, mixed>|null $insight_snapshot
 */
#[Fillable(['delivery_method', 'facebook_schedule_id', 'platform', 'account_id', 'status', 'available_at', 'started_at', 'remote_ids', 'post_id', 'error', 'published_at', 'cancellation_token', 'cancellation_started_at', 'cancellation_confirmed_at', 'insight_checked_at', 'insight_status', 'insight_snapshot'])]
#[Hidden(['remote_ids', 'facebook_schedule_id'])]
class ClientContentPublication extends Model
{
    public const ACTIVE_STATUSES = ['pending', 'processing', 'waiting', 'sending'];

    /** @return array{revision:string,state:string,attempt:int,at:int}|null */
    public function coverProgress(): ?array
    {
        $progress = $this->remote_ids['cover'] ?? null;
        if (! is_array($progress) || ! is_string($progress['revision'] ?? null)
            || ! is_string($progress['state'] ?? null) || ! is_int($progress['attempt'] ?? null)
            || ! is_int($progress['at'] ?? null) || $progress['attempt'] < 0 || $progress['attempt'] > 3) {
            return null;
        }

        return [
            'revision' => $progress['revision'], 'state' => $progress['state'],
            'attempt' => $progress['attempt'], 'at' => $progress['at'],
        ];
    }

    /** Keep cover delivery metadata out of video identity and cancellation checks.
     * @return array<array-key,mixed>|null
     */
    public function uploadIds(): ?array
    {
        $ids = $this->remote_ids;
        if ($this->platform === 'facebook' && isset($ids['video_id'], $ids['cover'])
            && count($ids) === 2 && $this->coverProgress() !== null && is_string($ids['video_id'])) {
            return [$ids['video_id']];
        }

        return $ids;
    }

    public static function confirmationLock(int $id): Lock
    {
        return Cache::lock('publication-confirmation:'.$id, 45);
    }

    public function canRefreshStatus(ClientContentItem $item): bool
    {
        $awaiting = in_array($this->status, ['review', 'waiting'], true)
            || ($this->status === 'sending' && $this->available_at->isPast());
        if (! $awaiting || $this->client_content_item_id !== $item->id || $item->status === 'draft'
            || ! in_array($this->platform, $item->platforms, true) || ! ctype_digit($this->account_id)) {
            return false;
        }

        $ids = $this->uploadIds();
        $scheduleId = $this->facebook_schedule_id;
        if ($this->platform === 'instagram') {
            if ($this->post_id !== null) {
                return ctype_digit($this->post_id) && ! in_array($this->post_id, $ids ?? [], true);
            }
            if ($this->published_at !== null) {
                return false;
            }
            if (isset($ids['parent'])) {
                return $item->format === 'feed' && is_string($ids['parent']) && ctype_digit($ids['parent']);
            }

            // The publish step persists a single container ID, including the parent of a carousel.
            return $ids !== null && array_is_list($ids) && count($ids) === 1 && is_string($ids[0]) && ctype_digit($ids[0]);
        }
        if ($this->platform !== 'facebook' || $this->hasPublished()) {
            return false;
        }
        if ($item->format === 'reels') {
            $video = $scheduleId ?? $ids[0] ?? null;

            return is_string($video) && ctype_digit($video) && ($ids === null || $ids === [$video]);
        }
        if ($item->format !== 'feed') {
            return false;
        }
        if ($scheduleId !== null) {
            return ctype_digit($scheduleId) || preg_match('/^'.$this->account_id.'_\d+$/D', $scheduleId) === 1;
        }

        // A lost Feed response can still be matched by the exact list of uploaded photos.
        if (! $ids || ! array_is_list($ids)) {
            return false;
        }
        foreach ($ids as $id) {
            if (! is_string($id) || ! ctype_digit($id)) {
                return false;
            }
        }

        return true;
    }

    public function hasFacebookSchedule(): bool
    {
        return $this->platform === 'facebook' && ($this->delivery_method === 'facebook' || $this->facebook_schedule_id !== null);
    }

    public function hasPublished(): bool
    {
        return $this->status === 'published' || $this->post_id !== null || $this->published_at !== null;
    }

    public function wasCancelled(): bool
    {
        // Before explicit cancellation records, these two operations kept the old ID for diagnostics.
        return $this->status === 'cancelled' || ($this->status === 'failed' && $this->platform === 'facebook'
            && in_array($this->error, [
                'Facebook cancelled this schedule before the local change failed. Review before scheduling again.',
                'Facebook scheduling was cancelled when the Page was disconnected.',
            ], true));
    }

    public function isUnstarted(): bool
    {
        if ($this->status !== 'pending' || $this->hasPublished()) {
            return false;
        }

        // A confirmed schedule is not an upload in progress, even if an older worker left started_at set.
        if ($this->hasFacebookSchedule() && $this->facebook_schedule_id !== null) {
            return true;
        }

        return $this->started_at === null && ! $this->remote_ids;
    }

    public function preparingPhotos(): bool
    {
        return $this->platform === 'facebook' && $this->facebook_schedule_id === null
            && in_array($this->status, ['processing', 'waiting'], true)
            && isset($this->remote_ids['facebook_photos'], $this->remote_ids['revision']);
    }

    public function hasUnverifiedFacebookUpload(): bool
    {
        if ($this->platform !== 'facebook' || $this->hasFacebookSchedule() || $this->remote_ids === null) {
            return false;
        }

        // Legacy waiting records do not prove whether the upload was already submitted.
        return in_array($this->status, ['pending', 'processing'], true)
            || ($this->status === 'waiting' && $this->delivery_method !== 'local');
    }

    public function canCancel(): bool
    {
        if ($this->hasPublished() || $this->wasCancelled() || $this->hasUnverifiedFacebookUpload()) {
            return false;
        }

        return $this->isUnstarted()
            || ($this->status === 'waiting' && ! $this->hasFacebookSchedule())
            || ($this->hasFacebookSchedule() && $this->facebook_schedule_id !== null
                && in_array($this->status, ['review', 'waiting', 'failed'], true));
    }

    public function failedBeforePublication(): bool
    {
        return ! $this->hasPublished() && ($this->wasCancelled()
            || ($this->status === 'failed' && $this->facebook_schedule_id === null));
    }

    public function facebookChangeError(ClientContentItem $item, ?ClientMetaConnection $connection): ?string
    {
        if (! $this->hasFacebookSchedule() || $this->facebook_schedule_id === null || ! $this->canCancel()) {
            return null;
        }
        if (! $connection || $connection->requiresReconnect() || $this->account_id !== $connection->facebook_page_id) {
            return 'Reconnect the original Facebook Page to cancel its schedule.';
        }
        $original = $item->getOriginal('proposed_at');
        if (! $original || ! in_array($item->getOriginal('format'), ['feed', 'reels'], true)) {
            return 'Could not verify the original Facebook schedule for this content.';
        }
        if ($original->getTimestamp() <= now()->addSeconds(15)->getTimestamp()) {
            return 'The Facebook publish time has passed or is within 15 seconds. Wait for publication status to update.';
        }

        return null;
    }

    public function blockReason(): string
    {
        $name = ucfirst($this->platform);

        return match (true) {
            $this->hasPublished() => "This content has already been published on $name.",
            $this->hasUnverifiedFacebookUpload() => 'An earlier Facebook upload was found. Check the Page before publishing again.',
            $this->wasCancelled() => "The $name schedule was cancelled. Check the publication results.",
            $this->status === 'failed' => "$name publication failed. Check the publication results.",
            $this->status === 'review' => "$name publication needs review. Check the publication results.",
            $this->status === 'sending' => "$name is confirming publication. Wait for the result.",
            default => "$name is still processing this schedule. Try again shortly.",
        };
    }

    /** @return BelongsTo<ClientContentItem, $this> */
    public function contentItem(): BelongsTo
    {
        return $this->belongsTo(ClientContentItem::class, 'client_content_item_id');
    }

    /** @return HasMany<PublicationTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(PublicationTask::class, 'publication_id');
    }

    public function managedByOutbox(): bool
    {
        return Schema::hasTable('publication_tasks') && $this->tasks()->where('provider', 'qstash')
            ->whereIn('action', QStashOutboxDispatcher::ACTIONS)->exists();
    }

    /** @param Builder<ClientContentPublication> $query */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', 'published');
    }

    /** @param Builder<ClientContentPublication> $query */
    #[Scope]
    protected function due(Builder $query): void
    {
        // Also recover missed after-commit dispatches and interrupted Facebook confirmations.
        // Skip publications actively owned by QStash tasks to prevent double execution with HTTP cron.
        $query->whereNull('post_id')->whereNull('published_at')
            ->whereDoesntHave('tasks', fn (Builder $tasks) => $tasks
                ->where('provider', 'qstash')
                ->whereNotIn('status', PublicationTaskStatus::TERMINAL))
            ->where(function (Builder $jobs): void {
                $jobs->where(fn (Builder $due) => $due->whereIn('status', self::ACTIVE_STATUSES)
                    ->where('available_at', '<=', now()))
                    ->orWhere(fn (Builder $early) => $early->where('delivery_method', 'facebook')
                        ->where('status', 'pending')->whereNull('facebook_schedule_id'))
                    ->orWhere(fn (Builder $review) => $review->where(fn (Builder $fb) => $fb
                        ->where('delivery_method', 'facebook')->orWhereNotNull('facebook_schedule_id'))
                        ->where('status', 'review')->where('available_at', '<=', now())
                        ->whereRelation('contentItem', 'proposed_at', '>', now()->subDay()));
            });
    }

    /** @param Builder<ClientContentPublication> $query */
    #[Scope]
    protected function instagramReceiptDue(Builder $query): void
    {
        $query->where('platform', 'instagram')->where('status', 'published')
            ->where(fn (Builder $missing) => $missing->whereNull('post_id')->orWhere('post_id', ''))
            ->whereNull('error')->where('published_at', '>=', now()->subMinutes(15))
            ->whereColumn('available_at', '>', 'published_at')->where('available_at', '<=', now());
    }

    /** @param Builder<ClientContentPublication> $query */
    #[Scope]
    protected function instagramConfirmationDue(Builder $query): void
    {
        $query->where('platform', 'instagram')->where('status', 'review')->whereNull('post_id')->whereNull('published_at')
            ->whereDoesntHave('tasks', fn (Builder $tasks) => $tasks
                ->where('provider', 'qstash')
                ->whereNotIn('status', PublicationTaskStatus::TERMINAL))
            ->whereJsonLength('remote_ids', '>', 0)
            ->where('started_at', '>', now()->subDay())
            ->where('available_at', '<=', now());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'available_at' => 'datetime',
            'started_at' => 'datetime',
            'remote_ids' => 'array',
            'published_at' => 'datetime',
            'cancellation_started_at' => 'datetime',
            'cancellation_confirmed_at' => 'datetime',
            'insight_checked_at' => 'datetime',
            'insight_snapshot' => 'array',
        ];
    }
}
