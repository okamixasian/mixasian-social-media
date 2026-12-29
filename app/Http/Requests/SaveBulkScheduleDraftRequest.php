<?php

namespace App\Http\Requests;

class SaveBulkScheduleDraftRequest extends BulkScheduleRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'references' => ['present', 'array', 'list', 'max:'.self::fileLimit()],
            'uploads' => ['sometimes', 'array', 'list', 'max:'.self::fileLimit()],
            'defaults' => ['required', 'array:range,time,platforms'],
            'defaults.range' => ['required', 'array:start,end'],
            'defaults.range.start' => ['required', 'date_format:Y-m-d'],
            'defaults.range.end' => ['required', 'date_format:Y-m-d', 'after_or_equal:defaults.range.start'],
            'defaults.time' => ['present', 'nullable', 'date_format:H:i'],
            'defaults.platforms' => ['present', 'array', 'list', 'max:2'],
            'defaults.platforms.*' => ['distinct', 'in:facebook,instagram'],
            'upload_format' => ['required', 'in:auto,feed,reels,story'],
            'items' => ['present', 'array', 'list', 'max:'.self::itemLimit()],
            'items.*' => ['required', 'array:title,format,platforms,caption,link_label,media,cover,music,slot,manualSlot,manualPlatforms'],
            'items.*.manualSlot' => ['required', 'boolean'],
            'items.*.manualPlatforms' => ['required', 'boolean'],
            'items.*.slot' => ['nullable', 'date_format:Y-m-d H:i'],
            'items.*.media' => ['present', 'array', 'list', 'max:10'],
        ];
    }

    /** @return array<string, list<string>> */
    protected function itemRules(StoreClientContentRequest $request): array
    {
        $rules = $request->rules();
        $format = $request->input('format');
        $rules['title'] = ['present', 'nullable', 'string', 'max:120'];
        $rules['media'] = ['present', 'array', 'list', 'max:'.($format === 'feed' ? 10 : 1)];
        $rules['platforms'] = ['present', 'array', 'list', 'max:2'];
        $rules['caption'] = ['nullable', 'string', 'max:2200'];
        $rules['link_label'] = ['nullable', 'string', 'max:120'];
        if ($format !== 'reels') {
            $rules['cover'] = ['prohibited'];
        }
        if ($format === 'feed') {
            $rules['music'] = ['prohibited'];
        }

        return $rules;
    }
}
