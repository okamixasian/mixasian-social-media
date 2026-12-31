<?php

namespace App\Services\Reports;

use App\Models\ReportEvent;
use App\Models\ReportRun;
use App\Models\ReportVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class PurgeReports
{
    /**
     * Membersihkan versi kedaluwarsa (12 bulan), draf/run gagal/dibatalkan (>30 hari),
     * dan audit lama (>12 bulan) secara idempoten. Tetap berjalan walau modul laporan dimatikan.
     *
     * @return array{versions_deleted: int, files_failed: int, runs_deleted: int, events_deleted: int}
     */
    public function handle(): array
    {
        $disk = Storage::disk(ReportConfig::disk());
        $versionsDeleted = 0;
        $filesFailed = 0;

        $expiredVersions = ReportVersion::query()
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->limit(200)
            ->get();

        foreach ($expiredVersions as $version) {
            $fileKey = $version->file_key;
            if (is_string($fileKey) && $fileKey !== '') {
                try {
                    if ($disk->exists($fileKey) && ! $disk->delete($fileKey)) {
                        $filesFailed++;

                        continue;
                    }
                } catch (\Throwable) {
                    $filesFailed++;

                    continue;
                }
            }

            DB::transaction(function () use ($version): void {
                $version->delete();
            });
            $versionsDeleted++;
        }

        // Hapus run gagal/dibatalkan/draf yang melewati 30 hari dan tidak dirujuk versi mana pun.
        $cutoffDrafts = now()->subDays(30);
        $expiredRuns = ReportRun::query()
            ->whereIn('state', ['awaiting_text', 'draft_ready', 'failed', 'cancelled'])
            ->whereDoesntHave('versions')
            ->where(function ($query) use ($cutoffDrafts): void {
                $query->where(function ($inner) use ($cutoffDrafts): void {
                    $inner->whereNotNull('finished_at')->where('finished_at', '<=', $cutoffDrafts);
                })->orWhere(function ($inner) use ($cutoffDrafts): void {
                    $inner->whereNull('finished_at')->where('updated_at', '<=', $cutoffDrafts);
                });
            })
            ->orderBy('id')
            ->limit(200)
            ->get();

        $runsDeleted = 0;
        foreach ($expiredRuns as $run) {
            $run->delete();
            $runsDeleted++;
        }

        // Hapus audit yang melewati 12 bulan kalender.
        $eventsDeleted = ReportEvent::query()
            ->where('occurred_at', '<=', now()->subMonthsNoOverflow(12))
            ->delete();

        return [
            'versions_deleted' => $versionsDeleted,
            'files_failed' => $filesFailed,
            'runs_deleted' => $runsDeleted,
            'events_deleted' => $eventsDeleted,
        ];
    }

    /**
     * Menghapus kunci objek laporan setelah transaksi penghapusan klien berhasil di-commit.
     *
     * @param  list<string>  $fileKeys
     */
    public function deleteFileKeys(array $fileKeys): int
    {
        if ($fileKeys === []) {
            return 0;
        }

        $disk = Storage::disk(ReportConfig::disk());
        $failed = 0;

        foreach (array_unique($fileKeys) as $key) {
            if ($key === '') {
                continue;
            }

            try {
                if ($disk->exists($key) && ! $disk->delete($key)) {
                    $failed++;
                }
            } catch (\Throwable) {
                $failed++;
            }
        }

        return $failed;
    }
}
