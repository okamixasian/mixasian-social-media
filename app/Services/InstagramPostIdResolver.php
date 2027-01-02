<?php

namespace App\Services;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\PublicationTaskStatus as Status;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** A container proves delivery, but only the original media_publish receipt identifies the post. */
final class InstagramPostIdResolver
{
    public const CONFLICT = 'Conflicting Instagram Media IDs. Check Instagram before using publication details.';

    public const UNAVAILABLE = 'Your content is published, but the Instagram Post ID is not available yet.';

    public const RECOVERED = 'Instagram Post ID recovered successfully.';

    /** @param list<string> $children */
    public static function valid(ClientContentPublication $target, string $id, array $children = []): bool
    {
        $ids = $target->remote_ids ?? [];
        $storedChildren = $ids['children'] ?? [];

        return preg_match('/\A[1-9][0-9]{0,79}\z/', $id) === 1
            && ! in_array($id, $ids, true)
            && is_array($storedChildren) && ! in_array($id, $storedChildren, true)
            && ! in_array($id, $children, true);
    }

    private static function key(ClientContentPublication $target, ClientContentItem $item, ?int $version): string
    {
        // Keep the original receipt keys for videos and Stories, including music renders.
        $media = $item->format === 'feed' ? $item->instagramMedia() : $item->media;

        return 'instagram:publish-receipt:'.hash('sha256', json_encode([
            $item->client_id, $item->id, $item->format, $item->proposed_at?->timestamp,
            $item->platforms, $item->caption, array_column($media, 'path'), array_column($media, 'mime'),
            $target->id, $target->account_id, $target->started_at?->timestamp, $version,
            $target->remote_ids['parent'] ?? $target->remote_ids[0] ?? null,
        ], JSON_THROW_ON_ERROR));
    }

    /** Save evidence independently before the final transaction, including for a late response. */
    public static function remember(ClientContentPublication $target, ClientContentItem $item, ?int $version, string $id): bool
    {
        if ($target->platform !== 'instagram' || ! self::valid($target, $id)) {
            return false;
        }

        $key = self::key($target, $item, $version);
        try {
            if (! Cache::add($key, $id, 86400) && Cache::get($key) !== $id) {
                Cache::put($key, self::CONFLICT, 86400);

                return false;
            }
        } catch (Throwable) {
            // Failure of the secondary checkpoint must not discard the primary response.
            Log::warning('Instagram receipt checkpoint unavailable.', ['publication_id' => $target->id]);
        }

        return true;
    }

    public static function revision(ClientContentPublication $target): ?int
    {
        return Schema::hasTable('publication_tasks')
            ? $target->tasks()->where('provider', 'qstash')->max('version') : null;
    }

    private static function receipt(ClientContentPublication $target, ClientContentItem $item, ?int $version): ?string
    {
        try {
            $id = Cache::get(self::key($target, $item, $version));

            return is_string($id) ? $id : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** A late primary response can outlive a failed database write or an expired container. */
    public static function hasReceipt(ClientContentPublication $target, ClientContentItem $item): bool
    {
        if (filled($target->post_id) || $target->error === self::CONFLICT || ! $target->canRefreshStatus($item)) {
            return false;
        }
        $id = self::receipt($target, $item, self::revision($target));

        return $id !== null && self::valid($target, $id);
    }

    /** The caller holds the item and publication locks. This method never calls Meta. */
    public static function confirm(ClientContentPublication $target, ClientContentItem $item, bool $firstConfirmation): void
    {
        $version = self::revision($target);
        $id = self::receipt($target, $item, $version);
        $missing = blank($target->post_id);
        if ($target->error === self::CONFLICT || $id === self::CONFLICT || ($id !== null && ! $missing && $target->post_id !== $id)) {
            $target->error = self::CONFLICT;
        } elseif ($missing && $id !== null && self::valid($target, $id)) {
            $target->post_id = $id;
            $target->error = null;
            $target->insight_checked_at = null;
            $target->insight_status = null;
        }

        if (blank($target->post_id) && $target->error !== self::CONFLICT && $target->published_at !== null) {
            $published = $target->published_at;
            if ($firstConfirmation) {
                $target->available_at = $published->copy()->addMinute();
            } elseif ($target->available_at->gt($published) && ! $target->available_at->isFuture()) {
                // Only look for late receipts at +1, +3 and +5 minutes. Never poll the media list.
                $target->available_at = match (true) {
                    now()->lt($published->copy()->addMinutes(3)) => $published->copy()->addMinutes(3),
                    now()->lt($published->copy()->addMinutes(5)) => $published->copy()->addMinutes(5),
                    default => $published,
                };
            }
        }

        if ($version !== null) {
            // Retain the original error and attempts for audit. Do not touch a live execution lease.
            $target->tasks()->where('version', $version)->where('provider', 'qstash')
                ->whereIn('action', ['publish', 'confirm_instagram'])->where('status', Status::ExecutionUncertain)
                ->whereNull('lock_token')->update(['status' => Status::Completed, 'completed_at' => now(), 'available_at' => null]);
        }
    }
}
