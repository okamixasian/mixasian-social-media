<?php

namespace App\Services;

use App\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * @phpstan-import-type PagePair from MetaGraph
 */
class ClientMetaSession
{
    public const KEY = 'client_meta_oauth';

    /** @return array{client_id: ?int, state: ?string, attempt: ?string, choices: ?string}|null */
    public function flow(Request $request): ?array
    {
        $flow = $request->session()->get(self::KEY);

        if (! is_array($flow) || ($flow['user_id'] ?? null) !== $request->user()->getAuthIdentifier()
            || ! array_key_exists('client_id', $flow)) {
            return null;
        }

        $clientId = $flow['client_id'];
        $expiresAt = $flow['expires_at'] ?? null;

        if (($clientId !== null && ! is_int($clientId)) || ! is_int($expiresAt) || $expiresAt <= now()->timestamp) {
            return null;
        }

        $state = $flow['state'] ?? null;
        $attempt = $flow['attempt'] ?? null;
        $choices = $flow['eligible_choices'] ?? null;

        return [
            'client_id' => $clientId,
            'state' => is_string($state) ? $state : null,
            'attempt' => is_string($attempt) ? $attempt : null,
            'choices' => is_string($choices) ? $choices : null,
        ];
    }

    /** @return array{client_id: ?int}|null */
    public function consumeState(Request $request, mixed $state): ?array
    {
        $flow = $this->flow($request);

        if ($flow === null || ! is_string($state) || $flow['state'] === null
            || ! hash_equals($flow['state'], $state)
            || ! Cache::add('meta.oauth.callback.'.hash('sha256', $state), true, now()->addMinutes(10))) {
            return null;
        }

        $request->session()->forget(self::KEY);

        return ['client_id' => $flow['client_id']];
    }

    /** @return array{pairs: list<PagePair>, attempt: ?string}|null */
    public function selection(Request $request, ?Client $client): ?array
    {
        $flow = $this->flow($request);

        if ($flow === null || $flow['client_id'] !== $client?->getKey() || $flow['choices'] === null
            || ($client === null && $flow['attempt'] === null)) {
            return null;
        }

        return ['pairs' => Crypt::decrypt($flow['choices']), 'attempt' => $flow['attempt']];
    }

    /** @return list<array{
     *     facebook_page_id: string, facebook_page_name: string, instagram_account_id: string, instagram_username: string,
     *     facebook_profile_picture_url: ?string, instagram_profile_picture_url: ?string
     * }>
     */
    public function publicChoices(Request $request, ?Client $client): array
    {
        return array_map(
            fn (array $pair): array => [
                'facebook_page_id' => $pair['facebook_page_id'],
                'facebook_page_name' => $pair['facebook_page_name'],
                'instagram_account_id' => $pair['instagram_account_id'],
                'instagram_username' => $pair['instagram_username'],
                'facebook_profile_picture_url' => $pair['pictures']['facebook_profile_picture_url'] ?? null,
                'instagram_profile_picture_url' => $pair['pictures']['instagram_profile_picture_url'] ?? null,
            ],
            $this->selection($request, $client)['pairs'] ?? [],
        );
    }
}
