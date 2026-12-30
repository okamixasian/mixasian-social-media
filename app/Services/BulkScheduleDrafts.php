<?php

namespace App\Services;

use App\Models\Client;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @phpstan-type Asset array{id: string, path: string, name: string, mime: string, size: int}
 * @phpstan-type Batch array{version: string, savedAt: string, defaults: array<string,mixed>, uploadFormat: string, items: list<array<string,mixed>>, files: list<Asset>}
 */
final class BulkScheduleDrafts
{
    public const ITEM_FIELDS = [
        'format', 'platforms', 'caption', 'link_label', 'media', 'cover',
        'music', 'slot', 'manualSlot', 'manualPlatforms',
    ];

    private function owned(Client $client, User $user): Builder
    {
        return DB::table('bulk_schedule_drafts')->where('client_id', $client->id)->where('user_id', $user->id);
    }

    /** @return Batch|null */
    public function find(Client $client, User $user): ?array
    {
        $record = $this->owned($client, $user)->first();
        if (! $record) {
            return null;
        }

        $batch = json_decode($record->batch, true, flags: JSON_THROW_ON_ERROR);

        $items = [];
        foreach ($batch['items'] as $item) {
            $items[] = Arr::only($item, self::ITEM_FIELDS);
        }

        return [
            'items' => $items,
            'defaults' => $batch['defaults'],
            'uploadFormat' => $batch['uploadFormat'],
            'files' => $batch['files'],
            'version' => $record->version,
            'savedAt' => CarbonImmutable::parse($record->updated_at)->toIso8601String(),
        ];
    }

    /** @param Batch $draft
     * @return array<string, mixed>
     */
    public function editor(Client $client, array $draft): array
    {
        $draft['files'] = array_map(fn ($file) => [
            ...Arr::only($file, ['id', 'name', 'mime', 'size']),
            'url' => route('clients.bulk-schedule.media', [$client, $file['id']], absolute: false),
        ], $draft['files']);

        return $draft;
    }

    /** @param Batch $draft
     * @return array<string, mixed>
     */
    public function summary(array $draft): array
    {
        return [
            'version' => $draft['version'],
            'count' => count($draft['items']),
            'range' => $draft['defaults']['range'],
            'time' => $draft['defaults']['time'],
            'savedAt' => $draft['savedAt'],
        ];
    }

    /** @param Asset $asset */
    public function available(array $asset): bool
    {
        $disk = Storage::disk('local');

        return $disk->exists($asset['path']) && $disk->size($asset['path']) === $asset['size'];
    }

    public function stale(): never
    {
        throw ValidationException::withMessages(['batch' => 'This draft was changed, scheduled, or deleted. Check Bulk Drafts in Content.']);
    }

    /** @param list<string> $references
     * @param  list<UploadedFile>  $uploads
     * @return list<UploadedFile>
     */
    public function resolve(Client $client, User $user, ?string $version, array $references, array $uploads): array
    {
        $draft = $version ? $this->find($client, $user) : null;
        if ($version !== null && ($draft['version'] ?? null) !== $version) {
            $this->stale();
        }
        $available = array_column($draft['files'] ?? [], null, 'id');
        $files = [];
        $index = 0;
        foreach ($references as $id) {
            if ($id === 'new') {
                $files[] = $uploads[$index++] ?? throw ValidationException::withMessages(['uploads' => 'Unggahan tidak ditemukan. Pilih ulang file.']);

                continue;
            }
            $asset = $available[$id] ?? null;
            if (! $asset || ! $this->available($asset)) {
                throw ValidationException::withMessages(['batch' => 'Media draf tidak tersedia. Buka kembali draf dan ganti file.']);
            }
            unset($available[$id]);
            // Only server-owned private paths can be revalidated as local files.
            $files[] = new UploadedFile(Storage::disk('local')->path($asset['path']), $asset['name'], $asset['mime'], null, true);
        }
        if ($index !== count($uploads)) {
            throw ValidationException::withMessages(['uploads' => 'Periksa file pilihan dan coba lagi.']);
        }

        return $files;
    }

    /** @param array<string,mixed> $data */
    public function save(Client $client, User $user, array $data): void
    {
        $newPaths = [];
        try {
            DB::transaction(function () use ($client, $user, $data, &$newPaths): void {
                Client::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();
                $previous = $this->find($client, $user);
                if (($data['draft_version'] ?? null) !== ($previous['version'] ?? null)) {
                    $this->stale();
                }

                $existing = array_column($previous['files'] ?? [], null, 'id');
                $files = [];
                $index = 0;
                $directory = $client->contentStorageDirectory().'/bulk-drafts/'.$user->id;
                foreach ($data['references'] as $id) {
                    if ($id !== 'new') {
                        $files[] = $existing[$id];
                        unset($existing[$id]);

                        continue;
                    }
                    $upload = $data['uploads'][$index++];
                    $path = Storage::disk('local')->putFileAs($directory, $upload, (string) Str::uuid());
                    if (! $path) {
                        throw ValidationException::withMessages(['uploads' => 'Media draf gagal disimpan.']);
                    }
                    $asset = ['path' => $path, 'mime' => $upload->getMimeType()];
                    $newPaths[] = $asset['path'];
                    if (Storage::disk('local')->size($asset['path']) !== $upload->getSize()) {
                        throw ValidationException::withMessages(['uploads' => 'File gagal disimpan. Coba lagi.']);
                    }
                    // Keep the extension for validation when the original name exceeds the content display limit.
                    $files[] = [...$asset, 'name' => $upload->getClientOriginalName(), 'id' => (string) Str::uuid(), 'size' => $upload->getSize()];
                }

                $batch = [
                    'defaults' => $data['defaults'],
                    'uploadFormat' => $data['upload_format'],
                    'items' => $data['items'],
                    'files' => $files,
                ];
                $values = [
                    'version' => (string) Str::uuid(),
                    'batch' => json_encode($batch, JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ];
                if ($previous) {
                    $this->owned($client, $user)->update($values);
                } else {
                    DB::table('bulk_schedule_drafts')->insert([
                        ...$values, 'client_id' => $client->id, 'user_id' => $user->id, 'created_at' => now(),
                    ]);
                }
                $this->cleanupAfterCommit(array_column($existing, 'path'));
            });
        } catch (Throwable $e) {
            $this->cleanup($newPaths);
            throw $e;
        }
    }

    public function delete(Client $client, User $user, string $version): void
    {
        DB::transaction(function () use ($client, $user, $version): void {
            $locked = Client::query()->visibleTo($user)->whereKey($client->id)->lockForUpdate()->firstOrFail();
            if (! $locked->is_active) {
                throw ValidationException::withMessages(['batch' => 'Activate this client before deleting a bulk draft.']);
            }

            $this->consume($locked, $user, $version);
        });
    }

    // Both scheduling and deletion hold the client lock until the transaction commits.
    public function consume(Client $client, User $user, string $version): void
    {
        $draft = $this->find($client, $user);
        if (! $draft || $draft['version'] !== $version) {
            $this->stale();
        }

        $directory = $client->contentStorageDirectory().'/bulk-drafts/'.$user->id;
        $paths = array_column($draft['files'], 'path');
        foreach ($paths as $path) {
            if (dirname($path) !== $directory || str_contains($path, '\\') || in_array(basename($path), ['.', '..'], true)) {
                throw ValidationException::withMessages(['batch' => 'Could not verify draft file ownership. The draft was kept.']);
            }
        }

        if ($this->owned($client, $user)->where('version', $version)->delete() !== 1) {
            $this->stale();
        }

        $this->cleanupAfterCommit($paths);
    }

    /** @return list<string> */
    public function pathsForOwner(User $user): array
    {
        $paths = [];
        foreach (DB::table('bulk_schedule_drafts')->where('user_id', $user->id)->pluck('batch') as $batch) {
            foreach (json_decode($batch, true, flags: JSON_THROW_ON_ERROR)['files'] as $asset) {
                $paths[] = $asset['path'];
            }
        }

        return $paths;
    }

    /** @param list<string> $paths */
    public function cleanupAfterCommit(array $paths): void
    {
        DB::afterCommit(fn () => $this->cleanup($paths));
    }

    /** @param list<string> $paths */
    private function cleanup(array $paths): void
    {
        try {
            if ($paths && ! Storage::disk('local')->delete($paths)) {
                logger()->warning('Could not remove unused bulk draft files.');
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
