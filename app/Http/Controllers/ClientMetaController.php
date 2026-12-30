<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveClientRequest;
use App\Models\Client;
use App\Services\ClientMetaSession;
use App\Services\FacebookSchedule;
use App\Services\MetaApiException;
use App\Services\MetaGraph;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * @phpstan-import-type PagePair from MetaGraph
 */
class ClientMetaController extends Controller
{
    public function show(Client $client): RedirectResponse
    {
        return $this->backToManagement($client);
    }

    public function start(Request $request, Client $client, MetaGraph $meta): HttpResponse
    {
        return $this->begin($request, $meta, $client, $this->returnTab($request));
    }

    public function startAdd(Request $request, MetaGraph $meta): HttpResponse
    {
        return $this->begin($request, $meta, null, 'detail');
    }

    private function returnTab(Request $request): string
    {
        $validated = $request->validate(['return_tab' => ['sometimes', 'string', 'in:detail,settings,meta']]);

        $tab = $validated['return_tab'] ?? 'meta';
        abort_if($tab === 'settings' && ! $request->user()->can('manage-workspace'), 403);

        return $tab;
    }

    private function begin(Request $request, MetaGraph $meta, ?Client $client, string $returnTab = 'meta'): HttpResponse
    {
        if (! $meta->configured()) {
            return $this->feedback($client, 'error', 'Set up the Meta App configuration before connecting.', $returnTab);
        }

        $state = Str::random(64);

        $request->session()->put(ClientMetaSession::KEY, [
            'user_id' => $request->user()->getAuthIdentifier(),
            'client_id' => $client?->getKey(),
            'state' => $state,
            'return_tab' => $returnTab,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        $response = Inertia::location($meta->authorizationUrl($state));
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function callback(Request $request, MetaGraph $meta, ClientMetaSession $metaSession): RedirectResponse
    {
        $state = $request->query('state');
        $flow = $metaSession->consumeState($request, $state);

        if ($flow === null) {
            return $this->feedback(null, 'error', 'The Meta connection request expired or could not be verified. Start the connection again.');
        }

        $client = $flow['client_id'] === null ? null : Client::query()->findOrFail($flow['client_id']);
        abort_if($client === null && $request->user()->cannot('manage-workspace'), 403);
        $returnTab = $flow['return_tab'];
        $code = $request->query('code');

        if ($request->query('error') === 'access_denied') {
            return $this->feedback($client, 'error', 'Meta authorization was cancelled. Start the connection again.', $returnTab);
        }

        if (! $meta->configured() || $request->query('error') !== null || ! is_string($code) || $code === '' || strlen($code) > 4096) {
            return $this->feedback($client, 'error', 'Meta authorization was not completed. Start the connection again.', $returnTab);
        }

        try {
            ['pairs' => $pairs] = $meta->authorizedPagePairs($code);
        } catch (MetaApiException $exception) {
            return $this->feedback($client, 'error', $exception->getMessage(), $returnTab);
        }

        if ($pairs === []) {
            return $this->feedback($client, 'error', 'No eligible Facebook Page was found. Check that it is linked to Instagram Business and that you have permission to create content.', $returnTab);
        }

        $request->session()->put(ClientMetaSession::KEY, [
            'user_id' => $request->user()->getAuthIdentifier(),
            'client_id' => $flow['client_id'],
            'attempt' => $state,
            'return_tab' => $returnTab,
            'expires_at' => now()->addMinutes(10)->timestamp,
            'eligible_choices' => Crypt::encryptString(json_encode($pairs, JSON_THROW_ON_ERROR)),
        ]);

        return $this->selectionPage($client, $returnTab);
    }

    public function showAdd(Request $request, MetaGraph $meta, ClientMetaSession $metaSession): InertiaResponse|RedirectResponse
    {
        $choices = $metaSession->publicChoices($request, null);

        if (! $meta->configured() || $choices === []) {
            return $this->feedback(null, 'error', 'Start the Meta connection again to choose a Page.');
        }

        return Inertia::render('clients/connect-meta', [
            'choices' => $choices,
        ]);
    }

    public function store(Request $request, Client $client, MetaGraph $meta, ClientMetaSession $metaSession): RedirectResponse
    {
        return $this->storeSelection($request, $meta, $metaSession, $client);
    }

    public function storeAdd(Request $request, MetaGraph $meta, ClientMetaSession $metaSession): RedirectResponse
    {
        return $this->storeSelection($request, $meta, $metaSession, null);
    }

    private function storeSelection(Request $request, MetaGraph $meta, ClientMetaSession $metaSession, ?Client $client): RedirectResponse
    {
        $requestedTab = $client === null ? 'detail' : $this->returnTab($request);
        $selection = $metaSession->selection($request, $client);

        if ($selection === null || ! $meta->configured()) {
            return $this->feedback($client, 'error', 'Start the Meta connection again to choose a Page.', $selection['return_tab'] ?? $requestedTab);
        }

        $validated = $request->validate(['page_id' => ['required', 'string', 'max:32']]);
        $pair = array_column($selection['pairs'], null, 'facebook_page_id')[$validated['page_id']] ?? null;

        if ($pair === null) {
            throw ValidationException::withMessages(['page_id' => 'Choose one of the Pages authorized in Meta.']);
        }

        return $this->connect($request, $meta, $pair, $client, $selection['attempt'], $selection['return_tab']);
    }

    /** @param PagePair $pair */
    private function connect(
        Request $request,
        MetaGraph $meta,
        array $pair,
        ?Client $client,
        ?string $attempt = null,
        string $returnTab = 'meta',
    ): RedirectResponse {
        try {
            $token = $meta->inspectToken($pair['access_token']);
        } catch (MetaApiException $exception) {
            if ($client === null) {
                $request->session()->forget(ClientMetaSession::KEY);
            } elseif ($attempt !== null) {
                Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

                return $this->selectionPage($client, $returnTab);
            }

            return $this->feedback($client, 'error', $exception->getMessage(), $returnTab);
        }

        if (! $token['valid']) {
            $request->session()->forget(ClientMetaSession::KEY);

            return $this->feedback($client, 'error', 'Meta did not verify the Page token. Start the connection again.', $returnTab);
        }

        if ($client === null && $attempt !== null
            && ! Cache::add('meta.oauth.selection.'.hash('sha256', $attempt), true, now()->addMinutes(10))) {
            $request->session()->forget(ClientMetaSession::KEY);

            return $this->feedback(null, 'error', 'This Meta account selection was already used. Start the connection again.');
        }

        try {
            $savedClient = DB::transaction(function () use ($client, $pair, $token): Client {
                $savedClient = $client === null
                    ? Client::query()->create([
                        'name' => mb_substr($pair['facebook_page_name'], 0, SaveClientRequest::NAME_MAX_LENGTH),
                        'is_active' => true,
                    ])
                    : Client::query()->whereKey($client->getKey())->lockForUpdate()->firstOrFail();

                if ($client !== null && $savedClient->metaConnection?->facebook_page_id !== $pair['facebook_page_id']) {
                    app(FacebookSchedule::class)->cancelForClient($savedClient, 'page_id', 'disconnect');
                }

                $savedClient->metaConnection()->updateOrCreate([], [
                    ...Arr::except($pair, ['pictures']),
                    'instagram_user_access_token' => $pair['instagram_user_access_token'] ?? null,
                    'expires_at' => $token['expires_at'],
                    'checked_at' => now(),
                    'needs_reconnect' => false,
                    'profile_pictures_revision' => Str::uuid()->toString(),
                ]);

                return $savedClient;
            });
        } catch (ValidationException $error) {
            return $this->feedback($client, 'error', $error->getMessage(), $returnTab);
        }
        $request->session()->forget(ClientMetaSession::KEY);

        return $this->feedback($savedClient, 'success', 'Facebook Page and Instagram connected.', $returnTab);
    }

    private function selectionPage(?Client $client, string $returnTab): RedirectResponse
    {
        return $client === null
            ? to_route('clients.meta.add.show')->header('Referrer-Policy', 'no-referrer')
            : $this->backToManagement($client, $returnTab);
    }

    public function check(Request $request, Client $client, MetaGraph $meta): RedirectResponse
    {
        $returnTab = $this->returnTab($request);
        $connection = $client->metaConnection()->firstOrFail();

        if (! $meta->configured()) {
            return $this->feedback($client, 'error', 'Set up the Meta App configuration before checking the token.', $returnTab);
        }

        try {
            $token = $meta->inspectToken($connection->access_token);
        } catch (MetaApiException $exception) {
            return $this->feedback($client, 'error', $exception->getMessage(), $returnTab);
        }

        $updated = $client->metaConnection()
            ->where('access_token', $connection->getRawOriginal('access_token'))
            ->update([
                'needs_reconnect' => ! $token['valid'],
                'expires_at' => $token['expires_at'],
                'checked_at' => now(),
            ]);

        if ($updated === 0) {
            return $this->feedback($client, 'error', 'The connection changed while checking the token. Open the updated connection.', $returnTab);
        }

        return $token['valid']
            ? $this->feedback($client, 'success', 'Meta confirmed that the Page token is valid.', $returnTab)
            : $this->feedback($client, 'error', 'The token is no longer valid. Reconnect this client in Meta.', $returnTab);
    }

    public function destroy(Request $request, Client $client, FacebookSchedule $facebook): RedirectResponse
    {
        $returnTab = $this->returnTab($request);

        if ($request->session()->get(ClientMetaSession::KEY.'.client_id') === $client->getKey()) {
            $request->session()->forget(ClientMetaSession::KEY);
        }

        try {
            DB::transaction(function () use ($client, $facebook): void {
                $locked = Client::query()->lockForUpdate()->findOrFail($client->id);
                $facebook->cancelForClient($locked, 'meta', 'disconnect');
                $locked->metaConnection()->delete();
            });
        } catch (ValidationException $error) {
            return $this->feedback($client, 'error', $error->getMessage(), $returnTab);
        }

        return $this->feedback($client, 'success', 'Meta accounts disconnected from this client.', $returnTab);
    }

    private function feedback(?Client $client, string $type, string $message, string $returnTab = 'meta'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => __($message)]);

        return $client === null
            ? to_route('home')->header('Referrer-Policy', 'no-referrer')
            : $this->backToManagement($client, $returnTab);
    }

    private function backToManagement(Client $client, string $returnTab = 'meta'): RedirectResponse
    {
        return to_route('clients.show', ['client' => $client, 'tab' => $returnTab])->header('Referrer-Policy', 'no-referrer');
    }
}
