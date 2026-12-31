<?php

namespace App\Services\Reports;

use App\Models\ReportEvent;
use App\Models\ReportItem;
use App\Models\ReportRun;
use App\Models\User;
use App\Policies\ReportPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pemroses antrean laporan bertahap dengan lease transaksional dan fallback aman.
 */
final class AdvanceReport
{
    private const LEASE_SECONDS = 60;

    public function __construct(
        private readonly MetaReportReader $metaReader,
        private readonly ReportMetrics $metrics,
        private readonly ReportPolicy $policy,
    ) {}

    public function tick(int $budgetSeconds = 20): int
    {
        if (! ReportConfig::enabled()) {
            return 0;
        }

        $deadline = microtime(true) + max(1, $budgetSeconds);
        $processed = 0;

        while (microtime(true) < $deadline) {
            $claimed = $this->claimNextRun();
            if ($claimed === null) {
                break;
            }

            [$run, $leaseId] = $claimed;
            $processed++;

            try {
                $this->processRun($run, $leaseId, $deadline);
            } catch (Throwable $error) {
                $this->failRun($run, $leaseId, 'processing_error', 'Gagal memproses laporan: '.$error->getMessage());
            }
        }

        return $processed;
    }

    /** @return array{0: ReportRun, 1: string}|null */
    private function claimNextRun(): ?array
    {
        return DB::transaction(function (): ?array {
            $now = now();

            $candidate = ReportRun::query()
                ->whereIn('state', ReportRun::PROCESSING_STATES)
                ->where(fn ($query) => $query->whereNull('available_at')->orWhere('available_at', '<=', $now))
                ->where(fn ($query) => $query->whereNull('lease_until')->orWhere('lease_until', '<=', $now))
                ->orderBy('available_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($candidate === null) {
                return null;
            }

            $leaseId = (string) Str::uuid();
            $candidate->forceFill([
                'lease_id' => $leaseId,
                'lease_until' => $now->copy()->addSeconds(self::LEASE_SECONDS),
                'started_at' => $candidate->started_at ?? $now,
                'attempts' => $candidate->attempts + 1,
            ])->save();

            return [$candidate, $leaseId];
        });
    }

    private function processRun(ReportRun $run, string $leaseId, float $deadline): void
    {
        $run->load(['report.client.metaConnection']);
        $report = $run->report;
        $client = $report->client;
        $connection = $client->metaConnection;

        // Tahap 1: Verifikasi akses & koneksi Meta
        if (in_array($run->state, ['queued', 'verifying'], true)) {
            if (! $this->updateWithLease($run, $leaseId, ['state' => 'verifying', 'stage' => 'verifying'])) {
                return;
            }

            if (! $client->is_active) {
                $this->failRun($run, $leaseId, 'client_inactive', 'Klien sedang tidak aktif.');

                return;
            }

            if ($run->work_actor_id !== null) {
                $actor = User::query()->find($run->work_actor_id);
                if (! $actor instanceof User || ! $this->policy->canAccessClient($actor, $client)) {
                    $this->failRun($run, $leaseId, 'access_revoked', 'Akses pengguna ke klien telah dicabut.');

                    return;
                }
            }

            if ($connection === null || $connection->requiresReconnect()) {
                $this->failRun($run, $leaseId, 'meta_disconnected', 'Koneksi Meta belum siap atau perlu dihubungkan ulang.');

                return;
            }

            $this->recordEvent($run, 'stage_completed', 'verifying');
            if (! $this->updateWithLease($run, $leaseId, ['state' => 'collecting', 'stage' => 'collecting'])) {
                return;
            }
        }

        // Tahap 2: Ambil publikasi dan insight langsung dari Meta Graph API
        if ($run->state === 'collecting') {
            if ($connection === null || $connection->requiresReconnect()) {
                $this->failRun($run, $leaseId, 'meta_disconnected', 'Koneksi Meta terputus saat mengambil data.');

                return;
            }

            $timezone = $run->timezone !== '' ? $run->timezone : 'Asia/Makassar';
            $windowStartUtc = CarbonImmutable::parse($run->comparison_start->toDateString(), $timezone)->startOfDay()->utc();
            $windowEndUtc = CarbonImmutable::parse($report->end_date->toDateString(), $timezone)->endOfDay()->utc();

            $collected = $this->metaReader->collect($connection, $windowStartUtc, $windowEndUtc, $deadline);

            foreach ($collected['items'] as $itemData) {
                ReportItem::query()->updateOrCreate(
                    [
                        'run_id' => $run->id,
                        'platform' => $itemData['platform'],
                        'asset_id' => $itemData['asset_id'],
                        'external_id' => $itemData['external_id'],
                    ],
                    [
                        'published_at' => CarbonImmutable::parse($itemData['published_at'])->utc(),
                        'format' => $itemData['format'],
                        'permalink' => $itemData['permalink'],
                        'excerpt' => $itemData['excerpt'],
                        'measured_at' => $itemData['measured_at'] !== null ? CarbonImmutable::parse($itemData['measured_at'])->utc() : null,
                        'views' => $itemData['views'],
                        'scope' => $itemData['scope'],
                        'organic_views' => $itemData['organic_views'],
                        'paid_views' => $itemData['paid_views'],
                        'eligibility_reason' => $itemData['eligibility_reason'],
                        'source_status' => $itemData['source_status'],
                    ],
                );
            }

            $allFailed = collect($collected['sources'])->every(fn (array $source): bool => $source['status'] === 'failed');
            if ($allFailed && $collected['items'] === []) {
                $this->updateWithLease($run, $leaseId, [
                    'evidence' => ['is_provisional' => $run->is_provisional, 'sources' => $collected['sources']],
                ]);
                $this->failRun($run, $leaseId, 'meta_collect_failed', 'Seluruh platform Meta gagal diambil.');

                return;
            }

            $checkpoint = is_array($run->checkpoint) ? $run->checkpoint : [];
            $checkpoint['sources'] = $collected['sources'];

            $this->recordEvent($run, 'stage_completed', 'collecting');
            if (! $this->updateWithLease($run, $leaseId, [
                'checkpoint' => $checkpoint,
                'state' => 'calculating',
                'stage' => 'calculating',
            ])) {
                return;
            }
        }

        // Tahap 3: Hitung metrik & evidence menggunakan ReportMetrics
        if ($run->state === 'calculating') {
            $rawSources = $run->checkpoint['sources'] ?? null;
            $sources = is_array($rawSources) ? array_values(array_filter($rawSources, 'is_array')) : [];
            $evidence = $this->calculateEvidence($run, $sources);

            $this->recordEvent($run, 'stage_completed', 'calculating');
            if (! $this->updateWithLease($run, $leaseId, [
                'evidence' => $evidence,
                'state' => 'narrating',
                'stage' => 'narrating',
            ])) {
                return;
            }
        }

        // Tahap 4: Susun narasi (AI jika aktif, fallback aman ke awaiting_text)
        if ($run->state === 'narrating') {
            $evidence = is_array($run->evidence) ? $run->evidence : [];
            $draft = $this->generateNarrative($run, $evidence);

            $nextState = $draft['ai_generated'] ? 'draft_ready' : 'awaiting_text';
            $this->recordEvent($run, 'stage_completed', 'narrating', ['outcome' => $nextState]);

            $this->updateWithLease($run, $leaseId, [
                'draft' => $draft,
                'state' => $nextState,
                'stage' => $nextState,
                'finished_at' => now(),
                'lease_id' => null,
                'lease_until' => null,
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $sources
     * @return array<string, mixed>
     */
    private function calculateEvidence(ReportRun $run, array $sources): array
    {
        $report = $run->report;
        $timezone = $run->timezone !== '' ? $run->timezone : 'Asia/Makassar';
        $currentStartUtc = CarbonImmutable::parse($report->start_date->toDateString(), $timezone)->startOfDay()->utc();
        $currentEndUtc = CarbonImmutable::parse($report->end_date->toDateString(), $timezone)->endOfDay()->utc();
        $compStartUtc = CarbonImmutable::parse($run->comparison_start->toDateString(), $timezone)->startOfDay()->utc();
        $compEndUtc = CarbonImmutable::parse($run->comparison_end->toDateString(), $timezone)->endOfDay()->utc();

        $allItems = ReportItem::query()->where('run_id', $run->id)->get();
        $currentItems = [];
        $previousItems = [];

        foreach ($allItems as $item) {
            $published = $item->published_at->utc();
            $mapped = [
                'platform' => $item->platform,
                'asset_id' => $item->asset_id,
                'external_id' => $item->external_id,
                'format' => $item->format,
                'published_at' => $published->toIso8601String(),
                'measured_at' => $item->measured_at?->utc()->toIso8601String(),
                'permalink' => $item->permalink,
                'excerpt' => $item->excerpt,
                'scope' => $item->scope,
                'views' => $item->views,
                'organic_views' => $item->organic_views,
                'paid_views' => $item->paid_views,
                'is_readable' => $item->source_status !== 'error',
            ];

            if ($published->betweenIncluded($currentStartUtc, $currentEndUtc)) {
                $currentItems[] = $mapped;
            } elseif ($published->betweenIncluded($compStartUtc, $compEndUtc)) {
                $previousItems[] = $mapped;
            }
        }

        $measuredAt = now('UTC')->toIso8601String();
        $metricsByPlatform = [];
        $formatsByPlatform = [];
        $organicRanking = [];
        $adsRanking = [];
        $rankingReasons = [];
        $storiesSummary = null;

        foreach (['facebook', 'instagram'] as $platform) {
            $curr = array_values(array_filter($currentItems, fn (array $item): bool => $item['platform'] === $platform));
            $prev = array_values(array_filter($previousItems, fn (array $item): bool => $item['platform'] === $platform));

            $currCount = count($curr);
            $prevCount = count($prev);
            $countChange = $this->metrics->percentageChange($currCount, $prevCount, $run->is_provisional);

            $currMeasuredViews = array_values(array_filter(array_column($curr, 'views'), fn (mixed $v): bool => is_int($v)));
            $prevMeasuredViews = array_values(array_filter(array_column($prev, 'views'), fn (mixed $v): bool => is_int($v)));
            $currViewsTotal = $currMeasuredViews !== [] ? array_sum($currMeasuredViews) : null;
            $prevViewsTotal = $prevMeasuredViews !== [] ? array_sum($prevMeasuredViews) : null;
            $viewsChange = $this->metrics->percentageChange($currViewsTotal, $prevViewsTotal, $run->is_provisional);

            $status = $currCount === 0 ? 'empty' : (count($currMeasuredViews) < $currCount ? 'limited' : 'measured');
            $source = collect($sources)->firstWhere('platform', $platform);
            if (is_array($source) && ($source['status'] ?? '') === 'failed') {
                $status = 'failed';
            }

            $metricsByPlatform[$platform] = [
                [
                    'id' => "{$platform}.posts_count",
                    'platform' => $platform,
                    'metric' => 'posts_count',
                    'label' => 'Jumlah Konten',
                    'value' => $currCount,
                    'previous_value' => $prevCount,
                    'change_percent' => $countChange['percent'],
                    'change_direction' => $countChange['direction'],
                    'unit' => 'count',
                    'scope' => 'organic',
                    'status' => $status,
                    'reason' => is_array($source) ? ($source['reason'] ?? $countChange['reason']) : $countChange['reason'],
                    'measured_at' => $measuredAt,
                    'sample' => $currCount,
                    'population' => $currCount,
                ],
                [
                    'id' => "{$platform}.views_total",
                    'platform' => $platform,
                    'metric' => 'views_total',
                    'label' => 'Total Tayangan',
                    'value' => $currViewsTotal,
                    'previous_value' => $prevViewsTotal,
                    'change_percent' => $viewsChange['percent'],
                    'change_direction' => $viewsChange['direction'],
                    'unit' => 'count',
                    'scope' => $platform === 'instagram' ? 'organic' : 'unknown',
                    'status' => $status,
                    'reason' => $currViewsTotal === null ? 'Data tayangan belum tersedia dari Meta.' : $viewsChange['reason'],
                    'measured_at' => $measuredAt,
                    'sample' => count($currMeasuredViews),
                    'population' => $currCount,
                ],
            ];

            $formatSummary = $this->metrics->summarizeFormats($currentItems, $platform);
            $formatsByPlatform[$platform] = $formatSummary['formats'];
            if ($platform === 'instagram') {
                $storiesSummary = $formatSummary['story'];
            }

            $organic = $this->metrics->rankOrganicTop3($currentItems, $platform);
            $ads = $this->metrics->rankAdsTop3($currentItems, $platform);
            $organicRanking[$platform] = $organic['items'];
            $adsRanking[$platform] = $ads['items'];
            $rankingReasons["organic.{$platform}"] = $organic['reason'];
            $rankingReasons["ads.{$platform}"] = $ads['reason'];
        }

        return [
            'is_provisional' => $run->is_provisional,
            'metrics' => $metricsByPlatform,
            'formats' => $formatsByPlatform,
            'stories' => $storiesSummary,
            'ranking' => [
                'organic' => $organicRanking,
                'ads' => $adsRanking,
                'reasons' => $rankingReasons,
            ],
            'sources' => $sources,
        ];
    }

    /**
     * @param  array<string, mixed>  $evidence
     * @return array{ai_generated: bool, provider: string|null, model: string|null, summary: string|null, error: string|null}
     */
    private function generateNarrative(ReportRun $run, array $evidence): array
    {
        if (! ReportConfig::aiEnabled()) {
            return [
                'ai_generated' => false,
                'provider' => null,
                'model' => null,
                'summary' => null,
                'error' => 'Ringkasan AI dinonaktifkan. Silakan lengkapi narasi secara manual.',
            ];
        }

        $apiKey = ReportConfig::aiApiKey();
        if ($apiKey === null) {
            return [
                'ai_generated' => false,
                'provider' => ReportConfig::aiProvider(),
                'model' => ReportConfig::aiModel(),
                'summary' => null,
                'error' => 'API key AI belum dikonfigurasi.',
            ];
        }

        $baseUrl = ReportConfig::aiBaseUrl();
        $model = ReportConfig::aiModel();
        $prompt = 'Buat ringkasan performa media sosial singkat dalam bahasa Indonesia (maksimal 3 paragraf) untuk klien '
            .$run->client_name
            .' berdasarkan data metrik berikut (jangan mengarang angka): '
            .json_encode($evidence, JSON_UNESCAPED_UNICODE);

        try {
            $response = Http::baseUrl($baseUrl)
                ->timeout(ReportConfig::aiTimeoutSeconds())
                ->withToken($apiKey)
                ->acceptJson()
                ->post('chat/completions', [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => 'Anda adalah analis media sosial. Gunakan hanya angka yang tersedia di data.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'temperature' => 0.3,
                ]);

            if (! $response->successful()) {
                return [
                    'ai_generated' => false,
                    'provider' => ReportConfig::aiProvider(),
                    'model' => $model,
                    'summary' => null,
                    'error' => "Provider AI mengembalikan HTTP {$response->status()}.",
                ];
            }

            $content = $response->json('choices.0.message.content');
            if (! is_string($content) || trim($content) === '') {
                return [
                    'ai_generated' => false,
                    'provider' => ReportConfig::aiProvider(),
                    'model' => $model,
                    'summary' => null,
                    'error' => 'Respons AI kosong.',
                ];
            }

            return [
                'ai_generated' => true,
                'provider' => ReportConfig::aiProvider(),
                'model' => $model,
                'summary' => trim($content),
                'error' => null,
            ];
        } catch (ConnectionException) {
            return [
                'ai_generated' => false,
                'provider' => ReportConfig::aiProvider(),
                'model' => $model,
                'summary' => null,
                'error' => 'Koneksi ke provider AI melebihi batas waktu.',
            ];
        }
    }

    /** @param array<string, mixed> $attributes */
    private function updateWithLease(ReportRun $run, string $leaseId, array $attributes): bool
    {
        return DB::transaction(function () use ($run, $leaseId, $attributes): bool {
            $locked = ReportRun::query()
                ->whereKey($run->id)
                ->where('lease_id', $leaseId)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                return false;
            }

            $locked->forceFill($attributes)->save();
            $run->forceFill($attributes);

            return true;
        });
    }

    private function failRun(ReportRun $run, string $leaseId, string $errorCode, string $reason): void
    {
        $this->updateWithLease($run, $leaseId, [
            'state' => 'failed',
            'stage' => 'failed',
            'error_code' => $errorCode,
            'finished_at' => now(),
            'lease_id' => null,
            'lease_until' => null,
        ]);

        $this->recordEvent($run, 'run_failed', $errorCode, ['reason' => $reason]);
    }

    /** @param array<string, mixed> $context */
    private function recordEvent(ReportRun $run, string $kind, string $outcome, array $context = []): void
    {
        ReportEvent::recordSafe([
            'actor_id' => $run->work_actor_id,
            'client_id' => $run->report->client_id,
            'report_id' => $run->report_id,
            'run_id' => $run->id,
            'kind' => $kind,
            'outcome' => $outcome,
            'context' => [
                'run_id' => $run->id,
                'state' => $run->state,
                ...$context,
            ],
        ]);
    }
}
