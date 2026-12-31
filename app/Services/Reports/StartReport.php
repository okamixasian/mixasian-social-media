<?php

namespace App\Services\Reports;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\Report;
use App\Models\ReportEvent;
use App\Models\ReportRun;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class StartReport
{
    public function __construct(private ReportPeriod $period) {}

    /**
     * Memulai atau menggabungkan permintaan Generate Report secara atomik berdasarkan request_id dan rentang periode.
     *
     * @return array{report: Report, run: ReportRun, joined: bool}
     */
    public function handle(
        User $actor,
        Client $client,
        string $startDate,
        string $endDate,
        string $requestId,
    ): array {
        $timezone = is_string($client->report_timezone) && $client->report_timezone !== ''
            ? $client->report_timezone
            : ClientContentItem::TIMEZONE;
        $computed = $this->period->calculate($startDate, $endDate, $timezone);

        try {
            return DB::transaction(function () use ($actor, $client, $requestId, $computed): array {
                $report = Report::query()->firstOrCreate(
                    [
                        'client_id' => $client->id,
                        'start_date' => $computed['start_date'],
                        'end_date' => $computed['end_date'],
                    ],
                    [
                        'last_version_no' => 0,
                        'latest_version_no' => null,
                    ],
                );

                /** @var Report $lockedReport */
                $lockedReport = Report::query()->lockForUpdate()->findOrFail($report->id);

                // Cari request_id di report_events SEBELUM mencari run aktif.
                $existingEvent = ReportEvent::query()
                    ->where('request_id', $requestId)
                    ->first();

                if ($existingEvent !== null) {
                    if ($existingEvent->actor_id !== $actor->id || $existingEvent->report_id !== $lockedReport->id) {
                        throw new ConflictHttpException('Kunci permintaan sudah digunakan oleh pengguna atau periode lain.');
                    }

                    $originRun = $existingEvent->run_id !== null
                        ? ReportRun::query()->find($existingEvent->run_id)
                        : null;

                    if ($originRun === null) {
                        throw new NotFoundHttpException('Hasil permintaan sebelumnya sudah tidak tersedia.');
                    }

                    return [
                        'report' => $lockedReport,
                        'run' => $originRun,
                        'joined' => true,
                    ];
                }

                // Cek apakah masih ada proses aktif (belum kedaluwarsa) untuk laporan ini.
                $activeRun = ReportRun::query()
                    ->where('report_id', $lockedReport->id)
                    ->whereIn('state', ReportRun::ACTIVE_STATES)
                    ->orderByDesc('id')
                    ->get()
                    ->first(fn (ReportRun $candidate): bool => ! $candidate->isExpiredDraft());

                if ($activeRun !== null) {
                    ReportEvent::recordSafe([
                        'actor_id' => $actor->id,
                        'client_id' => $client->id,
                        'report_id' => $lockedReport->id,
                        'run_id' => $activeRun->id,
                        'kind' => 'generate_requested',
                        'outcome' => 'joined',
                        'request_id' => $requestId,
                        'context' => [
                            'stage' => $activeRun->stage,
                            'client_id' => $client->id,
                            'report_id' => $lockedReport->id,
                            'run_id' => $activeRun->id,
                        ],
                    ]);

                    return [
                        'report' => $lockedReport,
                        'run' => $activeRun,
                        'joined' => true,
                    ];
                }

                $connection = $client->metaConnection;
                $run = ReportRun::query()->create([
                    'report_id' => $lockedReport->id,
                    'requested_by' => $actor->id,
                    'work_actor_id' => $actor->id,
                    'base_version_no' => $lockedReport->latest_version_no,
                    'timezone' => $computed['timezone'],
                    'client_name' => $client->name,
                    'page_id' => $connection?->facebook_page_id,
                    'page_name' => $connection?->facebook_page_name,
                    'instagram_id' => $connection?->instagram_account_id,
                    'instagram_username' => $connection?->instagram_username,
                    'comparison_start' => $computed['comparison_start'],
                    'comparison_end' => $computed['comparison_end'],
                    'cutoff_at' => $computed['cutoff_at'],
                    'is_provisional' => $computed['is_provisional'],
                    'state' => 'queued',
                    'stage' => 'verifying',
                    'available_at' => now(),
                ]);

                ReportEvent::recordSafe([
                    'actor_id' => $actor->id,
                    'client_id' => $client->id,
                    'report_id' => $lockedReport->id,
                    'run_id' => $run->id,
                    'kind' => 'generate_requested',
                    'outcome' => 'accepted',
                    'request_id' => $requestId,
                    'context' => [
                        'stage' => 'queued',
                        'client_id' => $client->id,
                        'report_id' => $lockedReport->id,
                        'run_id' => $run->id,
                    ],
                ]);

                return [
                    'report' => $lockedReport,
                    'run' => $run,
                    'joined' => false,
                ];
            });
        } catch (QueryException $error) {
            // Pemulihan benturan unique index (request_id atau reports_client_period_unique) pada dua request bersamaan.
            $existingEvent = ReportEvent::query()->where('request_id', $requestId)->first();
            if ($existingEvent !== null) {
                if ($existingEvent->actor_id !== $actor->id) {
                    throw new ConflictHttpException('Kunci permintaan sudah digunakan.');
                }

                $report = Report::query()->find($existingEvent->report_id);
                $run = ReportRun::query()->find($existingEvent->run_id);
                if ($report === null || $run === null || $report->client_id !== $client->id) {
                    throw new ConflictHttpException('Kunci permintaan tidak cocok dengan konteks laporan.');
                }

                return [
                    'report' => $report,
                    'run' => $run,
                    'joined' => true,
                ];
            }

            throw $error;
        }
    }
}
