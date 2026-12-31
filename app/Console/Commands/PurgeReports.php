<?php

namespace App\Console\Commands;

use App\Services\Reports\PurgeReports as PurgeReportsService;
use Illuminate\Console\Command;

class PurgeReports extends Command
{
    protected $signature = 'reports:purge';

    protected $description = 'Membersihkan versi laporan kedaluwarsa, draf lama, dan audit melewati masa simpan';

    public function handle(PurgeReportsService $service): int
    {
        $summary = $service->handle();

        $this->line(sprintf(
            'reports:purge ok (versions=%d, files_failed=%d, runs=%d, events=%d)',
            $summary['versions_deleted'],
            $summary['files_failed'],
            $summary['runs_deleted'],
            $summary['events_deleted'],
        ));

        return self::SUCCESS;
    }
}
