<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveClientRequest;
use App\Models\Client;
use App\Models\ReportVersion;
use App\Services\ClientContentFiles;
use App\Services\FacebookSchedule;
use App\Services\Reports\PurgeReports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ClientController extends Controller
{
    public function index(): RedirectResponse
    {
        return to_route('home');
    }

    public function update(SaveClientRequest $request, Client $client, FacebookSchedule $facebook): RedirectResponse
    {
        DB::transaction(function () use ($client, $request, $facebook): void {
            $locked = Client::query()->lockForUpdate()->findOrFail($client->id);
            if ($locked->is_active && ! $request->boolean('is_active')) {
                $facebook->cancelForClient($locked, 'is_active', 'deactivate');
            }
            $locked->update($request->validated());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Client updated.')]);

        return to_route('clients.show', ['client' => $client, 'tab' => 'detail']);
    }

    public function destroy(Client $client, FacebookSchedule $facebook, ClientContentFiles $files, PurgeReports $purgeReports): RedirectResponse
    {
        try {
            [$paths, $reportFileKeys] = DB::transaction(function () use ($client, $facebook): array {
                $locked = Client::query()->lockForUpdate()->findOrFail($client->id);
                $facebook->cancelForClient($locked, 'client');
                $paths = [];
                foreach ($locked->contentItems()->lazyById(200) as $item) {
                    foreach (array_filter([...$item->media, $item->cover, $item->music, $item->musicVideo()]) as $file) {
                        $paths[] = $file['path'];
                    }
                }
                foreach (DB::table('bulk_schedule_drafts')->where('client_id', $locked->id)->lockForUpdate()->get() as $draft) {
                    foreach (json_decode($draft->batch, true, flags: JSON_THROW_ON_ERROR)['files'] as $file) {
                        if (dirname($file['path']) === $locked->contentStorageDirectory().'/bulk-drafts/'.$draft->user_id) {
                            $paths[] = $file['path'];
                        }
                    }
                }
                $reportFileKeys = array_values(ReportVersion::query()
                    ->whereHas('report', fn ($query) => $query->where('client_id', $locked->id))
                    ->whereNotNull('file_key')
                    ->lockForUpdate()
                    ->pluck('file_key')
                    ->filter(fn (mixed $key): bool => is_string($key) && $key !== '')
                    ->all());
                $locked->delete();

                return [$paths, $reportFileKeys];
            });
        } catch (ValidationException $error) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $error->getMessage()]);

            return to_route('clients.show', ['client' => $client, 'tab' => 'detail']);
        }
        $failedReportFiles = $purgeReports->deleteFileKeys($reportFileKeys);
        if ($files->removeUnused($client, $paths, includingBulkDrafts: true) > 0 || $failedReportFiles > 0) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => 'Client removed. Some media files could not be deleted.']);

            return to_route('home');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Client removed.')]);

        return to_route('home');
    }
}
