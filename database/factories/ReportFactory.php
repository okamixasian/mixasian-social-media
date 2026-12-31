<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Report;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Report> */
class ReportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-12',
            'last_version_no' => 0,
            'latest_version_no' => null,
        ];
    }
}
