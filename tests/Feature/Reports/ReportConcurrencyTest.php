<?php

namespace Tests\Feature\Reports;

use App\Models\ReportRun;
use App\Services\Reports\StartReport;
use Illuminate\Support\Str;

class ReportConcurrencyTest extends ReportTestCase
{
    public function test_duplicate_request_id_replay_returns_original_run_even_after_completion(): void
    {
        $starter = app(StartReport::class);
        $key = (string) Str::uuid();

        $first = $starter->handle($this->admin, $this->clientA, '2026-11-05', '2026-11-12', $key);
        $this->assertFalse($first['joined']);

        $first['run']->update(['state' => 'completed', 'finished_at' => now()]);

        $replay = $starter->handle($this->admin, $this->clientA, '2026-11-05', '2026-11-12', $key);
        $this->assertTrue($replay['joined']);
        $this->assertSame($first['run']->id, $replay['run']->id);
        $this->assertSame(1, ReportRun::query()->count());
    }

    public function test_two_clients_same_period_remain_independent(): void
    {
        $starter = app(StartReport::class);

        $alpha = $starter->handle($this->admin, $this->clientA, '2026-11-05', '2026-11-12', (string) Str::uuid());
        $beta = $starter->handle($this->admin, $this->clientB, '2026-11-05', '2026-11-12', (string) Str::uuid());

        $this->assertNotSame($alpha['run']->id, $beta['run']->id);
        $this->assertNotSame($alpha['report']->id, $beta['report']->id);
        $this->assertSame(2, ReportRun::query()->count());
    }
}
