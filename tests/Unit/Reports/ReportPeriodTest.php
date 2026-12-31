<?php

namespace Tests\Unit\Reports;

use App\Services\Reports\ReportPeriod;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ReportPeriodTest extends TestCase
{
    public function test_calculates_equal_days_comparison_and_utc_boundaries(): void
    {
        $service = new ReportPeriod;
        $now = CarbonImmutable::parse('2026-11-20 04:00:00', 'UTC');

        $result = $service->calculate('2026-11-05', '2026-11-12', 'Asia/Makassar', $now);

        $this->assertSame(8, $result['day_count']);
        $this->assertSame('equal_days', $result['comparison_rule']);
        $this->assertSame('2026-10-28', $result['comparison_start']);
        $this->assertSame('2026-11-04', $result['comparison_end']);
        $this->assertFalse($result['is_provisional']);
        $this->assertSame('2026-11-04T16:00:00+00:00', $result['start_utc']->toIso8601String());
        $this->assertSame('2026-11-12T16:00:00+00:00', $result['end_exclusive_utc']->toIso8601String());
    }

    public function test_calculates_full_calendar_month_comparison(): void
    {
        $service = new ReportPeriod;
        $now = CarbonImmutable::parse('2026-12-05 00:00:00', 'UTC');

        $result = $service->calculate('2026-11-01', '2026-11-30', 'Asia/Makassar', $now);

        $this->assertSame('full_month', $result['comparison_rule']);
        $this->assertSame('2026-10-01', $result['comparison_start']);
        $this->assertSame('2026-10-31', $result['comparison_end']);
        $this->assertFalse($result['is_provisional']);
    }

    public function test_marks_ongoing_period_as_provisional_with_full_previous_month(): void
    {
        $service = new ReportPeriod;
        $now = CarbonImmutable::parse('2026-11-12 04:00:00', 'UTC');

        $result = $service->calculate('2026-11-01', '2026-11-30', 'Asia/Makassar', $now);

        $this->assertTrue($result['is_provisional']);
        $this->assertSame('2026-10-01', $result['comparison_start']);
        $this->assertSame('2026-10-31', $result['comparison_end']);
        $this->assertSame('2026-11-12T04:00:00+00:00', $result['cutoff_at']->toIso8601String());
    }

    public function test_handles_leap_year_february_and_cross_year_single_day(): void
    {
        $service = new ReportPeriod;
        $now = CarbonImmutable::parse('2026-04-01 00:00:00', 'UTC');

        $leap = $service->calculate('2024-02-01', '2024-02-29', 'Asia/Jakarta', $now);
        $this->assertSame('full_month', $leap['comparison_rule']);
        $this->assertSame('2024-01-01', $leap['comparison_start']);
        $this->assertSame('2024-01-31', $leap['comparison_end']);

        $crossYear = $service->calculate('2025-12-31', '2026-01-02', 'Asia/Makassar', $now);
        $this->assertSame(3, $crossYear['day_count']);
        $this->assertSame('2025-12-28', $crossYear['comparison_start']);
        $this->assertSame('2025-12-30', $crossYear['comparison_end']);

        $single = $service->calculate('2026-01-01', '2026-01-01', 'Asia/Makassar', $now);
        $this->assertSame(1, $single['day_count']);
        $this->assertSame('2025-12-31', $single['comparison_start']);
        $this->assertSame('2025-12-31', $single['comparison_end']);
    }

    public function test_rejects_reversed_and_future_periods(): void
    {
        $service = new ReportPeriod;
        $now = CarbonImmutable::parse('2026-11-12 04:00:00', 'UTC');

        try {
            $service->calculate('2026-11-10', '2026-11-05', 'Asia/Makassar', $now);
            $this->fail('Rentang terbalik seharusnya ditolak.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(InvalidArgumentException::class);
        $service->calculate('2026-11-20', '2026-11-25', 'Asia/Makassar', $now);
    }
}
