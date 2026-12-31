<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveClientRequest extends FormRequest
{
    public const NAME_MAX_LENGTH = 120;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'is_active' => ['required', 'boolean'],
            'report_timezone' => ['nullable', 'string', 'max:64', 'timezone:all'],
        ];
    }
}
