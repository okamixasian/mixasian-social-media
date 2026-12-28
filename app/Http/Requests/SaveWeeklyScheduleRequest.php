<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveWeeklyScheduleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $days = $this->input('days');
        if (! is_array($days)) {
            return;
        }

        foreach ($days as $dayIndex => $day) {
            if (! is_array($day) || ! is_array($day['times'] ?? null)) {
                continue;
            }

            $days[$dayIndex]['times'] = array_map(static function (mixed $time): mixed {
                if (! is_string($time)) {
                    return $time;
                }

                $trimmed = trim($time);

                return preg_match('/^(\d{2}:\d{2}):\d{2}$/D', $trimmed, $matches) === 1
                    ? $matches[1]
                    : $trimmed;
            }, $day['times']);
        }

        $this->merge(['days' => $days]);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'days' => ['required', 'array', 'list', 'size:7'],
            'days.*' => ['required', 'array:enabled,times'],
            'days.*.enabled' => ['required', 'boolean'],
            'days.*.times' => ['present', 'array', 'list', 'max:22'],
            'days.*.times.*' => ['required', 'date_format:H:i'],
        ];
    }
}
