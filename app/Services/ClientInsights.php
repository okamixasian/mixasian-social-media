<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\ClientMetaConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ClientInsights
{
    /** @return array<string, mixed> */
    public function data(Client $client, string $period, string $platform, ?int $postId): array
    {
        $query = ClientContentPublication::query()
            ->select([
                'id',
                'client_content_item_id',
                'platform',
                'account_id',
                'post_id',
                'published_at',
                'insight_status',
                'insight_snapshot',
            ])
            ->published()
            ->whereRelation('contentItem', 'client_id', $client->id)
            ->with('contentItem:id,client_id,caption,format,media,cover');

        $selected = $postId === null ? collect() : (clone $query)
            ->where('client_content_item_id', $postId)
            ->orderBy('platform')
            ->get();

        abort_if($postId !== null && $selected->isEmpty(), 404);

        $platforms = $platform === 'all' ? ['instagram', 'facebook'] : [$platform];
        $today = CarbonImmutable::today(ClientContentItem::TIMEZONE);
        $posts = $query->whereIn('platform', $platforms)
            ->where('published_at', '<', $today->addDay()->utc())
            ->when($period !== 'all', fn (Builder $query) => $query
                ->where('published_at', '>=', $today->subDays((int) $period - 1)->utc()))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ClientContentPublication $post): array => $this->post($post, $client->metaConnection))
            ->groupBy('platform');

        return [
            'period' => $period,
            'platform' => $platform,
            'summaries' => array_map(fn (string $name): array => $this->summary($name, $posts->get($name, collect())), $platforms),
            'detail' => $selected->isEmpty() ? null : [
                'id' => $postId,
                'caption' => $selected->first()->contentItem->caption,
                'format' => $selected->first()->contentItem->format,
                'publications' => $selected->map(fn (ClientContentPublication $post): array => $this->post($post, $client->metaConnection))->all(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function post(ClientContentPublication $publication, ?ClientMetaConnection $connection): array
    {
        $snapshot = $publication->insight_snapshot ?? [];
        $instagram = $publication->platform === 'instagram';
        $accountId = $instagram ? $connection?->instagram_account_id : $connection?->facebook_page_id;
        $missingToken = $instagram && ! filled($connection?->instagram_user_access_token);

        $status = match (true) {
            $publication->post_id === null => 'missing_id',
            $instagram && $publication->contentItem->format === 'story' && $publication->published_at?->lte(now()->subDay()) => isset($snapshot['updatedAt']) ? 'ready' : 'unavailable',
            $connection === null || $connection->requiresReconnect() || $accountId !== $publication->account_id || $missingToken => 'reconnect',
            default => $publication->insight_status ?? 'pending',
        };

        return [
            'id' => $publication->client_content_item_id,
            'caption' => $publication->contentItem->caption,
            'format' => $publication->contentItem->format,
            'platform' => $publication->platform,
            'publishedAt' => $publication->published_at?->toIso8601String(),
            'updatedAt' => $snapshot['updatedAt'] ?? null,
            'thumbnail' => $this->localThumbnail($publication->contentItem) ?? ($snapshot['thumbnail'] ?? null),
            'permalink' => $snapshot['permalink'] ?? $this->facebookLink($publication),
            'metrics' => [...array_fill_keys(MetaPublicationInsights::METRICS, null), ...($snapshot['metrics'] ?? [])],
            'status' => $status,
        ];
    }

    private function localThumbnail(ClientContentItem $item): ?string
    {
        $files = app(ClientContentFiles::class);
        $asset = null;
        $file = null;

        if ($item->cover !== null) {
            $asset = 'cover';
            $file = $item->cover;
        } elseif (isset($item->media[0]) && str_starts_with($item->media[0]['mime'], 'image/')) {
            $asset = '0';
            $file = $item->media[0];
        } else {
            return null;
        }

        if ($files->isRemote()) {
            $url = $files->publicUrl($file['path']);
            if ($url !== null) {
                return $url;
            }
        }

        return route('clients.content.media', [
            'client' => $item->client_id,
            'contentItem' => $item->id,
            'asset' => $asset,
            'v' => substr(hash('sha256', $file['path']), 0, 12),
        ], absolute: false);
    }

    private function facebookLink(ClientContentPublication $publication): ?string
    {
        $id = $publication->post_id;
        if ($publication->platform !== 'facebook' || $id === null || preg_match('/^\d+(?:_\d+)?$/D', $id) !== 1) {
            return null;
        }

        $path = $publication->contentItem->format === 'reels' ? "reel/$id" : $id;

        return "https://www.facebook.com/$path";
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $posts
     * @return array<string, mixed>
     */
    private function summary(string $platform, Collection $posts): array
    {
        $metrics = [];
        foreach (MetaPublicationInsights::METRICS as $metric) {
            $values = $posts->pluck("metrics.$metric")->filter(fn ($value): bool => $value !== null);
            $metrics[$metric] = ['value' => $values->isEmpty() ? null : $values->sum(), 'available' => $values->count()];
        }

        return [
            'platform' => $platform,
            'published' => $posts->count(),
            'metrics' => $metrics,
            'updatedAt' => $posts->max('updatedAt'),
            'statuses' => $posts->countBy('status')->all(),
            'top' => $posts->sortByDesc(fn (array $post): int => $post['metrics']['interactions'] ?? -1)
                ->take(10)->values()->all(),
        ];
    }
}
