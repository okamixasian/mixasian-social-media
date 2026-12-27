<?php

namespace App\Services;

use App\Models\ClientMetaConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * @phpstan-type PagePair array{
 *     facebook_page_id: string, facebook_page_name: string,
 *     instagram_account_id: string, instagram_username: string,
 *     access_token: string, instagram_user_access_token?: string, pictures?: ProfilePictures
 * }
 * @phpstan-type ProfilePictures array{facebook_profile_picture_url: ?string, instagram_profile_picture_url: ?string}
 */
class MetaGraph
{
    private const EMPTY_PROFILE_PICTURES = [
        'facebook_profile_picture_url' => null,
        'instagram_profile_picture_url' => null,
    ];

    private const FACEBOOK_PAGE_PERMISSIONS = ['pages_show_list', 'pages_read_engagement', 'pages_manage_posts'];

    private const INSTAGRAM_ACCOUNT_PERMISSIONS = ['instagram_basic', 'instagram_content_publish'];

    public const PUBLISH_PERMISSIONS = [...self::FACEBOOK_PAGE_PERMISSIONS, ...self::INSTAGRAM_ACCOUNT_PERMISSIONS];

    public function configured(): bool
    {
        return ctype_digit((string) config('services.meta.app_id'))
            && ctype_digit((string) config('services.meta.config_id'))
            && filled(config('services.meta.app_secret'))
            && preg_match('/^v\d+\.\d+$/D', $this->version()) === 1
            && filter_var($this->redirectUri(), FILTER_VALIDATE_URL) !== false
            && in_array(parse_url($this->redirectUri(), PHP_URL_SCHEME), ['https', 'http'], true);
    }

    public function authorizationUrl(string $state): string
    {
        return 'https://www.facebook.com/'.$this->version().'/dialog/oauth?'.http_build_query([
            'client_id' => config('services.meta.app_id'),
            'config_id' => config('services.meta.config_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'state' => $state,
        ], encoding_type: PHP_QUERY_RFC3986);
    }

    /** @return array{pairs: list<PagePair>, canAutoConnect: bool} */
    public function authorizedPagePairs(string $code): array
    {
        $shortToken = $this->token([
            'redirect_uri' => $this->redirectUri(),
            'code' => $code,
        ]);
        $userToken = $this->token([
            'grant_type' => 'fb_exchange_token',
            'fb_exchange_token' => $shortToken,
        ]);

        $data = $this->get('me/permissions', token: $userToken)['data'] ?? [];
        $permissions = collect(is_array($data) ? $data : [])
            ->where('status', 'granted')->pluck('permission')->filter(fn ($permission) => is_string($permission))->all();

        $missingPermissions = array_diff(self::PUBLISH_PERMISSIONS, $permissions);
        if ($missingPermissions !== []) {
            throw new MetaApiException(
                'Meta did not grant '.implode(', ', $missingPermissions).'. Review these permissions in Meta and connect again.',
            );
        }

        $userTokenData = $this->debugToken($userToken);
        if (! $this->tokenStatus($userTokenData)['valid']) {
            throw new MetaApiException('Meta did not verify the user token. Start the connection again.');
        }

        $targets = $this->assetTargets($userTokenData['granular_scopes'] ?? null);
        $pairs = [];
        $cursor = null;
        $seenCursors = [];

        do {
            $response = $this->get('me/accounts', array_filter([
                'fields' => 'id,name,access_token,tasks,picture.type(square),instagram_business_account{id,username,profile_picture_url}',
                'limit' => 100,
                'after' => $cursor,
            ], fn ($value) => $value !== null), $userToken);

            foreach ($response['data'] ?? [] as $page) {
                $pair = $this->pagePair($page, $userToken);
                if ($pair !== null) {
                    $pairs[$pair['facebook_page_id']] = $pair;
                }
            }

            $cursor = data_get($response, 'paging.cursors.after');
            if (! data_get($response, 'paging.next') || ! is_string($cursor) || $cursor === '' || isset($seenCursors[$cursor])) {
                break;
            }

            $seenCursors[$cursor] = true;
        } while (true);

        $facebookIds = $targets['facebook_page_id'] ?? null;
        $instagramIds = $targets['instagram_account_id'] ?? null;
        $eligible = array_values(array_filter($pairs, fn (array $pair): bool => (
            ($facebookIds === null || in_array($pair['facebook_page_id'], $facebookIds, true))
            && ($instagramIds === null || in_array($pair['instagram_account_id'], $instagramIds, true))
        )));

        if ($pairs !== [] && $eligible === []) {
            throw new MetaApiException('No eligible account pair matches the assets selected in Facebook. Review your Facebook selections and reconnect.');
        }

        return [
            'pairs' => $eligible,
            'canAutoConnect' => count($eligible) === 1
                && (count($facebookIds ?? []) === 1 || count($instagramIds ?? []) === 1),
        ];
    }

    /** @return array{facebook_page_id?: list<string>, instagram_account_id?: list<string>} */
    private function assetTargets(mixed $granularScopes): array
    {
        $targets = [];

        foreach (is_array($granularScopes) ? $granularScopes : [] as $permission) {
            $scope = data_get($permission, 'scope');
            $ids = data_get($permission, 'target_ids');
            $asset = match (true) {
                in_array($scope, self::FACEBOOK_PAGE_PERMISSIONS, true) => 'facebook_page_id',
                in_array($scope, self::INSTAGRAM_ACCOUNT_PERMISSIONS, true) => 'instagram_account_id',
                default => null,
            };

            if ($asset === null || ! is_array($ids)) {
                continue;
            }

            $ids = array_map(strval(...), array_filter($ids, fn (mixed $id): bool => (is_string($id) || is_int($id)) && ctype_digit((string) $id)));
            $targets[$asset] = array_values(array_unique(
                isset($targets[$asset]) ? array_intersect($targets[$asset], $ids) : $ids,
            ));
        }

        return $targets;
    }

    /**
     * @return array{
     *     facebook_page_id: string, facebook_page_name: string,
     *     instagram_account_id: string, instagram_username: string,
     *     facebook_profile_picture_url: ?string, instagram_profile_picture_url: ?string,
     *     needs_reconnect: bool, checked_at: string
     * }
     */
    public function connectionDetails(ClientMetaConnection $connection): array
    {
        return [
            'facebook_page_id' => $connection->facebook_page_id,
            'facebook_page_name' => $connection->facebook_page_name,
            'instagram_account_id' => $connection->instagram_account_id,
            'instagram_username' => $connection->instagram_username,
            ...$this->profilePictures($connection),
            'needs_reconnect' => $connection->requiresReconnect(),
            'checked_at' => $connection->checked_at->copy()->timezone('Asia/Makassar')->format('d M Y, H:i'),
        ];
    }

    /** @return ProfilePictures */
    public function profilePictures(ClientMetaConnection $connection): array
    {
        return $this->profilePicturesForClients([$connection])[$connection->client_id] ?? self::EMPTY_PROFILE_PICTURES;
    }

    /**
     * @param  iterable<ClientMetaConnection>  $connections
     * @return array<int, ProfilePictures>
     */
    public function profilePicturesForClients(iterable $connections): array
    {
        if (! $this->configured()) {
            return [];
        }

        $pictures = [];
        $candidates = [];
        $cacheKeys = [];

        foreach ($connections as $connection) {
            if ($connection->requiresReconnect() || ! ctype_digit($connection->facebook_page_id)) {
                continue;
            }

            $clientId = $connection->client_id;
            $key = $this->profilePicturesCacheKey($connection);
            $candidates[$clientId] = [$connection, $key];
            $cacheKeys[$clientId] = $key;
        }

        if ($candidates === []) {
            return [];
        }

        /** @var array<string, ProfilePictures|null> $cachedMap */
        $cachedMap = Cache::many(array_values($cacheKeys));
        $missing = [];

        foreach ($candidates as $clientId => [$connection, $key]) {
            $cached = $cachedMap[$key] ?? null;
            if ($cached === null) {
                $missing[$clientId] = [$connection, $key];
            } else {
                $pictures[$clientId] = $cached;
            }
        }

        if ($missing === []) {
            return $pictures;
        }

        $responses = Http::pool(function (Pool $pool) use ($missing): void {
            foreach ($missing as $clientId => [$connection]) {
                $token = $connection->access_token;
                $this->graphRequest($pool->as((string) $clientId), 3)
                    ->withToken($token)
                    ->get($connection->facebook_page_id, [
                        'fields' => 'picture.type(square),instagram_business_account{id,profile_picture_url}',
                        'appsecret_proof' => $this->appSecretProof($token),
                    ]);
            }
        }, concurrency: 4);

        $emptyToCache = [];
        $foundToCache = [];

        foreach ($missing as $clientId => [$connection, $key]) {
            $pair = $this->parseProfilePictures($responses[$clientId] ?? null, $connection->instagram_account_id);
            if ($pair === self::EMPTY_PROFILE_PICTURES) {
                $emptyToCache[$key] = $pair;
            } else {
                $foundToCache[$key] = $pair;
            }
            $pictures[$clientId] = $pair;
        }

        if ($emptyToCache !== []) {
            Cache::putMany($emptyToCache, 60);
        }
        if ($foundToCache !== []) {
            Cache::putMany($foundToCache, 600);
        }

        return $pictures;
    }

    private function profilePicturesCacheKey(ClientMetaConnection $connection): string
    {
        return 'meta.profile-pictures.'.$connection->profilePictureRevision();
    }

    /** @return array{valid: bool, expires_at: ?Carbon} */
    public function inspectToken(string $token): array
    {
        return $this->tokenStatus($this->debugToken($token));
    }

    /** @return array<string, mixed> */
    private function debugToken(string $token): array
    {
        $result = $this->get('debug_token', [
            'input_token' => $token,
        ], config('services.meta.app_id').'|'.config('services.meta.app_secret'))['data'] ?? [];

        if (! is_array($result) || ! array_key_exists('is_valid', $result)) {
            throw new MetaApiException('Meta could not verify this token. Try again in a moment.');
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array{valid: bool, expires_at: ?Carbon}
     */
    private function tokenStatus(array $result): array
    {
        $timestamps = array_filter(
            [(int) ($result['expires_at'] ?? 0), (int) ($result['data_access_expires_at'] ?? 0)],
            fn (int $timestamp): bool => $timestamp > 0,
        );
        $expiresAt = $timestamps === [] ? null : Carbon::createFromTimestamp(min($timestamps));

        return [
            'valid' => $result['is_valid'] === true
                && (string) ($result['app_id'] ?? '') === (string) config('services.meta.app_id')
                && ! ($expiresAt?->isPast() ?? false),
            'expires_at' => $expiresAt,
        ];
    }

    /** @return ProfilePictures */
    private function parseProfilePictures(mixed $response, string $instagramId): array
    {
        if ($response instanceof Throwable && ! $response instanceof ConnectionException) {
            throw $response;
        }

        if (! $response instanceof Response || ! $response->successful()) {
            return self::EMPTY_PROFILE_PICTURES;
        }

        $data = $response->json();
        if (! is_array($data) || isset($data['error'])) {
            return self::EMPTY_PROFILE_PICTURES;
        }

        return $this->picturesFromPage($data, $instagramId);
    }

    /** @return ProfilePictures */
    private function picturesFromPage(mixed $data, string $instagramId): array
    {
        return [
            'facebook_profile_picture_url' => data_get($data, 'picture.data.is_silhouette') === true
                ? null : $this->profilePictureUrl(data_get($data, 'picture.data.url')),
            'instagram_profile_picture_url' => data_get($data, 'instagram_business_account.id') === $instagramId
                ? $this->profilePictureUrl(data_get($data, 'instagram_business_account.profile_picture_url')) : null,
        ];
    }

    private function profilePictureUrl(mixed $url): ?string
    {
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($url);
        if (($parts['scheme'] ?? null) !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);

        $credentialKeys = ['access_token', 'input_token', 'appsecret_proof', 'app_secret', 'client_secret'];

        return array_intersect($credentialKeys, array_keys(array_change_key_case($query))) === [] ? $url : null;
    }

    /** @return PagePair|null */
    private function pagePair(mixed $page, string $userToken): ?array
    {
        $facebookId = data_get($page, 'id');
        $facebookName = data_get($page, 'name');
        $instagramId = data_get($page, 'instagram_business_account.id');
        $instagramUsername = data_get($page, 'instagram_business_account.username');
        $token = data_get($page, 'access_token');
        $tasks = data_get($page, 'tasks', []);

        if (! is_string($facebookId) || ! ctype_digit($facebookId) || strlen($facebookId) > 32
            || ! is_string($instagramId) || ! ctype_digit($instagramId) || strlen($instagramId) > 32
            || ! is_string($facebookName) || trim($facebookName) === ''
            || ! is_string($instagramUsername) || trim($instagramUsername) === ''
            || ! is_string($token) || $token === ''
            || ! is_array($tasks) || array_intersect(['CREATE_CONTENT', 'PROFILE_PLUS_CREATE_CONTENT', 'PROFILE_PLUS_FULL_CONTROL'], $tasks) === []) {
            return null;
        }

        return [
            'facebook_page_id' => $facebookId,
            'facebook_page_name' => mb_substr($facebookName, 0, 255),
            'instagram_account_id' => $instagramId,
            'instagram_username' => mb_substr($instagramUsername, 0, 255),
            'access_token' => $token,
            'instagram_user_access_token' => $userToken,
            'pictures' => $this->picturesFromPage($page, $instagramId),
        ];
    }

    /** @param array<string, string> $query */
    private function token(array $query): string
    {
        $token = $this->get('oauth/access_token', [
            ...$query,
            'client_id' => (string) config('services.meta.app_id'),
            'client_secret' => (string) config('services.meta.app_secret'),
        ])['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            throw new MetaApiException('Meta did not return an access token. Start the connection again.');
        }

        return $token;
    }

    /**
     * @param  array<string, int|string>  $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query = [], ?string $token = null): array
    {
        $request = $this->graphRequest(Http::createPendingRequest(), 8);

        if ($token !== null) {
            $request->withToken($token);
            if ($path !== 'debug_token') {
                $query['appsecret_proof'] = $this->appSecretProof($token);
            }
        }

        try {
            $response = $request->get($path, $query);
        } catch (ConnectionException $exception) {
            $timedOut = str_starts_with($exception->getMessage(), 'cURL error 28:');

            throw new MetaApiException($timedOut ? 'Meta took too long to respond.' : 'Meta is unreachable right now.');
        }

        $data = $response->json();
        if (! $response->successful() || ! is_array($data) || isset($data['error'])) {
            throw new MetaApiException('Meta could not complete the request. Check app configuration and Page permissions.');
        }

        return $data;
    }

    public function authenticatedRequest(string $token, int $timeout = 8): PendingRequest
    {
        return $this->graphRequest(Http::createPendingRequest(), $timeout)
            ->withToken($token)
            ->withQueryParameters(['appsecret_proof' => $this->appSecretProof($token)]);
    }

    private function graphRequest(PendingRequest $request, int $timeout): PendingRequest
    {
        return $request->baseUrl('https://graph.facebook.com/'.$this->version().'/')
            ->acceptJson()->connectTimeout(3)->timeout($timeout)->withoutRedirecting();
    }

    private function appSecretProof(string $token): string
    {
        return hash_hmac('sha256', $token, (string) config('services.meta.app_secret'));
    }

    private function version(): string
    {
        return (string) config('services.meta.graph_version');
    }

    private function redirectUri(): string
    {
        return config('services.meta.redirect_uri') ?: route('clients.meta.callback');
    }
}
