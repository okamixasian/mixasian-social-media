<?php

namespace App\Http\Controllers;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Services\ClientContentFiles;
use App\Services\ConfirmInstagramPublicationAction;
use App\Services\MusicVideoRenderer;
use App\Services\ProcessClientContentPublication;
use App\Services\Reports\AdvanceReport;
use App\Services\Reports\ReportConfig;
use App\Services\SyncDuePublicationInsights;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class CronController extends Controller
{
    private const TIME_BUDGET_SECONDS = 25.0;

    private const MAX_PUBLISH_PER_RUN = 2;

    private const MAX_CONFIRM_PER_RUN = 2;

    private const MAX_INSIGHTS_PER_RUN = 1;

    private const MAX_RENDERS_PER_RUN = 3;

    public function health(): JsonResponse
    {
        return response()->json(['status' => 'ok'])
            ->header('Cache-Control', 'private, no-store');
    }

    public function pendingRenders(Request $request, ClientContentFiles $files): JsonResponse
    {
        $this->authorizeCron($request);

        if (! $files->isRemote()) {
            return response()->json(['status' => 'ok', 'renders' => []])
                ->header('Cache-Control', 'private, no-store');
        }

        $items = ClientContentItem::query()
            ->whereIn('status', ['scheduled', 'publishing'])
            ->whereNotNull('music')
            ->whereNull('music_rendered_at')
            ->whereHas('client', fn ($query) => $query->where('is_active', true))
            ->orderBy('proposed_at')
            ->orderBy('id')
            ->limit(10)
            ->get();

        $renders = [];
        $disk = $files->disk();

        foreach ($items as $item) {
            if (count($renders) >= self::MAX_RENDERS_PER_RUN) {
                break;
            }

            $video = $item->musicVideo();
            $music = $item->music;
            $media = $item->media[0] ?? null;
            if ($video === null || $music === null || $media === null) {
                continue;
            }

            if ($disk->exists($video['path'])) {
                $item->forceFill(['music_rendered_at' => now()])->save();

                continue;
            }

            $mediaUrl = $files->publicUrl($media['path']);
            $musicUrl = $files->publicUrl($music['path']);
            if ($mediaUrl === null || $musicUrl === null) {
                continue;
            }

            $photo = $media['mime'] !== 'video/mp4';
            $mediaExt = $photo ? (pathinfo($media['path'], PATHINFO_EXTENSION) ?: 'jpg') : 'mp4';
            $presigned = $files->presignPutObject($video['path'], 'video/mp4');

            $renders[] = [
                'item_id' => $item->id,
                'media_url' => $mediaUrl,
                'music_url' => $musicUrl,
                'media_ext' => $mediaExt,
                'photo' => $photo,
                'music_mime' => $music['mime'],
                'upload_url' => $presigned['upload_url'],
                'upload_headers' => $presigned['headers'],
            ];
        }

        return response()->json([
            'status' => 'ok',
            'renders' => $renders,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function run(
        Request $request,
        ProcessClientContentPublication $publisher,
        ConfirmInstagramPublicationAction $confirmer,
        SyncDuePublicationInsights $insights,
        ClientContentFiles $files,
        MusicVideoRenderer $renderer,
    ): JsonResponse {
        $this->authorizeCron($request);

        $started = microtime(true);
        $deadline = $started + self::TIME_BUDGET_SECONDS;
        $lock = Cache::lock('cron.run', 55);

        if (! $lock->get()) {
            return response()->json([
                'status' => 'locked',
                'duration_ms' => 0,
                'has_more' => false,
                'retry_after_seconds' => 0,
            ])->header('Cache-Control', 'private, no-store');
        }

        try {
            $publishResults = ['published' => 0, 'scheduled' => 0, 'waiting' => 0, 'review' => 0, 'failed' => 0, 'skipped' => 0, 'needs_render' => 0];
            $needsExternalRender = $files->isRemote() && ! $renderer->canRunProcesses();
            $deferredItemIds = [];

            $duePublications = ClientContentPublication::query()->due()
                ->with('contentItem')
                ->select(['id', 'client_content_item_id', 'available_at'])
                ->orderBy('available_at')
                ->orderBy('id')
                ->limit(self::MAX_PUBLISH_PER_RUN)
                ->get();

            foreach ($duePublications as $publication) {
                if (($deadline - microtime(true)) < 12.0 && array_sum($publishResults) > 0) {
                    break;
                }

                $item = $publication->contentItem;
                $video = $item?->musicVideo();
                if ($needsExternalRender && $item !== null && $video !== null && $item->music_rendered_at === null) {
                    if ($files->disk()->exists($video['path'])) {
                        $item->forceFill(['music_rendered_at' => now()])->save();
                    } else {
                        $publishResults['needs_render']++;
                        $deferredItemIds[] = $publication->client_content_item_id;

                        continue;
                    }
                }

                $outcome = $publisher->handle($publication->id, $publication->client_content_item_id, cronBudget: $deadline - microtime(true));
                $publishResults[$outcome]++;
            }

            $confirmed = 0;
            if (($deadline - microtime(true)) >= 10.0) {
                $dueConfirmations = ClientContentPublication::query()->instagramConfirmationDue()
                    ->select('id')
                    ->orderBy('available_at')
                    ->orderBy('id')
                    ->limit(self::MAX_CONFIRM_PER_RUN)
                    ->get();

                foreach ($dueConfirmations as $publication) {
                    if (($deadline - microtime(true)) < 8.0) {
                        break;
                    }

                    if ($confirmer->handle($publication->id)) {
                        $confirmed++;
                    }
                }
            }

            $insightsSynced = 0;
            if (($deadline - microtime(true)) >= 10.0) {
                $insightsSynced = $insights->handle(limit: self::MAX_INSIGHTS_PER_RUN);
            }

            $remainingDue = ClientContentPublication::query()->due()
                ->when($deferredItemIds !== [], fn ($query) => $query->whereNotIn('client_content_item_id', $deferredItemIds))
                ->exists()
                || ClientContentPublication::query()->instagramConfirmationDue()->exists();

            $retryAfterSeconds = 0;
            if (! $remainingDue && $publishResults['waiting'] > 0) {
                $nextWaiting = ClientContentPublication::query()
                    ->where('status', 'waiting')
                    ->where('available_at', '>', now())
                    ->where('available_at', '<=', now()->addSeconds(70))
                    ->orderBy('available_at')
                    ->first(['available_at'])
                    ?->available_at;

                if ($nextWaiting !== null) {
                    $retryAfterSeconds = max(1, min(65, (int) ceil(now()->diffInSeconds($nextWaiting, false)) + 2));
                }
            }

            return response()->json([
                'status' => 'ok',
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'publish' => $publishResults,
                'confirm' => $confirmed,
                'insights' => $insightsSynced,
                'has_more' => $remainingDue,
                'retry_after_seconds' => $retryAfterSeconds,
            ])->header('Cache-Control', 'private, no-store');
        } finally {
            $lock->release();
        }
    }

    public function reports(Request $request, AdvanceReport $advance): JsonResponse
    {
        $this->authorizeCron($request);

        if (! ReportConfig::enabled()) {
            return response()->json(['status' => 'disabled', 'processed' => 0, 'duration_ms' => 0])
                ->header('Cache-Control', 'private, no-store');
        }

        $started = microtime(true);
        $lock = Cache::lock('cron.reports', 55);

        if (! $lock->get()) {
            return response()->json(['status' => 'locked', 'processed' => 0, 'duration_ms' => 0])
                ->header('Cache-Control', 'private, no-store');
        }

        try {
            $processed = $advance->tick(ReportConfig::budgetSeconds());

            return response()->json([
                'status' => 'ok',
                'processed' => $processed,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ])->header('Cache-Control', 'private, no-store');
        } finally {
            $lock->release();
        }
    }

    private function authorizeCron(Request $request): void
    {
        $token = config('app.cron_token');
        $provided = $request->header('X-Cron-Token');

        if (! is_string($token) || $token === '' || ! is_string($provided) || ! hash_equals($token, $provided)) {
            abort(403, 'Akses ditolak.');
        }
    }
}
