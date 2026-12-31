<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Report;
use App\Models\ReportEvent;
use App\Models\ReportVersion;
use App\Models\User;
use App\Policies\ReportPolicy;
use App\Services\Reports\ReportConfig;
use App\Services\Reports\ReportPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ReportFileController extends Controller
{
    public function preview(
        Request $request,
        Client $client,
        Report $report,
        ReportVersion $version,
        ReportPolicy $policy,
        ReportPreview $preview,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        abort_unless($policy->viewVersion($user, $client, $report, $version)->allowed(), 404);

        try {
            $payload = $preview->initiate($request, $user, $report, $version);
        } catch (ConflictHttpException $error) {
            return response()->json(['message' => $error->getMessage()], 409)
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        ReportEvent::recordSafe([
            'actor_id' => $user->id,
            'client_id' => $client->id,
            'report_id' => $report->id,
            'run_id' => $version->run_id,
            'version_id' => $version->id,
            'kind' => 'preview_opened',
            'outcome' => 'ok',
            'context' => ['version_no' => $version->version_no],
        ]);

        return response()->json($payload)
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function inline(
        Request $request,
        Client $client,
        Report $report,
        ReportVersion $version,
        string $previewId,
        ReportPolicy $policy,
        ReportPreview $preview,
    ): HttpResponse {
        /** @var User $user */
        $user = $request->user();
        abort_unless($policy->viewVersion($user, $client, $report, $version)->allowed(), 404);

        try {
            $preview->markInlineOpened($request, $user, $report, $version, $previewId);
        } catch (ConflictHttpException $error) {
            return response()->json(['message' => $error->getMessage()], 409)
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        $disk = Storage::disk(ReportConfig::disk());
        if (! is_string($version->file_key) || ! $disk->exists($version->file_key)) {
            return response()->json(['message' => 'File PDF tidak ditemukan.'], 404)
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        $bytes = $disk->get($version->file_key);
        if (! is_string($bytes)) {
            return response()->json(['message' => 'File PDF tidak dapat dibaca.'], 500)
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$this->safeFilename($client, $report, $version, 'pdf').'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function complete(
        Request $request,
        Client $client,
        Report $report,
        ReportVersion $version,
        string $previewId,
        ReportPolicy $policy,
        ReportPreview $preview,
    ): HttpResponse {
        /** @var User $user */
        $user = $request->user();
        abort_unless($policy->viewVersion($user, $client, $report, $version)->allowed(), 404);

        $validated = $request->validate([
            'render_id' => ['required', 'uuid'],
            'pages' => ['required', 'array', 'min:1'],
            'pages.*' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $pages = array_values(array_map('intval', $validated['pages']));
            $preview->markCompleted(
                $request,
                $user,
                $report,
                $version,
                $previewId,
                (string) $validated['render_id'],
                $pages,
            );
        } catch (ConflictHttpException $error) {
            return response()->json(['message' => $error->getMessage()], 409)
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        return response()->noContent(204, [
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function download(
        Request $request,
        Client $client,
        Report $report,
        ReportVersion $version,
        ReportPolicy $policy,
        ReportPreview $preview,
    ): HttpResponse {
        /** @var User $user */
        $user = $request->user();
        abort_unless($policy->viewVersion($user, $client, $report, $version)->allowed(), 404);

        $validated = $request->validate([
            'preview_id' => ['required', 'uuid'],
            'render_id' => ['required', 'uuid'],
            'format' => ['required', 'string', 'in:pdf,docx'],
        ]);

        $format = (string) $validated['format'];

        try {
            $preview->assertDownloadAllowed(
                $request,
                $user,
                $report,
                $version,
                (string) $validated['preview_id'],
                (string) $validated['render_id'],
            );
        } catch (ConflictHttpException $error) {
            return response()->json(['message' => $error->getMessage()], 409)
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        $filename = $this->safeFilename($client, $report, $version, $format);

        if ($format === 'pdf') {
            $disk = Storage::disk(ReportConfig::disk());
            $bytes = is_string($version->file_key) ? $disk->get($version->file_key) : null;
            if (! is_string($bytes)) {
                return response()->json(['message' => 'File PDF tidak tersedia.'], 404)
                    ->header('Cache-Control', 'private, no-store, max-age=0');
            }

            $this->auditDownload($user, $client, $report, $version, 'pdf', 'ok');

            return response($bytes, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $docxClass = 'App\\Services\\Reports\\ReportDocx';
        if (! class_exists($docxClass)) {
            $this->auditDownload($user, $client, $report, $version, 'docx', 'failed');

            return response()->json(['message' => 'Pembuat DOCX belum tersedia.'], 500)
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        $exporter = app($docxClass);
        $tempPath = is_object($exporter) && method_exists($exporter, 'generate') ? $exporter->generate($version) : null;
        if (! is_string($tempPath) || ! is_file($tempPath)) {
            $this->auditDownload($user, $client, $report, $version, 'docx', 'failed');

            return response()->json(['message' => 'Gagal menyusun file DOCX.'], 500)
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        try {
            $bytes = file_get_contents($tempPath);
        } finally {
            @unlink($tempPath);
        }

        if (! is_string($bytes)) {
            $this->auditDownload($user, $client, $report, $version, 'docx', 'failed');

            return response()->json(['message' => 'File DOCX tidak dapat dibaca.'], 500)
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        $this->auditDownload($user, $client, $report, $version, 'docx', 'ok');

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function safeFilename(Client $client, Report $report, ReportVersion $version, string $format): string
    {
        $slug = Str::slug($client->name, '_') ?: 'Client';

        return "Mixasian_{$slug}_{$report->start_date->toDateString()}_{$report->end_date->toDateString()}_v{$version->version_no}.{$format}";
    }

    private function auditDownload(
        User $user,
        Client $client,
        Report $report,
        ReportVersion $version,
        string $format,
        string $outcome,
    ): void {
        ReportEvent::recordSafe([
            'actor_id' => $user->id,
            'client_id' => $client->id,
            'report_id' => $report->id,
            'run_id' => $version->run_id,
            'version_id' => $version->id,
            'kind' => 'report_downloaded',
            'outcome' => $outcome,
            'context' => [
                'format' => $format,
                'version_no' => $version->version_no,
            ],
        ]);
    }
}
