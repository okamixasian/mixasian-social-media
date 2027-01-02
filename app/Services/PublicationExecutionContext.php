<?php

namespace App\Services;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\ClientMetaConnection;
use App\Models\PublicationTask;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Per-attempt fence. The queue adapter does not need a task or a lease. */
final class PublicationExecutionContext
{
    private string $checkpoint;

    private readonly int $contentId;

    private readonly int $started;

    private readonly int $startedAt;

    public function __construct(
        private readonly PublicationTaskManager $tasks,
        private readonly PublicationTask $claim,
        private readonly int $budget,
    ) {
        $this->started = hrtime(true);
        $this->startedAt = now()->getTimestamp();
        $target = $claim->publication;
        if (! $target || ! $target->contentItem || $claim->lock_token === null) {
            throw new LogicException('Missing execution snapshot.');
        }
        $this->contentId = $target->contentItem->id;
        $this->record($target, $target->contentItem);
    }

    public static function snapshot(ClientContentPublication $target, ClientContentItem $item): string
    {
        return hash('sha256', json_encode([
            $item->id, $item->client_id, $item->format, $item->platforms, $item->caption,
            $item->media, $item->cover, $item->music, $item->link_label, $item->proposed_at?->timestamp,
            $target->id, $target->client_content_item_id, $target->platform, $target->account_id,
            $target->delivery_method, $target->status, $target->available_at->timestamp,
            $target->started_at?->timestamp, self::canonical($target->uploadIds()), $target->facebook_schedule_id,
            $target->post_id, $target->published_at?->timestamp,
        ], JSON_THROW_ON_ERROR));
    }

    /** MySQL JSON may reorder object keys, but the order of upload IDs matters.
     * @param  array<array-key, mixed>|null  $ids
     * @return array<array-key, mixed>|null
     */
    private static function canonical(?array $ids): ?array
    {
        if ($ids !== null && ! array_is_list($ids)) {
            ksort($ids);
            foreach ($ids as $key => $value) {
                if (is_array($value)) {
                    $ids[$key] = self::canonical($value);
                }
            }
        }

        return $ids;
    }

    public function record(ClientContentPublication $target, ClientContentItem $item): void
    {
        $this->checkpoint = self::snapshot($target, $item);
    }

    /** The caller already holds the item and publication locks. */
    public function matches(ClientContentPublication $target, ClientContentItem $item): bool
    {
        return in_array($item->status, ['scheduled', 'publishing', 'needs_review', 'partially_published'], true)
            && $this->checkpoint === self::snapshot($target, $item)
            && $this->tasks->ownsExecution($this->claim, $target);
    }

    public function attempt(): int
    {
        return $this->claim->execution_attempts;
    }

    public function version(): int
    {
        return $this->claim->version;
    }

    /** Check each request separately, including every photo upload. Release locks before HTTP. */
    public function beforeRequest(int $timeout): void
    {
        $valid = DB::transaction(function (): bool {
            $target = $this->claim->publication_id ? $this->tasks->lockTarget($this->claim->publication_id, $this->contentId) : null;

            return $target && $target->contentItem && $this->matches($target, $target->contentItem)
                && self::connected($target, $target->contentItem);
        });
        $elapsed = max((hrtime(true) - $this->started) / 1e9, now()->getTimestamp() - $this->startedAt);
        if (! $valid || $elapsed + $timeout > $this->budget
            || ! $this->claim->locked_until?->gt(now()->addSeconds($timeout))) {
            throw new MetaPublicationException('Publication requires a fresh execution check.', uncertain: true, diagnostics: ['execution_guard' => true]);
        }
    }

    public static function connected(ClientContentPublication $target, ClientContentItem $item): bool
    {
        if ($target->platform === 'instagram') {
            $instagram = ClientMetaConnection::query()->where('client_id', $item->client_id)
                ->whereRelation('client', 'is_active', true)->first();

            return $instagram && ! $instagram->requiresReconnect() && $target->account_id === $instagram->instagram_account_id;
        }

        $client = $item->client()->first();
        $connection = $client?->metaConnection;

        return $client?->is_active && $connection && ! $connection->requiresReconnect()
            && $target->account_id === $connection->facebook_page_id;
    }
}
