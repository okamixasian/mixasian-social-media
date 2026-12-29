<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\ClientMetaConnection;
use Illuminate\Validation\ValidationException;

class ScheduleClientContentPublication
{
    public function __construct(
        private MetaGraph $graph,
        private MetaContentPublisher $publisher,
    ) {}

    public function schedule(Client $client, ClientContentItem $item, string $field): void
    {
        $connection = $this->validateReady($client, $item, $field);

        foreach ($item->platforms as $platform) {
            $item->publications()->create([
                'platform' => $platform,
                'account_id' => $platform === 'instagram' ? $connection->instagram_account_id : $connection->facebook_page_id,
                'status' => 'pending',
                'available_at' => $item->proposed_at,
            ]);
        }

        $item->forceFill(['status' => 'scheduled'])->save();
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
                return __('Publishing has already started. This content can no longer be edited.');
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
