<?php

namespace Database\Factories;

use App\Models\ReportItem;
use App\Models\ReportRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReportItem> */
class ReportItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'run_id' => ReportRun::factory(),
            'platform' => 'instagram',
            'asset_id' => '200001',
            'external_id' => (string) fake()->unique()->numerify('17900000#####'),
            'published_at' => '2026-11-06 02:00:00',
            'format' => 'reel',
            'permalink' => 'https://www.instagram.com/p/DemoPost123/',
            'excerpt' => 'Cuplikan konten sintetis untuk pengujian.',
            'measured_at' => '2026-11-13 00:00:00',
            'views' => 120,
            'scope' => 'organic',
            'organic_views' => 120,
            'paid_views' => null,
            'eligibility_reason' => null,
            'source_status' => 'measured',
        ];
    }
}
