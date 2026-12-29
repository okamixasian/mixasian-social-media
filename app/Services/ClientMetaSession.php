<?php

namespace App\Services;

use App\Models\Client;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use JsonException;

/**
 * @phpstan-import-type PagePair from MetaGraph
 */
class ClientMetaSession
{
    public const KEY = 'client_meta_oauth';

    /** @return array{client_id: ?int, state: ?string, attempt: ?string, choices: ?string, return_tab: string}|null */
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

        // Akun baru selalu dibuka ke tab Home (detail).
        $returnTab = $clientId === null ? 'detail' : ($flow['return_tab'] ?? 'meta');
        if (! is_string($returnTab) || ! in_array($returnTab, ['detail', 'settings', 'meta'], true)
            || ($returnTab === 'settings' && ! $request->user()->can('manage-workspace'))) {
            return null;
        }

        return [
            'client_id' => $clientId,
            'return_tab' => $returnTab,
            'state' => is_string($state) ? $state : null,
            'attempt' => is_string($attempt) ? $attempt : null,
            'choices' => is_string($choices) ? $choices : null,
        ];
    }

    /** @return array{client_id: ?int, return_tab: string}|null */
    public function consumeState(Request $request, mixed $state): ?array
    {
        $flow = $this->flow($request);

        if ($flow === null || ! is_string($state) || $flow['state'] === null
            || ! hash_equals($flow['state'], $state)
            || ! Cache::add('meta.oauth.callback.'.hash('sha256', $state), true, now()->addMinutes(10))) {
            return null;
        }

        $request->session()->forget(self::KEY);

        return ['client_id' => $flow['client_id'], 'return_tab' => $flow['return_tab']];
    }

    /** @return array{pairs: list<PagePair>, attempt: ?string, return_tab: string}|null */
    public function selection(Request $request, ?Client $client): ?array
    {
        $flow = $this->flow($request);

        if ($flow === null || $flow['client_id'] !== $client?->getKey() || $flow['choices'] === null
            || ($client === null && $flow['attempt'] === null)) {
            return null;
        }

        try {
            $decoded = json_decode(Crypt::decryptString($flow['choices']), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }

        if (! is_array($decoded) || ! array_is_list($decoded)) {
            return null;
        }

        $pairs = [];
        foreach ($decoded as $entry) {
            if (! is_array($entry)
                || ! is_string($entry['facebook_page_id'] ?? null)
                || ! is_string($entry['facebook_page_name'] ?? null)
                || ! is_string($entry['instagram_account_id'] ?? null)
                || ! is_string($entry['instagram_username'] ?? null)
                || ! is_string($entry['access_token'] ?? null)) {
                return null;
            }

            $pair = [
                'facebook_page_id' => $entry['facebook_page_id'],
                'facebook_page_name' => $entry['facebook_page_name'],
                'instagram_account_id' => $entry['instagram_account_id'],
                'instagram_username' => $entry['instagram_username'],
                'access_token' => $entry['access_token'],
            ];

            if (is_string($entry['instagram_user_access_token'] ?? null)) {
                $pair['instagram_user_access_token'] = $entry['instagram_user_access_token'];
            }

            if (is_array($entry['pictures'] ?? null)) {
                $fbPic = $entry['pictures']['facebook_profile_picture_url'] ?? null;
                $igPic = $entry['pictures']['instagram_profile_picture_url'] ?? null;
                $pair['pictures'] = [
                    'facebook_profile_picture_url' => is_string($fbPic) ? $fbPic : null,
                    'instagram_profile_picture_url' => is_string($igPic) ? $igPic : null,
                ];
            }

            $pairs[] = $pair;
        }

        return ['pairs' => $pairs, 'attempt' => $flow['attempt'], 'return_tab' => $flow['return_tab']];
    }

    /** @return list<array{
     *     facebook_page_id: string, facebook_page_name: string, instagram_account_id: string, instagram_username: string,
     *     facebook_profile_picture_url: ?string, instagram_profile_picture_url: ?string
     * }>
     */
    public function publicChoices(Request $request, ?Client $client, string $returnTab = 'meta'): array
    {
        $selection = $this->selection($request, $client);

        if ($selection === null || ($client !== null && $selection['return_tab'] !== $returnTab)) {
            return [];
        }

        return array_map(
            fn (array $pair): array => [
                'facebook_page_id' => $pair['facebook_page_id'],
                'facebook_page_name' => $pair['facebook_page_name'],
                'instagram_account_id' => $pair['instagram_account_id'],
                'instagram_username' => $pair['instagram_username'],
                'facebook_profile_picture_url' => $pair['pictures']['facebook_profile_picture_url'] ?? null,
                'instagram_profile_picture_url' => $pair['pictures']['instagram_profile_picture_url'] ?? null,
            ],
            $selection['pairs'],
        );
    }
}
