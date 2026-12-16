<?php

namespace App\Services;

use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ClientContentFiles
{
    /** @return array{path: string, name: string, mime: string} */
    public function store(File|UploadedFile $file, string $directory): array
    {
        $path = Storage::disk('local')->putFile($directory, $file);
        if ($path === false) {
            throw new RuntimeException('Unable to save the uploaded content.');
        }

        return [
            'path' => $path,
            'name' => Str::limit($file instanceof UploadedFile ? $file->getClientOriginalName() : $file->getFilename(), 180, ''),
            'mime' => $file->getMimeType() ?? 'application/octet-stream',
        ];
    }
}
