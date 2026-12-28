<?php

namespace App\Http\Requests;

use App\Models\ClientContentItem;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class GenerateTestContentRequest extends FormRequest
{
    public const MAX_ITEMS = 30;

    public const MAX_DAYS = 90;

    public const FORMATS = ['feed', 'reels', 'story'];

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $once = $this->input('mode') === 'once';
        $rules = [
            'mode' => ['sometimes', 'in:weekly,once'],
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['exclude_if:mode,once', 'required', 'date_format:Y-m-d', 'after_or_equal:start'],
        ];

        if ($this->isMethod('GET')) {
            if ($once) {
                $rules['times'] = ['required', 'array', 'list', 'between:1,24'];
                $rules['times.*'] = ['required', 'date_format:H:i', 'distinct'];
            }
            foreach (self::FORMATS as $format) {
                $rules[$format] = ['required', 'integer', 'between:0,'.self::MAX_ITEMS];
            }

            return $rules;
        }

        foreach (self::FORMATS as $format) {
            $rules['media.'.$format] = ['sometimes', ...StoreClientContentRequest::mediaRules($format)];
        }

        return [
            ...$rules,
            'media' => ['sometimes', 'array:feed,reels,story'],
            'items' => ['required', 'array', 'list', 'between:1,'.self::MAX_ITEMS],
            'items.*' => ['required', 'array:format,target,slot'],
            'items.*.format' => ['required', 'in:feed,reels,story'],
            'items.*.target' => ['required', 'in:facebook,instagram,both'],
            'items.*.slot' => ['nullable', 'date_format:Y-m-d H:i', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.*.slot.distinct' => __('Choose a different slot for each item.'),
            'times.*.distinct' => __('Choose a different time for each WITA time slot.'),
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $start = CarbonImmutable::parse($this->input('start'), ClientContentItem::TIMEZONE);
            if ($this->input('mode') !== 'once' && $start->diffInDays(CarbonImmutable::parse($this->input('end'), ClientContentItem::TIMEZONE)) >= self::MAX_DAYS) {
                $validator->errors()->add('end', 'Choose up to '.self::MAX_DAYS.' days.');
            }

            if ($this->isMethod('GET')) {
                $total = array_sum($this->only(self::FORMATS));
                if ($total < 1 || $total > self::MAX_ITEMS) {
                    $validator->errors()->add('items', 'Choose between 1 and '.self::MAX_ITEMS.' items.');
                }

                return;
            }

            $total = 0;
            $formats = array_column($this->input('items'), 'format');
            foreach (self::FORMATS as $format) {
                $file = $this->file('media.'.$format);
                if (! $file instanceof UploadedFile) {
                    continue;
                }
                if (! in_array($format, $formats, true)) {
                    $validator->errors()->add('media.'.$format, 'Remove media for formats without items.');
                }
                if ($format === 'story' && StoreClientContentRequest::oversizedStoryPhoto($file)) {
                    $validator->errors()->add('media.story', 'A Story photo must be 8 MB or smaller.');
                }
                $total += (int) $file->getSize();
            }
            if ($total > 48 * 1024 * 1024) {
                $validator->errors()->add('media', 'The total upload must be 48 MB or smaller.');
            }
        }];
    }
}
