<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientContentItem;
use Illuminate\Validation\ValidationException;

class ScheduleClientContentPublication
{
    public function __construct(
        private MetaGraph $graph,
        private MetaContentPublisher $publisher,
    ) {}

    public function schedule(Client $client, ClientContentItem $item, string $field): void
    {
        $connection = $client->metaConnection;
        if ($connection === null || $connection->requiresReconnect() || ! $this->graph->configured()) {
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
}
