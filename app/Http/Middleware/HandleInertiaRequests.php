<?php

namespace App\Http\Middleware;

use App\Models\Client;
use App\Models\ClientMetaConnection;
use App\Models\User;
use App\Services\MetaGraph;
use App\Services\VisibleClients;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        if ($request->routeIs('schedule.shared.*')) {
            Inertia::flushShared();

            return [];
        }

        $isReportsRoute = $request->routeIs('reports.*', 'clients.reports.*');
        $user = $request->user();
        $clients = fn (): Collection => $user
            ? ($isReportsRoute
                ? app(VisibleClients::class)->forReports($request, $user)
                : app(VisibleClients::class)->for($request, $user))
            : collect();

        $partialData = $request->header('X-Inertia-Partial-Data');
        $includeSidebarClients = ! is_string($partialData)
            || $partialData === ''
            || array_intersect(['sidebarClients', 'clientProfilePictures'], array_map('trim', explode(',', $partialData))) !== [];

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'canManageWorkspace' => $isReportsRoute
                    ? ($user?->isAdmin() ?? false)
                    : ($user?->can('manage-workspace') ?? false),
            ],
            'sidebarClients' => $includeSidebarClients
                ? Inertia::always(fn (): array => $this->sidebarClients($clients()))
                : fn (): array => $this->sidebarClients($clients()),
            // Lewati pemuatan avatar jaringan pada halaman laporan agar tidak memicu request Meta.
            'clientProfilePictures' => ($user && ! $isReportsRoute)
                ? fn () => $this->clientProfilePictures($user, $clients())
                : [],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * @param  Collection<int, Client>  $clients
     * @return list<array{id: int, name: string, can_restore: bool, meta_connection: array<string, mixed>|null, avatar_key: ?string, avatar_revision: ?string}>
     */
    private function sidebarClients(Collection $clients): array
    {
        return array_values($clients->map(function (Client $client): array {
            $connection = $client->metaConnection;
            $connected = $connection?->requiresReconnect() === false;

            return [
                'id' => $client->id,
                'name' => $client->name,
                'can_restore' => $client->is_active && $connected,
                'meta_connection' => $connection?->only(['facebook_page_name', 'instagram_username']),
                'avatar_key' => $connection?->profilePictureIdentity(),
                'avatar_revision' => $connected ? $connection->profilePictureRevision() : null,
            ];
        })->all());
    }

    /**
     * @param  Collection<int, Client>  $clients
     * @return DeferProp|array{}
     */
    private function clientProfilePictures(User $user, Collection $clients): DeferProp|array
    {
        $connections = $clients->pluck('metaConnection')
            ->filter(fn (?ClientMetaConnection $connection): bool => $connection?->requiresReconnect() === false)
            ->keyBy('client_id');
        if ($connections->isEmpty()) {
            return [];
        }

        $revisions = $connections->map(fn (ClientMetaConnection $connection): string => $connection->profilePictureRevision())->sortKeys();
        $key = 'clientProfilePictures.'.$user->id.'.'.hash('sha256', $revisions->toJson());

        return Inertia::defer(function () use ($connections, $revisions): array {
            $pictures = app(MetaGraph::class)->profilePicturesForClients($connections);

            return $revisions->map(fn (string $revision, int $clientId): array => [
                'revision' => $revision,
                'pictures' => $pictures[$clientId] ?? null,
            ])->all();
        }, 'client-profile-pictures')->once()->as($key)->until(now()->addMinutes(10));
    }
}
