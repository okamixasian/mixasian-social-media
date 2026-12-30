<?php

namespace App\Jobs;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Services\ClientContentFiles;
use App\Services\FacebookReelCover;
use App\Services\MetaContentPublisher;
use App\Services\MetaPublicationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ApplyFacebookReelCover implements ShouldQueue
{
    use Queueable;

    public int $timeout = 30;

    public int $tries = 6;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(
        public readonly int $publicationId,
        public readonly int $contentId,
        public readonly string $revision,
    ) {}

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        // Serialize even different revisions of one Reel, without blocking video jobs.
        return [(new WithoutOverlapping('facebook-cover:'.$this->publicationId))->releaseAfter(15)->expireAfter(45)];
    }

    /** Compare both source identity and state on every write, including delayed replies. */
    public function record(string $state, int $attempt, ?string $expected = null): bool
    {
        return DB::transaction(function () use ($state, $attempt, $expected): bool {
            $item = ClientContentItem::query()->lockForUpdate()->find($this->contentId);
            $target = $item?->publications()->lockForUpdate()->find($this->publicationId);
            if (! $item || ! $target || ! $this->matches($item, $target)) {
                return false;
            }

            $previous = $target->coverProgress();
            if ($expected === null ? ($previous['revision'] ?? null) === $this->revision
                : (($previous['revision'] ?? null) !== $this->revision || $previous['state'] !== $expected)) {
                return false;
            }

            $target->update(['remote_ids' => [
                'video_id' => FacebookReelCover::videoId($item, $target),
                'cover' => ['revision' => $this->revision, 'state' => $state, 'attempt' => $attempt, 'at' => now()->timestamp],
            ]]);

            return true;
        });
    }

    private function matches(ClientContentItem $item, ClientContentPublication $target): bool
    {
        $video = FacebookReelCover::videoId($item, $target);

        return $video !== null && FacebookReelCover::revision($item, $target, $video) === $this->revision;
    }

    public function handle(MetaContentPublisher $publisher, ClientContentFiles $files): void
    {
        $item = ClientContentItem::query()->find($this->contentId);
        $target = $item?->publications()->find($this->publicationId);
        if ($target?->status === 'processing' && $target->facebook_schedule_id !== null
            && ($target->coverProgress()['revision'] ?? null) === $this->revision) {
            $this->release(15);

            return;
        }
        if (! $item || ! $target || ! $item->cover || ! $this->matches($item, $target)) {
            return;
        }
        $progress = $target->coverProgress();
        if (! $progress || $progress['revision'] !== $this->revision
            || ! in_array($progress['state'], ['pending', 'retry', 'uploading'], true)) {
            return;
        }
        $state = $progress['state'];
        $attempt = $progress['attempt'];
        $video = FacebookReelCover::videoId($item, $target);
        $client = $item->client;
        $connection = $client?->metaConnection;
        if (! config('services.meta.facebook_reel_covers') || ! $client?->is_active || ! $connection
            || $connection->requiresReconnect() || $connection->facebook_page_id !== $target->account_id || ! $video) {
            $this->record('disconnected', $attempt, $state);

            return;
        }

        $context = ['client_id' => $item->client_id, 'content_id' => $item->id, 'publication_id' => $target->id,
            'delivery_method' => $target->delivery_method, 'platform' => 'facebook', 'format' => 'reels'];
        $token = $connection->access_token;
        if ($state === 'uploading') {
            // A worker stopped after claiming this version. Never repeat an ambiguous POST.
            $this->verify($publisher, $video, $context, $attempt);

            return;
        }

        $cover = $item->cover;
        $path = $cover['path'];
        $disk = $files->disk();
        if (! str_starts_with($path, $client->contentStorageDirectory().'/') || str_contains($path, '..')
            || str_contains($path, '\\') || $disk->missing($path)) {
            Log::warning('facebook_cover_missing', $context);
            $this->record('failed', $attempt, $state);

            return;
        }
        $size = $disk->size($path);
        $context += ['bytes' => $size, 'mime' => in_array($cover['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) ? $cover['mime'] : 'unknown'];
        $image = false;
        if ($size > 0 && $size <= 8 * 1024 * 1024 && in_array($cover['mime'], ['image/jpeg', 'image/png'], true)) {
            if ($files->isRemote()) {
                $bytes = $disk->get($path);
                $image = is_string($bytes) ? @getimagesizefromstring($bytes) : false;
            } else {
                $image = @getimagesize($disk->path($path));
            }
        }
        if ($size <= 0 || $size > 8 * 1024 * 1024 || ! in_array($cover['mime'], ['image/jpeg', 'image/png'], true)
            || $image === false || $image['mime'] !== $cover['mime']) {
            Log::warning('facebook_cover_unsupported', $context);
            $this->record('unsupported', $attempt, $state);

            return;
        }

        if ($state === 'retry' && isset($this->backoff[$attempt - 1]) && now()->timestamp < $progress['at'] + $this->backoff[$attempt - 1]) {
            $this->release($progress['at'] + $this->backoff[$attempt - 1] - now()->getTimestamp());

            return;
        }
        $attempt++;
        if (! $this->record('uploading', $attempt, $state)) {
            return;
        }
        $context['attempt'] = $attempt;
        try {
            $publisher->uploadFacebookCover($video, $token, $cover);
        } catch (MetaPublicationException $error) {
            $context += $error->diagnostics;
            if ($error->uncertain) {
                $this->verify($publisher, $video, $context, $attempt);

                return;
            }

            $denied = ($context['http_status'] ?? null) === 403 || in_array($context['graph_code'] ?? null, [10, 190, 200], true);
            $retry = ! $denied && $error->retryable && isset($this->backoff[$attempt - 1]);
            $result = $retry ? 'retry' : ($denied ? 'permission' : 'failed');
            Log::warning('facebook_cover_'.$result, $context);
            if ($this->record($result, $attempt, 'uploading') && $retry) {
                $this->release($this->backoff[$attempt - 1]);
            }

            return;
        } catch (Throwable $error) {
            Log::warning('facebook_cover_uncertain', $context + ['exception_type' => $error::class]);
            $this->record('uncertain', $attempt, 'uploading');

            return;
        }

        if ($this->record('applied', $attempt, 'uploading')) {
            Log::info('facebook_cover_applied', $context);
        }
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
