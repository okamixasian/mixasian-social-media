<?php

namespace App\Services;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessClientContentPublication
{
    public function __construct(private MetaContentPublisher $publisher) {}

    /** @return 'skipped'|'published'|'waiting'|'review'|'failed' */
    public function handle(int $publicationId, int $contentId, int $timeout = 80, ?float $cronBudget = null): string
    {
        $started = hrtime(true);
        $budget = $cronBudget === null ? $timeout - 15 : (int) floor($cronBudget) - 3;
        $target = $this->claim($publicationId, $contentId);
        $item = $target?->contentItem;
        if ($target === null || $item === null) {
            return 'skipped';
        }

        $isCarousel = InstagramCarousel::applies($target, $item);
        $carousel = null;
        try {
            if ($isCarousel) {
                $carousel = new InstagramCarousel($target, $item);
                $result = $this->prepareCarousel($target, $item, $carousel, $started, $budget, $cronBudget !== null);
            } else {
                $result = $this->prepare($target, $item, min(35, max(1, $budget)), $started, $budget);
            }
            if ($result !== 'ready') {
                return $result;
            }

            $token = $this->currentToken($target, $item, $carousel);
            if (! $this->transition($target, ['status' => 'sending', 'remote_ids' => $target->remote_ids], $carousel)) {
                return 'skipped';
            }

            $target->status = 'sending';
            $postId = $this->publisher->publish($target, $item, $token);
            $this->transition($target, ['status' => 'published', 'post_id' => $postId, 'published_at' => now(), 'error' => null]);

            return 'published';
        } catch (MetaPublicationException $exception) {
            if ($isCarousel) {
                return $this->carouselFailure($target, $item, $carousel, $exception);
            }
            if ($exception->retryable && $target->status !== 'sending') {
                $this->waitForMeta($target);

                return 'waiting';
            }

            $status = $exception->uncertain ? 'review' : 'failed';
            $this->transition($target, [
                'status' => $status,
                'remote_ids' => $target->remote_ids,
                'error' => $exception->uncertain ? 'Meta confirmation is uncertain. Check the account before publishing again.' : $exception->getMessage(),
            ]);

            return $status;
        } catch (Throwable $exception) {
            Log::error('Scheduled content processing failed.', [
                'publication_id' => $target->id,
                'exception_type' => $exception::class,
            ]);
            $sending = $target->status === 'sending';
            $status = $sending ? 'review' : 'failed';
            $this->transition($target, [
                'status' => $status,
                'error' => $sending ? 'Check the Meta account before publishing again.' : 'The scheduled media could not be processed.',
            ]);

            return $status;
        }
    }

    /** @return 'skipped'|'waiting'|'ready' */
    private function prepare(ClientContentPublication $target, ClientContentItem $item, int $timeout, int $started, int $budget): string
    {
        if ($target->started_at?->lessThanOrEqualTo(now()->subMinutes(10))) {
            if ($target->platform === 'instagram' && ! $target->remote_ids) {
                throw new MetaPublicationException('Instagram did not return a media container ID in time. Check the public media URL and connection before scheduling again.');
            }

            throw new MetaPublicationException('Meta processing did not finish in time. Review the media before scheduling again.');
        }

        $token = $this->currentToken($target, $item);
        if ($target->remote_ids === null) {
            $target->remote_ids = $this->publisher->prepare($target, $item, $token, $timeout);

            // Checkpoint before polling so a worker interruption can resume the same container.
            if ($target->platform === 'instagram' && ! $this->transition($target, [
                'status' => 'processing',
                'remote_ids' => $target->remote_ids,
            ])) {
                return 'skipped';
            }
        }

        if ($target->platform === 'instagram' && (hrtime(true) - $started) / 1e9 + 14 > $budget) {
            $this->waitForMeta($target);

            return 'waiting';
        }

        if (! $this->publisher->ready($target, $token)) {
            $this->waitForMeta($target);

            return 'waiting';
        }

        return 'ready';
    }

    /** @return 'skipped'|'waiting'|'ready' */
    private function prepareCarousel(
        ClientContentPublication $target,
        ClientContentItem $item,
        InstagramCarousel $carousel,
        int $started, int $budget, bool $cron,
    ): string {
        while (! $carousel->finished()) {
            $carousel->checkDeadline();
            $remaining = (int) floor($budget - (hrtime(true) - $started) / 1e9);
            $required = $carousel->requiredSeconds();
            if ($cron && in_array($carousel->stage(), ['child_create', 'parent_create'], true)) {
                $required = min($required, max(7, $remaining));
            }
            if ($required > $remaining) {
                $this->waitForMeta($target, carousel: $carousel);

                return 'waiting';
            }

            $token = $this->currentToken($target, $item, $carousel);
            $advance = $carousel->advance($this->publisher, $token, $required);
            if (! $advance) {
                $this->waitForMeta($target, carousel: $carousel);

                return 'waiting';
            }
            if (! $carousel->finished() && ! $this->transition($target, [
                'status' => 'processing',
                'remote_ids' => $target->remote_ids,
            ], $carousel)) {
                return 'skipped';
            }
        }

        $carousel->checkDeadline();

        return 'ready';
    }

    /** @return 'waiting'|'review'|'failed' */
    private function carouselFailure(
        ClientContentPublication $target,
        ClientContentItem $item,
        ?InstagramCarousel $carousel,
        MetaPublicationException $exception,
    ): string {
        $info = $exception->diagnostics;
        $sending = $target->status === 'sending';
        $timeout = ($info['http_status'] ?? null) === 408;
        $permanent = in_array($info['graph_code'] ?? null, [190, 10, 200], true);
        $retry = ! $sending && ! $permanent && ($exception->retryable || $timeout);
        $review = ($sending && ($exception->uncertain || $timeout)) || ($info['container_status'] ?? null) === 'PUBLISHED';

        Log::warning('Instagram carousel request failed.', [
            'publication_id' => $target->id,
            'content_id' => $item->id,
            'stage' => $carousel?->stage() ?? 'validation',
            'exception_type' => $exception::class,
            'media_index' => $carousel?->index(),
            'media_count' => count($item->media),
            'retryable' => $retry,
            'review' => $review,
        ] + $info);

        if ($retry) {
            $this->waitForMeta($target, ($info['rate_limited'] ?? false) ? 5 : 1, $carousel);

            return 'waiting';
        }

        $this->transition($target, [
            'status' => $review ? 'review' : 'failed',
            'remote_ids' => $target->remote_ids,
            'error' => $review
                ? 'Instagram could not confirm the publication. Check the account before publishing again.'
                : $exception->getMessage(),
        ]);

        return $review ? 'review' : 'failed';
    }

    private function claim(int $publicationId, int $contentId): ?ClientContentPublication
    {
        return DB::transaction(function () use ($publicationId, $contentId): ?ClientContentPublication {
            $item = ClientContentItem::query()->whereKey($contentId)->lockForUpdate()->first();
            if ($item === null || ! in_array($item->status, ['scheduled', 'publishing'], true)) {
                return null;
            }

            $target = $item->publications()->due()->whereKey($publicationId)->lockForUpdate()->first();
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

    private function currentToken(ClientContentPublication $target, ClientContentItem $item, ?InstagramCarousel $carousel = null): string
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

        $carousel?->verifyConnection($connection);

        return $connection->access_token;
    }

    private function waitForMeta(ClientContentPublication $target, int $minutes = 1, ?InstagramCarousel $carousel = null): void
    {
        $this->transition($target, [
            'status' => 'waiting',
            'remote_ids' => $target->remote_ids,
            'available_at' => now()->addMinutes($minutes),
        ], $carousel);
    }

    /** @param array<string, mixed> $changes */
    private function transition(ClientContentPublication $target, array $changes, ?InstagramCarousel $carousel = null): bool
    {
        return DB::transaction(function () use ($target, $changes, $carousel): bool {
            $item = ClientContentItem::query()->whereKey($target->client_content_item_id)->lockForUpdate()->first();
            $current = $item?->publications()->whereKey($target->id)
                ->where('status', $target->status)
                ->whereNull('post_id')->whereNull('published_at')
                ->where('available_at', $target->available_at)->lockForUpdate()->first();
            if ($item === null || $current === null) {
                return false;
            }

            if ($carousel !== null && (! $carousel->matches($current, $item) || $item->status !== 'publishing')) {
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
