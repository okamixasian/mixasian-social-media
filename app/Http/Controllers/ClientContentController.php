<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClientScheduleContext;
use App\Http\Requests\StoreClientContentRequest;
use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\VideoUpload;
use App\Services\ClientContentFiles;
use App\Services\ScheduleClientContentPublication;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ClientContentController extends Controller
{
    public function __construct(private ClientContentFiles $files) {}

    public function presignMedia(Request $request, Client $client): JsonResponse
    {
        abort_unless($this->files->usesDirectUploads(), 404);
        $this->validateAvailableClient($client);

        $data = $request->validate([
            'format' => ['required', 'in:feed,reels,story'],
            'files' => ['required', 'array', 'list', 'min:1', 'max:12'],
            'files.*.purpose' => ['required', 'in:media,cover,music'],
            'files.*.name' => ['required', 'string', 'max:255'],
            'files.*.mime' => ['required', 'string', 'max:100'],
            'files.*.size' => ['required', 'integer', 'min:1', 'max:'.StoreClientContentRequest::MAX_VIDEO_BYTES],
        ]);

        $format = $data['format'];
        $directory = $client->contentStorageDirectory().'/'.Str::uuid();
        $total = 0;
        $mediaCount = 0;
        $coverCount = 0;
        $musicCount = 0;
        $targets = [];

        foreach ($data['files'] as $index => $file) {
            $purpose = $file['purpose'];
            $mime = $file['mime'];
            $size = (int) $file['size'];
            $total += $size;

            if ($purpose === 'media') {
                $mediaCount++;
                $allowed = StoreClientContentRequest::allowedMediaMimes($format);
                $max = StoreClientContentRequest::maxBytesForMime($mime);
                if (! in_array($mime, $allowed, true)) {
                    throw ValidationException::withMessages(["files.$index.mime" => 'Choose a file in a supported format.']);
                }
                if ($size > $max) {
                    throw ValidationException::withMessages(["files.$index.size" => 'A selected media file exceeds the allowed size limit.']);
                }
            } elseif ($purpose === 'cover') {
                $coverCount++;
                if ($format !== 'reels' || ! in_array($mime, StoreClientContentRequest::IMAGE_MIMES, true) || $size > StoreClientContentRequest::MAX_IMAGE_BYTES) {
                    throw ValidationException::withMessages(["files.$index.mime" => 'Reels cover must be a JPEG, PNG, or WebP image up to 8 MB.']);
                }
            } else {
                $musicCount++;
                if ($format === 'feed' || ! in_array($mime, StoreClientContentRequest::AUDIO_MIMES, true) || $size > StoreClientContentRequest::MAX_AUDIO_BYTES) {
                    throw ValidationException::withMessages(["files.$index.mime" => 'Music must be an MP3 or WAV file up to 8 MB.']);
                }
            }

            $target = $this->files->presignUpload($client, $directory, $file['name'], $mime, $size);
            $this->files->registerPresignedUpload($client, (int) $request->user()->getAuthIdentifier(), $target['path']);

            $targets[] = [
                'purpose' => $purpose,
                'index' => $index,
                ...$target,
            ];
        }

        $maxMedia = $format === 'feed' ? 10 : 1;
        if ($mediaCount > $maxMedia || $coverCount > 1 || $musicCount > 1) {
            throw ValidationException::withMessages(['files' => 'Too many files selected for this content type.']);
        }
        if ($total > StoreClientContentRequest::MAX_TOTAL_BYTES) {
            throw ValidationException::withMessages(['files' => 'The total upload must be 48 MB or smaller.']);
        }

        return response()->json(['uploads' => $targets])->header('Cache-Control', 'private, no-store');
    }

    public function store(StoreClientContentRequest $request, Client $client, ScheduleClientContentPublication $publication): RedirectResponse
    {
        $context = ClientScheduleContext::from($request);
        $this->validateAvailableClient($client);
        $data = $request->validated();
        $slot = isset($data['slot']) ? $this->parseSlot($data['slot']) : null;
        $directory = $client->contentStorageDirectory().'/'.Str::uuid();
        $userId = (int) $request->user()->getAuthIdentifier();
        $ownedRemotePaths = $this->ownedPresignedPaths($client, $userId, $this->collectRemotePaths($data));

        try {
            $media = $this->resolveMedia($client, $userId, $data, $directory) ?? [];
            $cover = $this->resolveCover($client, $userId, $data, $directory);
            $music = $this->resolveMusic($client, $userId, $data, $directory);

            DB::transaction(function () use ($client, $request, $data, $media, $cover, $music, $slot, $publication): void {
                $lockedClient = $this->lockClient($client);
                $this->validateAvailableClient($lockedClient);

                $item = $lockedClient->contentItems()->create([
                    ...$this->contentFields($data),
                    'title' => $data['title'] ?? 'Untitled draft',
                    'user_id' => $request->user()->getAuthIdentifier(),
                    'media' => $media,
                    'cover' => $cover,
                    'music' => $music,
                    'proposed_at' => $slot ? $this->availableSlot($lockedClient, $slot) : null,
                ]);

                VideoUpload::recordVideos($item, $request->user(), $media);

                if ($slot !== null) {
                    $publication->schedule($lockedClient, $item, 'slot');
                }
            });
        } catch (Throwable $exception) {
            if ($ownedRemotePaths !== []) {
                $this->files->delete($ownedRemotePaths);
                $this->forgetPresignedPaths($client, $ownedRemotePaths);
            } elseif ($this->collectRemotePaths($data) === []) {
                $this->files->deleteDirectory($directory);
            }

            throw $exception;
        }

        $this->forgetPresignedPaths($client, $ownedRemotePaths);

        Inertia::flash('toast', ['type' => 'success', 'message' => __($slot ? 'Automatic publication scheduled.' : 'Draft saved.')]);

        return $context?->redirect($client, $slot)
            ?? ($slot ? $this->agendaRedirect($client, $slot) : $this->contentRedirect($client));
    }

    public function update(StoreClientContentRequest $request, Client $client, ClientContentItem $contentItem): RedirectResponse
    {
        $data = $request->validated();
        $directory = $client->contentStorageDirectory().'/'.Str::uuid();
        $userId = (int) $request->user()->getAuthIdentifier();
        $ownedRemotePaths = $this->ownedPresignedPaths($client, $userId, $this->collectRemotePaths($data));

        try {
            $media = $this->resolveMedia($client, $userId, $data, $directory);
            $cover = $this->resolveCover($client, $userId, $data, $directory);
            $music = $this->resolveMusic($client, $userId, $data, $directory);

            $replaced = DB::transaction(function () use ($client, $request, $contentItem, $data, $media, $cover, $music): array {
                $draft = $this->lockDraft($this->lockClient($client), $contentItem);

                if ($media === null && $draft->format !== $data['format']) {
                    throw ValidationException::withMessages(['media' => 'Choose new media when changing the content type.']);
                }

                $replaceCover = $cover !== null || $data['format'] !== 'reels' || ($data['remove_cover'] ?? false);
                $replaceMusic = $music !== null || $draft->format !== $data['format'] || ($data['remove_music'] ?? false);
                $nextMedia = $media ?? $draft->media;
                $replaced = $media === null ? [] : $draft->media;

                if ($media === null && ! empty($data['remove_media_indexes'])) {
                    $removeIndexes = array_map(intval(...), $data['remove_media_indexes']);
                    $remaining = [];
                    foreach ($draft->media as $index => $asset) {
                        if (in_array($index, $removeIndexes, true)) {
                            $replaced[] = $asset;
                        } else {
                            $remaining[] = $asset;
                        }
                    }

                    if ($remaining === []) {
                        throw ValidationException::withMessages(['media' => __('Keep at least one media file or upload a replacement.')]);
                    }

                    $nextMedia = $remaining;
                }
                if ($replaceMusic && $draft->music !== null) {
                    $replaced[] = $draft->music;
                }
                $musicVideo = $draft->musicVideo();
                if (($replaceMusic || $media !== null) && $musicVideo !== null) {
                    $replaced[] = $musicVideo;
                }
                if ($replaceCover && $draft->cover !== null) {
                    $replaced[] = $draft->cover;
                }

                $draft->fill([
                    ...$this->contentFields($data),
                    'media' => $nextMedia,
                    'cover' => $replaceCover ? $cover : $draft->cover,
                    'music' => $replaceMusic ? $music : $draft->music,
                ]);
                if ($replaceMusic || $media !== null) {
                    $draft->music_rendered_at = null;
                }
                $draft->save();

                VideoUpload::recordVideos($draft, $request->user(), $media ?? []);

                return $replaced;
            });
        } catch (Throwable $exception) {
            if ($ownedRemotePaths !== []) {
                $this->files->delete($ownedRemotePaths);
                $this->forgetPresignedPaths($client, $ownedRemotePaths);
            } elseif ($this->collectRemotePaths($data) === []) {
                $this->files->deleteDirectory($directory);
            }

            throw $exception;
        }

        $this->forgetPresignedPaths($client, $ownedRemotePaths);
        $this->files->delete(array_column($replaced, 'path'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Draft updated.')]);

        return $this->contentRedirect($client);
    }

    public function destroy(Client $client, ClientContentItem $contentItem): RedirectResponse
    {
        $files = DB::transaction(function () use ($client, $contentItem): array {
            $draft = $this->lockDraft($this->lockClient($client), $contentItem);
            $files = array_filter([...$draft->media, $draft->cover, $draft->music, $draft->musicVideo()]);
            $draft->delete();

            return $files;
        });

        $this->files->delete(array_column($files, 'path'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Draft deleted.')]);

        return $this->contentRedirect($client);
    }

    public function schedule(Request $request, Client $client, ClientContentItem $contentItem, ScheduleClientContentPublication $publication): RedirectResponse
    {
        $context = ClientScheduleContext::from($request);
        $data = $request->validate([
            'slot' => ['required', 'date_format:Y-m-d H:i'],
            'from_unscheduled' => ['sometimes', 'boolean'],
        ]);
        $slot = $this->parseSlot($data['slot']);

        DB::transaction(function () use ($client, $contentItem, $slot, $data, $publication): void {
            $lockedClient = $this->lockClient($client);
            $this->validateAvailableClient($lockedClient, field: 'slot');
            $item = $lockedClient->contentItems()->whereKey($contentItem->id)->lockForUpdate()->firstOrFail();

            if (! in_array($item->status, ['draft', 'scheduled'], true)) {
                throw ValidationException::withMessages(['slot' => 'This content can no longer be rescheduled.']);
            }
            if ($item->media === []) {
                throw ValidationException::withMessages(['slot' => 'Add media before scheduling this draft.']);
            }
            if (($data['from_unscheduled'] ?? false) && $item->proposed_at !== null && ! $item->proposed_at->equalTo($slot)) {
                throw ValidationException::withMessages(['slot' => 'This draft is already on the schedule. Choose another draft.']);
            }

            $item->proposed_at = $this->availableSlot($lockedClient, $slot, $item->id);
            if ($item->status === 'scheduled') {
                $item->publications()->where('status', 'pending')->update(['available_at' => $item->proposed_at]);
                $item->save();
            } else {
                $publication->schedule($lockedClient, $item, 'slot');
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Automatic publication scheduled.')]);

        return $context?->redirect($client, $slot) ?? $this->agendaRedirect($client, $slot);
    }

    public function media(Client $client, ClientContentItem $contentItem, string $asset): BinaryFileResponse|RedirectResponse
    {
        return $this->mediaResponse(match ($asset) {
            'cover' => $contentItem->cover,
            'music' => $contentItem->music,
            default => $contentItem->media[(int) $asset] ?? null,
        });
    }

    public function publicationMedia(string $contentItem, string $asset): BinaryFileResponse|RedirectResponse
    {
        abort_if($this->files->isRemote(), 404);

        $item = ClientContentItem::query()->findOrFail($contentItem);

        return $this->mediaResponse($asset === 'cover' ? $item->cover : $item->mediaForPublication()[(int) $asset] ?? null);
    }

    /** @param array{path: string, name: string, mime: string}|null $file */
    private function mediaResponse(?array $file): BinaryFileResponse|RedirectResponse
    {
        abort_if($file === null, 404);

        if ($this->files->isRemote()) {
            $url = $this->files->publicUrl($file['path']);
            abort_if($url === null, 404);

            return redirect()->away($url);
        }

        $disk = $this->files->disk();
        abort_unless($disk->exists($file['path']), 404);

        return response()->file($disk->path($file['path']), [
            'Content-Type' => $file['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ])->setPrivate();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{path: string, name: string, mime: string}>|null
     */
    private function resolveMedia(Client $client, int $userId, array $data, string $directory): ?array
    {
        if (isset($data['remote_media']) && is_array($data['remote_media'])) {
            $allowed = StoreClientContentRequest::allowedMediaMimes($data['format']);
            $resolved = [];
            $index = 0;

            foreach ($data['remote_media'] as $entry) {
                $meta = $this->normalizeRemoteMeta($entry);
                $this->assertPresignedUpload($client, $userId, $meta['path'], "media.$index");
                $max = $data['format'] === 'feed'
                    ? StoreClientContentRequest::MAX_IMAGE_BYTES
                    : (str_starts_with($meta['mime'], 'image/') ? StoreClientContentRequest::MAX_IMAGE_BYTES : StoreClientContentRequest::MAX_VIDEO_BYTES);

                $resolved[] = $this->files->verifyUploaded($client, $meta, $allowed, $max, "media.$index");
                $index++;
            }

            return $resolved;
        }

        if (isset($data['media']) && is_array($data['media'])) {
            $resolved = [];
            foreach ($data['media'] as $file) {
                if ($file instanceof UploadedFile) {
                    $resolved[] = $this->files->store($file, $directory);
                }
            }

            return $resolved;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{path: string, name: string, mime: string}|null
     */
    private function resolveCover(Client $client, int $userId, array $data, string $directory): ?array
    {
        if (isset($data['remote_cover']) && is_array($data['remote_cover'])) {
            $meta = $this->normalizeRemoteMeta($data['remote_cover']);
            $this->assertPresignedUpload($client, $userId, $meta['path'], 'cover');

            return $this->files->verifyUploaded($client, $meta, StoreClientContentRequest::IMAGE_MIMES, StoreClientContentRequest::MAX_IMAGE_BYTES, 'cover');
        }

        return isset($data['cover']) && $data['cover'] instanceof UploadedFile ? $this->files->store($data['cover'], $directory) : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{path: string, name: string, mime: string}|null
     */
    private function resolveMusic(Client $client, int $userId, array $data, string $directory): ?array
    {
        if (isset($data['remote_music']) && is_array($data['remote_music'])) {
            $meta = $this->normalizeRemoteMeta($data['remote_music']);
            $this->assertPresignedUpload($client, $userId, $meta['path'], 'music');

            return $this->files->verifyUploaded($client, $meta, StoreClientContentRequest::AUDIO_MIMES, StoreClientContentRequest::MAX_AUDIO_BYTES, 'music');
        }

        return isset($data['music']) && $data['music'] instanceof UploadedFile ? $this->files->store($data['music'], $directory) : null;
    }

    /** @return array{path: string, name: string, mime: string, size: int} */
    private function normalizeRemoteMeta(mixed $entry): array
    {
        if (! is_array($entry)) {
            throw ValidationException::withMessages(['media' => 'Invalid uploaded media metadata.']);
        }

        $path = $entry['path'] ?? null;
        $name = $entry['name'] ?? null;
        $mime = $entry['mime'] ?? null;
        $size = $entry['size'] ?? null;

        if (! is_string($path) || ! is_string($name) || ! is_string($mime) || (! is_int($size) && ! ctype_digit((string) $size))) {
            throw ValidationException::withMessages(['media' => 'Invalid uploaded media metadata.']);
        }

        return [
            'path' => $path,
            'name' => $name,
            'mime' => $mime,
            'size' => (int) $size,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function collectRemotePaths(array $data): array
    {
        $paths = [];
        foreach (is_array($data['remote_media'] ?? null) ? $data['remote_media'] : [] as $entry) {
            if (is_array($entry) && is_string($entry['path'] ?? null)) {
                $paths[] = $entry['path'];
            }
        }
        foreach (['remote_cover', 'remote_music'] as $key) {
            if (is_array($data[$key] ?? null) && is_string($data[$key]['path'] ?? null)) {
                $paths[] = $data[$key]['path'];
            }
        }

        return $paths;
    }

    private function assertPresignedUpload(Client $client, int $userId, string $path, string $errorField): void
    {
        if (! $this->files->isPresignedFor($client, $userId, $path)) {
            throw ValidationException::withMessages([
                $errorField => 'The uploaded file could not be verified for this upload. Please try uploading again.',
            ]);
        }
    }

    /**
     * @param  list<string>  $paths
     * @return list<string>
     */
    private function ownedPresignedPaths(Client $client, int $userId, array $paths): array
    {
        return array_values(array_unique(array_filter(
            $paths,
            fn (string $path): bool => $this->files->isPresignedFor($client, $userId, $path),
        )));
    }

    /**
     * @param  list<string>  $paths
     */
    private function forgetPresignedPaths(Client $client, array $paths): void
    {
        foreach ($paths as $path) {
            $this->files->forgetPresignedUpload($client, $path);
        }
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function contentFields(array $data): array
    {
        return [
            ...Arr::only($data, ['title', 'format', 'platforms']),
            'caption' => $data['caption'] ?? null,
            'link_label' => $data['link_label'] ?? null,
        ];
    }

    private function lockClient(Client $client): Client
    {
        return Client::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();
    }

    private function lockDraft(Client $client, ClientContentItem $item): ClientContentItem
    {
        return $client->contentItems()->whereKey($item->id)->where('status', 'draft')->lockForUpdate()->firstOrFail();
    }

    private function parseSlot(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, ClientContentItem::TIMEZONE);
    }

    private function availableSlot(Client $client, CarbonImmutable $slot, ?int $contentId = null): CarbonImmutable
    {
        if (! $slot->isFuture() || ! in_array($slot->format('H:i'), $client->weeklyTimes($slot), true)) {
            throw ValidationException::withMessages(['slot' => 'This slot is no longer available. Choose another slot.']);
        }

        $utc = $slot->utc();
        if ($client->contentItems()->where('proposed_at', $utc)->when($contentId !== null, fn ($query) => $query->whereKeyNot($contentId))->exists()) {
            throw ValidationException::withMessages(['slot' => 'This slot already contains content. Choose another slot.']);
        }

        return $utc;
    }

    private function agendaRedirect(Client $client, CarbonImmutable $slot): RedirectResponse
    {
        return to_route('clients.show', ['client' => $client, 'week' => $slot->startOfWeek(CarbonInterface::MONDAY)->toDateString()]);
    }

    private function contentRedirect(Client $client): RedirectResponse
    {
        return to_route('clients.show', ['client' => $client, 'tab' => 'content']);
    }

    private function validateAvailableClient(Client $client, string $field = 'media'): void
    {
        if (! $client->is_active) {
            throw ValidationException::withMessages([$field => 'Activate this client before adding content.']);
        }
    }
}
