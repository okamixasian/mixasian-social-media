<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\ClientContentFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class ClearClientContentController extends Controller
{
    public function __construct(private ClientContentFiles $files) {}

    public function preview(Client $client): JsonResponse
    {
        return response()->json($this->snapshot($client)['summary'])->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request, Client $client): JsonResponse
    {
        $data = $request->validate([
            'confirmation' => ['required', 'string'],
            'version' => ['required', 'string', 'size:64'],
            'count' => ['required', 'integer', 'min:1'],
            'scheduled' => ['required', 'integer', 'min:0'],
        ]);

        $batch = DB::transaction(function () use ($client, $data): array {
            $locked = Client::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();
            if ($locked->name !== $data['confirmation']) {
                throw ValidationException::withMessages(['confirmation' => 'Nama klien tidak cocok. Periksa kembali nama klien.']);
            }

            $batch = $this->snapshot($locked, true);
            $summary = $batch['summary'];
            if ($summary['busy']) {
                throw ValidationException::withMessages(['version' => 'Publikasi sedang diproses. Tunggu hingga selesai lalu coba lagi.']);
            }
            if (! hash_equals($summary['version'], $data['version']) || $summary['count'] !== (int) $data['count'] || $summary['scheduled'] !== (int) $data['scheduled']) {
                throw ValidationException::withMessages(['version' => 'Data konten berubah. Buka kembali konfirmasi untuk memeriksa jumlah terbaru.']);
            }

            // The FK cascade cancels pending targets. Queued workers recheck the item before claiming it.
            $locked->contentItems()->whereIntegerInRaw('id', $batch['ids'])->delete();
            $locked->metaPhotoPublications()->whereIntegerInRaw('id', $batch['photos'])->delete();

            return $batch;
        });

        $failed = $this->removeFiles($client, $batch['paths']);

        return response()->json([
            'deleted' => $batch['summary']['count'],
            'cancelled' => $batch['summary']['scheduled'],
            'failedFiles' => $failed,
        ]);
    }

    /**
     * Lock items before their targets, just like PublishClientContent::claim().
     *
     * @return array{summary:array{name:string,count:int,scheduled:int,legacy:int,busy:bool,version:string},ids:list<int>,photos:list<int>,paths:list<string>}
     */
    private function snapshot(Client $client, bool $lock = false): array
    {
        $query = $client->contentItems()->with(['publications' => function ($query) use ($lock): void {
            $query->select('id', 'client_content_item_id', 'status', 'platform', 'available_at', 'post_id')->orderBy('id');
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
        foreach ($query->lazyById(200) as $item) {
            $ids[] = $item->id;
            hash_update($hash, serialize($item->getAttributes()));
            $pending = $item->status === 'scheduled';
            foreach ($item->publications as $target) {
                hash_update($hash, serialize($target->getAttributes()));
                $busy = $busy || in_array($target->status, ['processing', 'sending'], true);
                $pending = $pending || in_array($target->status, ['pending', 'waiting'], true);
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
            $photos[] = (int) $photo->getKey();
            hash_update($hash, serialize($photo->getAttributes()));
        }

        return [
            'ids' => $ids, 'photos' => $photos, 'paths' => array_keys($paths),
            'summary' => [
                'name' => $client->name, 'count' => count($ids) + count($photos), 'legacy' => count($photos),
                'scheduled' => $scheduled, 'busy' => $busy, 'version' => hash_final($hash),
            ],
        ];
    }

    /** @param list<string> $paths */
    private function removeFiles(Client $client, array $paths): int
    {
        $failed = 0;
        foreach ($paths as $path) {
            try {
                if (str_starts_with($path, $client->contentStorageDirectory().'/')
                    && ! str_contains($path, '..') && ! str_contains($path, '\\')
                    && $this->files->disk()->delete($path)) {
                    continue;
                }
            } catch (Throwable $exception) {
                report($exception);
            }
            $failed++;
            Log::warning('Client content file cleanup failed.', ['client_id' => $client->id, 'path' => $path]);
        }

        return $failed;
    }
}
