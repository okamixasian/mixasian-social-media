<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\ClientMetaConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScheduleClientContentPublication
{
    public function __construct(
        private MetaGraph $graph,
        private MetaContentPublisher $publisher,
        private FacebookSchedule $facebook,
        private ClientContentFiles $files,
    ) {}

    public function schedule(Client $client, ClientContentItem $item, string $field): void
    {
        $connection = $this->validateReady($client, $item, $field);

        foreach ($item->platforms as $platform) {
            $this->facebook->plan($item, new ClientContentPublication([
                'platform' => $platform,
                'account_id' => $platform === 'instagram' ? $connection->instagram_account_id : $connection->facebook_page_id,
            ]));
        }

        $item->forceFill(['status' => 'scheduled'])->save();
    }

    public function updateSchedule(Client $client, ClientContentItem $item): void
    {
        foreach ($item->publications as $target) {
            if ($target->platform === 'facebook' && ($target->hasFacebookSchedule() || $target->delivery_method === 'local')) {
                if ($item->isDirty(['proposed_at', 'format', 'caption', 'media', 'music'])) {
                    if ($target->facebook_schedule_id !== null) {
                        $this->checkReplacementFiles($item);
                    }
                    $this->facebook->cancel($client, $item, $target, 'slot');
                    $this->facebook->plan($item, $target);
                } elseif ($item->isDirty('cover') && $target->facebook_schedule_id !== null) {
                    FacebookReelCover::afterConfirmation($item, $target, true);
                }
            } elseif ($item->isDirty('proposed_at')) {
                $target->update(['available_at' => $item->proposed_at]);
            }
        }
    }

    private function checkReplacementFiles(ClientContentItem $item): void
    {
        $disk = $this->files->disk();
        foreach ([...$item->media, $item->cover, $item->music] as $file) {
            if ($file !== null && $disk->missing($file['path'])) {
                throw ValidationException::withMessages(['slot' => 'A media file is missing. Replace it before changing the Facebook schedule.']);
            }
        }
        if ($item->music !== null && $item->music_rendered_at === null) {
            throw ValidationException::withMessages(['slot' => 'Prepare the video with music before changing the Facebook schedule.']);
        }
    }

    public function refreshStatus(Client $client, ClientContentPublication $publication): ?string
    {
        $result = ClientContentPublication::confirmationLock($publication->id)->get(function () use ($client, $publication): ?string {
            $target = ClientContentPublication::query()->with('contentItem.client.metaConnection')
                ->where('client_content_item_id', $publication->client_content_item_id)->find($publication->id);
            $item = $target?->contentItem;
            if (! $target || ! $item || $item->client_id !== $client->id || ! $target->canRefreshStatus($item)) {
                return 'This publication is no longer awaiting confirmation.';
            }

            $platform = ucfirst($target->platform);
            $unconfirmed = "Could not confirm the $platform publication yet.";
            $reconnect = "Reconnect the original $platform account in Setting Account, then try again.";
            $connection = $item->client->metaConnection;
            if (! $this->matchesConnection($target, $connection)) {
                return $reconnect;
            }

            try {
                $changes = $this->checkRemote($item, $target, $connection);
            } catch (MetaPublicationException $exception) {
                return in_array($exception->diagnostics['graph_code'] ?? null, [10, 190, 200], true)
                    ? $reconnect : $unconfirmed;
            }

            // Only the background reconciliation flow may advance the next review time.
            if ($changes === null || $changes['status'] === 'review') {
                return $unconfirmed;
            }

            return $this->applyConfirmation($item, $target, $connection, $changes)
                ? null : 'The publication changed during verification. No changes made.';
        });

        return $result === false ? 'This publication is already being checked.' : $result;
    }

    /** @phpstan-assert-if-true ClientMetaConnection $connection */
    private function matchesConnection(ClientContentPublication $target, ?ClientMetaConnection $connection): bool
    {
        return $this->hasActiveConnection($connection)
            && $target->account_id === ($target->platform === 'facebook' ? $connection->facebook_page_id : $connection->instagram_account_id);
    }

    /** Reconcile one existing object. No uploads, deletes, or publication requests are allowed here. */
    public function reconcile(ClientContentPublication $target, bool $apply): string
    {
        $item = $target->contentItem;
        if (! $item || $item->status === 'draft' || $target->wasCancelled()) {
            return 'No active publication to reconcile.';
        }
        if (in_array($target->status, ['processing', 'sending'], true) && $target->available_at->isFuture()) {
            return 'A worker still owns this publication. Try again after its lease expires.';
        }

        $connection = $item->client->metaConnection;
        if ($target->hasPublished()) {
            $changes = ['status' => 'published', 'error' => null];
        } elseif (! $this->matchesConnection($target, $connection)) {
            return 'Reconnect the original Meta account to verify this publication.';
        } else {
            $changes = $this->checkRemote($item, $target, $connection);
            if ($changes === null) {
                return $target->platform === 'instagram'
                    ? 'Instagram has not confirmed publication. No changes made.'
                    : 'No verifiable remote object. No changes made.';
            }
        }

        $summary = ucfirst($target->platform)." #{$target->id}: {$target->status} -> {$changes['status']}";
        if (! $apply) {
            return 'Dry run. '.$summary;
        }

        return $this->applyConfirmation($item, $target, $connection, $changes, queueCover: true)
            ? $summary : 'The publication changed during verification. No changes made.';
    }

    /** @return array<string, mixed>|null */
    private function checkRemote(ClientContentItem $item, ClientContentPublication $target, ClientMetaConnection $connection): ?array
    {
        if ($target->platform === 'facebook' && in_array($item->format, ['feed', 'reels'], true)
            && ($target->facebook_schedule_id !== null || $target->remote_ids)) {
            $result = $this->publisher->facebookStatus($target, $item->format === 'reels', $connection->access_token);
            if ($result['published']) {
                $changes = ['status' => 'published', 'post_id' => $result['id'], 'error' => null,
                    'published_at' => $item->format === 'reels' && $result['time'] !== null && $result['time'] <= now()->timestamp
                        ? now()->setTimestamp($result['time']) : now()];
            } elseif ($item->proposed_at?->isFuture() && $item->proposed_at->timestamp === $result['time']) {
                $changes = ['status' => 'pending', 'delivery_method' => 'facebook', 'facebook_schedule_id' => $result['id'],
                    'available_at' => $item->proposed_at, 'started_at' => null, 'error' => null];
            } else {
                $changes = ['status' => 'review', 'delivery_method' => 'facebook', 'facebook_schedule_id' => $result['id'],
                    'available_at' => now()->addHour(), 'error' => 'Facebook did not confirm the original publish time. Review the Page schedule.'];
            }
        } elseif ($target->platform === 'instagram' && $target->post_id !== null) {
            return $this->publisher->instagramMediaPublished($target, $connection->instagram_user_access_token ?: $connection->access_token)
                ? ['status' => 'published', 'published_at' => $target->published_at ?? now(), 'error' => null]
                : null;
        } elseif ($target->platform === 'instagram' && $target->remote_ids
            && (isset($target->remote_ids['parent']) || (array_is_list($target->remote_ids) && count($target->remote_ids) === 1))) {
            $status = $this->publisher->instagramStatus($target, $connection->access_token);
            if ($status === 'PUBLISHED') {
                $changes = ['status' => 'published', 'published_at' => now(), 'error' => null];
            } elseif (in_array($status, ['ERROR', 'EXPIRED'], true)) {
                $changes = ['status' => 'failed', 'error' => 'Instagram could not publish this container. Review the media.'];
            } else {
                return null;
            }
        } else {
            return null;
        }

        return $changes;
    }

    /** @param array<string, mixed> $changes */
    private function applyConfirmation(ClientContentItem $item, ClientContentPublication $target, ?ClientMetaConnection $connection, array $changes, bool $queueCover = false): bool
    {
        // The read above runs without holding a database lock. Discard a stale response.
        return DB::transaction(function () use ($item, $target, $changes, $queueCover, $connection): bool {
            $client = Client::query()->lockForUpdate()->find($item->client_id);
            $locked = $client?->contentItems()->lockForUpdate()->find($item->id);
            $current = $locked?->publications()->lockForUpdate()->find($target->id);
            if (! $locked || ! $current || $locked->getRawOriginal() !== $item->getRawOriginal()
                || $current->getRawOriginal() !== $target->getRawOriginal()
                || $client->metaConnection?->getRawOriginal() !== $connection?->getRawOriginal()) {
                return false;
            }
            $current->update($changes);
            $locked->refreshPublicationStatus();
            if ($queueCover) {
                FacebookReelCover::afterConfirmation($locked, $current);
            }

            return true;
        });
    }

    public function scheduledEditError(Client $client, ClientContentItem $item): ?string
    {
        if ($item->status === 'publishing') {
            return __('Publishing has already started. This content can no longer be edited.');
        }

        if ($item->status !== 'scheduled' || $item->proposed_at === null) {
            return __('This content is no longer scheduled. Refresh the schedule to check its status.');
        }

        if (! $client->is_active || ! $this->hasActiveConnection($client->metaConnection)) {
            return __('Activate this client and reconnect Meta before editing scheduled content.');
        }

        if ($item->publications->isEmpty() || $item->publications->count() !== count($item->platforms)) {
            return __('The scheduled destinations are incomplete. Check the publication details.');
        }

        foreach ($item->publications as $target) {
            if (! $target->isUnstarted()) {
                return $target->blockReason();
            }

            $reason = $target->facebookChangeError($item, $client->metaConnection);
            if ($reason !== null) {
                return $reason;
            }

            $accountId = $target->platform === 'instagram' ? $client->metaConnection->instagram_account_id : $client->metaConnection->facebook_page_id;
            if (! in_array($target->platform, $item->platforms, true) || $target->account_id !== $accountId) {
                return __('The connected accounts have changed. Review the scheduled destinations before publishing.');
            }
        }

        return null;
    }

    /** @phpstan-assert-if-true ClientMetaConnection $connection */
    private function hasActiveConnection(?ClientMetaConnection $connection): bool
    {
        return $connection !== null && ! $connection->requiresReconnect() && $this->graph->configured();
    }

    public function validateReady(Client $client, ClientContentItem $item, string $field): ClientMetaConnection
    {
        $connection = $client->metaConnection;
        if (! $this->hasActiveConnection($connection)) {
            throw ValidationException::withMessages([$field => __('Connect an active Meta account before scheduling publication.')]);
        }

        if ($item->media === [] || $item->platforms === []) {
            throw ValidationException::withMessages([$field => __('Add media and select a publishing account.')]);
        }

        $mediaMimes = array_column($item->mediaForPublication(), 'mime');

        if (in_array('instagram', $item->platforms, true)) {
            if ($this->publisher->mediaBaseUrl() === null) {
                throw ValidationException::withMessages([$field => __('Set a public HTTPS media URL before scheduling Instagram content.')]);
            }

            $images = [...$mediaMimes, $item->cover['mime'] ?? 'image/jpeg'];
            if (array_diff($images, ['image/jpeg', 'video/mp4']) !== []) {
                throw ValidationException::withMessages([$field => __('Use JPEG for Instagram photos and Reel covers.')]);
            }
        }

        if (in_array('facebook', $item->platforms, true) && in_array('image/webp', $mediaMimes, true)) {
            throw ValidationException::withMessages([$field => __('Use JPEG or PNG for Facebook photos.')]);
        }

        return $connection;
    }
}
