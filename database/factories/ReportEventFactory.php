<?php

namespace Database\Factories;

use App\Models\ReportEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReportEvent> */
class ReportEventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'actor_id' => null,
            'client_id' => null,
            'report_id' => null,
            'run_id' => null,
            'version_id' => null,
            'kind' => 'generate_requested',
            'outcome' => 'accepted',
            'request_id' => null,
            'occurred_at' => now(),
            'duration_ms' => null,
            'context' => null,
        ];
    }
}
