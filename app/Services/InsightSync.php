<?php

namespace App\Services;

use App\Models\ClientContentPublication;
use App\Services\QStash\QStashClient;
use App\Services\QStash\QStashConfiguration;
use App\Services\QStash\QStashEndpoint;
use App\Services\QStash\QStashException;
use App\Services\QStash\QStashSignatureVerifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/** @phpstan-type Cursor array{checked:?string,published:string,id:int,started:string,through:int} */
final readonly class InsightSync
{
    private const CURSOR = 'insights:cursor';

    public function __construct(
        private MetaPublicationInsights $insights,
        private MetaGraph $graph,
        private QStashClient $client,
        private QStashSignatureVerifier $verifier,
    ) {}

    public function enabled(): bool
    {
        return QStashConfiguration::enabled()
            && config('services.qstash.insights_enabled') === true;
    }

    public function ready(): bool
    {
        if (! $this->enabled() || ! $this->client->isEnabled() || ! $this->graph->configured()
            || ! $this->validLimits()) {
            return false;
        }

        try {
            $this->verifier->assertConfigured();

            return true;
        } catch (QStashException) {
            return false;
        }
    }

    private function validLimits(): bool
    {
        $limit = config('services.qstash.insights_limit');
        $seconds = config('services.qstash.insights_seconds');

        return is_int($limit) && $limit > 0 && is_int($seconds) && $seconds > 0;
    }

    public function run(?string $delivery = null): void
    {
        Cache::lock('insights:sync', 60)->get(function () use ($delivery): void {
            $key = 'qstash:insights:'.$delivery;
            if ($delivery !== null && Cache::has($key)) {
                return;
            }

            $limit = $this->validLimits() ? min(20, config('services.qstash.insights_limit')) : 20;
            $seconds = $this->validLimits() ? min(10, config('services.qstash.insights_seconds')) : 10;
            $this->process($limit, new InsightBudget($seconds, 3 * $limit));

            if ($delivery !== null) {
                Cache::put($key, true, 3600);
                QStashEndpoint::Insights->markHealthy();
            }
        });
    }

    private function process(int $limit, InsightBudget $budget): void
    {
        $started = now()->toDateTimeString();
        /** @var Cursor|null $cursor */
        $cursor = Cache::get(self::CURSOR);
        $rows = $this->due($cursor)->limit($limit)->get();
        if ($cursor !== null && $rows->isEmpty() && ! $budget->exhausted()) {
            Cache::forget(self::CURSOR);
            $cursor = null;
            $rows = $this->due(null)->limit($limit)->get();
        }
        if ($rows->isEmpty()) {
            return;
        }

        $through = $cursor['through'] ?? null;
        $checked = $updated = $errors = 0;
        $stop = $rows->count() === $limit ? 'limit' : 'complete';
        foreach ($rows as $publication) {
            if ($budget->exhausted()) {
                $stop = 'budget';
                break;
            }

            // Use the original ordering keys, even when Meta corrects the publication time.
            $cursor = [
                'checked' => $publication->getRawOriginal('insight_checked_at'),
                'published' => $publication->getRawOriginal('published_at'),
                'id' => $publication->id,
                'started' => $cursor['started'] ?? $started,
                'through' => $through,
            ];
            try {
                $status = $this->insights->sync($publication, $budget);
                if ($status !== null) {
                    $checked++;
                    $updated += (int) ($status === 'ready');
                    $errors += (int) in_array($status, ['error', 'reconnect'], true);
                }
            } catch (Throwable) {
                // A broken row must not expose request data or block other accounts.
                $errors++;
            }
        }

        if ($stop === 'complete') {
            Cache::forget(self::CURSOR);
        } elseif ($cursor !== null) {
            $cursor['through'] ??= ClientContentPublication::query()->max('id') ?? $cursor['id'];
            Cache::put(self::CURSOR, $cursor, 21600);
        }

        Log::info('Insight sync batch.', [
            'found' => $rows->count(), 'checked' => $checked, 'updated' => $updated,
            'skipped' => $rows->count() - $checked, 'errors' => $errors,
            'requests' => $budget->requests(), 'duration_ms' => (int) round($budget->elapsed() * 1000),
            'stop' => $stop,
        ]);
    }

    /**
     * @param  Cursor|null  $cursor
     * @return Builder<ClientContentPublication>
     */
    private function due(?array $cursor): Builder
    {
        $now = now();
        $query = ClientContentPublication::query()->published()
            ->whereNotNull('post_id')
            ->whereNotNull('published_at')
            ->where(function (Builder $due) use ($now): void {
                $due->whereNull('insight_checked_at')
                    ->orWhere(fn (Builder $story) => $story
                        ->where('platform', 'instagram')
                        ->whereRelation('contentItem', 'format', 'story')
                        ->where('published_at', '>', $now->copy()->subDay())
                        ->where('insight_checked_at', '<=', $now->copy()->subHour()))
                    ->orWhere(fn (Builder $other) => $other
                        ->where(fn (Builder $query) => $query
                            ->where('platform', 'facebook')
                            ->orWhereRelation('contentItem', 'format', '!=', 'story'))
                        ->where(fn (Builder $query) => $query
                            ->where('insight_checked_at', '<=', $now->copy()->subHours(6))
                            ->orWhere(fn (Builder $retry) => $retry->whereIn('insight_status', ['reconnect', 'error', 'unavailable'])
                                ->where('insight_checked_at', '<=', $now->copy()->subMinutes(30)))));
            })
            ->whereIn('platform', ['facebook', 'instagram'])
            ->where('post_id', '!=', '')
            ->where(fn (Builder $valid) => $valid->whereNull('error')->orWhere('error', '!=', InstagramPostIdResolver::CONFLICT))
            ->select(['id', 'client_content_item_id', 'platform', 'account_id', 'post_id', 'remote_ids',
                'published_at', 'insight_checked_at', 'insight_status', 'insight_snapshot'])
            ->whereHas('contentItem.client')
            ->with(['contentItem:id,client_id,format', 'contentItem.client:id', 'contentItem.client.metaConnection'])
            ->orderByRaw('CASE WHEN insight_checked_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('insight_checked_at')
            ->orderByDesc('published_at')
            ->orderBy('id');

        // Resume a finite pass. New arrivals cannot continually displace older due rows.
        if ($cursor !== null) {
            $query->where('id', '<=', $cursor['through']);
            $query->where(function (Builder $next) use ($cursor): void {
                $next->where(function (Builder $same) use ($cursor): void {
                    $same->where('insight_checked_at', $cursor['checked'])
                        ->where(fn (Builder $later) => $later->where('published_at', '<', $cursor['published'])
                            ->orWhere(fn (Builder $tie) => $tie->where('published_at', $cursor['published'])
                                ->where('id', '>', $cursor['id'])));
                })->orWhere(function (Builder $olderChecks) use ($cursor): void {
                    $olderChecks->where('insight_checked_at', '<', $cursor['started']);
                    if ($cursor['checked'] !== null) {
                        $olderChecks->where('insight_checked_at', '>', $cursor['checked']);
                    }
                });
            });
        }

        return $query;
    }
}
