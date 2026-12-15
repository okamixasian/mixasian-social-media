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
use Illuminate\Support\Facades\Log;
use Throwable;

class PublishClientContent implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const QUEUE = 'content-publishing';

    public int $tries = 1;

    public int $timeout = 80;

    public int $uniqueFor = 180;

    public function __construct(
        public readonly int $publicationId,
        public readonly int $contentId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->publicationId;
    }

    public function handle(MetaContentPublisher $publisher): void
    {
        $target = $this->claim();
        $item = $target?->contentItem;
        if ($target === null || $item === null) {
            return;
        }

        try {
            if ($target->started_at?->lessThanOrEqualTo(now()->subMinutes(10))) {
                throw new MetaPublicationException('Meta processing did not finish in time. Review the media before scheduling again.');
            }

            $token = $this->currentToken($target, $item);
            $target->remote_ids ??= $publisher->prepare($target, $item, $token);

            if (! $publisher->ready($target, $token)) {
                $this->waitForMeta($target);

                return;
            }

            $token = $this->currentToken($target, $item);
            if (! $this->transition($target, ['status' => 'sending', 'remote_ids' => $target->remote_ids])) {
                return;
            }

            $target->status = 'sending';
            $postId = $publisher->publish($target, $item, $token);
            $this->transition($target, ['status' => 'published', 'post_id' => $postId, 'published_at' => now(), 'error' => null]);
        } catch (MetaPublicationException $exception) {
            if ($exception->retryable && $target->status !== 'sending') {
                $this->waitForMeta($target);

                return;
            }

            $this->transition($target, [
                'status' => $exception->uncertain ? 'review' : 'failed',
                'error' => $exception->uncertain ? 'Meta confirmation is uncertain. Check the account before publishing again.' : $exception->getMessage(),
            ]);
        } catch (Throwable $exception) {
            Log::error('Scheduled content processing failed.', [
                'publication_id' => $target->id,
                'exception_type' => $exception::class,
            ]);
            $sending = $target->status === 'sending';
            $this->transition($target, [
                'status' => $sending ? 'review' : 'failed',
                'error' => $sending ? 'Check the Meta account before publishing again.' : 'The scheduled media could not be processed.',
            ]);
        }
    }

    private function claim(): ?ClientContentPublication
    {
        return DB::transaction(function (): ?ClientContentPublication {
            $item = ClientContentItem::query()->whereKey($this->contentId)->lockForUpdate()->first();
            if ($item === null || ! in_array($item->status, ['scheduled', 'publishing'], true)) {
                return null;
            }

            $target = $item->publications()->due()->whereKey($this->publicationId)->lockForUpdate()->first();
            if ($target === null) {
                return null;
            }

            if ($target->status === 'sending') {
                $target->update([
                    'status' => 'review',
                    'available_at' => now(),
                    'error' => 'The worker stopped during publication. Check the Meta account before publishing again.',
                ]);
                $item->refreshPublicationStatus();

                return null;
            }

            $target->update([
                'status' => 'processing',
                'available_at' => now()->addMinutes(3),
                'started_at' => $target->started_at ?? now(),
            ]);
            if ($item->status === 'scheduled') {
                $item->forceFill(['status' => 'publishing'])->save();
            }

            return $target;
        });
    }

    private function currentToken(ClientContentPublication $target, ClientContentItem $item): string
    {
        $client = $item->client()->first();
        $connection = $client?->metaConnection;
        if (! $client?->is_active || $connection === null || $connection->requiresReconnect()) {
            throw new MetaPublicationException('Activate the client and reconnect Meta before publishing.');
        }

        $accountId = $target->platform === 'instagram' ? $connection->instagram_account_id : $connection->facebook_page_id;
        if ($accountId !== $target->account_id) {
            throw new MetaPublicationException('The destination account changed after this content was scheduled.');
        }

        return $connection->access_token;
    }

    private function waitForMeta(ClientContentPublication $target): void
    {
        $this->transition($target, [
            'status' => 'waiting',
            'remote_ids' => $target->remote_ids,
            'available_at' => now()->addMinute(),
        ]);
    }

    /** @param array<string, mixed> $changes */
    private function transition(ClientContentPublication $target, array $changes): bool
    {
        return DB::transaction(function () use ($target, $changes): bool {
            $item = ClientContentItem::query()->whereKey($this->contentId)->lockForUpdate()->first();
            $current = $item?->publications()->whereKey($target->id)
                ->whereIn('status', ['processing', 'sending'])
                ->where('available_at', $target->available_at)->lockForUpdate()->first();
            if ($item === null || $current === null) {
                return false;
            }

            if ($changes['status'] === 'review') {
                $changes['available_at'] = now();
            }

            $current->update($changes);
            if (! in_array($current->status, ClientContentPublication::ACTIVE_STATUSES, true)) {
                $item->refreshPublicationStatus();
            }

            return true;
        });
    }
}
