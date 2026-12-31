<?php

namespace App\Http\Requests;

use App\Models\Client;
use App\Models\User;
use App\Policies\ReportPolicy;
use App\Services\Reports\ReportPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class GenerateReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $client = $this->route('client');

        if (! $user instanceof User || ! $client instanceof Client) {
            return false;
        }

        return app(ReportPolicy::class)->canAccessClient($user, $client);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'request_id' => ['required', 'uuid'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $client = $this->route('client');
                if (! $client instanceof Client) {
                    return;
                }

                if (! $client->is_active) {
                    $validator->errors()->add('start_date', 'Klien sedang tidak aktif. Aktifkan klien sebelum membuat laporan.');

                    return;
                }

                $timezone = $client->report_timezone;
                if (! is_string($timezone) || $timezone === '') {
                    $validator->errors()->add('start_date', 'Zona waktu laporan klien belum ditetapkan oleh Superadmin.');

                    return;
                }

                $connection = $client->metaConnection;
                if ($connection === null || $connection->requiresReconnect()) {
                    $validator->errors()->add('start_date', 'Koneksi Meta klien belum siap atau perlu dihubungkan ulang.');

                    return;
                }

                try {
                    app(ReportPeriod::class)->calculate(
                        (string) $this->input('start_date'),
                        (string) $this->input('end_date'),
                        $timezone,
                    );
                } catch (InvalidArgumentException $error) {
                    $validator->errors()->add('start_date', $error->getMessage());
                }
            },
        ];
    }
}
