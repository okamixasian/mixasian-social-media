<?php

namespace App\Services;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\PublicationExecutionResult as Result;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class PublicationExecutionService
{
    public function __construct(
        private MetaContentPublisher $publisher,
        private ?PublicationExecutionContext $context = null,
    ) {}

    public function withContext(PublicationExecutionContext $context): self
    {
        return new self($this->publisher->withRequestGuard($context->beforeRequest(...)), $context);
    }

    public function execute(int $publicationId, int $contentId, int $budgetSeconds): Result
    {
        $started = hrtime(true);
        $target = $this->claim($publicationId, $contentId);
        if ($target instanceof Result) {
            return $target;
        }

        $item = $target->contentItem;
        if ($item === null) {
            return Result::Stale;
        }

        if ($target->hasFacebookSchedule()) {
            return $this->handleFacebookSchedule($target, $item);
        }

        $isCarousel = InstagramCarousel::applies($target, $item);
        $carousel = null;
        try {
            if ($isCarousel) {
                $carousel = new InstagramCarousel($target, $item);
                $result = $this->prepareCarousel($target, $item, $carousel, $started, $budgetSeconds);
            } else {
                $result = $this->prepare($target, $item);
            }
            if ($result !== null) {
                return $result;
            }

            $token = $this->currentToken($target, $item, $carousel);
            if (! $this->transition($target, ['status' => 'sending', 'remote_ids' => $target->remote_ids], $carousel)) {
                return Result::Stale;
            }

            $target->status = 'sending';
            $postId = $this->publisher->publish($target, $item, $token);
            if ($target->platform === 'instagram') {
                if (! InstagramPostIdResolver::valid($target, $postId, $carousel?->childIds() ?? [])) {
                    throw new MetaPublicationException('Instagram returned a carousel child ID.', uncertain: true);
                }
                if (! InstagramPostIdResolver::remember($target, $item, $this->context?->version(), $postId)) {
                    return $this->finish($target, ['status' => 'published', 'published_at' => now(), 'error' => InstagramPostIdResolver::CONFLICT]);
                }
            }

            return $this->finish($target, ['status' => 'published', 'post_id' => $postId, 'published_at' => now(), 'error' => null]);
        } catch (MetaPublicationException $exception) {
            if ($this->context && isset($exception->diagnostics['execution_guard'])) {
                return $this->finish($target, ['status' => 'review', 'error' => $exception->getMessage()]);
            }
            if ($isCarousel) {
                return $this->carouselFailure($target, $item, $carousel, $exception, $started);
            }
            $sending = $target->status === 'sending';
            $instagram = $target->platform === 'instagram';
            $retry = ! $sending && $exception->retryable;
            $stage = $sending ? 'publish' : ($instagram && $target->remote_ids ? 'container_status' : 'prepare');
            Log::warning('Scheduled publication request failed.', [
                'client_id' => $item->client_id, 'content_id' => $item->id, 'publication_id' => $target->id,
                'platform' => $target->platform, 'format' => $item->format, 'delivery_method' => $target->delivery_method,
                'status' => $target->status, 'stage' => $stage,
                'uncertain' => $exception->uncertain, 'retryable' => $instagram ? $retry : $exception->retryable,
                ...($instagram ? $this->instagramDiagnostics($item, 0, $started) : []),
            ] + $exception->diagnostics);
            if ($retry) {
                return $this->waitForMeta($target, $instagram && ($exception->diagnostics['rate_limited'] ?? false) ? 5 : 1);
            }

            return $this->finish($target, [
                'status' => $exception->uncertain ? 'review' : 'failed',
                'error' => $exception->uncertain ? ucfirst($target->platform).' publication needs review. Check the publication results before retrying.' : $exception->getMessage(),
            ]);
        } catch (Throwable $exception) {
            if ($this->context && $exception instanceof QueryException) {
                throw $exception;
            }
            Log::error('Scheduled content processing failed.', [
                'publication_id' => $target->id,
                'exception_type' => $exception::class,
            ]);
            $sending = $target->status === 'sending';

            return $this->finish($target, [
                'status' => $sending ? 'review' : 'failed',
                'error' => $sending ? 'Check the Meta account before publishing again.' : 'The scheduled media could not be processed.',
            ]);
        }
    }

    private function handleFacebookSchedule(ClientContentPublication $target, ClientContentItem $item): Result
    {
        $slot = $item->proposed_at;
        if ($slot === null || $target->platform !== 'facebook') {
            return $this->finish($target, ['status' => 'review', 'error' => 'Check the Facebook destination and schedule.']);
        }

        $checking = $target->facebook_schedule_id !== null || ($target->remote_ids !== null && ! $target->preparingPhotos());
        $submitted = false;
        try {
            $token = $this->currentToken($target, $item);
            if ($checking) {
                $result = $this->publisher->facebookStatus($target, $item->format === 'reels', $token);
                $id = $result['id'];
                if ($result['published']) {
                    return $this->finish($target, [
                        'status' => 'published', 'facebook_schedule_id' => $id,
                        'post_id' => $id,
                        'published_at' => $item->format === 'reels' && $result['time'] !== null && $result['time'] <= now()->timestamp
                            ? now()->setTimestamp($result['time']) : now(),
                        'error' => null,
                    ]);
                }

                if ($result['time'] !== $slot->getTimestamp() || $slot->lessThanOrEqualTo(now()->subMinutes(10))) {
                    return $this->finish($target, [
                        'status' => 'review', 'facebook_schedule_id' => $id,
                        'error' => 'Facebook has not confirmed the expected publishing time. Check the Page.',
                    ]);
                }
            } else {
                // Persist the session before sending bytes. A lost worker must only inspect this video.
                $checkpoint = $item->format === 'reels' ? function (string $videoId) use ($target): bool {
                    $target->remote_ids = [$videoId];

                    return $this->transition($target, ['status' => 'processing', 'remote_ids' => $target->remote_ids]);
                } : null;
                $uploads = $this->multiPhotoFeed($target, $item)
                    ? $this->preparePhotos($target, $item, $token)
                    : $this->publisher->prepare($target, $item, $token, 35, $checkpoint);
                $token = $this->currentToken($target, $item);
                if (! FacebookSchedule::eligible($item)) {
                    return $this->useLocalSchedule($target, $item);
                }

                // From this checkpoint on, even a lost worker must only reconcile the same uploads.
                if (! $this->transition($target, ['status' => 'sending', 'remote_ids' => $uploads])) {
                    return Result::Stale;
                }
                $target->status = 'sending';
                $target->remote_ids = $uploads;
                $submitted = true;
                $id = $this->publisher->publish($target, $item, $token, $slot->getTimestamp());
            }

            return $this->finish($target, [
                'status' => 'pending', 'facebook_schedule_id' => $id,
                'available_at' => $slot->isFuture() ? $slot : now()->addMinute(),
                'started_at' => null, 'error' => null,
            ], $checking ? Result::ConfirmationRequired : Result::FacebookScheduled);
        } catch (Throwable $error) {
            if ($this->context && $error instanceof QueryException) {
                throw $error;
            }
            Log::warning('Facebook schedule processing failed.', [
                'client_id' => $item->client_id, 'content_id' => $item->id, 'publication_id' => $target->id,
                'format' => $item->format, 'status' => $target->status, 'exception_type' => $error::class,
                'stage' => $checking ? 'verify' : ($submitted ? 'submit' : 'prepare'),
                'uncertain' => ! $error instanceof MetaPublicationException || $error->uncertain,
            ] + ($error instanceof MetaPublicationException ? $error->diagnostics : []));
            if ($this->context && $error instanceof MetaPublicationException && isset($error->diagnostics['execution_guard'])) {
                return $this->finish($target, ['status' => 'review', 'error' => $error->getMessage()]);
            }
            if ($checking || ($submitted && (! $error instanceof MetaPublicationException || $error->uncertain))) {
                return $this->finish($target, [
                    'status' => 'review',
                    'error' => $checking && $error instanceof MetaPublicationException
                        ? 'Facebook verification: '.$error->getMessage()
                        : 'Facebook scheduling is unconfirmed. Check the Page. Mixasian will verify without sending again.',
                ]);
            }

            if ($error instanceof MetaPublicationException && $error->retryable && ! $submitted
                && ($target->remote_ids === null || $target->preparingPhotos()) && $target->started_at?->greaterThan(now()->subMinutes(10))) {
                return $this->waitForMeta($target);
            }

            return $this->finish($target, [
                'status' => 'failed',
                'error' => $error instanceof MetaPublicationException ? $error->getMessage() : 'Could not prepare the Facebook schedule.',
            ]);
        }
    }

    private function multiPhotoFeed(ClientContentPublication $target, ClientContentItem $item): bool
    {
        return $target->platform === 'facebook' && $item->format === 'feed' && count($item->media) > 1;
    }

    /** @return list<string> */
    private function preparePhotos(ClientContentPublication $target, ClientContentItem $item, string $token): array
    {
        $files = $item->mediaForPublication();
        $revision = hash('sha256', json_encode([$target->account_id, $item->id, array_column($files, 'path')], JSON_THROW_ON_ERROR));
        $progress = $target->remote_ids;
        $ids = $progress['facebook_photos'] ?? [];
        if (($progress !== null && ($progress['revision'] ?? null) !== $revision)
            || ! is_array($ids) || ! array_is_list($ids) || count($ids) > count($files)) {
            throw new MetaPublicationException('The Facebook upload changed. Review the photos.', uncertain: true);
        }
        foreach ($ids as $id) {
            if (! is_string($id) || ! ctype_digit($id)) {
                throw new MetaPublicationException('Check the saved Facebook photo IDs.', uncertain: true);
            }
        }

        foreach (array_slice($files, count($ids)) as $file) {
            $ids[] = $this->publisher->uploadPhoto($target, $file, $token);
            $checkpoint = ['facebook_photos' => $ids, 'revision' => $revision];
            if (! $this->transition($target, ['remote_ids' => $checkpoint, 'status' => 'processing'])) {
                throw new MetaPublicationException('The Facebook photo upload is no longer current.', uncertain: true);
            }
            $target->remote_ids = $checkpoint;
        }

        return $ids;
    }

    private function useLocalSchedule(ClientContentPublication $target, ClientContentItem $item): Result
    {
        if ($target->preparingPhotos()) {
            return $this->finish($target, [
                'delivery_method' => 'local', 'status' => 'waiting',
                'started_at' => $item->proposed_at, 'available_at' => $item->proposed_at, 'error' => null,
            ], Result::Waiting);
        }

        return $this->finish($target, [
            'delivery_method' => 'local', 'status' => 'pending', 'remote_ids' => null,
            'started_at' => null, 'available_at' => $item->proposed_at, 'error' => null,
        ], $item->proposed_at?->isFuture() ? Result::NotDue : Result::Waiting);
    }

    private function prepare(ClientContentPublication $target, ClientContentItem $item): ?Result
    {
        if ($target->started_at?->lessThanOrEqualTo(now()->subMinutes(10))) {
            if ($target->platform === 'instagram' && ! $target->remote_ids) {
                throw new MetaPublicationException('Instagram did not return a media container ID in time. Check the public media URL and connection before scheduling again.');
            }

            throw new MetaPublicationException('Meta processing did not finish in time. Review the media before scheduling again.');
        }

        $token = $this->currentToken($target, $item);
        if ($this->multiPhotoFeed($target, $item) && ($target->remote_ids === null || $target->preparingPhotos())) {
            $target->remote_ids = $this->preparePhotos($target, $item, $token);
        } elseif ($target->remote_ids === null) {
            $target->remote_ids = $this->publisher->prepare($target, $item, $token);

            // Checkpoint before polling so a worker interruption can resume the same container.
            if ($target->platform === 'instagram' && ! $this->transition($target, [
                'status' => 'processing',
                'remote_ids' => $target->remote_ids,
            ])) {
                return Result::Stale;
            }
        }

        if (! $this->publisher->ready($target, $token)) {
            return $this->waitForMeta($target, reason: Result::MediaProcessing);
        }

        return null;
    }

    private function prepareCarousel(
        ClientContentPublication $target,
        ClientContentItem $item,
        InstagramCarousel $carousel,
        int $started,
        int $budgetSeconds,
    ): ?Result {
        while (! $carousel->finished()) {
            $carousel->checkDeadline();
            // Reserve 15 seconds for database work, cleanup and returning the result.
            if ((hrtime(true) - $started) / 1e9 + $carousel->requiredSeconds() > $budgetSeconds - 15) {
                return $this->waitForMeta($target, carousel: $carousel);
            }

            $token = $this->currentToken($target, $item, $carousel);
            $advance = $carousel->advance($this->publisher, $token, 35);
            if (! $advance) {
                return $this->waitForMeta($target, carousel: $carousel, reason: Result::MediaProcessing);
            }
            if (! $carousel->finished() && ! $this->transition($target, [
                'status' => 'processing',
                'remote_ids' => $target->remote_ids,
            ], $carousel)) {
                return Result::Stale;
            }
        }

        $carousel->checkDeadline();

        return null;
    }

    /** @return array<string, int|string|null> */
    private function instagramDiagnostics(ClientContentItem $item, ?int $index, int $started): array
    {
        return [
            'client_id' => $item->client_id, 'platform' => 'instagram', 'format' => $item->format,
            'media_index' => $index, 'media_count' => count($item->media),
            'asset_ref' => $index === null ? null : substr($item->publicationAssetVersion((string) $index), 0, 16),
            'task_attempt' => $this->context?->attempt(),
            'execution_ms' => (int) round((hrtime(true) - $started) / 1e6),
        ];
    }

    private function carouselFailure(
        ClientContentPublication $target,
        ClientContentItem $item,
        ?InstagramCarousel $carousel,
        MetaPublicationException $exception,
        int $started,
    ): Result {
        $info = $exception->diagnostics;
        $sending = $target->status === 'sending';
        $timeout = ($info['http_status'] ?? null) === 408;
        $retry = ! $sending && $exception->retryable;
        $review = ($sending && ($exception->uncertain || $timeout)) || ($info['container_status'] ?? null) === 'PUBLISHED';

        Log::warning('Instagram carousel request failed.', [
            'publication_id' => $target->id,
            'content_id' => $item->id,
            'stage' => $carousel?->stage() ?? 'validation',
            'exception_type' => $exception::class,
            ...$this->instagramDiagnostics($item, $carousel?->index(), $started),
            'retryable' => $retry,
            'review' => $review,
        ] + $info);

        if ($retry) {
            return $this->waitForMeta($target, ($info['rate_limited'] ?? false) ? 5 : 1, $carousel);
        }

        $message = $exception->getMessage();
        if ($carousel?->index() !== null && ($info['category'] ?? null) === 'fetch_or_format') {
            $message = 'Instagram could not retrieve or accept '.$carousel->subject().'. Check the media URL and JPEG format.';
        }

        return $this->finish($target, [
            'status' => $review ? 'review' : 'failed',
            'remote_ids' => $target->remote_ids,
            'error' => $review
                ? 'Instagram could not confirm the publication. Check the account before publishing again.'
                : $message,
        ]);
    }

    private function claim(int $publicationId, int $contentId): ClientContentPublication|Result
    {
        return DB::transaction(function () use ($publicationId, $contentId): ClientContentPublication|Result {
            $item = ClientContentItem::query()->whereKey($contentId)->lockForUpdate()->first();
            if ($item === null) {
                return Result::NotFound;
            }
            if (! in_array($item->status, ['scheduled', 'publishing', 'needs_review', 'partially_published'], true)) {
                return $this->unclaimed($item, $publicationId);
            }

            $target = $item->publications()->due()->whereKey($publicationId)->lockForUpdate()->first();
            if ($target === null || $target->post_id !== null || $target->published_at !== null) {
                return $this->unclaimed($item, $publicationId);
            }

            if (! $this->context && $target->managedByOutbox()) {
                return Result::InProgress;
            }
            if ($this->context && in_array($target->status, ['processing', 'sending'], true)) {
                return Result::InProgress;
            }

            if ($this->context && (! $this->context->matches($target, $item)
                || ! PublicationExecutionContext::connected($target, $item))) {
                return Result::Stale;
            }

            $facebook = $target->hasFacebookSchedule();
            if ($item->proposed_at === null || ! in_array($target->platform, $item->platforms, true)
                || ($target->delivery_method === 'facebook' && ! $facebook)) {
                $target->update(['status' => 'review', 'available_at' => now()->addDay(),
                    'error' => 'The saved destination or publish time is missing. Review this publication.']);
                $item->refreshPublicationStatus();

                return Result::Uncertain;
            }
            if ($facebook && $target->delivery_method !== 'facebook') {
                $target->update(['delivery_method' => 'facebook']);
            }
            if ($target->hasUnverifiedFacebookUpload()) {
                $target->update(['status' => 'review', 'error' => $target->blockReason()]);
                $item->refreshPublicationStatus();

                return Result::Uncertain;
            }
            if ($facebook && $target->remote_ids === null && $target->facebook_schedule_id === null
                && (in_array($target->status, ['sending', 'review'], true) || ($target->status === 'pending' && $target->started_at !== null))) {
                $target->update([
                    'status' => 'review', 'available_at' => now()->addDay(),
                    'error' => 'No Facebook upload ID is available. Check the Page before publishing again.',
                ]);
                $item->refreshPublicationStatus();

                return Result::Uncertain;
            }
            if ($facebook && $target->remote_ids === null && $target->facebook_schedule_id === null && ! FacebookSchedule::eligible($item)) {
                $target->update([
                    'delivery_method' => 'local', 'started_at' => null, 'status' => 'pending',
                    'available_at' => $item->proposed_at ?? $target->available_at,
                ]);
                if ($this->context) {
                    $this->context->record($target, $item);

                    return Result::NotDue;
                }
                $facebook = false;
            }

            if (! $facebook && $target->status === 'sending') {
                $target->update([
                    'status' => 'review',
                    'available_at' => now(),
                    'error' => 'The worker stopped during publication. Check the Meta account before publishing again.',
                ]);
                $item->refreshPublicationStatus();

                return Result::Uncertain;
            }

            if (! $facebook && $item->proposed_at->isFuture()) {
                if ($target->started_at !== null) {
                    $target->update(['status' => 'failed', 'error' => 'The scheduled time changed during processing. Review the content before scheduling again.']);
                    $item->refreshPublicationStatus();

                    return Result::Failed;
                }

                return Result::NotDue;
            }

            if (! $target->update([
                'status' => 'processing',
                'available_at' => now()->addMinutes(3),
                'started_at' => $target->started_at ?? now(),
            ])) {
                return Result::Stale;
            }
            if (! $facebook && $item->status !== 'publishing') {
                $item->forceFill(['status' => 'publishing'])->save();
            }

            $this->context?->record($target, $item);

            return $this->context ? $target->setRelation('contentItem', $item) : $target;
        });
    }

    /** Only classify an unsuccessful claim. This read never authorizes execution. */
    private function unclaimed(ClientContentItem $item, int $publicationId): Result
    {
        $target = $item->publications()->find($publicationId);

        return match (true) {
            $target === null => Result::NotFound,
            $target->wasCancelled() => Result::Cancelled,
            $target->status === 'published' => Result::AlreadyPublished,
            $item->status === 'draft' => Result::NoLongerRelevant,
            $target->status === 'review', $target->hasPublished() => Result::Uncertain,
            $target->status === 'failed' => Result::Failed,
            in_array($target->status, ['processing', 'sending'], true) => Result::InProgress,
            in_array($target->status, ['waiting', 'pending'], true) && $target->available_at->isFuture() => Result::NotDue,
            default => Result::NoLongerRelevant,
        };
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

    private function waitForMeta(ClientContentPublication $target, int $minutes = 1, ?InstagramCarousel $carousel = null, Result $reason = Result::Waiting): Result
    {
        return $this->finish($target, [
            'status' => 'waiting',
            'remote_ids' => $target->remote_ids,
            'available_at' => now()->addMinutes($minutes),
        ], $reason, $carousel);
    }

    /** @param array{status: 'published'|'review'|'failed'|'waiting'|'pending', ...<string, mixed>} $changes */
    private function finish(
        ClientContentPublication $target,
        array $changes,
        ?Result $followUp = null,
        ?InstagramCarousel $carousel = null,
    ): Result {
        $result = match ($changes['status']) {
            'published' => Result::Published,
            'review' => Result::Uncertain,
            'failed' => Result::Failed,
            'waiting', 'pending' => $followUp ?? throw new \LogicException('A pending publication needs a follow-up outcome.'),
        };

        return $this->transition($target, $changes, $carousel) ? $result : Result::Stale;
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
            if ($item && ! $current && $target->platform === 'instagram' && isset($changes['post_id'])) {
                $existing = $item->publications()->whereKey($target->id)->where('account_id', $target->account_id)
                    ->where('platform', 'instagram')->whereNotNull('post_id')->lockForUpdate()->first();
                if ($existing && $existing->status === 'published' && $existing->remote_ids === $target->remote_ids
                    && $existing->started_at?->timestamp === $target->started_at?->timestamp && $existing->post_id !== $changes['post_id']
                    && InstagramPostIdResolver::revision($existing) === $this->context?->version()) {
                    $existing->update(['error' => InstagramPostIdResolver::CONFLICT]);
                }
            }
            if ($item === null || $current === null || $this->context?->matches($current, $item) === false) {
                return false;
            }

            if ($target->platform === 'instagram' && $changes['status'] === 'published'
                && ($current->account_id !== $target->account_id || $current->remote_ids !== $target->remote_ids
                    || $current->started_at?->timestamp !== $target->started_at?->timestamp
                    || ! PublicationExecutionContext::connected($current, $item))) {
                return false;
            }

            if ($carousel !== null && (! $carousel->matches($current, $item) || ! in_array($item->status, ['publishing', 'needs_review'], true))) {
                return false;
            }

            if ($changes['status'] === 'review') {
                $changes['available_at'] = now();
                if ($current->delivery_method === 'facebook') {
                    $next = $current->started_at?->greaterThan(now()->subMinutes(10))
                        ? now()->addMinutes(2)
                        : now()->addHour();
                    $changes['available_at'] = $item->proposed_at?->isFuture() ? $next->min($item->proposed_at) : $next;
                }
            }

            if (! $current->update($changes)) {
                return false;
            }
            if (! in_array($current->status, ClientContentPublication::ACTIVE_STATUSES, true) || $current->status === 'pending') {
                $item->refreshPublicationStatus();
                FacebookReelCover::afterConfirmation($item, $current);
            }
            $this->context?->record($current, $item);

            return true;
        });
    }
}
