<?php

namespace App\Services\Reports;

use App\Models\ClientMetaConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Mengambil publikasi dan metrik dasar langsung dari Meta Graph API untuk periode laporan.
 *
 * @phpstan-type CollectedItem array{
 *     platform: 'facebook'|'instagram',
 *     asset_id: string,
 *     external_id: string,
 *     published_at: string,
 *     format: string,
 *     permalink: string|null,
 *     excerpt: string|null,
 *     measured_at: string|null,
 *     views: int|null,
 *     scope: string,
 *     organic_views: int|null,
 *     paid_views: int|null,
 *     eligibility_reason: string|null,
 *     source_status: string
 * }
 * @phpstan-type CollectedSource array{
 *     platform: 'facebook'|'instagram',
 *     status: 'measured'|'limited'|'empty'|'failed',
 *     reason: string|null,
 *     measured_at: string
 * }
 */
final class MetaReportReader
{
    private const MAX_PAGES_PER_PLATFORM = 10;

    private const PAGE_LIMIT = 50;

    private const MAX_INSIGHT_FETCHES_PER_PLATFORM = 30;

    /**
     * @return array{items: list<CollectedItem>, sources: list<CollectedSource>}
     */
    public function collect(
        ClientMetaConnection $connection,
        CarbonImmutable $windowStartUtc,
        CarbonImmutable $windowEndUtc,
        float $deadline,
    ): array {
        $items = [];
        $sources = [];

        $facebook = $this->collectFacebook($connection, $windowStartUtc, $windowEndUtc, $deadline);
        array_push($items, ...$facebook['items']);
        $sources[] = $facebook['source'];

        $instagram = $this->collectInstagram($connection, $windowStartUtc, $windowEndUtc, $deadline);
        array_push($items, ...$instagram['items']);
        $sources[] = $instagram['source'];

        return [
            'items' => $items,
            'sources' => $sources,
        ];
    }

    /**
     * @return array{items: list<CollectedItem>, source: CollectedSource}
     */
    private function collectFacebook(
        ClientMetaConnection $connection,
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        float $deadline,
    ): array {
        $now = now('UTC')->toIso8601String();
        $pageId = (string) $connection->facebook_page_id;
        $token = (string) $connection->access_token;

        if ($pageId === '' || $token === '') {
            return [
                'items' => [],
                'source' => [
                    'platform' => 'facebook',
                    'status' => 'failed',
                    'reason' => 'ID atau token Facebook Page belum tersedia.',
                    'measured_at' => $now,
                ],
            ];
        }

        $items = [];
        $cursor = null;
        $seenCursors = [];
        $pagesRead = 0;
        $insightCount = 0;
        $insightMissing = 0;
        $truncated = false;

        do {
            if (microtime(true) >= $deadline || $pagesRead >= self::MAX_PAGES_PER_PLATFORM) {
                $truncated = true;
                break;
            }

            $params = [
                'fields' => 'id,message,created_time,permalink_url,attachments{media_type,type}',
                'since' => $startUtc->timestamp,
                'until' => $endUtc->timestamp,
                'limit' => self::PAGE_LIMIT,
            ];
            if ($cursor !== null) {
                $params['after'] = $cursor;
            }

            $response = $this->requestGraph("{$pageId}/posts", $params, $token);
            $pagesRead++;

            if ($response === null || ! $response->successful()) {
                if ($items === []) {
                    return [
                        'items' => [],
                        'source' => [
                            'platform' => 'facebook',
                            'status' => 'failed',
                            'reason' => $this->safeErrorReason($response, 'Facebook'),
                            'measured_at' => $now,
                        ],
                    ];
                }

                $truncated = true;
                break;
            }

            $rows = $response->json('data');
            foreach (is_array($rows) ? $rows : [] as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $externalId = isset($row['id']) && is_string($row['id']) ? $row['id'] : '';
                $createdRaw = isset($row['created_time']) && is_string($row['created_time']) ? $row['created_time'] : '';
                if ($externalId === '' || $createdRaw === '') {
                    continue;
                }

                $publishedAt = CarbonImmutable::parse($createdRaw)->utc();
                if ($publishedAt->lt($startUtc) || $publishedAt->gt($endUtc)) {
                    continue;
                }

                $format = $this->normalizeFacebookFormat($row);
                $views = null;
                $measuredAt = null;
                $sourceStatus = 'measured';
                $eligibilityReason = null;

                if ($insightCount < self::MAX_INSIGHT_FETCHES_PER_PLATFORM && microtime(true) < $deadline) {
                    $insightCount++;
                    $views = $this->fetchFacebookViews($externalId, $token);
                    if ($views !== null) {
                        $measuredAt = now('UTC')->toIso8601String();
                    } else {
                        $insightMissing++;
                        $sourceStatus = 'unavailable';
                        $eligibilityReason = 'Insight tayangan Facebook tidak tersedia.';
                    }
                } else {
                    $insightMissing++;
                    $sourceStatus = 'limited';
                    $eligibilityReason = 'Batas pembacaan insight per putaran tercapai.';
                }

                $permalink = isset($row['permalink_url']) && is_string($row['permalink_url'])
                    ? $row['permalink_url']
                    : "https://www.facebook.com/{$externalId}";
                $excerpt = isset($row['message']) && is_string($row['message'])
                    ? mb_substr(trim($row['message']), 0, 140)
                    : null;

                $items[] = [
                    'platform' => 'facebook',
                    'asset_id' => $pageId,
                    'external_id' => $externalId,
                    'published_at' => $publishedAt->toIso8601String(),
                    'format' => $format,
                    'permalink' => $permalink,
                    'excerpt' => $excerpt !== '' ? $excerpt : null,
                    'measured_at' => $measuredAt,
                    'views' => $views,
                    'scope' => 'unknown',
                    'organic_views' => $views,
                    'paid_views' => null,
                    'eligibility_reason' => $eligibilityReason,
                    'source_status' => $sourceStatus,
                ];
            }

            $nextCursor = data_get($response->json(), 'paging.cursors.after');
            if (! data_get($response->json(), 'paging.next') || ! is_string($nextCursor) || $nextCursor === '' || isset($seenCursors[$nextCursor])) {
                break;
            }
            $seenCursors[$nextCursor] = true;
            $cursor = $nextCursor;
        } while (true);

        if ($items === []) {
            return [
                'items' => [],
                'source' => [
                    'platform' => 'facebook',
                    'status' => 'empty',
                    'reason' => 'Tidak ada publikasi Facebook pada rentang periode ini.',
                    'measured_at' => $now,
                ],
            ];
        }

        $isLimited = $truncated || $insightMissing > 0;

        return [
            'items' => $items,
            'source' => [
                'platform' => 'facebook',
                'status' => $isLimited ? 'limited' : 'measured',
                'reason' => $isLimited
                    ? ($truncated ? 'Sebagian halaman tidak sempat diambil dalam batas waktu.' : 'Sebagian metrik tayangan Facebook tidak tersedia.')
                    : null,
                'measured_at' => $now,
            ],
        ];
    }

    /**
     * @return array{items: list<CollectedItem>, source: CollectedSource}
     */
    private function collectInstagram(
        ClientMetaConnection $connection,
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        float $deadline,
    ): array {
        $now = now('UTC')->toIso8601String();
        $igId = (string) $connection->instagram_account_id;
        $token = (string) ($connection->instagram_user_access_token ?: $connection->access_token);

        if ($igId === '' || $token === '') {
            return [
                'items' => [],
                'source' => [
                    'platform' => 'instagram',
                    'status' => 'failed',
                    'reason' => 'ID atau token Instagram Professional belum tersedia.',
                    'measured_at' => $now,
                ],
            ];
        }

        $items = [];
        $cursor = null;
        $seenCursors = [];
        $pagesRead = 0;
        $insightCount = 0;
        $insightMissing = 0;
        $truncated = false;

        do {
            if (microtime(true) >= $deadline || $pagesRead >= self::MAX_PAGES_PER_PLATFORM) {
                $truncated = true;
                break;
            }

            $params = [
                'fields' => 'id,caption,media_type,media_product_type,permalink,timestamp',
                'limit' => self::PAGE_LIMIT,
            ];
            if ($cursor !== null) {
                $params['after'] = $cursor;
            }

            $response = $this->requestGraph("{$igId}/media", $params, $token);
            $pagesRead++;

            if ($response === null || ! $response->successful()) {
                if ($items === []) {
                    return [
                        'items' => [],
                        'source' => [
                            'platform' => 'instagram',
                            'status' => 'failed',
                            'reason' => $this->safeErrorReason($response, 'Instagram'),
                            'measured_at' => $now,
                        ],
                    ];
                }

                $truncated = true;
                break;
            }

            $rows = $response->json('data');
            $reachedBeforeStart = false;

            foreach (is_array($rows) ? $rows : [] as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $externalId = isset($row['id']) && is_string($row['id']) ? $row['id'] : '';
                $timestampRaw = isset($row['timestamp']) && is_string($row['timestamp']) ? $row['timestamp'] : '';
                if ($externalId === '' || $timestampRaw === '') {
                    continue;
                }

                $publishedAt = CarbonImmutable::parse($timestampRaw)->utc();
                if ($publishedAt->lt($startUtc)) {
                    $reachedBeforeStart = true;

                    continue;
                }
                if ($publishedAt->gt($endUtc)) {
                    continue;
                }

                $format = $this->normalizeInstagramFormat($row);
                $views = null;
                $measuredAt = null;
                $sourceStatus = 'measured';
                $eligibilityReason = null;

                if ($insightCount < self::MAX_INSIGHT_FETCHES_PER_PLATFORM && microtime(true) < $deadline) {
                    $insightCount++;
                    $views = $this->fetchInstagramViews($externalId, $token);
                    if ($views !== null) {
                        $measuredAt = now('UTC')->toIso8601String();
                    } else {
                        $insightMissing++;
                        $sourceStatus = 'unavailable';
                        $eligibilityReason = 'Insight tayangan Instagram tidak tersedia.';
                    }
                } else {
                    $insightMissing++;
                    $sourceStatus = 'limited';
                    $eligibilityReason = 'Batas pembacaan insight per putaran tercapai.';
                }

                $permalink = isset($row['permalink']) && is_string($row['permalink']) ? $row['permalink'] : null;
                $excerpt = isset($row['caption']) && is_string($row['caption'])
                    ? mb_substr(trim($row['caption']), 0, 140)
                    : null;

                $items[] = [
                    'platform' => 'instagram',
                    'asset_id' => $igId,
                    'external_id' => $externalId,
                    'published_at' => $publishedAt->toIso8601String(),
                    'format' => $format,
                    'permalink' => $permalink,
                    'excerpt' => $excerpt !== '' ? $excerpt : null,
                    'measured_at' => $measuredAt,
                    'views' => $views,
                    'scope' => 'organic',
                    'organic_views' => $views,
                    'paid_views' => null,
                    'eligibility_reason' => $eligibilityReason,
                    'source_status' => $sourceStatus,
                ];
            }

            $nextCursor = data_get($response->json(), 'paging.cursors.after');
            if ($reachedBeforeStart || ! data_get($response->json(), 'paging.next') || ! is_string($nextCursor) || $nextCursor === '' || isset($seenCursors[$nextCursor])) {
                break;
            }
            $seenCursors[$nextCursor] = true;
            $cursor = $nextCursor;
        } while (true);

        if ($items === []) {
            return [
                'items' => [],
                'source' => [
                    'platform' => 'instagram',
                    'status' => 'empty',
                    'reason' => 'Tidak ada publikasi Instagram pada rentang periode ini.',
                    'measured_at' => $now,
                ],
            ];
        }

        $isLimited = $truncated || $insightMissing > 0;

        return [
            'items' => $items,
            'source' => [
                'platform' => 'instagram',
                'status' => $isLimited ? 'limited' : 'measured',
                'reason' => $isLimited
                    ? ($truncated ? 'Sebagian halaman tidak sempat diambil dalam batas waktu.' : 'Sebagian metrik tayangan Instagram tidak tersedia.')
                    : null,
                'measured_at' => $now,
            ],
        ];
    }

    private function fetchFacebookViews(string $postId, string $token): ?int
    {
        $response = $this->requestGraph("{$postId}/insights", ['metric' => 'post_media_view'], $token);
        if ($response === null || ! $response->successful()) {
            return null;
        }

        return $this->extractFirstInsightValue($response->json('data'));
    }

    private function fetchInstagramViews(string $mediaId, string $token): ?int
    {
        $response = $this->requestGraph("{$mediaId}/insights", ['metric' => 'views'], $token);
        if ($response === null || ! $response->successful()) {
            return null;
        }

        return $this->extractFirstInsightValue($response->json('data'));
    }

    private function extractFirstInsightValue(mixed $data): ?int
    {
        if (! is_array($data)) {
            return null;
        }

        foreach ($data as $row) {
            if (! is_array($row)) {
                continue;
            }

            $value = data_get($row, 'values.0.value');
            if (is_numeric($value)) {
                return (int) $value;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $params */
    private function requestGraph(string $endpoint, array $params, string $token): ?Response
    {
        $version = (string) config('services.meta.graph_version', 'v27.0');
        $timeout = ReportConfig::metaTimeoutSeconds();

        try {
            return Http::baseUrl("https://graph.facebook.com/{$version}")
                ->timeout($timeout)
                ->withToken($token)
                ->acceptJson()
                ->get(ltrim($endpoint, '/'), $params);
        } catch (ConnectionException) {
            return null;
        }
    }

    /** @param array<string, mixed> $row */
    private function normalizeFacebookFormat(array $row): string
    {
        $mediaType = strtolower((string) data_get($row, 'attachments.data.0.media_type', ''));
        $type = strtolower((string) data_get($row, 'attachments.data.0.type', ''));

        return match (true) {
            str_contains($type, 'reel') => 'reel',
            $mediaType === 'album' || str_contains($type, 'album') => 'carousel',
            $mediaType === 'video' || str_contains($type, 'video') => 'video',
            $mediaType === 'photo' || str_contains($type, 'photo') => 'photo',
            $mediaType === 'link' || $type === 'share' => 'text_link',
            default => 'text_link',
        };
    }

    /** @param array<string, mixed> $row */
    private function normalizeInstagramFormat(array $row): string
    {
        $productType = strtoupper((string) ($row['media_product_type'] ?? ''));
        $mediaType = strtoupper((string) ($row['media_type'] ?? ''));

        return match (true) {
            $productType === 'REELS' => 'reel',
            $productType === 'STORY' => 'story',
            $mediaType === 'CAROUSEL_ALBUM' => 'carousel',
            $mediaType === 'VIDEO' => 'video',
            $mediaType === 'IMAGE' => 'photo',
            default => 'other',
        };
    }

    private function safeErrorReason(?Response $response, string $platform): string
    {
        if ($response === null) {
            return "Koneksi ke Meta Graph API ({$platform}) melebihi batas waktu.";
        }

        $code = $response->json('error.code');
        if (in_array($code, [190, 102], true) || $response->status() === 401) {
            return "Token {$platform} sudah tidak valid atau kedaluwarsa. Hubungkan ulang Meta.";
        }
        if (in_array($code, [10, 200], true) || $response->status() === 403) {
            return "Izin baca data {$platform} belum lengkap.";
        }

        return "Meta Graph API ({$platform}) menolak permintaan (HTTP {$response->status()}).";
    }
}
