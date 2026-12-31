<?php

namespace Tests\Unit\Reports;

use App\Services\Reports\ReportMetrics;
use PHPUnit\Framework\TestCase;

class ReportMetricsTest extends TestCase
{
    public function test_percentage_change_cases_match_u12(): void
    {
        $metrics = new ReportMetrics;

        $this->assertSame(25.0, $metrics->percentageChange(100, 80)['percent']);
        $this->assertSame('up', $metrics->percentageChange(100, 80)['direction']);

        $this->assertSame(-100.0, $metrics->percentageChange(0, 100)['percent']);
        $this->assertSame('down', $metrics->percentageChange(0, 100)['direction']);

        $this->assertNull($metrics->percentageChange(50, 0)['percent']);
        $this->assertSame('na', $metrics->percentageChange(50, 0)['direction']);

        $this->assertNull($metrics->percentageChange(50, null)['percent']);
        $this->assertNull($metrics->percentageChange(5, -10)['percent']);
        $this->assertNull($metrics->percentageChange(100, 80, isProvisional: true)['percent']);
    }

    public function test_follower_growth_calculates_net_and_rate(): void
    {
        $metrics = new ReportMetrics;

        $growth = $metrics->followerGrowth(1200, 1170);
        $this->assertSame(-30, $growth['net']);
        $this->assertSame(-2.5, $growth['rate_percent']);

        $fromNegative = $metrics->followerGrowth(-10, 5);
        $this->assertSame(15, $fromNegative['net']);
        $this->assertNull($fromNegative['rate_percent']);
    }

    public function test_format_summary_deduplicates_album_and_handles_two_of_three_sample(): void
    {
        $metrics = new ReportMetrics;

        $summary = $metrics->summarizeFormats([
            ['platform' => 'instagram', 'asset_id' => '200', 'external_id' => 'album-1', 'format' => 'carousel', 'views' => 50],
            ['platform' => 'instagram', 'asset_id' => '200', 'external_id' => 'album-1', 'format' => 'carousel', 'views' => 50],
            ['platform' => 'instagram', 'asset_id' => '200', 'external_id' => 'reel-1', 'format' => 'reel', 'views' => 120],
            ['platform' => 'instagram', 'asset_id' => '200', 'external_id' => 'reel-2', 'format' => 'reel', 'views' => 0],
            ['platform' => 'instagram', 'asset_id' => '200', 'external_id' => 'reel-3', 'format' => 'reel', 'views' => null],
            ['platform' => 'instagram', 'asset_id' => '200', 'external_id' => 'story-1', 'format' => 'story', 'views' => 10],
        ], 'instagram');

        $byFormat = array_column($summary['formats'], null, 'format');
        $this->assertSame(1, $byFormat['carousel']['count']);
        $this->assertSame(3, $byFormat['reel']['count']);
        $this->assertSame(2, $byFormat['reel']['measured_count']);
        $this->assertSame(120, $byFormat['reel']['total_views']);
        $this->assertSame(60.0, $byFormat['reel']['average_views']);
        $this->assertNotNull($summary['story']);
        $this->assertSame(1, $summary['story']['count']);
    }

    public function test_organic_top_3_enforces_30_minute_window_permalink_and_tie_breakers(): void
    {
        $metrics = new ReportMetrics;

        $result = $metrics->rankOrganicTop3([
            [
                'platform' => 'instagram',
                'asset_id' => '200',
                'external_id' => 'post-b',
                'format' => 'reel',
                'published_at' => '2026-11-06T01:00:00Z',
                'measured_at' => '2026-11-13T00:00:00Z',
                'permalink' => 'https://www.instagram.com/p/B/',
                'excerpt' => 'B',
                'scope' => 'organic',
                'organic_views' => 90,
            ],
            [
                'platform' => 'instagram',
                'asset_id' => '200',
                'external_id' => 'post-a',
                'format' => 'reel',
                'published_at' => '2026-11-06T01:00:00Z',
                'measured_at' => '2026-11-13T00:30:00Z',
                'permalink' => 'https://www.instagram.com/p/A/',
                'excerpt' => 'A',
                'scope' => 'organic',
                'organic_views' => 90,
            ],
            [
                'platform' => 'instagram',
                'asset_id' => '200',
                'external_id' => 'post-late',
                'format' => 'reel',
                'published_at' => '2026-11-06T01:00:00Z',
                'measured_at' => '2026-11-13T00:30:01Z',
                'permalink' => 'https://www.instagram.com/p/Late/',
                'excerpt' => 'Late',
                'scope' => 'organic',
                'organic_views' => 999,
            ],
            [
                'platform' => 'instagram',
                'asset_id' => '200',
                'external_id' => 'post-total',
                'format' => 'photo',
                'published_at' => '2026-11-06T01:00:00Z',
                'measured_at' => '2026-11-13T00:00:00Z',
                'permalink' => 'https://www.instagram.com/p/Total/',
                'excerpt' => 'Total',
                'scope' => 'total',
                'organic_views' => 400,
            ],
            [
                'platform' => 'instagram',
                'asset_id' => '200',
                'external_id' => 'post-spoof',
                'format' => 'photo',
                'published_at' => '2026-11-06T01:00:00Z',
                'measured_at' => '2026-11-13T00:00:00Z',
                'permalink' => 'https://instagram.com.evil.example/p/Spoof/',
                'excerpt' => 'Spoof',
                'scope' => 'organic',
                'organic_views' => 500,
            ],
        ], 'instagram');

        $this->assertCount(2, $result['items']);
        $this->assertSame('post-a', $result['items'][0]['external_id']);
        $this->assertSame('post-b', $result['items'][1]['external_id']);
        $this->assertNotNull($result['reason']);
    }

    public function test_ads_top_3_is_ranked_independently_by_paid_views(): void
    {
        $metrics = new ReportMetrics;

        $result = $metrics->rankAdsTop3([
            [
                'platform' => 'facebook',
                'asset_id' => '100',
                'external_id' => 'ad-1',
                'format' => 'video',
                'published_at' => '2026-11-06T01:00:00Z',
                'measured_at' => '2026-11-13T00:00:00Z',
                'permalink' => 'https://www.facebook.com/100/posts/1',
                'excerpt' => 'Ad 1',
                'paid_views' => 90,
            ],
            [
                'platform' => 'facebook',
                'asset_id' => '100',
                'external_id' => 'ad-1',
                'format' => 'video',
                'published_at' => '2026-11-06T01:00:00Z',
                'measured_at' => '2026-11-13T00:00:00Z',
                'permalink' => 'https://www.facebook.com/100/posts/1',
                'excerpt' => 'Ad 1 duplicate',
                'paid_views' => 90,
            ],
            [
                'platform' => 'facebook',
                'asset_id' => '100',
                'external_id' => 'ad-2',
                'format' => 'photo',
                'published_at' => '2026-11-06T01:00:00Z',
                'measured_at' => '2026-11-13T00:00:00Z',
                'permalink' => 'https://www.facebook.com/100/posts/2',
                'excerpt' => 'Ad 2',
                'paid_views' => 80,
            ],
            [
                'platform' => 'facebook',
                'asset_id' => '100',
                'external_id' => 'ad-3',
                'format' => 'photo',
                'published_at' => '2026-11-06T01:00:00Z',
                'measured_at' => '2026-11-13T00:00:00Z',
                'permalink' => 'https://www.facebook.com/100/posts/3',
                'excerpt' => 'Ad 3',
                'paid_views' => 80,
            ],
            [
                'platform' => 'facebook',
                'asset_id' => '100',
                'external_id' => 'ad-4',
                'format' => 'photo',
                'published_at' => '2026-11-06T01:00:00Z',
                'measured_at' => '2026-11-13T00:00:00Z',
                'permalink' => 'https://www.facebook.com/100/posts/4',
                'excerpt' => 'Ad 4',
                'paid_views' => 10,
            ],
        ], 'facebook');

        $this->assertCount(3, $result['items']);
        $this->assertSame(['ad-1', 'ad-2', 'ad-3'], array_column($result['items'], 'external_id'));
        $this->assertNull($result['reason']);
    }
}
