<?php

namespace App\Console\Commands;

use App\Services\Reports\ReportConfig;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class TickReports extends Command
{
    protected $signature = 'reports:tick {--budget=20 : Anggaran waktu dalam detik}';

    protected $description = 'Menjalankan satu putaran pemroses laporan secara terpisah dari antrean publikasi';

    public const HEALTH_CACHE_KEY = 'reports:tick:last_seen_at';

    public function handle(): int
    {
        $budget = max(1, (int) $this->option('budget'));

        if (! ReportConfig::enabled()) {
            $this->line('reports:tick idle (disabled)');

            return self::SUCCESS;
        }

        // Perbarui tanda kesehatan cache bersama meski saat idle.
        Cache::put(self::HEALTH_CACHE_KEY, now()->toIso8601String(), now()->addHour());

        $advanceClass = 'App\\Services\\Reports\\AdvanceReport';
        if (class_exists($advanceClass)) {
            $advance = app($advanceClass);
            if (is_object($advance) && method_exists($advance, 'tick')) {
                $advance->tick($budget);
            }
        }

        $this->line("reports:tick ok (budget={$budget}s)");

        return self::SUCCESS;
    }
}
