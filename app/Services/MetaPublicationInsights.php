<?php

namespace App\Services;

use App\Models\ClientContentPublication;
use App\Models\ClientMetaConnection;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;

class MetaPublicationInsights
{
    public const METRICS = ['reach', 'views', 'interactions'];

    public function __construct(private readonly MetaGraph $graph) {}

    public function sync(ClientContentPublication $publication, ?InsightBudget $budget = null): ?string
    {
        $item = $publication->contentItem;
        if ($item === null || $item->client === null || $publication->published_at === null) {
            return null;
        }
        $connection = $item->client->metaConnection;
        $snapshot = $publication->insight_snapshot ?? [];
        $id = $publication->post_id;
        $instagram = $publication->platform === 'instagram';

        if ($instagram && $item->format === 'story' && $publication->published_at->lte(now()->subDay())) {
            return $this->record($publication, isset($snapshot['updatedAt']) ? 'ready' : 'unavailable');
        }

        $accountId = $instagram ? $connection?->instagram_account_id : $connection?->facebook_page_id;
        $token = $instagram ? $connection?->instagram_user_access_token : $connection?->access_token;

        if ($connection === null || $connection->requiresReconnect() || $accountId !== $publication->account_id || ! filled($token)) {
            return $this->record($publication, 'reconnect');
        }

        if (! $this->graph->configured() || ! is_string($id) || preg_match('/^\d+(?:_\d+)?$/D', $id) !== 1) {
            return $this->record($publication, 'unavailable');
        }

        $reel = ! $instagram && $item->format === 'reels';
        [$edge, $metricNames] = match (true) {
            $instagram => ['insights', ['reach', 'views', 'total_interactions']],
            $reel => ['video_insights', ['post_impressions_unique', 'fb_reels_total_plays', 'post_video_likes_by_reaction_type']],
            default => ['insights', ['post_total_media_view_unique', 'post_media_view', 'post_reactions_by_type_total']],
        };

        $response = $this->get($token, "$id/$edge", ['metric' => implode(',', $metricNames)], $budget);
        $error = $this->responseStatus($response);
        if ($error === 'reconnect' || $error === 'error') {
            return $this->record($publication, $error);
        }

        $values = $response?->json('data');
        $metrics = $this->metrics(is_array($values) ? $values : [], $metricNames);
        $hasMetrics = array_filter($metrics, fn (?int $value): bool => $value !== null) !== [];
        if ($hasMetrics) {
            $snapshot['metrics'] = $metrics;
            $snapshot['updatedAt'] = now()->toIso8601String();
        }

        if (! $hasMetrics && $this->missingReadPermission($connection, $instagram, $reel)) {
            $error = 'reconnect';
        }

        $metadata = $reel ? [] : $this->metadata($token, $id, $instagram);
        $snapshot = [...$snapshot, ...array_filter($metadata, fn (?string $value): bool => $value !== null)];
        if (! $instagram) {
            $snapshot['permalink'] ??= $reel
                ? "https://www.facebook.com/reel/$id"
                : "https://www.facebook.com/$id";
        }

        $publishedAt = $this->publicationTime($snapshot['publishedAt'] ?? null);

        return $this->record(
            $publication,
            $error ?? ($hasMetrics ? 'ready' : 'unavailable'),
            $snapshot,
            $publishedAt,
        );
    }

    private function missingReadPermission(ClientMetaConnection $connection, bool $instagram, bool $reel): bool
    {
        $userToken = $connection->instagram_user_access_token;
        if (! filled($userToken)) {
            return false;
        }

        $version = hash('sha256', (string) $connection->getRawOriginal('instagram_user_access_token'));
        $permissions = Cache::remember("meta.insight-permissions.{$connection->id}.$version", now()->addMinutes(30), function () use ($userToken): ?array {
            $response = $this->get($userToken, 'me/permissions', []);
            $data = $response?->json('data');

            return $response?->successful() && is_array($data)
                ? collect($data)->where('status', 'granted')->pluck('permission')->all()
                : null;
        });

        $required = $instagram
            ? ['instagram_basic', 'instagram_manage_insights', 'pages_read_engagement']
            : ($reel ? ['read_insights', 'pages_manage_engagement'] : ['read_insights', 'pages_read_engagement']);

        return $permissions !== null && array_diff($required, $permissions) !== [];
    }

    /** @param array<string, mixed>|null $snapshot */
    private function record(ClientContentPublication $publication, string $status, ?array $snapshot = null, ?CarbonImmutable $publishedAt = null): string
    {
        $changes = ['insight_status' => $status, 'insight_checked_at' => now()];
        if ($snapshot !== null) {
            $changes['insight_snapshot'] = json_encode($snapshot, JSON_THROW_ON_ERROR);
        }
        if ($publishedAt !== null) {
            $changes['published_at'] = $publishedAt;
        }

        ClientContentPublication::withoutTimestamps(fn () => ClientContentPublication::query()
            ->published()
            ->whereKey($publication->id)
            ->where('post_id', $publication->post_id)
            ->where('insight_checked_at', $publication->insight_checked_at)
            ->update($changes));

        return $status;
    }

    /** @param array<string, string> $query */
    private function get(string $token, string $path, array $query, ?InsightBudget $budget = null): ?Response
    {
        $timeout = 5;
        if ($budget !== null) {
            $remaining = $budget->startRequest();
            if ($remaining === null) {
                return null;
            }
            $timeout = max(1, (int) floor($remaining));
        }
        try {
            return $this->graph->authenticatedRequest($token, timeout: $timeout)->get($path, $query);
        } catch (ConnectionException) {
            return null;
        }
    }

    private function responseStatus(?Response $response): ?string
    {
        if ($response === null || $response->serverError()) {
            return 'error';
        }

        $data = $response->json();
        if ($response->successful() && is_array($data) && is_array($data['data'] ?? null) && ! isset($data['error'])) {
            return null;
        }

        $code = (int) data_get($data, 'error.code');
        $subcode = (int) data_get($data, 'error.error_subcode');
        $message = strtolower((string) data_get($data, 'error.message'));
        if (($code === 10 && str_contains($message, 'not enough viewers'))
            || ($code === 100 && ($subcode === 33 || str_contains($message, 'valid insights metric')))
            || $code === 803) {
            return 'unavailable';
        }
        if (in_array($code, [3, 10, 102, 190], true) || ($code >= 200 && $code < 300) || in_array($response->status(), [401, 403], true)) {
            return 'reconnect';
        }

        return 'error';
    }

    /**
     * @param  array<mixed>  $values
     * @param  list<string>  $metricNames
     * @return array<string, int|null>
     */
    private function metrics(array $values, array $metricNames): array
    {
        $result = array_fill_keys(self::METRICS, null);
        $keys = array_combine($metricNames, self::METRICS);

        foreach ($values as $entry) {
            $name = data_get($entry, 'name');
            if (! is_string($name) || ! isset($keys[$name])) {
                continue;
            }

            $value = data_get($entry, 'total_value.value') ?? data_get($entry, 'values.0.value');
            $result[$keys[$name]] = $this->count($value);
        }

        return $result;
    }

    private function count(mixed $value): ?int
    {
        if (is_int($value) && $value >= 0) {
            return $value;
        }
        if (! is_array($value) || $value === []) {
            return null;
        }

        $total = 0;
        foreach ($value as $count) {
            if (! is_int($count) || $count < 0 || $count > PHP_INT_MAX - $total) {
                return null;
            }
            $total += $count;
        }

        return $total;
    }

    /** @return array{thumbnail: ?string, permalink: ?string, publishedAt: ?string} */
    private function metadata(string $token, string $id, bool $instagram): array
    {
        $response = $this->get($token, $id, [
            'fields' => $instagram ? 'permalink,thumbnail_url,media_type,media_url,timestamp' : 'permalink_url,full_picture,created_time',
        ]);
        $data = $response?->successful() ? $response->json() : [];
        $thumbnail = $instagram
            ? data_get($data, 'thumbnail_url') ?? (data_get($data, 'media_type') !== 'VIDEO' ? data_get($data, 'media_url') : null)
            : data_get($data, 'full_picture');

        $time = $this->publicationTime(data_get($data, $instagram ? 'timestamp' : 'created_time'));

        return [
            'thumbnail' => $this->httpsUrl($thumbnail),
            'permalink' => $this->httpsUrl(data_get($data, $instagram ? 'permalink' : 'permalink_url')),
            'publishedAt' => $time?->toIso8601String(),
        ];
    }

    private function publicationTime(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T/', $value) !== 1) {
            return null;
        }

        try {
            $time = CarbonImmutable::parse($value)->utc();

            return $time->isPast() || $time->isCurrentSecond() ? $time : null;
        } catch (InvalidFormatException) {
            return null;
        }
    }

    private function httpsUrl(mixed $value): ?string
    {
        if (! is_string($value) || ! filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($value);
        if (($parts['scheme'] ?? null) !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);

        return isset($query['access_token']) || isset($query['appsecret_proof']) ? null : $value;
    }
}
