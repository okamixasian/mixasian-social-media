<?php

namespace App\Http\Requests;

use App\Models\ClientContentItem;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class StoreClientContentRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $existing = $this->route('contentItem');
        $requiresMedia = ! $existing instanceof ClientContentItem || $existing->format !== $this->input('format');
        $captionDraft = ! $existing instanceof ClientContentItem
            && $this->boolean('save_incomplete')
            && ! $this->filled('slot')
            && in_array($this->input('format'), ['feed', 'reels'], true)
            && $this->filled('caption');
        $isFeed = $this->input('format') === 'feed';

        return [
            'title' => [$captionDraft ? 'nullable' : 'required', 'string', 'max:120'],
            'format' => ['required', 'in:feed,reels,story'],
            'platforms' => ['required', 'array', 'list', 'max:2'],
            'platforms.*' => ['required', 'distinct', 'in:facebook,instagram'],
            'caption' => ['exclude_if:format,story', 'nullable', 'string', 'max:2200'],
            'link_label' => ['exclude_unless:format,story', 'nullable', 'string', 'max:120'],
            'slot' => ['nullable', 'date_format:Y-m-d H:i'],
            'save_incomplete' => ['sometimes', 'boolean'],
            'media' => [
                $requiresMedia && ! $captionDraft ? 'required' : 'sometimes',
                'array',
                'list',
                $captionDraft ? 'max:'.($isFeed ? '10' : '1') : ($isFeed ? 'between:1,10' : 'size:1'),
            ],
            'remove_cover' => ['sometimes', 'boolean'],
            'remove_music' => ['sometimes', 'boolean'],
            'music' => ['exclude_if:format,feed', 'nullable', 'file', 'extensions:mp3,wav', 'mimetypes:audio/mpeg,audio/wav,audio/x-wav,audio/wave,audio/vnd.wave', 'max:8192'],
            'media.*' => self::mediaRules($this->input('format')),
            'cover' => ['exclude_unless:format,reels', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:8192'],
        ];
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
        return str_starts_with($file->getMimeType() ?? '', 'image/') && $file->getSize() > 8 * 1024 * 1024;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['media.*' => 'media file', 'platforms.*' => 'publishing platform'];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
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

                if ($total > 48 * 1024 * 1024) {
                    $validator->errors()->add('media', 'The total upload must be 48 MB or smaller.');
                }
            },
        ];
    }
}
