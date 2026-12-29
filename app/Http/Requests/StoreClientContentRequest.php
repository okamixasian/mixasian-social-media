<?php

namespace App\Http\Requests;

use App\Models\ClientContentItem;
use App\Services\ClientContentFiles;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class StoreClientContentRequest extends FormRequest
{
    public const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public const AUDIO_MIMES = ['audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave'];

    public const VIDEO_MIMES = ['video/mp4'];

    public const MAX_IMAGE_BYTES = 8 * 1024 * 1024;

    public const MAX_AUDIO_BYTES = 8 * 1024 * 1024;

    public const MAX_VIDEO_BYTES = 48 * 1024 * 1024;

    public const MAX_TOTAL_BYTES = 48 * 1024 * 1024;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $existing = $this->route('contentItem');
        $format = $this->input('format');
        $hasRemoteMedia = $this->filled('remote_media');
        $requiresMedia = ! $existing instanceof ClientContentItem || $existing->format !== $format;
        $captionDraft = ! $existing instanceof ClientContentItem
            && $this->boolean('save_incomplete')
            && ! $this->filled('slot')
            && in_array($format, ['feed', 'reels'], true)
            && $this->filled('caption');
        $isFeed = $format === 'feed';
        $allowRemote = app(ClientContentFiles::class)->usesDirectUploads();

        $mediaCountRule = $captionDraft ? 'max:'.($isFeed ? '10' : '1') : ($isFeed ? 'between:1,10' : 'size:1');

        return [
            'title' => [$captionDraft ? 'nullable' : 'required', 'string', 'max:120'],
            'format' => ['required', 'in:feed,reels,story'],
            'platforms' => ['required', 'array', 'list', 'max:2'],
            'platforms.*' => ['required', 'distinct', 'in:facebook,instagram'],
            'caption' => ['exclude_if:format,story', 'nullable', 'string', 'max:2200'],
            'link_label' => ['exclude_unless:format,story', 'nullable', 'string', 'max:120'],
            'expected_status' => ['sometimes', 'in:draft,scheduled'],
            'slot' => ['nullable', 'date_format:Y-m-d H:i'],
            'save_incomplete' => ['sometimes', 'boolean'],
            'media' => [
                $requiresMedia && ! $captionDraft && ! $hasRemoteMedia ? 'required' : 'sometimes',
                'array',
                'list',
                $mediaCountRule,
            ],
            'remote_media' => [
                $allowRemote ? 'sometimes' : 'prohibited',
                'array',
                'list',
                $mediaCountRule,
            ],
            'remote_media.*' => ['required', 'array'],
            'remote_media.*.path' => ['required', 'string', 'max:512'],
            'remote_media.*.name' => ['required', 'string', 'max:255'],
            'remote_media.*.mime' => ['required', 'string', 'in:'.implode(',', self::allowedMediaMimes($format))],
            'remote_media.*.size' => ['required', 'integer', 'min:1', 'max:'.($isFeed ? self::MAX_IMAGE_BYTES : self::MAX_VIDEO_BYTES)],
            'remove_cover' => ['sometimes', 'boolean'],
            'remove_music' => ['sometimes', 'boolean'],
            'remove_media_indexes' => ['sometimes', 'array', 'list'],
            'remove_media_indexes.*' => ['required', 'integer', 'distinct', 'min:0'],
            'music' => ['exclude_if:format,feed', 'nullable', 'file', 'extensions:mp3,wav', 'mimetypes:'.implode(',', self::AUDIO_MIMES), 'max:8192'],
            'remote_music' => [$allowRemote ? 'exclude_if:format,feed' : 'prohibited', 'nullable', 'array'],
            'remote_music.path' => ['required_with:remote_music', 'string', 'max:512'],
            'remote_music.name' => ['required_with:remote_music', 'string', 'max:255'],
            'remote_music.mime' => ['required_with:remote_music', 'string', 'in:'.implode(',', self::AUDIO_MIMES)],
            'remote_music.size' => ['required_with:remote_music', 'integer', 'min:1', 'max:'.self::MAX_AUDIO_BYTES],
            'media.*' => self::mediaRules($format),
            'cover' => ['exclude_unless:format,reels', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:8192'],
            'remote_cover' => [$allowRemote ? 'exclude_unless:format,reels' : 'prohibited', 'nullable', 'array'],
            'remote_cover.path' => ['required_with:remote_cover', 'string', 'max:512'],
            'remote_cover.name' => ['required_with:remote_cover', 'string', 'max:255'],
            'remote_cover.mime' => ['required_with:remote_cover', 'string', 'in:'.implode(',', self::IMAGE_MIMES)],
            'remote_cover.size' => ['required_with:remote_cover', 'integer', 'min:1', 'max:'.self::MAX_IMAGE_BYTES],
        ];
    }

    /** @return list<string> */
    public static function allowedMediaMimes(mixed $format): array
    {
        return match ($format) {
            'reels' => self::VIDEO_MIMES,
            'story' => [...self::IMAGE_MIMES, ...self::VIDEO_MIMES],
            default => self::IMAGE_MIMES,
        };
    }

    public static function maxBytesForMime(string $mime): int
    {
        return match (true) {
            str_starts_with($mime, 'video/') => self::MAX_VIDEO_BYTES,
            str_starts_with($mime, 'audio/') => self::MAX_AUDIO_BYTES,
            default => self::MAX_IMAGE_BYTES,
        };
    }

    /** @return list<string> */
    public static function mediaRules(mixed $format): array
    {
        return match ($format) {
            'reels' => ['required', 'file', 'mimetypes:video/mp4', 'extensions:mp4', 'max:49152'],
            'story' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4', 'extensions:jpg,jpeg,png,webp,mp4', 'max:49152'],
            default => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:8192'],
        };
    }

    public static function oversizedStoryPhoto(UploadedFile $file): bool
    {
        return str_starts_with($file->getMimeType() ?? '', 'image/') && $file->getSize() > self::MAX_IMAGE_BYTES;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'media.*' => __('media file'),
            'remote_media.*' => __('media file'),
            'platforms.*' => __('publishing platform'),
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->hasFile('media') && $this->filled('remote_media')) {
                    $validator->errors()->add('media', 'Choose either direct uploads or file uploads, not both.');

                    return;
                }
                if ($this->hasFile('cover') && $this->filled('remote_cover')) {
                    $validator->errors()->add('cover', 'Choose either a direct cover upload or a file upload, not both.');

                    return;
                }
                if ($this->hasFile('music') && $this->filled('remote_music')) {
                    $validator->errors()->add('music', 'Choose either a direct music upload or a file upload, not both.');

                    return;
                }

                $files = $this->file('media');
                $cover = $this->file('cover');
                $music = $this->input('format') === 'feed' ? null : $this->file('music');
                $total = $cover instanceof UploadedFile && $cover->isValid() ? (int) $cover->getSize() : 0;
                if ($music instanceof UploadedFile && $music->isValid()) {
                    $total += (int) $music->getSize();
                }

                foreach (is_array($files) ? $files : [] as $file) {
                    if (! $file->isValid()) {
                        continue;
                    }

                    $total += (int) $file->getSize();
                    if ($this->input('format') === 'story' && self::oversizedStoryPhoto($file)) {
                        $validator->errors()->add('media', 'A Story photo must be 8 MB or smaller.');
                    }
                }

                $remoteMedia = $this->input('remote_media');
                foreach (is_array($remoteMedia) ? $remoteMedia : [] as $entry) {
                    if (! is_array($entry)) {
                        continue;
                    }
                    $size = (int) ($entry['size'] ?? 0);
                    $mime = (string) ($entry['mime'] ?? '');
                    $total += $size;
                    if ($this->input('format') === 'story' && str_starts_with($mime, 'image/') && $size > self::MAX_IMAGE_BYTES) {
                        $validator->errors()->add('media', 'A Story photo must be 8 MB or smaller.');
                    }
                }

                $remoteCover = $this->input('remote_cover');
                if (is_array($remoteCover)) {
                    $total += (int) ($remoteCover['size'] ?? 0);
                }

                $remoteMusic = $this->input('format') === 'feed' ? null : $this->input('remote_music');
                if (is_array($remoteMusic)) {
                    $total += (int) ($remoteMusic['size'] ?? 0);
                }

                if ($total > self::MAX_TOTAL_BYTES) {
                    $validator->errors()->add('media', 'The total upload must be 48 MB or smaller.');
                }
            },
        ];
    }
}
