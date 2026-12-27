<?php

namespace App\Services;

use App\Models\ClientContentItem;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MusicVideoRenderer
{
    public function __construct(private ClientContentFiles $files) {}

    public function render(ClientContentItem $item): void
    {
        $music = $item->music;
        $video = $item->musicVideo();
        if ($music === null || $video === null) {
            return;
        }

        if ($item->music_rendered_at !== null) {
            return;
        }

        $disk = $this->files->disk();
        if ($disk->exists($video['path'])) {
            $item->forceFill(['music_rendered_at' => now()])->save();

            return;
        }

        if (! $this->canRunProcesses()) {
            throw new MetaPublicationException('Adding music requires FFmpeg (proc_open), which is disabled on this server.');
        }

        $media = $item->media[0];
        if (! $disk->exists($media['path']) || ! $disk->exists($music['path'])) {
            throw new MetaPublicationException('The original media or music file is missing.');
        }

        $photo = $media['mime'] !== 'video/mp4';

        if ($this->files->isRemote()) {
            $this->renderRemote($disk, $media, $music, $video['path'], $photo);
            $item->forceFill(['music_rendered_at' => now()])->save();

            return;
        }

        $temp = dirname($video['path']).'/render-'.Str::uuid().'.mp4';
        $command = $this->command($disk->path($media['path']), $disk->path($music['path']), $disk->path($temp), $music['mime'], $photo);

        try {
            $result = Process::timeout(18)->quietly()->run($command);
            if (! $result->successful() || ! $disk->exists($temp) || $disk->size($temp) === 0) {
                throw new MetaPublicationException('Could not add the music to the media. Check the files and the worker FFmpeg setup.');
            }

            $this->persistRenderedVideo($disk, $temp, $video['path']);
            $item->forceFill(['music_rendered_at' => now()])->save();
        } catch (ProcessTimedOutException) {
            throw new MetaPublicationException('Adding the music took too long. Try a smaller media file.');
        } finally {
            $disk->delete($temp);
        }
    }

    /**
     * @param  array{path: string, name: string, mime: string}  $media
     * @param  array{path: string, name: string, mime: string}  $music
     */
    private function renderRemote(Filesystem $disk, array $media, array $music, string $targetPath, bool $photo): void
    {
        $tempDir = sys_get_temp_dir().'/mixasian-render-'.Str::uuid();
        if (! mkdir($tempDir, 0700, true) && ! is_dir($tempDir)) {
            throw new MetaPublicationException('Could not create a temporary directory for music rendering.');
        }

        $mediaExt = $photo ? (pathinfo($media['path'], PATHINFO_EXTENSION) ?: 'jpg') : 'mp4';
        $musicExt = $music['mime'] === 'audio/mpeg' ? 'mp3' : 'wav';
        $localMedia = $tempDir.'/media.'.$mediaExt;
        $localMusic = $tempDir.'/music.'.$musicExt;
        $localOutput = $tempDir.'/output.mp4';

        try {
            $this->downloadToLocal($disk, $media['path'], $localMedia);
            $this->downloadToLocal($disk, $music['path'], $localMusic);

            $result = Process::timeout(18)->quietly()->run(
                $this->command($localMedia, $localMusic, $localOutput, $music['mime'], $photo),
            );
            if (! $result->successful() || ! is_file($localOutput) || filesize($localOutput) === 0) {
                throw new MetaPublicationException('Could not add the music to the media. Check the files and the worker FFmpeg setup.');
            }

            $stream = fopen($localOutput, 'rb');
            if ($stream === false) {
                throw new MetaPublicationException('Could not read the rendered video with music.');
            }

            try {
                if (! $disk->put($targetPath, $stream, ['ContentType' => 'video/mp4'])) {
                    throw new MetaPublicationException('Could not save the video with music.');
                }
            } finally {
                fclose($stream);
            }
        } catch (ProcessTimedOutException) {
            throw new MetaPublicationException('Adding the music took too long. Try a smaller media file.');
        } finally {
            foreach ([$localMedia, $localMusic, $localOutput] as $tempFile) {
                if (is_file($tempFile)) {
                    @unlink($tempFile);
                }
            }
            if (is_dir($tempDir)) {
                @rmdir($tempDir);
            }
        }
    }

    private function downloadToLocal(Filesystem $disk, string $remotePath, string $localPath): void
    {
        $source = $disk->readStream($remotePath);
        if (! is_resource($source)) {
            throw new MetaPublicationException('The original media or music file is missing.');
        }

        $target = fopen($localPath, 'wb');
        if ($target === false) {
            fclose($source);
            throw new MetaPublicationException('Could not prepare temporary media for rendering.');
        }

        try {
            if (stream_copy_to_stream($source, $target) === false) {
                throw new MetaPublicationException('Could not download the media for music rendering.');
            }
        } finally {
            fclose($source);
            fclose($target);
        }
    }

    /** @return list<string> */
    private function command(string $mediaPath, string $musicPath, string $outputPath, string $musicMime, bool $photo): array
    {
        return [
            'ffmpeg', '-hide_banner', '-loglevel', 'error', '-nostdin',
            '-protocol_whitelist', 'file',
            ...($photo ? ['-f', 'image2', '-pattern_type', 'none', '-loop', '1', '-framerate', '30'] : ['-f', 'mov']),
            '-i', $mediaPath,
            '-protocol_whitelist', 'file', '-stream_loop', '-1',
            '-f', $musicMime === 'audio/mpeg' ? 'mp3' : 'wav',
            '-i', $musicPath,
            '-map', '0:V:0', '-map', '1:a:0',
            ...($photo ? [
                '-filter_threads', '1',
                '-vf', 'scale=720:1280:force_original_aspect_ratio=decrease:force_divisible_by=2,pad=720:1280:(ow-iw)/2:(oh-ih)/2,setsar=1',
                '-c:v', 'libx264', '-preset', 'veryfast', '-threads', '2', '-pix_fmt', 'yuv420p', '-t', '15',
            ] : ['-c:v', 'copy']),
            '-c:a', 'aac', '-b:a', '128k', '-ar', '48000', '-ac', '2',
            '-shortest', '-movflags', '+faststart', '-use_editlist', '0',
            $outputPath,
        ];
    }

    public function canRunProcesses(): bool
    {
        if (! function_exists('proc_open')) {
            return false;
        }

        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return ! in_array('proc_open', $disabled, true);
    }

    private function persistRenderedVideo(Filesystem $disk, string $temp, string $path): void
    {
        if ($disk->exists($path)) {
            return;
        }

        if ($disk->move($temp, $path)) {
            return;
        }

        clearstatcache(true, $disk->path($path));

        if (! Storage::disk($this->files->diskName())->exists($path)) {
            throw new MetaPublicationException('Could not save the video with music.');
        }
    }
}
