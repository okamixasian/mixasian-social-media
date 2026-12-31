<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Report;
use App\Models\ReportRun;
use App\Models\ReportVersion;
use App\Models\User;
use App\Policies\ReportPolicy;
use App\Services\Reports\ReportConfig;
use App\Services\VisibleClients;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ReportController extends Controller
{
    private const PER_PAGE = 20;

    public function indexForClient(
        Request $request,
        Client $client,
        ReportPolicy $policy,
        VisibleClients $visibleClients,
    ): HttpResponse {
        /** @var User $user */
        $user = $request->user();

        abort_unless($policy->viewClient($user, $client)->allowed(), 404);

        $clients = $visibleClients->forReports($request, $user);
        $selectedClient = $clients->firstWhere('id', $client->id) ?? $client->loadMissing('metaConnection');

        $search = trim((string) $request->query('q', ''));
        $period = trim((string) $request->query('period', ''));
        $status = trim((string) $request->query('status', ''));

        $allowedPeriods = $this->availablePeriods([$client->id]);
        $groups = $this->paginateGroups([$client->id], $client->id, $search, $period, $status);

        $response = Inertia::render('reports/index', [
            'client' => $this->presentClient($selectedClient),
            'clients' => [$this->presentClient($selectedClient)],
            'filters' => [
                'client' => $client->id,
                'q' => $search,
                'period' => $period,
                'status' => $status,
            ],
            'periods' => $allowedPeriods,
            'groups' => $groups,
        ])->toResponse($request);

        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }

    public function index(Request $request, VisibleClients $visibleClients): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_if(! $user->is_active || ! ReportConfig::enabled(), 404);

        $clients = $visibleClients->forReports($request, $user);
        $requestedClientId = $request->integer('client') ?: null;

        if ($requestedClientId !== null) {
            $match = $clients->firstWhere('id', $requestedClientId);
            abort_if($match === null, 404);

            return to_route('clients.reports.index', array_filter([
                'client' => $match,
                'q' => trim((string) $request->query('q', '')) ?: null,
                'period' => trim((string) $request->query('period', '')) ?: null,
                'status' => trim((string) $request->query('status', '')) ?: null,
            ]));
        }

        $firstClient = $clients->first();
        if ($firstClient !== null) {
            return to_route('clients.reports.index', ['client' => $firstClient]);
        }

        $response = Inertia::render('reports/index', [
            'client' => null,
            'clients' => [],
            'filters' => [
                'client' => null,
                'q' => '',
                'period' => '',
                'status' => '',
            ],
            'periods' => [],
            'groups' => [
                'data' => [],
                'current_page' => 1,
                'last_page' => 1,
                'total' => 0,
                'per_page' => self::PER_PAGE,
            ],
        ])->toResponse($request);

        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }

    /** @return array<string, mixed> */
    private function presentClient(Client $client): array
    {
        return [
            'id' => $client->id,
            'name' => $client->name,
            'is_active' => $client->is_active,
            'report_timezone' => $client->report_timezone,
            'meta_connected' => $client->metaConnection?->requiresReconnect() === false,
            'facebook_page_name' => $client->metaConnection?->facebook_page_name,
            'instagram_username' => $client->metaConnection?->instagram_username,
        ];
    }

    /**
     * @param  list<int>  $clientIds
     * @return list<string>
     */
    private function availablePeriods(array $clientIds): array
    {
        if ($clientIds === []) {
            return [];
        }

        return array_values(Report::query()
            ->whereIn('client_id', $clientIds)
            ->orderByDesc('start_date')
            ->orderByDesc('end_date')
            ->get(['start_date', 'end_date'])
            ->map(fn (Report $report): string => $report->start_date->toDateString().'..'.$report->end_date->toDateString())
            ->unique()
            ->values()
            ->all());
    }

    /**
     * @param  list<int>  $clientIds
     * @return array{data: list<array<string, mixed>>, current_page: int, last_page: int, total: int, per_page: int}
     */
    private function paginateGroups(
        array $clientIds,
        ?int $selectedClientId,
        string $search,
        string $period,
        string $status,
    ): array {
        if ($clientIds === []) {
            return [
                'data' => [],
                'current_page' => 1,
                'last_page' => 1,
                'total' => 0,
                'per_page' => self::PER_PAGE,
            ];
        }

        $query = Report::query()
            ->whereIn('client_id', $selectedClientId !== null ? [$selectedClientId] : $clientIds)
            ->with([
                'client:id,name,is_active,report_timezone',
                'latestRun:id,report_id,state,stage,error_code,updated_at,finished_at,is_provisional',
                'versions' => fn ($versions) => $versions
                    ->where('expires_at', '>', now())
                    ->orderByDesc('version_no')
                    ->select(['id', 'report_id', 'version_no', 'origin', 'pdf_state', 'created_at', 'expires_at']),
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('id');

        if ($period !== '' && str_contains($period, '..')) {
            [$start, $end] = explode('..', $period, 2);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) === 1 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) === 1) {
                $query->whereDate('start_date', $start)->whereDate('end_date', $end);
            }
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $versionSearch = ltrim(strtolower($search), 'v');
            $query->where(function (Builder $builder) use ($like, $versionSearch): void {
                $builder->whereHas('client', fn (Builder $clientQuery) => $clientQuery->where('name', 'like', $like))
                    ->orWhere('start_date', 'like', $like)
                    ->orWhere('end_date', 'like', $like);

                if (ctype_digit($versionSearch)) {
                    $builder->orWhereHas('versions', fn (Builder $verQuery) => $verQuery->where('version_no', (int) $versionSearch));
                }
            });
        }

        /** @var Collection<int, Report> $all */
        $all = $query->get();

        $mapped = $all->map(fn (Report $report): array => $this->presentGroup($report));

        if ($status !== '' && in_array($status, ['processing', 'needs_review', 'ready_to_download', 'no_report_yet'], true)) {
            $mapped = $mapped->where('status', $status);
        }

        $items = $mapped->values();
        $page = max(1, (int) request()->integer('page', 1));
        $total = $items->count();
        $paginator = new LengthAwarePaginator(
            $items->forPage($page, self::PER_PAGE)->values()->all(),
            $total,
            self::PER_PAGE,
            $page,
        );

        return [
            'data' => array_values($paginator->items()),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'total' => $paginator->total(),
            'per_page' => $paginator->perPage(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentGroup(Report $report): array
    {
        $latestRun = $report->latestRun;
        $versions = $report->versions;
        $latestVersion = $versions->first();

        return [
            'report_id' => $report->id,
            'client_id' => $report->client_id,
            'client_name' => $report->client->name ?? '',
            'start_date' => $report->start_date->toDateString(),
            'end_date' => $report->end_date->toDateString(),
            'status' => $this->resolveGroupStatus($latestRun, $latestVersion),
            'latest_run' => $latestRun ? [
                'id' => $latestRun->id,
                'state' => $latestRun->state,
                'stage' => $latestRun->stage,
                'error_code' => $latestRun->error_code,
                'is_provisional' => $latestRun->is_provisional,
                'updated_at' => $latestRun->updated_at?->toIso8601String(),
            ] : null,
            'versions' => $versions->map(fn (ReportVersion $version): array => [
                'id' => $version->id,
                'version_no' => $version->version_no,
                'origin' => $version->origin,
                'pdf_state' => $version->pdf_state,
                'created_at' => $version->created_at?->toIso8601String(),
                'expires_at' => $version->expires_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    private function resolveGroupStatus(?ReportRun $latestRun, ?ReportVersion $latestVersion): string
    {
        if ($latestRun !== null && in_array($latestRun->state, ReportRun::PROCESSING_STATES, true)) {
            return 'processing';
        }

        if ($latestRun !== null && in_array($latestRun->state, ['failed', 'awaiting_text', 'draft_ready'], true)) {
            return 'needs_review';
        }

        if ($latestVersion !== null) {
            if ($latestVersion->pdf_state === 'rendering' || $latestVersion->pdf_state === 'pending') {
                return 'processing';
            }

            if ($latestVersion->pdf_state === 'failed') {
                return 'needs_review';
            }

            if ($latestVersion->pdf_state === 'ready') {
                return 'ready_to_download';
            }
        }

        return 'no_report_yet';
    }
}
