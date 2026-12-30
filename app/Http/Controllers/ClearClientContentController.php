<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Services\ClientContentFiles;
use App\Services\FacebookSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClearClientContentController extends Controller
{
    public function preview(Client $client): JsonResponse
    {
        return response()->json($this->snapshot($client)['summary'])->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request, Client $client, FacebookSchedule $facebook, ClientContentFiles $files): JsonResponse
    {
        $data = $request->validate([
            'confirmation' => ['required', 'string'],
            'version' => ['required', 'string', 'size:64'],
            'count' => ['required', 'integer', 'min:1'],
            'scheduled' => ['required', 'integer', 'min:0'],
        ]);

        $batch = DB::transaction(function () use ($client, $data, $facebook): array {
            $locked = Client::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();
            if ($locked->name !== $data['confirmation']) {
                throw ValidationException::withMessages(['confirmation' => 'Nama klien tidak cocok. Periksa kembali nama klien.']);
            }

            $batch = $this->snapshot($locked, true);
            $summary = $batch['summary'];
            if ($summary['busy']) {
                throw ValidationException::withMessages(['version' => 'Publikasi sedang diproses. Tunggu hingga selesai lalu coba lagi.']);
            }
            if ($summary['blocked']) {
                throw ValidationException::withMessages(['version' => $summary['blocked']]);
            }
            if (! hash_equals($summary['version'], $data['version']) || $summary['count'] !== (int) $data['count'] || $summary['scheduled'] !== (int) $data['scheduled']) {
                throw ValidationException::withMessages(['version' => 'Data konten berubah. Buka kembali konfirmasi untuk memeriksa jumlah terbaru.']);
            }

            // Bound each HTTP request to one status check and one cancellation, even for large clients.
            if ($batch['remote'] !== null) {
                [$item, $target] = $batch['remote'];
                try {
                    $facebook->cancel($locked, $item, $target, 'version');
                } catch (ValidationException $error) {
                    throw ValidationException::withMessages(['version' => "Content #{$item->id} (Facebook {$item->format}): ".$error->getMessage()]);
                }
                if ($summary['remoteCount'] > 1) {
                    $target->update(['status' => 'cancelled', 'error' => null]);
                    $item->refreshPublicationStatus();

                    return ['next' => $this->snapshot($locked)['summary']];
                }
            }

            // The FK cascade cancels pending targets. Queued workers recheck the item before claiming it.
            $locked->contentItems()->whereIntegerInRaw('id', $batch['ids'])->delete();
            $locked->metaPhotoPublications()->whereIntegerInRaw('id', $batch['photos'])->delete();

            return $batch;
        });

        if (isset($batch['next'])) {
            return response()->json($batch, 202);
        }

        $failed = $files->removeUnused($client, $batch['paths']);

        return response()->json([
            'deleted' => $batch['summary']['count'],
            'cancelled' => $batch['summary']['scheduled'],
            'failedFiles' => $failed,
        ]);
    }

    /**
     * Lock items before their targets, just like ProcessClientContentPublication::claim().
     *
     * @return array{summary:array{name:string,count:int,scheduled:int,legacy:int,busy:bool,blocked:?string,remoteCount:int,version:string},remote:array{ClientContentItem,ClientContentPublication}|null,ids:list<int>,photos:list<int>,paths:list<string>}
     */
    private function snapshot(Client $client, bool $lock = false): array
    {
        $query = $client->contentItems()->with(['publications' => function ($query) use ($lock): void {
            $query->select('id', 'client_content_item_id', 'account_id', 'status', 'platform', 'available_at', 'started_at',
                'post_id', 'published_at', 'delivery_method', 'facebook_schedule_id', 'remote_ids', 'error')->orderBy('id');
            if ($lock) {
                $query->lockForUpdate();
            }
        }]);
        $history = $client->metaPhotoPublications()->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
            $history->lockForUpdate();
        }

        $hash = hash_init('sha256');
        hash_update($hash, serialize([$client->id, $client->name]));
        $ids = $photos = $paths = [];
        $scheduled = 0;
        $busy = false;
        $blocked = $remote = null;
        $remoteCount = 0;
        foreach ($query->lazyById(200) as $item) {
            $ids[] = $item->id;
            hash_update($hash, serialize($item->getAttributes()));
            $pending = false;
            if ($item->publications->isEmpty() && in_array($item->status, ['scheduled', 'publishing', 'needs_review'], true)) {
                $blocked ??= "Content #{$item->id} has no publication records. Check its schedule first.";
            }
            foreach ($item->publications as $target) {
                hash_update($hash, serialize([...$target->getAttributes(), 'remote_ids' => $target->uploadIds()]));
                if ($target->hasPublished() || $target->failedBeforePublication()) {
                    continue;
                }
                if (in_array($target->status, ['processing', 'sending'], true)) {
                    $busy = true;
                } elseif (! $target->canCancel()) {
                    $blocked ??= "Content #{$item->id}: ".$target->blockReason();
                } else {
                    $pending = true;
                    if ($target->hasFacebookSchedule() && $target->facebook_schedule_id !== null) {
                        $remote ??= [$item, $target];
                        $remoteCount++;
                    }
                }
            }
            if ($pending) {
                $scheduled++;
            }
            if ($lock) {
                foreach (array_filter([...$item->media, $item->cover, $item->music, $item->musicVideo()]) as $file) {
                    $paths[$file['path']] = true;
                }
            }
        }

        foreach ($history->get(['id', 'facebook_status', 'instagram_status', 'updated_at']) as $photo) {
            foreach ([$photo->facebook_status, $photo->instagram_status] as $status) {
                if (in_array($status, ['sending', 'processing', 'pending', 'review', 'unknown'], true)) {
                    $blocked ??= "Check the publication status of legacy photo #{$photo->id} before clearing content.";
                }
            }
            $photos[] = (int) $photo->getKey();
            hash_update($hash, serialize($photo->getAttributes()));
        }

        return [
            'remote' => $remote, 'ids' => $ids, 'photos' => $photos, 'paths' => array_keys($paths),
            'summary' => [
                'name' => $client->name, 'count' => count($ids) + count($photos), 'legacy' => count($photos),
                'scheduled' => $scheduled, 'busy' => $busy, 'blocked' => $blocked, 'remoteCount' => $remoteCount, 'version' => hash_final($hash),
            ],
        ];
    }
}
