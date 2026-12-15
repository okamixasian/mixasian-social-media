<?php

namespace App\Jobs;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Services\MetaContentPublisher;
use App\Services\MetaPublicationException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ConfirmInstagramPublication implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 20;

    public int $uniqueFor = 120;

    public function __construct(public readonly int $publicationId) {}

    public function uniqueId(): string
    {
        return (string) $this->publicationId;
    }

    public function handle(MetaContentPublisher $publisher): void
    {
        $target = ClientContentPublication::query()->instagramConfirmationDue()
            ->with('contentItem.client.metaConnection')->find($this->publicationId);
        if ($target === null) {
            return;
        }

        $connection = $target->contentItem?->client?->metaConnection;
        $status = null;
        if ($connection !== null && ! $connection->requiresReconnect() && $connection->instagram_account_id === $target->account_id) {
            try {
                $status = $publisher->instagramStatus($target, $connection->access_token);
            } catch (MetaPublicationException) {
                // Keep the result under review until a status check succeeds.
            }
        }

        DB::transaction(function () use ($target, $status): void {
            $item = ClientContentItem::query()->whereKey($target->client_content_item_id)->lockForUpdate()->first();
            $current = $item?->publications()->whereKey($target->id)->where('status', 'review')
                ->where('available_at', $target->available_at)->lockForUpdate()->first();
            if ($item === null || $current === null) {
                return;
            }

            $result = match ($status) {
                'PUBLISHED' => ['status' => 'published', 'published_at' => now(), 'error' => null],
                'ERROR' => ['status' => 'failed', 'error' => 'Instagram could not complete publication for this media.'],
                'EXPIRED' => ['status' => 'failed', 'error' => 'The Instagram media container expired before publication.'],
                default => null,
            };

            if ($result !== null) {
                $current->update($result);
                $item->refreshPublicationStatus();

                return;
            }

            $nextCheck = now()->addMinute();
            if ($nextCheck->greaterThan($current->updated_at->copy()->addMinutes(5))) {
                $nextCheck = $current->started_at->copy()->addDay();
            }

            // Preserve when the publication entered review while advancing its next check.
            ClientContentPublication::withoutTimestamps(fn () => $current->update(['available_at' => $nextCheck]));
        });
    }
}
