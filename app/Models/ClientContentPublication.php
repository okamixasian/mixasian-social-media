<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $client_content_item_id
 * @property string $platform
 * @property string $account_id
 * @property string $status
 * @property Carbon $available_at
 * @property Carbon|null $started_at
 *
 * @phpstan-import-type Progress from \App\Services\InstagramCarousel
 *
 * @property list<string>|Progress|null $remote_ids
 * @property string|null $post_id
 * @property string|null $error
 * @property Carbon|null $published_at
 * @property Carbon|null $insight_checked_at
 * @property string|null $insight_status
 * @property array<string, mixed>|null $insight_snapshot
 */
#[Fillable(['platform', 'account_id', 'status', 'available_at', 'started_at', 'remote_ids', 'post_id', 'error', 'published_at', 'insight_checked_at', 'insight_status', 'insight_snapshot'])]
#[Hidden(['remote_ids'])]
class ClientContentPublication extends Model
{
    public const ACTIVE_STATUSES = ['pending', 'processing', 'waiting', 'sending'];

    /** @return BelongsTo<ClientContentItem, $this> */
    public function contentItem(): BelongsTo
    {
        return $this->belongsTo(ClientContentItem::class, 'client_content_item_id');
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
        $query->whereIn('status', self::ACTIVE_STATUSES)
            ->whereNull('post_id')->whereNull('published_at')
            ->where('available_at', '<=', now());
    }

    /** @param Builder<ClientContentPublication> $query */
    #[Scope]
    protected function instagramConfirmationDue(Builder $query): void
    {
        $query->where('platform', 'instagram')->where('status', 'review')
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
            'insight_checked_at' => 'datetime',
            'insight_snapshot' => 'array',
        ];
    }

    public function isUnstarted(): bool
    {
        return $this->status === 'pending' && $this->started_at === null && $this->post_id === null
            && $this->published_at === null && ! $this->remote_ids;
    }
}
