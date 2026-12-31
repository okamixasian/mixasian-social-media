<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerateReportRequest;
use App\Models\Client;
use App\Models\ReportRun;
use App\Models\User;
use App\Policies\ReportPolicy;
use App\Services\Reports\StartReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ReportRunController extends Controller
{
    public function store(GenerateReportRequest $request, Client $client, StartReport $starter): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $result = $starter->handle(
                $user,
                $client,
                (string) $request->validated('start_date'),
                (string) $request->validated('end_date'),
                (string) $request->validated('request_id'),
            );
        } catch (ConflictHttpException $error) {
            return back()->withErrors(['request_id' => $error->getMessage()]);
        }

        return to_route('clients.reports.runs.show', [
            'client' => $client,
            'run' => $result['run'],
        ], 303);
    }

    public function show(Request $request, Client $client, ReportRun $run, ReportPolicy $policy): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($policy->viewRun($user, $client, $run)->allowed(), 404);
        abort_if($run->isExpiredDraft(), 404);

        $report = $run->report;
        $versions = $report->versions()
            ->where('expires_at', '>', now())
            ->orderByDesc('version_no')
            ->get(['id', 'version_no', 'origin', 'pdf_state', 'page_count', 'created_at', 'expires_at']);

        $response = Inertia::render('reports/show', [
            'client' => [
                'id' => $client->id,
                'name' => $client->name,
                'is_active' => $client->is_active,
                'report_timezone' => $client->report_timezone,
            ],
            'report' => [
                'id' => $report->id,
                'start_date' => $report->start_date->toDateString(),
                'end_date' => $report->end_date->toDateString(),
                'last_version_no' => $report->last_version_no,
                'latest_version_no' => $report->latest_version_no,
            ],
            'run' => [
                'id' => $run->id,
                'state' => $run->state,
                'stage' => $run->stage,
                'timezone' => $run->timezone,
                'comparison_start' => $run->comparison_start->toDateString(),
                'comparison_end' => $run->comparison_end->toDateString(),
                'cutoff_at' => $run->cutoff_at->toIso8601String(),
                'is_provisional' => $run->is_provisional,
                'error_code' => $run->error_code,
                'evidence' => $run->evidence,
                'draft' => $run->draft,
                'started_at' => $run->started_at?->toIso8601String(),
                'finished_at' => $run->finished_at?->toIso8601String(),
                'updated_at' => $run->updated_at?->toIso8601String(),
                'is_polling' => in_array($run->state, ReportRun::PROCESSING_STATES, true),
            ],
            'versions' => $versions->map(fn ($version): array => [
                'id' => $version->id,
                'version_no' => $version->version_no,
                'origin' => $version->origin,
                'pdf_state' => $version->pdf_state,
                'page_count' => $version->page_count,
                'created_at' => $version->created_at?->toIso8601String(),
                'expires_at' => $version->expires_at->toIso8601String(),
            ])->values()->all(),
        ])->toResponse($request);

        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }
}
