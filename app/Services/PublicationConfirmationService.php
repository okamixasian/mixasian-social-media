<?php

namespace App\Services;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\PublicationExecutionResult as Result;
use Illuminate\Support\Facades\DB;

/** Read-only Meta checks shared by queue and webhook executions. */
final readonly class PublicationConfirmationService
{
    public function __construct(private MetaContentPublisher $publisher) {}

    public function confirm(int $id, ?PublicationExecutionContext $context = null): Result
    {
        $result = ClientContentPublication::confirmationLock($id)->get(function () use ($id, $context): Result {
            $target = ClientContentPublication::query()->useWritePdo()
                ->when(! $context, fn ($query) => $query->instagramConfirmationDue())
                ->with('contentItem.client.metaConnection')->find($id);
            $item = $target?->contentItem;
            if (! $target || ! $item || $target->available_at->isFuture() || (! $context && $target->managedByOutbox())) {
                return Result::Stale;
            }

            $publisher = $context ? $this->publisher->withRequestGuard($context->beforeRequest(...)) : $this->publisher;
            $changes = $target->status === 'published' ? [] : ($target->platform === 'instagram'
                ? $this->instagram($publisher, $target, $item)
                : $this->facebook($publisher, $target, $item));

            return DB::transaction(function () use ($target, $context, $changes): Result {
                $item = ClientContentItem::query()->whereKey($target->client_content_item_id)->lockForUpdate()->first();
                $current = $item?->publications()->whereKey($target->id)->where('status', $target->status)
                    ->where('available_at', $target->available_at)->lockForUpdate()->first();
                if (! $item || ! $current || ($context && (! $context->matches($current, $item)
                    || ! PublicationExecutionContext::connected($current, $item)))
                    || (! $context && $current->managedByOutbox())) {
                    return Result::Stale;
                }

                if ($current->platform === 'instagram' && ($current->getRawOriginal() !== $target->getRawOriginal()
                    || $item->getRawOriginal() !== $target->contentItem->getRawOriginal() || $item->status === 'draft'
                    || ! in_array('instagram', $item->platforms, true)
                    || ($changes !== null && ! $context && ! PublicationExecutionContext::connected($current, $item)))) {
                    return Result::Stale;
                }

                if ($changes === null) {
                    // Keep the original review timestamp as the anchor of the five-minute window.
                    $next = now()->addMinute();
                    $deadline = $current->started_at?->copy()->addDay();
                    if (! $deadline) {
                        return Result::Uncertain;
                    }
                    $again = $next->lte($current->updated_at->copy()->addMinutes(5)) && $next->lt($deadline);
                    ClientContentPublication::withoutTimestamps(fn () => $current->update(['available_at' => $again ? $next : $deadline]));
                    $context?->record($current, $item);

                    return $again ? Result::ConfirmationRequired : Result::Uncertain;
                }

                $current->fill($changes);
                if ($current->platform === 'instagram' && $current->status === 'published') {
                    InstagramPostIdResolver::confirm($current, $item, $target->status !== 'published');
                }
                $current->saveOrFail();
                if ($target->status !== 'published') {
                    $item->refreshPublicationStatus();
                }
                if ($current->platform === 'facebook') {
                    FacebookReelCover::afterConfirmation($item, $current);
                }
                $context?->record($current, $item);

                return match ($current->status) {
                    'published' => Result::Published,
                    'failed' => Result::Failed,
                    'pending' => Result::ConfirmationRequired,
                    default => Result::Uncertain,
                };
            });
        });

        return $result === false ? Result::InProgress : $result;
    }

    /** @return array<string,mixed>|null */
    private function instagram(MetaContentPublisher $publisher, ClientContentPublication $target, ClientContentItem $item): ?array
    {
        $connection = $item->client?->metaConnection;
        if (! $connection || $connection->requiresReconnect() || $connection->instagram_account_id !== $target->account_id) {
            return null;
        }

        if (InstagramPostIdResolver::hasReceipt($target, $item)) {
            return ['status' => 'published', 'published_at' => $target->published_at ?? now(), 'error' => null];
        }

        try {
            $status = blank($target->post_id)
                ? $publisher->instagramStatus($target, $connection->access_token)
                : ($publisher->instagramMediaPublished($target, $connection->instagram_user_access_token ?: $connection->access_token) ? 'PUBLISHED' : null);
        } catch (MetaPublicationException) {
            return null;
        }

        return match ($status) {
            'PUBLISHED' => ['status' => 'published', 'published_at' => $target->published_at ?? now(), 'error' => null],
            'ERROR' => ['status' => 'failed', 'error' => 'Instagram could not complete publication for this media.'],
            'EXPIRED' => ['status' => 'failed', 'error' => 'The Instagram media container expired before publication.'],
            default => null,
        };
    }

    /** @return array<string,mixed> */
    private function facebook(MetaContentPublisher $publisher, ClientContentPublication $target, ClientContentItem $item): array
    {
        $connection = $item->client?->metaConnection;
        $slot = $item->proposed_at;
        if (! $connection || $connection->requiresReconnect() || $connection->facebook_page_id !== $target->account_id || ! $slot) {
            return ['status' => 'review', 'error' => 'Check the Facebook destination and schedule.'];
        }

        $reel = $item->format === 'reels';
        try {
            $result = $publisher->facebookStatus($target, $reel, $connection->access_token);
        } catch (MetaPublicationException $error) {
            if (($error->diagnostics['processing'] ?? false) && $target->facebook_schedule_id && $slot->gt(now()->subMinutes(10))) {
                return ['status' => 'pending', 'available_at' => now()->addMinute(), 'error' => null];
            }

            return ['status' => 'review', 'error' => $error->getMessage()];
        }

        $id = $result['id'];
        if ($result['published']) {
            return [
                'status' => 'published', 'post_id' => $id, 'error' => null,
                'facebook_schedule_id' => $target->hasFacebookSchedule() ? $id : null,
                'published_at' => $reel && $result['time'] !== null && $result['time'] <= now()->timestamp
                    ? now()->setTimestamp($result['time']) : now(),
            ];
        }

        if (! $target->hasFacebookSchedule() || $result['time'] !== $slot->timestamp || $slot->lte(now()->subMinutes(10))) {
            return [
                'status' => 'review', 'facebook_schedule_id' => $target->hasFacebookSchedule() ? $id : null,
                'error' => 'Facebook has not confirmed the expected publishing time. Check the Page.',
            ];
        }

        return [
            'status' => 'pending', 'facebook_schedule_id' => $id, 'error' => null,
            'available_at' => $slot->isFuture() ? $slot : now()->addMinute(),
        ];
    }
}
