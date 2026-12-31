<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;

final class ReportMetrics
{
    /** @var array<string, list<string>> */
    private const ALLOWED_HOSTS = [
        'facebook' => ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'web.facebook.com'],
        'instagram' => ['instagram.com', 'www.instagram.com'],
    ];

    private const FORMAT_LABELS = [
        'photo' => 'Foto',
        'video' => 'Video',
        'reel' => 'Reel',
        'carousel' => 'Carousel / Album',
        'text_link' => 'Teks / Tautan',
        'story' => 'Story',
        'other' => 'Lainnya',
    ];

    /**
     * Menghitung persentase perubahan antarperiode.
     * Pada periode sementara atau pembagi <= 0, kembalikan N/A beralasan.
     *
     * @return array{percent: float|null, direction: 'up'|'down'|'stable'|'na', reason: string|null}
     */
    public function percentageChange(?int $current, ?int $previous, bool $isProvisional = false, bool $comparable = true): array
    {
        if ($isProvisional) {
            return ['percent' => null, 'direction' => 'na', 'reason' => 'Periode masih berjalan (sementara).'];
        }

        if (! $comparable) {
            return ['percent' => null, 'direction' => 'na', 'reason' => 'Definisi atau cakupan tidak sebanding.'];
        }

        if ($current === null || $previous === null) {
            return ['percent' => null, 'direction' => 'na', 'reason' => 'Data pembanding tidak tersedia.'];
        }

        if ($previous <= 0) {
            return ['percent' => null, 'direction' => 'na', 'reason' => 'Nilai pembanding nol atau negatif.'];
        }

        $percent = round((($current - $previous) / $previous) * 100, 1);

        return [
            'percent' => $percent,
            'direction' => $percent > 0 ? 'up' : ($percent < 0 ? 'down' : 'stable'),
            'reason' => null,
        ];
    }

    /**
     * Menghitung pertumbuhan pengikut bersih dan laju dalam periode.
     *
     * @return array{net: int|null, rate_percent: float|null, reason: string|null}
     */
    public function followerGrowth(?int $startCount, ?int $endCount): array
    {
        if ($startCount === null || $endCount === null) {
            return ['net' => null, 'rate_percent' => null, 'reason' => 'Posisi pengikut awal atau akhir tidak tersedia.'];
        }

        $net = $endCount - $startCount;
        $rate = $startCount > 0 ? round(($net / $startCount) * 100, 1) : null;

        return [
            'net' => $net,
            'rate_percent' => $rate,
            'reason' => $startCount <= 0 ? 'Posisi awal pengikut nol sehingga laju persen N/A.' : null,
        ];
    }

    /**
     * Mengelompokkan publikasi unik per format dan memisahkan Story.
     *
     * @param  list<array{platform: string, asset_id: string, external_id: string, format: string, views: int|null}>  $items
     * @return array{formats: list<array{format: string, label: string, count: int, measured_count: int, total_views: int|null, average_views: float|null}>, story: array{format: string, label: string, count: int, measured_count: int, total_views: int|null, average_views: float|null}|null}
     */
    public function summarizeFormats(array $items, string $platform): array
    {
        $unique = [];
        foreach ($items as $item) {
            if ($item['platform'] !== $platform) {
                continue;
            }
            $key = $item['platform'].'|'.$item['asset_id'].'|'.$item['external_id'];
            $unique[$key] = $item;
        }

        $buckets = [];
        foreach ($unique as $item) {
            $format = array_key_exists($item['format'], self::FORMAT_LABELS) ? $item['format'] : 'other';
            if (! isset($buckets[$format])) {
                $buckets[$format] = ['count' => 0, 'measured_count' => 0, 'total_views' => 0];
            }

            $buckets[$format]['count']++;
            if ($item['views'] !== null) {
                $buckets[$format]['measured_count']++;
                $buckets[$format]['total_views'] += $item['views'];
            }
        }

        $formats = [];
        $story = null;

        foreach ($buckets as $format => $stat) {
            $entry = [
                'format' => $format,
                'label' => self::FORMAT_LABELS[$format],
                'count' => $stat['count'],
                'measured_count' => $stat['measured_count'],
                'total_views' => $stat['measured_count'] > 0 ? $stat['total_views'] : null,
                'average_views' => $stat['measured_count'] > 0
                    ? round($stat['total_views'] / $stat['measured_count'], 1)
                    : null,
            ];

            if ($format === 'story') {
                $story = $entry;
            } else {
                $formats[] = $entry;
            }
        }

        return ['formats' => $formats, 'story' => $story];
    }

    /**
     * Menghitung Top 3 Organik per platform sesuai aturan jendela inklusif +30 menit,
     * validasi permalink HTTPS resmi, dan tie-breaker: views DESC, published_at ASC, external_id ASC (teks).
     *
     * @param  list<array{
     *     platform: string,
     *     asset_id: string,
     *     external_id: string,
     *     format: string,
     *     published_at: string,
     *     measured_at: string|null,
     *     permalink: string|null,
     *     excerpt: string|null,
     *     scope: string,
     *     organic_views: int|null,
     *     paid_views?: int|null,
     *     is_readable?: bool
     * }>  $items
     * @return array{items: list<array<string, mixed>>, reason: string|null}
     */
    public function rankOrganicTop3(array $items, string $platform): array
    {
        $eligible = [];
        $unique = [];

        foreach ($items as $item) {
            if ($item['platform'] !== $platform || $item['format'] === 'story') {
                continue;
            }
            $key = $item['platform'].'|'.$item['asset_id'].'|'.$item['external_id'];
            $unique[$key] = $item;
        }

        foreach ($unique as $item) {
            if ($item['scope'] !== 'organic') {
                continue;
            }
            if (! isset($item['organic_views']) || $item['organic_views'] < 0) {
                continue;
            }
            if (($item['is_readable'] ?? true) !== true) {
                continue;
            }
            if ($item['measured_at'] === null || $item['measured_at'] === '') {
                continue;
            }
            if (! $this->isValidPlatformPermalink($item['permalink'], $platform)) {
                continue;
            }

            $eligible[] = $item;
        }

        if ($eligible === []) {
            return ['items' => [], 'reason' => 'Tidak ada kandidat organik terverifikasi yang memenuhi syarat.'];
        }

        // Ambil waktu ukur UTC terawal lalu terapkan jendela inklusif +30 menit (1800 detik).
        $earliest = null;
        foreach ($eligible as $candidate) {
            $measured = CarbonImmutable::parse($candidate['measured_at'], 'UTC');
            if ($earliest === null || $measured->lessThan($earliest)) {
                $earliest = $measured;
            }
        }

        $windowEnd = $earliest->addMinutes(30);
        $inWindow = array_values(array_filter(
            $eligible,
            function (array $candidate) use ($earliest, $windowEnd): bool {
                $measured = CarbonImmutable::parse($candidate['measured_at'], 'UTC');

                return $measured->greaterThanOrEqualTo($earliest) && $measured->lessThanOrEqualTo($windowEnd);
            },
        ));

        usort($inWindow, function (array $a, array $b): int {
            $viewDiff = $b['organic_views'] <=> $a['organic_views'];
            if ($viewDiff !== 0) {
                return $viewDiff;
            }

            $timeDiff = CarbonImmutable::parse($a['published_at'], 'UTC')->getTimestamp()
                <=> CarbonImmutable::parse($b['published_at'], 'UTC')->getTimestamp();
            if ($timeDiff !== 0) {
                return $timeDiff;
            }

            return strcmp((string) $a['external_id'], (string) $b['external_id']);
        });

        $top = array_slice($inWindow, 0, 3);
        $mapped = array_map(fn (array $item): array => [
            'external_id' => (string) $item['external_id'],
            'platform' => $platform,
            'format' => $item['format'],
            'published_at' => $item['published_at'],
            'measured_at' => $item['measured_at'],
            'permalink' => (string) $item['permalink'],
            'excerpt' => $item['excerpt'] ?? null,
            'value' => (int) $item['organic_views'],
            'scope' => 'organic',
        ], $top);

        return [
            'items' => $mapped,
            'reason' => count($mapped) < 3
                ? 'Hanya '.count($mapped).' kandidat organik yang memenuhi syarat waktu ukur dan tautan.'
                : null,
        ];
    }

    /**
     * Menghitung Top 3 Ads terpisah berdasarkan paid_views (FR-022).
     *
     * @param  list<array{
     *     platform: string,
     *     asset_id: string,
     *     external_id: string,
     *     format: string,
     *     published_at: string,
     *     measured_at: string|null,
     *     permalink: string|null,
     *     excerpt: string|null,
     *     paid_views?: int|null
     * }>  $items
     * @return array{items: list<array<string, mixed>>, reason: string|null}
     */
    public function rankAdsTop3(array $items, string $platform): array
    {
        $unique = [];
        foreach ($items as $item) {
            if ($item['platform'] !== $platform) {
                continue;
            }
            if (! isset($item['paid_views']) || $item['paid_views'] < 0) {
                continue;
            }
            if (! $this->isValidPlatformPermalink($item['permalink'], $platform)) {
                continue;
            }

            $key = $item['platform'].'|'.$item['asset_id'].'|'.$item['external_id'];
            $unique[$key] = $item;
        }

        if ($unique === []) {
            return ['items' => [], 'reason' => 'Data tayangan berbayar (Ads) tidak tersedia atau belum terverifikasi.'];
        }

        $list = array_values($unique);
        usort($list, function (array $a, array $b): int {
            $viewDiff = $b['paid_views'] <=> $a['paid_views'];
            if ($viewDiff !== 0) {
                return $viewDiff;
            }

            $timeDiff = CarbonImmutable::parse($a['published_at'], 'UTC')->getTimestamp()
                <=> CarbonImmutable::parse($b['published_at'], 'UTC')->getTimestamp();
            if ($timeDiff !== 0) {
                return $timeDiff;
            }

            return strcmp((string) $a['external_id'], (string) $b['external_id']);
        });

        $top = array_slice($list, 0, 3);
        $mapped = array_map(fn (array $item): array => [
            'external_id' => (string) $item['external_id'],
            'platform' => $platform,
            'format' => $item['format'],
            'published_at' => $item['published_at'],
            'measured_at' => $item['measured_at'],
            'permalink' => (string) $item['permalink'],
            'excerpt' => $item['excerpt'] ?? null,
            'value' => (int) $item['paid_views'],
            'scope' => 'paid',
        ], $top);

        return [
            'items' => $mapped,
            'reason' => count($mapped) < 3
                ? 'Hanya '.count($mapped).' kandidat iklan terverifikasi.'
                : null,
        ];
    }

    public function isValidPlatformPermalink(?string $url, string $platform): bool
    {
        if (! is_string($url) || $url === '') {
            return false;
        }

        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https') {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $allowedHosts = self::ALLOWED_HOSTS[$platform] ?? [];

        return in_array($host, $allowedHosts, true);
    }
}
