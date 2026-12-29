<?php

namespace App\Console\Commands;

use App\Services\ClientContentFiles;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SyncR2Media extends Command
{
    protected $signature = 'media:sync-r2
        {direction : Arah sinkronisasi: pull (R2 ke lokal) atau push (lokal ke R2)}
        {--prefix=client-content : Prefiks folder yang disinkronkan}
        {--force : Timpa file yang sudah ada di tujuan}
        {--dry-run : Simulasi tanpa menyalin file}';

    protected $description = 'Export (R2 -> lokal) atau import (lokal -> R2) media konten klien';

    public function handle(): int
    {
        $direction = (string) $this->argument('direction');
        if (! in_array($direction, ['pull', 'push'], true)) {
            $this->error('Arah tidak valid. Gunakan "pull" (R2 ke lokal) atau "push" (lokal ke R2).');

            return self::FAILURE;
        }

        $prefix = trim((string) $this->option('prefix'), '/');
        if ($prefix === '' || str_contains($prefix, '..')) {
            $this->error('Prefiks folder tidak valid.');

            return self::FAILURE;
        }

        if (! $this->hasR2Configuration()) {
            $this->error('Konfigurasi disk r2 belum lengkap (R2_KEY, R2_SECRET, R2_BUCKET, R2_ENDPOINT).');

            return self::FAILURE;
        }

        $sourceDiskName = $direction === 'pull' ? 'r2' : 'local';
        $targetDiskName = $direction === 'pull' ? 'local' : 'r2';
        $source = Storage::disk($sourceDiskName);
        $target = Storage::disk($targetDiskName);
        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');

        try {
            $files = $source->allFiles($prefix);
        } catch (Throwable $exception) {
            $this->error("Gagal membaca daftar file dari {$sourceDiskName}: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $copied = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($files as $path) {
            if ($this->isExcludedDraft($path)) {
                $skipped++;

                continue;
            }

            try {
                if (! $force && $target->exists($path)) {
                    $skipped++;

                    continue;
                }

                if ($dryRun) {
                    $this->line("[DRY-RUN] {$sourceDiskName}:{$path} -> {$targetDiskName}:{$path}");
                    $copied++;

                    continue;
                }

                $this->copyStream($source, $target, $path, $targetDiskName === 'r2');
                $this->line("Disalin: {$path}");
                $copied++;
            } catch (Throwable $exception) {
                $this->error("Gagal menyalin {$path}: {$exception->getMessage()}");
                $failed++;
            }
        }

        $mode = $dryRun ? ' (dry-run)' : '';
        $this->info("Selesai {$direction}{$mode}. Disalin: {$copied}, Dilewati: {$skipped}, Gagal: {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function hasR2Configuration(): bool
    {
        $config = config('filesystems.disks.r2');
        if (! is_array($config)) {
            return false;
        }

        foreach (['key', 'secret', 'bucket', 'endpoint'] as $field) {
            if (! is_string($config[$field] ?? null) || trim($config[$field]) === '') {
                return false;
            }
        }

        return true;
    }

    private function isExcludedDraft(string $path): bool
    {
        return str_contains('/'.$path.'/', '/bulk-drafts/');
    }

    private function copyStream(Filesystem $source, Filesystem $target, string $path, bool $isRemoteTarget): void
    {
        $stream = $source->readStream($path);
        if (! is_resource($stream)) {
            throw new \RuntimeException('Stream sumber tidak dapat dibaca.');
        }

        $options = [];
        if ($isRemoteTarget) {
            $mime = $this->guessMimeType($path);
            if ($mime !== null) {
                $options['ContentType'] = $mime;
            }
        }

        try {
            $written = $target->writeStream($path, $stream, $options);
            if (! $written) {
                throw new \RuntimeException('Gagal menulis stream ke tujuan.');
            }
        } finally {
            fclose($stream);
        }
    }

    private function guessMimeType(string $path): ?string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = array_search($extension, ClientContentFiles::EXTENSION_BY_MIME, true);

        return is_string($mime) ? $mime : null;
    }
}
