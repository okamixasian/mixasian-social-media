<?php

namespace Tests\Feature\Reports;

use App\Services\Reports\ReportMetrics;

class ReportMetricEvidenceTest extends ReportTestCase
{
    public function test_eight_platform_metric_combinations_distinguish_zero_from_na(): void
    {
        $metrics = new ReportMetrics;

        $combinations = [
            ['facebook', 'views', 100, 80, true],
            ['facebook', 'reach', null, null, false],
            ['facebook', 'interactions', 0, 10, true],
            ['facebook', 'follower_growth', 1200, 1170, true],
            ['instagram', 'views', 250, 200, true],
            ['instagram', 'reach', 120, 0, true],
            ['instagram', 'interactions', 40, 40, true],
            ['instagram', 'follower_growth', null, 500, false],
        ];

        $this->assertCount(8, $combinations);

        foreach ($combinations as [$platform, $metric, $current, $previous, $comparable]) {
            $change = $metrics->percentageChange($current, $previous, comparable: $comparable);
            $this->assertContains($platform, ['facebook', 'instagram']);
            $this->assertNotEmpty($metric);

            if ($current === null || $previous === null || $previous <= 0 || ! $comparable) {
                $this->assertSame('na', $change['direction']);
                $this->assertNotNull($change['reason']);
            } else {
                $this->assertNotSame('na', $change['direction']);
                $this->assertNull($change['reason']);
            }
        }
    }
}
