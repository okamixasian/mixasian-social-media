<?php

namespace App\Services;

use App\Jobs\ApplyFacebookReelCover;
use App\Jobs\PublishClientContent;
use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Only a finalized Facebook Reel can carry this checkpoint. Before finish,
 * remote_ids remains the original upload list. Replanning clears both.
 *
 * @phpstan-type ReelProgress array{video_id:string,cover:array{revision:string,state:string,attempt:int,at:int}}
 */
final class FacebookReelCover
{
    public static function videoId(ClientContentItem $item, ClientContentPublication $target): ?string
    {
        if ($item->format !== 'reels' || $target->platform !== 'facebook'
            || $item->id !== $target->client_content_item_id || ! in_array('facebook', $item->platforms, true)) {
            return null;
        }
        $uploads = $target->uploadIds();
        $video = $uploads[0] ?? null;
        if (! is_string($video) || ! ctype_digit($video) || $uploads !== [$video]
            || ($target->facebook_schedule_id !== null && $target->facebook_schedule_id !== $video)) {
            return null;
        }

        return match ($target->status) {
            'pending' => $target->facebook_schedule_id === $video && ! $target->hasPublished() ? $video : null,
            'published' => $target->post_id === $video ? $video : null,
            default => null,
        };
    }

    public static function revision(ClientContentItem $item, ClientContentPublication $target, string $video): string
    {
        return hash('sha256', implode("\0", [
            $item->client_id, $item->id, $target->id, $target->account_id, $video, $item->cover['path'] ?? '',
        ]));
    }

    public static function checkpoint(ClientContentItem $item, ClientContentPublication $target, string $revision, string $state, int $attempt): void
    {
        $target->update(['remote_ids' => [
            'video_id' => self::videoId($item, $target),
            'cover' => ['revision' => $revision, 'state' => $state, 'attempt' => $attempt, 'at' => now()->timestamp],
        ]]);
    }

    public static function afterConfirmation(ClientContentItem $item, ClientContentPublication $target, bool $edited = false): void
    {
        $video = self::videoId($item, $target);
        if ($video === null || (! $edited && $item->cover === null)) {
            return;
        }
        $revision = self::revision($item, $target, $video);
        if (($target->remote_ids['cover']['revision'] ?? null) === $revision) {
            return;
        }
        $enabled = config('services.meta.facebook_reel_covers');
        if (! $enabled && ! isset($target->remote_ids['cover'])) {
            return;
        }

        // Never dispatch, or handle a queue failure, inside the video transaction.
        $state = $item->cover === null ? 'removed' : ($enabled ? 'pending' : 'disabled');
        $job = new ApplyFacebookReelCover($target->id, $item->id, $revision);
        DB::afterCommit(static function () use ($job, $state): void {
            try {
                if ($job->record($state, 0) && $state === 'pending') {
                    dispatch($job->onConnection(config('queue.default') === 'sync' ? 'database' : null)
                        ->onQueue(PublishClientContent::QUEUE));
                }
            } catch (Throwable $error) {
                Log::warning('facebook_cover_dispatch_failed', ['publication_id' => $job->publicationId, 'exception_type' => $error::class]);
                try {
                    $job->record('failed', 0, 'pending');
                } catch (Throwable $storageError) {
                    Log::warning('facebook_cover_checkpoint_failed', ['publication_id' => $job->publicationId, 'exception_type' => $storageError::class]);
                }
            }
        });
    }

    public static function message(ClientContentItem $item, ClientContentPublication $target): ?string
    {
        if ($item->format !== 'reels' || $target->platform !== 'facebook' || $target->wasCancelled()) {
            return null;
        }
        if ($item->cover && config('services.meta.facebook_reel_covers')
            && (($target->status === 'pending' && $target->facebook_schedule_id !== null) || $target->status === 'published')
            && self::videoId($item, $target) === null) {
            return 'Facebook video ID could not be verified. The cover was not sent.';
        }
        $progress = $target->coverProgress();
        if ($progress === null) {
            return $item->cover && ! config('services.meta.facebook_reel_covers')
                ? 'Facebook may use an automatically generated cover.' : null;
        }
        $state = $progress['state'];
        if (in_array($state, ['pending', 'retry', 'uploading'], true) && $progress['at'] < now()->subMinutes(10)->timestamp) {
            $state = 'uncertain';
        }

        return match ($state) {
            'pending', 'retry', 'uploading' => 'Applying Facebook cover…',
            'applied' => 'Facebook accepted the selected cover.',
            'removed' => 'Cover removed in Mixasian. Facebook may keep the previous cover.',
            'uncertain' => 'Facebook cover not confirmed. Check the Reel in Meta Business Suite.',
            'permission' => 'Facebook denied cover access. Check Page permissions.',
            'disconnected' => 'Could not apply the cover. Check the original Facebook Page connection.',
            'unsupported' => 'Facebook may use an automatically generated cover. Choose a JPEG or PNG cover.',
            default => 'Unable to update the Facebook cover.',
        };
    }
}
