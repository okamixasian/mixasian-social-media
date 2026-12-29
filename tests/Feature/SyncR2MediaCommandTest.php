<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SyncR2MediaCommandTest extends TestCase
{
    private function configureFakeDisks(): void
    {
        Storage::fake('local');
        Storage::fake('r2');
        config([
            'filesystems.disks.r2' => [
                'driver' => 's3',
                'key' => 'test-key',
                'secret' => 'test-secret',
                'region' => 'auto',
                'bucket' => 'mixasian-test',
                'url' => 'https://media.mixasian.test',
                'endpoint' => 'https://account.r2.cloudflarestorage.com',
                'use_path_style_endpoint' => true,
            ],
        ]);
    }

    public function test_pull_exports_r2_files_to_local_and_skips_bulk_drafts(): void
    {
        $this->configureFakeDisks();
        Storage::disk('r2')->put('client-content/1/post/photo.jpg', 'remote-image');
        Storage::disk('r2')->put('client-content/1/bulk-drafts/temp.jpg', 'private-draft');

        $this->artisan('media:sync-r2', ['direction' => 'pull'])
            ->expectsOutputToContain('Disalin: 1, Dilewati: 1, Gagal: 0')
            ->assertSuccessful();

        Storage::disk('local')->assertExists('client-content/1/post/photo.jpg');
        $this->assertSame('remote-image', Storage::disk('local')->get('client-content/1/post/photo.jpg'));
        Storage::disk('local')->assertMissing('client-content/1/bulk-drafts/temp.jpg');
    }

    public function test_push_imports_local_files_to_r2_and_skips_existing_unless_forced(): void
    {
        $this->configureFakeDisks();
        Storage::disk('local')->put('client-content/2/post/video.mp4', 'local-v2');
        Storage::disk('local')->put('client-content/2/bulk-drafts/draft.jpg', 'private-draft');
        Storage::disk('r2')->put('client-content/2/post/video.mp4', 'remote-v1');

        $this->artisan('media:sync-r2', ['direction' => 'push'])
            ->expectsOutputToContain('Disalin: 0, Dilewati: 2, Gagal: 0')
            ->assertSuccessful();

        $this->assertSame('remote-v1', Storage::disk('r2')->get('client-content/2/post/video.mp4'));
        Storage::disk('r2')->assertMissing('client-content/2/bulk-drafts/draft.jpg');

        $this->artisan('media:sync-r2', ['direction' => 'push', '--force' => true])
            ->expectsOutputToContain('Disalin: 1, Dilewati: 1, Gagal: 0')
            ->assertSuccessful();

        $this->assertSame('local-v2', Storage::disk('r2')->get('client-content/2/post/video.mp4'));
    }

    public function test_dry_run_does_not_copy_files(): void
    {
        $this->configureFakeDisks();
        Storage::disk('r2')->put('client-content/1/post/photo.jpg', 'remote-image');

        $this->artisan('media:sync-r2', ['direction' => 'pull', '--dry-run' => true])
            ->expectsOutputToContain('[DRY-RUN]')
            ->expectsOutputToContain('Selesai pull (dry-run). Disalin: 1, Dilewati: 0, Gagal: 0')
            ->assertSuccessful();

        Storage::disk('local')->assertMissing('client-content/1/post/photo.jpg');
    }

    public function test_rejects_invalid_direction_prefix_or_missing_r2_config(): void
    {
        $this->configureFakeDisks();

        $this->artisan('media:sync-r2', ['direction' => 'invalid'])
            ->expectsOutputToContain('Arah tidak valid')
            ->assertFailed();

        $this->artisan('media:sync-r2', ['direction' => 'pull', '--prefix' => '../secret'])
            ->expectsOutputToContain('Prefiks folder tidak valid')
            ->assertFailed();

        config(['filesystems.disks.r2.endpoint' => '']);
        $this->artisan('media:sync-r2', ['direction' => 'pull'])
            ->expectsOutputToContain('Konfigurasi disk r2 belum lengkap')
            ->assertFailed();
    }
}
