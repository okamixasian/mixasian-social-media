<?php

namespace App\Services;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\PublicationTask;
use App\Services\QStash\QStashCover;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

final readonly class FacebookReelCoverExecution
{
    public const BACKOFF = [30, 120];

    public function __construct(
        private int $publicationId,
        private int $contentId,
        private string $revision,
        private ?PublicationTask $claim = null,
    ) {}

    private function beforeRequest(int $timeout): void
    {
        $claim = $this->claim;
        $tasks = app(PublicationTaskManager::class);
        if (! $claim || DB::transactionLevel() !== 0 || ! $claim->locked_until?->gt(now()->addSeconds($timeout))
            || ! DB::transaction(function () use ($tasks, $claim): bool {
                $target = $tasks->lockTarget($this->publicationId);
                $item = $target?->contentItem;

                return $target && $item && $item->id === $this->contentId
                    && $tasks->ownsExecution($claim, $target)
                    && QStashCover::eligible($claim, $target, $item)
                    && ($target->coverProgress()['state'] ?? null) === 'uploading'
                    && config('services.meta.facebook_reel_covers')
                    && PublicationExecutionContext::connected($target, $item);
            })) {
            throw new MetaPublicationException('The Facebook cover is no longer current.', uncertain: true);
        }
    }

    /** Compare both source identity and state on every write, including delayed replies. */
    public function record(string $state, int $attempt, ?string $expected = null): bool
    {
        return DB::transaction(function () use ($state, $attempt, $expected): bool {
            $item = ClientContentItem::query()->lockForUpdate()->find($this->contentId);
            $target = $item?->publications()->lockForUpdate()->find($this->publicationId);
            if (! $item || ! $target || ! $this->matches($item, $target)
                || ($this->claim && (! app(PublicationTaskManager::class)->ownsExecution($this->claim, $target)
                    || ! QStashCover::eligible($this->claim, $target, $item)))) {
                return false;
            }

            $previous = $target->coverProgress();
            if ($expected === null ? ($previous['revision'] ?? null) === $this->revision
                : (($previous['revision'] ?? null) !== $this->revision || $previous['state'] !== $expected)) {
                return false;
            }

            if ($state === 'applied' && ! PublicationExecutionContext::connected($target, $item)) {
                FacebookReelCover::checkpoint($item, $target, $this->revision, 'uncertain', $attempt);

                return false;
            }
            FacebookReelCover::checkpoint($item, $target, $this->revision, $state, $attempt);

            return true;
        });
    }

    private function matches(ClientContentItem $item, ClientContentPublication $target): bool
    {
        $video = FacebookReelCover::videoId($item, $target);

        return $video !== null && $target->managedByOutbox() === ($this->claim !== null)
            && FacebookReelCover::revision($item, $target, $video) === $this->revision;
    }

    /** @return array{retryAfter:int}|null */
    public function execute(MetaContentPublisher $publisher): ?array
    {
        if ($this->claim) {
            $publisher = $publisher->withRequestGuard($this->beforeRequest(...));
        }
        $item = ClientContentItem::query()->useWritePdo()->find($this->contentId);
        $target = $item?->publications()->find($this->publicationId);
        if ($target && $target->managedByOutbox() !== ($this->claim !== null)) {
            return null;
        }
        if ($target?->status === 'processing' && $target->facebook_schedule_id !== null
            && ($target->coverProgress()['revision'] ?? null) === $this->revision) {
            return ['retryAfter' => 15];
        }
        if (! $item || ! $target || ! $item->cover || ! $this->matches($item, $target)) {
            return null;
        }
        $progress = $target->coverProgress();
        if (! $progress || $progress['revision'] !== $this->revision
            || ! in_array($progress['state'], ['pending', 'retry', 'uploading'], true)) {
            return null;
        }
        $state = $progress['state'];
        $attempt = $progress['attempt'];
        $video = FacebookReelCover::videoId($item, $target);
        $client = $item->client;
        $connection = $client?->metaConnection;
        if (! config('services.meta.facebook_reel_covers') || ! $client?->is_active || ! $connection
            || $connection->requiresReconnect() || $connection->facebook_page_id !== $target->account_id || ! $video) {
            $this->record('disconnected', $attempt, $state);

            return null;
        }

        $context = ['client_id' => $item->client_id, 'content_id' => $item->id, 'publication_id' => $target->id,
            'delivery_method' => $target->delivery_method, 'platform' => 'facebook', 'format' => 'reels'];
        $token = $connection->access_token;
        if ($state === 'uploading') {
            // A worker stopped after claiming this version. Never repeat an ambiguous POST.
            $this->verify($publisher, $video, $context, $attempt);

            return null;
        }

        $cover = $item->cover;
        $path = $cover['path'];
        $disk = Storage::disk('local');
        if (! str_starts_with($path, $client->contentStorageDirectory().'/') || str_contains($path, '..')
            || str_contains($path, '\\') || $disk->missing($path)) {
            Log::warning('facebook_cover_missing', $context);
            $this->record('failed', $attempt, $state);

            return null;
        }
        $size = $disk->size($path);
        $context += ['bytes' => $size, 'mime' => in_array($cover['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) ? $cover['mime'] : 'unknown'];
        $image = @getimagesize($disk->path($path));
        if ($size <= 0 || $size > 8 * 1024 * 1024 || ! in_array($cover['mime'], ['image/jpeg', 'image/png'], true)
            || $image === false || $image['mime'] !== $cover['mime']) {
            Log::warning('facebook_cover_unsupported', $context);
            $this->record('unsupported', $attempt, $state);

            return null;
        }

        if ($state === 'retry' && isset(self::BACKOFF[$attempt - 1]) && now()->timestamp < $progress['at'] + self::BACKOFF[$attempt - 1]) {
            return ['retryAfter' => $progress['at'] + self::BACKOFF[$attempt - 1] - now()->getTimestamp()];
        }
        if ($attempt >= count(self::BACKOFF) + 1) {
            $this->record('failed', $attempt, $state);

            return null;
        }
        $attempt++;
        if (! $this->record('uploading', $attempt, $state)) {
            return null;
        }
        $context['attempt'] = $attempt;
        try {
            $publisher->uploadFacebookCover($video, $token, $cover);
        } catch (MetaPublicationException $error) {
            $context += $error->diagnostics;
            if ($error->uncertain) {
                $this->verify($publisher, $video, $context, $attempt);

                return null;
            }

            $denied = ($context['http_status'] ?? null) === 403 || in_array($context['graph_code'] ?? null, [10, 190, 200], true);
            $retry = ! $denied && $error->retryable && isset(self::BACKOFF[$attempt - 1]);
            $result = match (true) {
                ($context['graph_code'] ?? null) === 190 => 'disconnected',
                $denied => 'permission',
                $retry => 'retry',
                default => 'failed',
            };
            Log::warning('facebook_cover_'.$result, $context);
            if ($this->record($result, $attempt, 'uploading') && $retry) {
                return ['retryAfter' => self::BACKOFF[$attempt - 1]];
            }

            return null;
        } catch (Throwable $error) {
            Log::warning('facebook_cover_uncertain', $context + ['exception_type' => $error::class]);
            $this->verify($publisher, $video, $context, $attempt);

            return null;
        }

        if ($this->record('applied', $attempt, 'uploading')) {
            Log::info('facebook_cover_applied', $context);
        }

        return null;
    }

    /** @param array<string, int|string|bool|null> $context */
    private function verify(MetaContentPublisher $publisher, string $video, array $context, int $attempt): void
    {
        $item = ClientContentItem::query()->find($this->contentId);
        $target = $item?->publications()->find($this->publicationId);
        if (! $item || ! $target || ! $this->matches($item, $target)) {
            return;
        }
        $client = $item->client;
        $connection = $client?->metaConnection;
        if (! $client?->is_active || ! $connection || $connection->requiresReconnect()
            || $connection->facebook_page_id !== $target->account_id) {
            $this->record('uncertain', $attempt, 'uploading');

            return;
        }

        // GET reports a preferred thumbnail, but not a fingerprint of our file.
        // A previous or automatic thumbnail cannot prove that this upload succeeded.
        try {
            $context['preferred_found'] = $publisher->hasPreferredThumbnail($video, $connection->access_token);
        } catch (Throwable $error) {
            $context['verification_error'] = $error::class;
        }
        Log::warning('facebook_cover_uncertain', $context);
        $this->record('uncertain', $attempt, 'uploading');
    }
}
