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
    public function render(ClientContentItem $item): void
    {
        $music = $item->music;
        $video = $item->musicVideo();
        if ($music === null || $video === null) {
            return;
        }

        $disk = Storage::disk('local');
        if ($disk->exists($video['path'])) {
            return;
        }

        $media = $item->media[0];
        if (! $disk->exists($media['path']) || ! $disk->exists($music['path'])) {
            throw new MetaPublicationException('The original media or music file is missing.');
        }

        $photo = $media['mime'] !== 'video/mp4';
        $temp = dirname($video['path']).'/render-'.Str::uuid().'.mp4';
        $command = [
            'ffmpeg', '-hide_banner', '-loglevel', 'error', '-nostdin',
            '-protocol_whitelist', 'file',
            ...($photo ? ['-f', 'image2', '-pattern_type', 'none', '-loop', '1', '-framerate', '30'] : ['-f', 'mov']),
            '-i', $disk->path($media['path']),
            '-protocol_whitelist', 'file', '-stream_loop', '-1',
            '-f', $music['mime'] === 'audio/mpeg' ? 'mp3' : 'wav',
            '-i', $disk->path($music['path']),
            '-map', '0:V:0', '-map', '1:a:0',
            ...($photo ? [
                '-filter_threads', '1',
                '-vf', 'scale=720:1280:force_original_aspect_ratio=decrease:force_divisible_by=2,pad=720:1280:(ow-iw)/2:(oh-ih)/2,setsar=1',
                '-c:v', 'libx264', '-preset', 'veryfast', '-threads', '2', '-pix_fmt', 'yuv420p', '-t', '15',
            ] : ['-c:v', 'copy']),
            '-c:a', 'aac', '-b:a', '128k', '-ar', '48000', '-ac', '2',
            '-shortest', '-movflags', '+faststart', '-use_editlist', '0',
            $disk->path($temp),
        ];

        try {
            $result = Process::timeout(18)->quietly()->run($command);
            if (! $result->successful() || ! $disk->exists($temp) || $disk->size($temp) === 0) {
                throw new MetaPublicationException('Could not add the music to the media. Check the files and the worker FFmpeg setup.');
            }

            $this->persistRenderedVideo($disk, $temp, $video['path']);
        } catch (ProcessTimedOutException) {
            throw new MetaPublicationException('Adding the music took too long. Try a smaller media file.');
        } finally {
            $disk->delete($temp);
        }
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

        if (! Storage::disk('local')->exists($path)) {
            throw new MetaPublicationException('Could not save the video with music.');
        }
    }
}
