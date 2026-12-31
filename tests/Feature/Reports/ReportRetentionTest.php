<?php

namespace Tests\Feature\Reports;

use App\Models\Report;
use App\Models\ReportEvent;
use App\Models\ReportRun;
use App\Models\ReportVersion;
use App\Services\Reports\PurgeReports;
use Illuminate\Support\Facades\Storage;

class ReportRetentionTest extends ReportTestCase
{
    public function test_purge_deletes_expired_version_while_preserving_shared_run_for_active_version(): void
    {
        $report = Report::factory()->create(['client_id' => $this->clientA->id]);
        $run = ReportRun::factory()->completed()->create(['report_id' => $report->id]);

        $v1 = ReportVersion::factory()->ready(2)->expired()->create([
            'report_id' => $report->id,
            'run_id' => $run->id,
            'version_no' => 1,
        ]);
        $v2 = ReportVersion::factory()->ready(2)->create([
            'report_id' => $report->id,
            'run_id' => $run->id,
            'version_no' => 2,
            'expires_at' => now()->addMonthsNoOverflow(6),
        ]);

        Storage::disk('reports')->put((string) $v1->file_key, 'old-pdf');
        Storage::disk('reports')->put((string) $v2->file_key, 'active-pdf');

        // Tetap berjalan meski modul dimatikan.
        config()->set('services.reports.enabled', false);

        $summary = app(PurgeReports::class)->handle();

        $this->assertSame(1, $summary['versions_deleted']);
        $this->assertFalse(Storage::disk('reports')->exists((string) $v1->file_key));
        $this->assertTrue(Storage::disk('reports')->exists((string) $v2->file_key));
        $this->assertDatabaseMissing('report_versions', ['id' => $v1->id]);
        $this->assertDatabaseHas('report_versions', ['id' => $v2->id]);
        $this->assertDatabaseHas('report_runs', ['id' => $run->id]);
    }

    public function test_purge_deletes_30_day_old_failed_runs_and_12_month_old_events(): void
    {
        $report = Report::factory()->create(['client_id' => $this->clientA->id]);
        $oldRun = ReportRun::factory()->failed()->create([
            'report_id' => $report->id,
            'finished_at' => now()->subDays(31),
        ]);
        $recentRun = ReportRun::factory()->failed()->create([
            'report_id' => $report->id,
            'finished_at' => now()->subDays(10),
        ]);

        $oldEvent = ReportEvent::recordSafe([
            'kind' => 'preview_opened',
            'outcome' => 'ok',
            'occurred_at' => now()->subMonthsNoOverflow(13),
        ]);
        $recentEvent = ReportEvent::recordSafe([
            'kind' => 'preview_opened',
            'outcome' => 'ok',
            'occurred_at' => now()->subMonthsNoOverflow(2),
        ]);

        $summary = app(PurgeReports::class)->handle();

        $this->assertSame(1, $summary['runs_deleted']);
        $this->assertSame(1, $summary['events_deleted']);
        $this->assertDatabaseMissing('report_runs', ['id' => $oldRun->id]);
        $this->assertDatabaseHas('report_runs', ['id' => $recentRun->id]);
        $this->assertDatabaseMissing('report_events', ['id' => $oldEvent->id]);
        $this->assertDatabaseHas('report_events', ['id' => $recentEvent->id]);
    }

    public function test_deleting_client_removes_its_report_files_after_commit(): void
    {
        $report = Report::factory()->create(['client_id' => $this->clientA->id]);
        $run = ReportRun::factory()->completed()->create(['report_id' => $report->id]);
        $version = ReportVersion::factory()->ready(2)->create([
            'report_id' => $report->id,
            'run_id' => $run->id,
        ]);

        Storage::disk('reports')->put((string) $version->file_key, 'client-report-pdf');

        $this->actingAs($this->admin)
            ->delete(route('clients.destroy', $this->clientA))
            ->assertRedirect(route('home'));

        $this->assertFalse(Storage::disk('reports')->exists((string) $version->file_key));
        $this->assertDatabaseMissing('reports', ['id' => $report->id]);
    }
}
