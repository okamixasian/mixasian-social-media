<?php

namespace Tests\Feature\Reports;

use App\Models\Report;
use App\Models\ReportRun;
use App\Models\ReportVersion;
use Inertia\Testing\AssertableInertia as Assert;

class ReportHistoryTest extends ReportTestCase
{
    public function test_history_filters_by_search_period_and_status_within_selected_client_and_hides_expired_versions(): void
    {
        $reportReady = Report::factory()->create([
            'client_id' => $this->clientA->id,
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-12',
            'last_version_no' => 2,
            'latest_version_no' => 2,
        ]);
        $runReady = ReportRun::factory()->completed()->create(['report_id' => $reportReady->id]);
        ReportVersion::factory()->expired()->create([
            'report_id' => $reportReady->id,
            'run_id' => $runReady->id,
            'version_no' => 1,
        ]);
        ReportVersion::factory()->ready(2)->create([
            'report_id' => $reportReady->id,
            'run_id' => $runReady->id,
            'version_no' => 2,
        ]);

        $reportNeedsReview = Report::factory()->create([
            'client_id' => $this->clientA->id,
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
        ]);
        ReportRun::factory()->failed('source_failed')->create(['report_id' => $reportNeedsReview->id]);

        // Laporan milik klien lain tidak boleh muncul di daftar Client A.
        Report::factory()->create([
            'client_id' => $this->clientB->id,
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-12',
        ]);

        $this->actingAs($this->admin)
            ->get(route('clients.reports.index', ['client' => $this->clientA, 'status' => 'ready_to_download']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('groups.data', 1)
                ->where('groups.data.0.report_id', $reportReady->id)
                ->has('groups.data.0.versions', 1)
                ->where('groups.data.0.versions.0.version_no', 2)
            );

        $this->actingAs($this->admin)
            ->get(route('clients.reports.index', ['client' => $this->clientA, 'q' => 'v2', 'period' => '2026-11-05..2026-11-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('groups.data', 1)
                ->where('groups.data.0.report_id', $reportReady->id)
            );

        $this->actingAs($this->admin)
            ->get(route('clients.reports.index', ['client' => $this->clientA, 'status' => 'needs_review']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('groups.data', 1)
                ->where('groups.data.0.report_id', $reportNeedsReview->id)
            );
    }
}
