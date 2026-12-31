<?php

namespace Database\Factories;

use App\Models\Report;
use App\Models\ReportRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReportRun> */
class ReportRunFactory extends Factory
{
    public function definition(): array
    {
        return [
            'report_id' => Report::factory(),
            'requested_by' => User::factory(),
            'work_actor_id' => null,
            'base_version_no' => null,
            'timezone' => 'Asia/Makassar',
            'client_name' => fake()->company(),
            'page_id' => '100001',
            'page_name' => 'Demo Page',
            'instagram_id' => '200001',
            'instagram_username' => 'demo_ig',
            'comparison_start' => '2026-10-28',
            'comparison_end' => '2026-11-04',
            'cutoff_at' => '2026-11-13 00:00:00',
            'is_provisional' => false,
            'started_at' => null,
            'finished_at' => null,
            'state' => 'queued',
            'stage' => 'verifying',
            'available_at' => now(),
            'lease_id' => null,
            'lease_until' => null,
            'attempts' => 0,
            'error_code' => null,
            'checkpoint' => null,
            'evidence' => null,
            'draft' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state([
            'state' => 'completed',
            'stage' => 'done',
            'started_at' => now()->subMinutes(2),
            'finished_at' => now(),
        ]);
    }

    public function failed(string $errorCode = 'source_failed'): static
    {
        return $this->state([
            'state' => 'failed',
            'stage' => 'collecting',
            'finished_at' => now(),
            'error_code' => $errorCode,
        ]);
    }

    public function draftReady(): static
    {
        return $this->state([
            'state' => 'draft_ready',
            'stage' => 'narrating',
            'finished_at' => now(),
        ]);
    }
}
