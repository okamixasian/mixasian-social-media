<?php

namespace Tests\Feature\Reports;

use App\Console\Commands\TickReports;
use App\Models\ReportEvent;
use App\Models\ReportRun;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

class GenerateReportTest extends ReportTestCase
{
    public function test_generate_creates_one_run_and_joins_concurrent_request(): void
    {
        $firstKey = (string) Str::uuid();
        $secondKey = (string) Str::uuid();

        $firstResponse = $this->actingAs($this->admin)
            ->post(route('clients.reports.store', $this->clientA), [
                'start_date' => '2026-11-05',
                'end_date' => '2026-11-12',
                'request_id' => $firstKey,
            ]);

        $run = ReportRun::query()->firstOrFail();
        $firstResponse->assertStatus(303)
            ->assertRedirect(route('clients.reports.runs.show', ['client' => $this->clientA, 'run' => $run]));

        $secondResponse = $this->actingAs($this->team)
            ->post(route('clients.reports.store', $this->clientA), [
                'start_date' => '2026-11-05',
                'end_date' => '2026-11-12',
                'request_id' => $secondKey,
            ]);

        $secondResponse->assertStatus(303)
            ->assertRedirect(route('clients.reports.runs.show', ['client' => $this->clientA, 'run' => $run]));

        $this->assertSame(1, ReportRun::query()->count());
        $this->assertSame(2, ReportEvent::query()->where('kind', 'generate_requested')->count());
        $this->assertSame(1, ReportEvent::query()->where('request_id', $firstKey)->where('outcome', 'accepted')->count());
        $this->assertSame(1, ReportEvent::query()->where('request_id', $secondKey)->where('outcome', 'joined')->count());
    }

    public function test_replaying_request_id_from_different_user_returns_conflict_error(): void
    {
        $key = (string) Str::uuid();

        $this->actingAs($this->admin)
            ->post(route('clients.reports.store', $this->clientA), [
                'start_date' => '2026-11-05',
                'end_date' => '2026-11-12',
                'request_id' => $key,
            ])
            ->assertStatus(303);

        $this->actingAs($this->team)
            ->post(route('clients.reports.store', $this->clientA), [
                'start_date' => '2026-11-05',
                'end_date' => '2026-11-12',
                'request_id' => $key,
            ])
            ->assertSessionHasErrors('request_id');
    }

    public function test_generate_rejects_inactive_client_and_future_range_and_defaults_timezone_to_wita(): void
    {
        $this->clientA->update(['is_active' => false]);

        $this->actingAs($this->admin)
            ->post(route('clients.reports.store', $this->clientA), [
                'start_date' => '2026-11-05',
                'end_date' => '2026-11-12',
                'request_id' => (string) Str::uuid(),
            ])
            ->assertSessionHasErrors('start_date');

        $this->clientA->update(['is_active' => true, 'report_timezone' => null]);

        $this->actingAs($this->admin)
            ->post(route('clients.reports.store', $this->clientA), [
                'start_date' => '2026-11-05',
                'end_date' => '2026-11-12',
                'request_id' => (string) Str::uuid(),
            ])
            ->assertStatus(303);

        $this->assertSame('Asia/Makassar', ReportRun::query()->firstOrFail()->timezone);

        $this->actingAs($this->admin)
            ->post(route('clients.reports.store', $this->clientA), [
                'start_date' => '2026-11-20',
                'end_date' => '2026-11-25',
                'request_id' => (string) Str::uuid(),
            ])
            ->assertSessionHasErrors('start_date');
    }

    public function test_show_run_enforces_client_ownership_and_sets_no_store_header(): void
    {
        $this->actingAs($this->admin)
            ->post(route('clients.reports.store', $this->clientC), [
                'start_date' => '2026-11-05',
                'end_date' => '2026-11-12',
                'request_id' => (string) Str::uuid(),
            ]);

        $run = ReportRun::query()->firstOrFail();

        $this->actingAs($this->team)
            ->get(route('clients.reports.runs.show', ['client' => $this->clientC, 'run' => $run]))
            ->assertNotFound();

        $this->actingAs($this->team)
            ->get(route('clients.reports.runs.show', ['client' => $this->clientA, 'run' => $run]))
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->get(route('clients.reports.runs.show', ['client' => $this->clientC, 'run' => $run]))
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/show')
                ->where('run.id', $run->id)
                ->where('run.state', 'queued')
                ->where('run.is_polling', true)
            );
    }

    public function test_reports_tick_updates_health_timestamp_when_enabled(): void
    {
        Cache::forget(TickReports::HEALTH_CACHE_KEY);

        $this->artisan('reports:tick --budget=5')
            ->assertSuccessful();

        $this->assertNotNull(Cache::get(TickReports::HEALTH_CACHE_KEY));
    }
}
