<?php

namespace App\Services;

use App\Http\Requests\StoreClientContentRequest;
use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\User;
use App\Models\VideoUpload;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CreateClientContent
{
    public function __construct(private ClientContentFiles $files, private ScheduleClientContentPublication $publication) {}

    /** @param array<string, mixed> $data */
    public function save(Client $client, User $user, array $data, ?ClientContentItem $contentItem = null): ?CarbonImmutable
    {
        if ($contentItem === null) {
            $this->validateAvailableClient($client);
        }
        $slot = isset($data['slot']) ? $this->parseSlot($data['slot']) : null;
        $directory = $client->contentStorageDirectory().'/'.Str::uuid();
        $userId = (int) $user->getAuthIdentifier();
        foreach ($this->collectRemotePaths($data) as $path) {
            if (str_starts_with($path, $client->contentStorageDirectory().'/bulk-')) {
                throw ValidationException::withMessages(['media' => 'Gunakan media ini melalui jadwal massal.']);
            }
        }
        $ownedRemotePaths = $this->ownedPresignedPaths($client, $userId, $this->collectRemotePaths($data));

        try {
            [$media, $cover, $music] = $this->prepare($client, $userId, $data, $directory);

            $replaced = DB::transaction(function () use ($client, $user, $data, $media, $cover, $music, $slot, $contentItem): array {
                $lockedClient = $this->lockClient($client);
                if ($slot !== null) {
                    $lockedClient->setRelation('metaConnection', $lockedClient->metaConnection()->lockForUpdate()->first());
                }
                if ($contentItem === null) {
                    $this->validateAvailableClient($lockedClient);

                    $this->insert($lockedClient, $user, $data, $slot, $media ?? [], $cover, $music);

                    return [];
                }
                $draft = $lockedClient->contentItems()->whereKey($contentItem->id)->lockForUpdate()->firstOrFail();
                $scheduled = $draft->status !== 'draft';
                if ($scheduled) {
                    $this->checkScheduledItem($lockedClient, $draft);
                    if ($slot === null) {
                        throw ValidationException::withMessages(['slot' => __('Choose a publishing date and time.')]);
                    }
                }
                if (($data['expected_status'] ?? $contentItem->status) !== $draft->status) {
                    throw ValidationException::withMessages(['slot' => __('The content status changed. Reopen the editor before saving.')]);
                }

                if ($scheduled && $data['platforms'] !== $draft->platforms) {
                    throw ValidationException::withMessages(['platforms' => __('Scheduled publishing accounts cannot be changed.')]);
                }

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
                if ($slot === null) {
                    $draft->save();
                } else {
                    $this->savePublishingTime($lockedClient, $draft, $slot, 'media');
                }
                VideoUpload::recordVideos($draft, $user, $media ?? []);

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

        return $slot;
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

    public function checkScheduledItem(Client $client, ClientContentItem $item): void
    {
        $item->setRelation('publications', $item->publications()->orderBy('id')->lockForUpdate()->get());

        $error = $this->publication->scheduledEditError($client, $item);
        if ($error !== null) {
            throw ValidationException::withMessages(['slot' => $error]);
        }
    }

    /** The client, content and any existing targets are locked by the caller. */
    public function savePublishingTime(Client $client, ClientContentItem $item, CarbonImmutable $slot, string $mediaField): void
    {
        $this->validateAvailableClient($client, 'slot');
        $item->proposed_at = $this->availableSlot($client, $slot, $item->id);

        if ($item->status === 'draft') {
            $this->publication->schedule($client, $item, 'slot');

            return;
        }

        $this->publication->validateReady($client, $item, $mediaField);
        if ($item->isDirty('proposed_at')) {
            $item->publications()->where('status', 'pending')->update(['available_at' => $item->proposed_at]);
        }
        $item->save();
    }

    public function parseSlot(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, ClientContentItem::TIMEZONE);
    }

    private function availableSlot(Client $client, CarbonImmutable $slot, ?int $contentId = null): CarbonImmutable
    {
        if (! $slot->isFuture()) {
            throw ValidationException::withMessages(['slot' => __('This slot is no longer available. Choose another slot.')]);
        }

        $utc = $slot->utc();
        if ($client->contentItems()->where('proposed_at', $utc)->when($contentId !== null, fn ($query) => $query->whereKeyNot($contentId))->exists()) {
            throw ValidationException::withMessages(['slot' => __('This time slot is already booked. Choose another one.')]);
        }

        return $utc;
    }

    public function validateAvailableClient(Client $client, string $field = 'media'): void
    {
        if (! $client->is_active) {
            throw ValidationException::withMessages([$field => 'Activate this client before adding content.']);
        }
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array{?list<array{path:string,name:string,mime:string}>,?array{path:string,name:string,mime:string},?array{path:string,name:string,mime:string}}
     */
    public function prepare(Client $client, int $userId, array $data, string $directory): array
    {
        $media = $this->resolveMedia($client, $userId, $data, $directory);
        $cover = $this->resolveCover($client, $userId, $data, $directory);
        $music = $this->resolveMusic($client, $userId, $data, $directory);

        return [$media, $cover, $music];
    }

    /**
     * Panggil setelah mengunci klien dan memeriksa jadwal dalam transaksi.
     *
     * @param  array<string,mixed>  $data
     * @param  list<array{path:string,name:string,mime:string}>  $media
     * @param  array{path:string,name:string,mime:string}|null  $cover
     * @param  array{path:string,name:string,mime:string}|null  $music
     */
    public function insert(Client $lockedClient, User $user, array $data, ?CarbonImmutable $slot, array $media, ?array $cover, ?array $music, bool $recordVideo = true, string $field = 'slot'): void
    {
        $item = $lockedClient->contentItems()->create([
            ...$this->contentFields($data),
            'title' => $data['title'] ?? 'Untitled draft',
            'user_id' => $user->getAuthIdentifier(),
            'media' => $media,
            'cover' => $cover,
            'music' => $music,
            'proposed_at' => $slot ? $this->availableSlot($lockedClient, $slot) : null,
        ]);

        if ($recordVideo) {
            VideoUpload::recordVideos($item, $user, $media);
        }

        if ($slot !== null) {
            $this->publication->schedule($lockedClient, $item, $field);
        }

    }
}
