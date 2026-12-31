<?php

namespace App\Services\Reports;

use App\Models\Report;
use App\Models\ReportVersion;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ReportPreview
{
    private const SESSION_KEY = 'reports.previews';

    private const TTL_MINUTES = 30;

    /**
     * @return array{preview_id: string, render_id: string, page_count: int, expires_at: string}
     */
    public function initiate(Request $request, User $user, Report $report, ReportVersion $version): array
    {
        if (! $version->isPdfReady() || $version->isExpired()) {
            throw new ConflictHttpException('PDF versi ini belum siap atau sudah kedaluwarsa.');
        }

        $previewId = (string) Str::uuid();
        $expiresAt = now()->addMinutes(self::TTL_MINUTES);

        $previews = $this->readSession($request);
        $previews[$previewId] = [
            'user_id' => $user->id,
            'report_id' => $report->id,
            'version_id' => $version->id,
            'render_id' => (string) $version->render_id,
            'latest_version_no' => $report->latest_version_no,
            'page_count' => (int) $version->page_count,
            'inline_opened' => false,
            'completed' => false,
            'expires_at' => $expiresAt->toIso8601String(),
        ];

        $request->session()->put(self::SESSION_KEY, $previews);

        return [
            'preview_id' => $previewId,
            'render_id' => (string) $version->render_id,
            'page_count' => (int) $version->page_count,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    public function markInlineOpened(Request $request, User $user, Report $report, ReportVersion $version, string $previewId): void
    {
        $previews = $this->readSession($request);
        $entry = $this->resolveValidEntry($previews, $previewId, $user, $report, $version);

        $entry['inline_opened'] = true;
        $previews[$previewId] = $entry;
        $request->session()->put(self::SESSION_KEY, $previews);
    }

    /**
     * @param  list<int>  $pages
     */
    public function markCompleted(
        Request $request,
        User $user,
        Report $report,
        ReportVersion $version,
        string $previewId,
        string $renderId,
        array $pages,
    ): void {
        $previews = $this->readSession($request);
        $entry = $this->resolveValidEntry($previews, $previewId, $user, $report, $version);

        if (! $entry['inline_opened']) {
            throw new ConflictHttpException('Preview inline belum dibuka.');
        }

        if ($entry['render_id'] !== $renderId) {
            throw new ConflictHttpException('Render PDF telah berubah. Muat ulang preview.');
        }

        $expected = range(1, $entry['page_count']);
        $uniqueSorted = array_values(array_unique(array_map('intval', $pages)));
        sort($uniqueSorted);

        if (count($pages) !== count($uniqueSorted) || $uniqueSorted !== $expected) {
            throw new ConflictHttpException('Seluruh halaman preview harus tampil lengkap tanpa duplikat.');
        }

        $entry['completed'] = true;
        $previews[$previewId] = $entry;
        $request->session()->put(self::SESSION_KEY, $previews);
    }

    public function assertDownloadAllowed(
        Request $request,
        User $user,
        Report $report,
        ReportVersion $version,
        string $previewId,
        string $renderId,
    ): void {
        $previews = $this->readSession($request);
        $entry = $this->resolveValidEntry($previews, $previewId, $user, $report, $version);

        if ($entry['render_id'] !== $renderId) {
            throw new ConflictHttpException('Render PDF telah berubah. Buka ulang preview.');
        }

        if (! $entry['inline_opened'] || ! $entry['completed']) {
            throw new ConflictHttpException('Selesaikan preview seluruh halaman sebelum mengunduh.');
        }
    }

    /**
     * @param  array<string, array{
     *     user_id: int,
     *     report_id: int,
     *     version_id: int,
     *     render_id: string,
     *     latest_version_no: int|null,
     *     page_count: int,
     *     inline_opened: bool,
     *     completed: bool,
     *     expires_at: string
     * }>  $previews
     * @return array{
     *     user_id: int,
     *     report_id: int,
     *     version_id: int,
     *     render_id: string,
     *     latest_version_no: int|null,
     *     page_count: int,
     *     inline_opened: bool,
     *     completed: bool,
     *     expires_at: string
     * }
     */
    private function resolveValidEntry(
        array $previews,
        string $previewId,
        User $user,
        Report $report,
        ReportVersion $version,
    ): array {
        $entry = $previews[$previewId] ?? null;
        if ($entry === null) {
            throw new ConflictHttpException('Konfirmasi preview tidak ditemukan atau sesi telah berakhir.');
        }

        if (now()->greaterThan($entry['expires_at'])) {
            throw new ConflictHttpException('Konfirmasi preview telah kedaluwarsa. Muat ulang preview.');
        }

        if ($entry['user_id'] !== $user->id || $entry['report_id'] !== $report->id || $entry['version_id'] !== $version->id) {
            throw new ConflictHttpException('Konfirmasi preview tidak cocok dengan pengguna atau versi laporan.');
        }

        if ($entry['latest_version_no'] !== $report->latest_version_no) {
            throw new ConflictHttpException('Versi laporan terbaru telah berubah. Buka ulang preview versi pilihan.');
        }

        if ($entry['render_id'] !== (string) $version->render_id) {
            throw new ConflictHttpException('File PDF telah diperbarui. Buka ulang preview.');
        }

        return $entry;
    }

    /**
     * @return array<string, array{
     *     user_id: int,
     *     report_id: int,
     *     version_id: int,
     *     render_id: string,
     *     latest_version_no: int|null,
     *     page_count: int,
     *     inline_opened: bool,
     *     completed: bool,
     *     expires_at: string
     * }>
     */
    private function readSession(Request $request): array
    {
        $raw = $request->session()->get(self::SESSION_KEY, []);

        return is_array($raw) ? $raw : [];
    }
}
