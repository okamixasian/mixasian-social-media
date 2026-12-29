<?php

namespace App\Services;

use App\Models\Client;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ScheduleContentBatch
{
    public function __construct(private CreateClientContent $creator, private ClientContentFiles $files, private BulkScheduleDrafts $drafts) {}

    /** @param non-empty-list<array<string,mixed>> $items */
    public function save(Client $client, User $user, array $items, ?string $destination, ?string $draftVersion = null): CarbonImmutable
    {
        $directory = $client->contentStorageDirectory().'/'.Str::uuid();
        $prepared = $paths = $slots = $seen = [];
        try {
            foreach ($items as $index => $data) {
                foreach (array_filter([...($data['remote_media'] ?? []), $data['remote_cover'] ?? null, $data['remote_music'] ?? null]) as $asset) {
                    if (! str_starts_with($asset['path'], $client->contentStorageDirectory().'/bulk-')) {
                        throw ValidationException::withMessages(["items.$index.media" => 'Unggahan bukan milik jadwal massal ini.']);
                    }
                }
                $slots[] = $this->creator->parseSlot($data['slot']);
                try {
                    [$media, $cover, $music] = $this->creator->prepare($client, $user->id, $data, "$directory/$index");
                } catch (ValidationException $error) {
                    throw $this->indexed($index, $error);
                }
                if (! $media) {
                    throw ValidationException::withMessages(["items.$index.media" => 'Tambahkan media.']);
                }
                $source = $data['media'][0] ?? $data['remote_media'][0]['path'];
                $key = is_object($source) ? spl_object_id($source) : $source;
                $record = ! isset($seen[$key]);
                $seen[$key] = true;
                if (isset($data['remote_media'])) {
                    $copies = [];
                    foreach ($media as $asset) {
                        $copies[] = $this->independentAsset($asset, $paths, $directory);
                    }
                    $media = $copies;
                    if ($cover) {
                        $cover = $this->independentAsset($cover, $paths, $directory);
                    }
                    if ($music) {
                        $music = $this->independentAsset($music, $paths, $directory);
                    }
                }
                $prepared[] = [$media, $cover, $music, $record];
            }

            DB::transaction(function () use ($client, $user, $items, $destination, $slots, $prepared, $paths, $draftVersion): void {
                $locked = Client::query()->lockForUpdate()->findOrFail($client->id);
                $this->creator->validateAvailableClient($locked);
                $connection = $locked->metaConnection()->lockForUpdate()->first();
                $locked->setRelation('metaConnection', $connection);
                if ($destination !== null && $destination !== $connection?->profilePictureIdentity()) {
                    throw ValidationException::withMessages(['batch' => 'Akun Meta berubah. Muat ulang jadwal.']);
                }
                foreach ($paths as $path => $_) {
                    if (! $this->files->isPresignedFor($client, $user->id, $path)) {
                        throw ValidationException::withMessages(['batch' => 'Unggahan sudah digunakan atau kedaluwarsa.']);
                    }
                }
                $errors = [];
                foreach ($items as $index => $data) {
                    [$media, $cover, $music, $record] = $prepared[$index];
                    try {
                        $this->creator->insert($locked, $user, $data, $slots[$index], $media, $cover, $music, $record, 'publication');
                    } catch (ValidationException $error) {
                        $errors += $this->indexed($index, $error)->errors();
                    }
                }
                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }
                if ($draftVersion !== null) {
                    $this->drafts->consume($locked, $user, $draftVersion);
                }
                foreach ($paths as $path => $_) {
                    $this->files->forgetPresignedUpload($client, $path);
                }
            });
        } catch (Throwable $error) {
            if ($this->files->usesDirectUploads()) {
                $uploads = [];
                foreach ($items as $row) {
                    foreach (array_filter([...($row['remote_media'] ?? []), $row['remote_cover'] ?? null, $row['remote_music'] ?? null]) as $asset) {
                        $uploads[] = $asset['path'];
                    }
                }
                $this->release($client, $user, $uploads);
            }
            $this->files->deleteDirectory($directory);
            throw $error;
        }

        return $slots[0];
    }

    /**
     * @param  array{path:string,name:string,mime:string}  $asset
     * @param  array<string,bool>  $paths
     * @return array{path:string,name:string,mime:string}
     */
    private function independentAsset(array $asset, array &$paths, string $directory): array
    {
        $path = $asset['path'];
        if (! isset($paths[$path])) {
            $paths[$path] = true;

            return $asset;
        }
        $copy = $directory.'/'.Str::uuid().'.'.pathinfo($path, PATHINFO_EXTENSION);
        if (! $this->files->disk()->copy($path, $copy)) {
            throw new RuntimeException('Gagal menyalin media jadwal massal.');
        }

        return [...$asset, 'path' => $copy];
    }

    /** @param list<string> $paths */
    public function release(Client $client, User $user, array $paths): void
    {
        if (! $this->files->usesDirectUploads() || ! $paths) {
            return;
        }
        $unused = DB::transaction(function () use ($client, $user, $paths): array {
            Client::query()->lockForUpdate()->findOrFail($client->id);
            $unused = [];
            foreach (array_unique($paths) as $path) {
                if (str_starts_with($path, $client->contentStorageDirectory().'/bulk-') && $this->files->isPresignedFor($client, $user->id, $path)) {
                    $this->files->forgetPresignedUpload($client, $path);
                    $unused[] = $path;
                }
            }

            return $unused;
        });
        $this->files->delete($unused);
    }

    private function indexed(int $index, ValidationException $error): ValidationException
    {
        $messages = [];
        foreach ($error->errors() as $field => $errors) {
            $messages["items.$index.$field"] = $errors;
        }

        return ValidationException::withMessages($messages);
    }
}
