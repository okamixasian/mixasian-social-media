<?php

namespace Database\Factories;

use App\Models\Report;
use App\Models\ReportRun;
use App\Models\ReportVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ReportVersion> */
class ReportVersionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'report_id' => Report::factory(),
            'run_id' => fn (array $attributes) => ReportRun::factory()->create([
                'report_id' => $attributes['report_id'],
            ])->id,
            'version_no' => 1,
            'parent_version_no' => null,
            'created_by' => User::factory(),
            'origin' => 'manual',
            'narrative' => [
                'summaries' => [
                    'facebook' => ['text' => 'Ringkasan Facebook sintetis.', 'evidence_ids' => ['fb_views_current']],
                    'instagram' => ['text' => 'Ringkasan Instagram sintetis.', 'evidence_ids' => ['ig_views_current']],
                ],
                'recommendations' => [
                    ['platform' => 'facebook', 'observation' => 'Observasi 1', 'evidence_ids' => ['fb_views_current'], 'action' => 'Tindakan 1', 'success_measure' => 'Target 1'],
                    ['platform' => 'instagram', 'observation' => 'Observasi 2', 'evidence_ids' => ['ig_views_current'], 'action' => 'Tindakan 2', 'success_measure' => 'Target 2'],
                    ['platform' => 'instagram', 'observation' => 'Observasi 3', 'evidence_ids' => ['ig_views_current'], 'action' => 'Tindakan 3', 'success_measure' => 'Target 3'],
                ],
            ],
            'model_name' => null,
            'prompt_version' => null,
            'layout_version' => 'v1',
            'template' => [
                ['id' => 'cover', 'visible' => true],
                ['id' => 'facebook', 'visible' => true],
                ['id' => 'instagram', 'visible' => true],
                ['id' => 'explanation', 'visible' => true],
                ['id' => 'organic', 'visible' => true],
                ['id' => 'feed', 'visible' => true],
                ['id' => 'reels', 'visible' => true],
                ['id' => 'linktree', 'visible' => false],
                ['id' => 'ads', 'visible' => true],
                ['id' => 'campaign', 'visible' => true],
                ['id' => 'closing', 'visible' => true],
            ],
            'expires_at' => now()->addMonthsNoOverflow(12),
            'pdf_state' => 'pending',
            'file_key' => null,
            'page_count' => null,
            'file_size' => null,
            'render_id' => null,
            'render_until' => null,
            'error_code' => null,
        ];
    }

    public function ready(int $pageCount = 2): static
    {
        return $this->state([
            'pdf_state' => 'ready',
            'file_key' => 'reports/test-'.Str::uuid().'.pdf',
            'page_count' => $pageCount,
            'file_size' => 1024,
            'render_id' => (string) Str::uuid(),
            'render_until' => null,
            'error_code' => null,
        ]);
    }

    public function expired(): static
    {
        return $this->state([
            'expires_at' => now()->subDay(),
        ]);
    }
}
