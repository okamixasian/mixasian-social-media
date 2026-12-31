<?php

namespace Tests\Feature\Reports;

use App\Models\Report;
use App\Models\ReportEvent;
use App\Models\ReportRun;
use App\Models\ReportVersion;
use Illuminate\Support\Facades\Storage;

class ReportPreviewTest extends ReportTestCase
{
    public function test_download_requires_inline_open_and_complete_pages(): void
    {
        [$report, $version] = $this->createReadyVersion();

        $preview = $this->actingAs($this->admin)
            ->postJson(route('clients.reports.versions.preview', [$this->clientA, $report, $version]))
            ->assertOk()
            ->json();

        // Tolak unduhan sebelum inline dibuka dan halaman lengkap dikonfirmasi.
        $this->actingAs($this->admin)
            ->postJson(route('clients.reports.versions.download', [$this->clientA, $report, $version]), [
                'preview_id' => $preview['preview_id'],
                'render_id' => $preview['render_id'],
                'format' => 'pdf',
            ])
            ->assertStatus(409);

        // Tolak konfirmasi sebelum inline dibuka.
        $this->actingAs($this->admin)
            ->postJson(route('clients.reports.versions.complete', [$this->clientA, $report, $version, $preview['preview_id']]), [
                'render_id' => $preview['render_id'],
                'pages' => [1, 2],
            ])
            ->assertStatus(409);

        // Buka inline.
        $this->actingAs($this->admin)
            ->get(route('clients.reports.versions.inline', [$this->clientA, $report, $version, $preview['preview_id']]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');

        // Tolak halaman duplikat atau tidak lengkap.
        $this->actingAs($this->admin)
            ->postJson(route('clients.reports.versions.complete', [$this->clientA, $report, $version, $preview['preview_id']]), [
                'render_id' => $preview['render_id'],
                'pages' => [1, 1],
            ])
            ->assertStatus(409);

        // Konfirmasi lengkap -> 204.
        $this->actingAs($this->admin)
            ->postJson(route('clients.reports.versions.complete', [$this->clientA, $report, $version, $preview['preview_id']]), [
                'render_id' => $preview['render_id'],
                'pages' => [1, 2],
            ])
            ->assertNoContent();

        // Tolak format tidak valid -> 422.
        $this->actingAs($this->admin)
            ->postJson(route('clients.reports.versions.download', [$this->clientA, $report, $version]), [
                'preview_id' => $preview['preview_id'],
                'render_id' => $preview['render_id'],
                'format' => 'exe',
            ])
            ->assertUnprocessable();

        // Unduh PDF sukses & identik dengan file yang disimpan.
        $download = $this->actingAs($this->admin)
            ->post(route('clients.reports.versions.download', [$this->clientA, $report, $version]), [
                'preview_id' => $preview['preview_id'],
                'render_id' => $preview['render_id'],
                'format' => 'pdf',
            ])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertSame('%PDF-1.4 SYNTHETIC', $download->getContent());
        $this->assertSame(1, ReportEvent::query()->where('kind', 'report_downloaded')->where('outcome', 'ok')->count());
    }

    public function test_preview_proof_is_invalidated_when_latest_version_changes_or_access_revoked(): void
    {
        [$report, $v1] = $this->createReadyVersion();

        $preview = $this->actingAs($this->team)
            ->postJson(route('clients.reports.versions.preview', [$this->clientA, $report, $v1]))
            ->assertOk()
            ->json();

        $this->actingAs($this->team)
            ->get(route('clients.reports.versions.inline', [$this->clientA, $report, $v1, $preview['preview_id']]))
            ->assertOk();

        $this->actingAs($this->team)
            ->postJson(route('clients.reports.versions.complete', [$this->clientA, $report, $v1, $preview['preview_id']]), [
                'render_id' => $preview['render_id'],
                'pages' => [1, 2],
            ])
            ->assertNoContent();

        // v2 diterbitkan -> konfirmasi lama pada v1 tidak lagi sah.
        $report->update(['last_version_no' => 2, 'latest_version_no' => 2]);

        $this->actingAs($this->team)
            ->postJson(route('clients.reports.versions.download', [$this->clientA, $report, $v1]), [
                'preview_id' => $preview['preview_id'],
                'render_id' => $preview['render_id'],
                'format' => 'pdf',
            ])
            ->assertStatus(409);

        // Cabut penugasan -> 404.
        $this->team->assignedClients()->detach($this->clientA->id);

        $this->actingAs($this->team)
            ->postJson(route('clients.reports.versions.download', [$this->clientA, $report, $v1]), [
                'preview_id' => $preview['preview_id'],
                'render_id' => $preview['render_id'],
                'format' => 'pdf',
            ])
            ->assertNotFound();
    }

    /** @return array{0: Report, 1: ReportVersion} */
    private function createReadyVersion(): array
    {
        $report = Report::factory()->create([
            'client_id' => $this->clientA->id,
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-12',
            'last_version_no' => 1,
            'latest_version_no' => 1,
        ]);
        $run = ReportRun::factory()->completed()->create(['report_id' => $report->id]);
        $version = ReportVersion::factory()->ready(2)->create([
            'report_id' => $report->id,
            'run_id' => $run->id,
            'version_no' => 1,
        ]);

        Storage::disk('reports')->put((string) $version->file_key, '%PDF-1.4 SYNTHETIC');

        return [$report, $version];
    }
}
