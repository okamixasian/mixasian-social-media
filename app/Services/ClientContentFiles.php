<?php

namespace App\Services;

use App\Http\Requests\StoreClientContentRequest;
use App\Models\Client;
use App\Models\ClientContentItem;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ClientContentFiles
{
    public const EXTENSION_BY_MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'video/mp4' => 'mp4',
        'audio/mpeg' => 'mp3',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
        'audio/wave' => 'wav',
        'audio/vnd.wave' => 'wav',
    ];

    public function diskName(): string
    {
        return (string) config('filesystems.media_disk', 'local');
    }

    public function disk(): Filesystem
    {
        return Storage::disk($this->diskName());
    }

    public function isRemote(): bool
    {
        return config("filesystems.disks.{$this->diskName()}.driver") === 's3';
    }

    public function usesDirectUploads(): bool
    {
        return $this->isRemote();
    }

    public function baseUrl(): ?string
    {
        $configured = config("filesystems.disks.{$this->diskName()}.url");

        return is_string($configured) && $configured !== '' ? rtrim($configured, '/') : null;
    }

    /** @return array{path: string, name: string, mime: string} */
    public function store(File|UploadedFile $file, string $directory): array
    {
        $path = $this->disk()->putFile($directory, $file);
        if ($path === false) {
            throw new RuntimeException('Unable to save the uploaded content.');
        }

        return [
            'path' => $path,
            'name' => Str::limit($file instanceof UploadedFile ? $file->getClientOriginalName() : $file->getFilename(), 180, ''),
            'mime' => $file->getMimeType() ?? 'application/octet-stream',
        ];
    }

    public function publicUrl(string $path): ?string
    {
        if (! $this->isRemote()) {
            return null;
        }

        $base = $this->baseUrl();
        if ($base === null) {
            return null;
        }

        $encodedPath = implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));

        return $base.'/'.$encodedPath;
    }

    /**
     * @return array{path: string, name: string, mime: string, size: int, upload_url: string, headers: array{Content-Type: string}}
     */
    public function presignUpload(Client $client, string $directory, string $name, string $mime, int $size): array
    {
        $extension = self::EXTENSION_BY_MIME[$mime] ?? null;
        if ($extension === null) {
            throw ValidationException::withMessages(['media' => 'Unsupported media format.']);
        }

        $prefix = $client->contentStorageDirectory().'/';
        $normalizedDir = trim($directory, '/').'/';
        if (! str_starts_with($normalizedDir, $prefix) || str_contains($normalizedDir, '..') || str_contains($normalizedDir, '\\')) {
            throw ValidationException::withMessages(['media' => 'Invalid upload destination.']);
        }

        $path = $normalizedDir.Str::uuid().'.'.$extension;
        $presigned = $this->presignPutObject($path, $mime, $size);

        return [
            'path' => $path,
            'name' => Str::limit($name, 180, ''),
            'mime' => $mime,
            'size' => $size,
            'upload_url' => $presigned['upload_url'],
            'headers' => $presigned['headers'],
        ];
    }

    /**
     * @return array{upload_url: string, headers: array{Content-Type: string}}
     */
    public function presignPutObject(string $path, string $mime, ?int $contentLength = null): array
    {
        $adapter = $this->disk();
        if (! $adapter instanceof AwsS3V3Adapter) {
            throw new RuntimeException('Direct uploads require an S3-compatible media disk.');
        }

        $bucket = (string) config("filesystems.disks.{$this->diskName()}.bucket");
        if ($bucket === '') {
            throw new RuntimeException('The media bucket is not configured.');
        }

        $params = [
            'Bucket' => $bucket,
            'Key' => $path,
            'ContentType' => $mime,
        ];
        if ($contentLength !== null) {
            if ($contentLength <= 0 || $contentLength > StoreClientContentRequest::MAX_VIDEO_BYTES) {
                throw ValidationException::withMessages(['media' => 'The upload size exceeds the allowed limit.']);
            }
            $params['ContentLength'] = $contentLength;
        }

        $clientInstance = $adapter->getClient();
        $command = $clientInstance->getCommand('PutObject', $params);
        $presigned = $clientInstance->createPresignedRequest($command, '+10 minutes');

        return [
            'upload_url' => (string) $presigned->getUri(),
            'headers' => ['Content-Type' => $mime],
        ];
    }

    public function registerPresignedUpload(Client $client, int $userId, string $path): void
    {
        Cache::put(
            $this->presignedUploadCacheKey($client, $path),
            ['user_id' => $userId],
            now()->addMinutes(30),
        );
    }

    public function isPresignedFor(Client $client, int $userId, string $path): bool
    {
        if (! $this->isValidClientPath($client, $path)) {
            return false;
        }

        $record = Cache::get($this->presignedUploadCacheKey($client, $path));

        return is_array($record) && ($record['user_id'] ?? null) === $userId;
    }

    public function forgetPresignedUpload(Client $client, string $path): void
    {
        Cache::forget($this->presignedUploadCacheKey($client, $path));
    }

    public function isValidClientPath(Client $client, string $path): bool
    {
        $prefix = $client->contentStorageDirectory().'/';

        return str_starts_with($path, $prefix)
            && ! str_contains($path, '..')
            && ! str_contains($path, '\\');
    }

    private function presignedUploadCacheKey(Client $client, string $path): string
    {
        return 'media.presign.'.$client->id.'.'.hash('sha256', $path);
    }

    /**
     * @param  array{path: string, name: string, mime: string, size: int}  $meta
     * @param  list<string>  $allowedMimes
     * @return array{path: string, name: string, mime: string}
     */
    public function verifyUploaded(Client $client, array $meta, array $allowedMimes, int $maxBytes, string $errorField): array
    {
        $path = $meta['path'];

        if (! $this->isValidClientPath($client, $path)) {
            throw ValidationException::withMessages([$errorField => 'The uploaded file path is invalid.']);
        }

        $disk = $this->disk();
        if (! $disk->exists($path)) {
            throw ValidationException::withMessages([$errorField => 'The uploaded file could not be found in storage. Please try uploading again.']);
        }

        $actualSize = $disk->size($path);
        if ($actualSize <= 0 || $actualSize > $maxBytes) {
            throw ValidationException::withMessages([$errorField => 'The uploaded file exceeds the allowed size limit.']);
        }

        $actualMime = $disk->mimeType($path) ?: $meta['mime'];
        if (! in_array($actualMime, $allowedMimes, true)) {
            throw ValidationException::withMessages([$errorField => 'The uploaded file format is not supported.']);
        }

        $expectedExtension = self::EXTENSION_BY_MIME[$actualMime] ?? null;
        $actualExtension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($expectedExtension === null || ($actualExtension !== $expectedExtension && ! ($expectedExtension === 'jpg' && $actualExtension === 'jpeg'))) {
            throw ValidationException::withMessages([$errorField => 'The uploaded file extension does not match its format.']);
        }

        return [
            'path' => $path,
            'name' => Str::limit($meta['name'], 180, ''),
            'mime' => $actualMime,
        ];
    }

    /** @param list<string> $paths */
    public function removeUnused(Client $client, array $paths, bool $includingBulkDrafts = false): int
    {
        $failed = 0;
        if ($paths === []) {
            return 0;
        }
        $paths = array_fill_keys($paths, true);
        // Match both escaped and unescaped JSON slashes. Only exact paths below protect files.
        $pattern = '%'.str_replace('/', '%/', $client->contentStorageDirectory().'/').'%';
        try {
            $references = ClientContentItem::query()->select(['id', 'media', 'cover', 'music'])
                ->where(function ($query) use ($pattern): void {
                    foreach (['media', 'cover', 'music'] as $key) {
                        $query->orWhere($key, 'like', $pattern);
                    }
                });
            foreach ($references->lazyById(200) as $remaining) {
                foreach (array_filter([...$remaining->media, $remaining->cover, $remaining->music, $remaining->musicVideo()]) as $file) {
                    unset($paths[$file['path']]);
                }
            }
        } catch (Throwable $exception) {
            Log::warning('Unable to verify remaining client media references. Files retained.', [
                'client_id' => $client->id, 'exception_type' => $exception::class, 'count' => count($paths),
            ]);

            return count($paths);
        }

        $bulkPrefix = $client->contentStorageDirectory().'/bulk-drafts/';
        foreach (array_keys($paths) as $path) {
            try {
                $isBulkDraft = str_starts_with($path, $bulkPrefix);
                if (str_starts_with($path, $client->contentStorageDirectory().'/')
                    && ($includingBulkDrafts || ! $isBulkDraft)
                    && ! str_contains($path, '..') && ! str_contains($path, '\\')
                    && ($isBulkDraft ? Storage::disk('local')->delete($path) : $this->disk()->delete($path))) {
                    continue;
                }
            } catch (Throwable $exception) {
                Log::warning('Client storage unavailable.', ['client_id' => $client->id, 'exception_type' => $exception::class]);
            }
            $failed++;
            Log::warning('Client content file cleanup failed.', ['client_id' => $client->id, 'file_reference' => hash('sha256', $path)]);
        }

        return $failed;
    }

    /** @param list<string> $paths */
    public function delete(array $paths): void
    {
        $paths = array_values(array_filter($paths, fn (string $path): bool => $path !== ''));
        if ($paths === []) {
            return;
        }

        $this->disk()->delete($paths);
    }

    public function deleteDirectory(string $directory): void
    {
        if ($directory === '') {
            return;
        }

        $this->disk()->deleteDirectory($directory);
    }
}
