<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

final class ReportPeriod
{
    /**
     * Menghitung batas waktu lokal, batas eksklusif UTC, periode pembanding, dan penanda sementara.
     *
     * @return array{
     *     start_date: string,
     *     end_date: string,
     *     timezone: string,
     *     start_utc: CarbonImmutable,
     *     end_exclusive_utc: CarbonImmutable,
     *     comparison_start: string,
     *     comparison_end: string,
     *     comparison_start_utc: CarbonImmutable,
     *     comparison_end_exclusive_utc: CarbonImmutable,
     *     cutoff_at: CarbonImmutable,
     *     is_provisional: bool,
     *     day_count: int,
     *     comparison_rule: 'full_month'|'equal_days'
     * }
     */
    public function calculate(
        string $startDate,
        string $endDate,
        string $timezone,
        ?CarbonImmutable $now = null,
    ): array {
        if (! in_array($timezone, timezone_identifiers_list(), true)) {
            throw new InvalidArgumentException('Zona waktu laporan tidak valid.');
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate) !== 1) {
            throw new InvalidArgumentException('Format tanggal harus YYYY-MM-DD.');
        }

        $start = CarbonImmutable::createFromFormat('!Y-m-d', $startDate, $timezone);
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $endDate, $timezone);

        if ($start === null || $end === null || $start->toDateString() !== $startDate || $end->toDateString() !== $endDate) {
            throw new InvalidArgumentException('Tanggal yang dipilih tidak sah.');
        }

        if ($start->greaterThan($end)) {
            throw new InvalidArgumentException('Tanggal mulai tidak boleh melewati tanggal akhir.');
        }

        $nowUtc = ($now ?? CarbonImmutable::now('UTC'))->utc();
        $todayLocal = $nowUtc->setTimezone($timezone)->startOfDay();

        if ($start->greaterThan($todayLocal)) {
            throw new InvalidArgumentException('Periode laporan tidak boleh seluruhnya di masa depan.');
        }

        $endExclusiveLocal = $end->addDay()->startOfDay();
        $isProvisional = $end->greaterThanOrEqualTo($todayLocal);
        $cutoffUtc = $isProvisional ? $nowUtc : $endExclusiveLocal->utc();

        $isFullCalendarMonth = $start->day === 1
            && $start->month === $end->month
            && $start->year === $end->year
            && $end->day === $end->daysInMonth;

        if ($isFullCalendarMonth) {
            $comparisonStart = $start->subMonthNoOverflow()->startOfMonth();
            $comparisonEnd = $comparisonStart->endOfMonth()->startOfDay();
            $comparisonRule = 'full_month';
        } else {
            $dayCount = (int) $start->diffInDays($end) + 1;
            $comparisonEnd = $start->subDay()->startOfDay();
            $comparisonStart = $comparisonEnd->subDays($dayCount - 1)->startOfDay();
            $comparisonRule = 'equal_days';
        }

        return [
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'timezone' => $timezone,
            'start_utc' => $start->utc(),
            'end_exclusive_utc' => $endExclusiveLocal->utc(),
            'comparison_start' => $comparisonStart->toDateString(),
            'comparison_end' => $comparisonEnd->toDateString(),
            'comparison_start_utc' => $comparisonStart->utc(),
            'comparison_end_exclusive_utc' => $comparisonEnd->addDay()->startOfDay()->utc(),
            'cutoff_at' => $cutoffUtc,
            'is_provisional' => $isProvisional,
            'day_count' => (int) $start->diffInDays($end) + 1,
            'comparison_rule' => $comparisonRule,
        ];
    }
}
