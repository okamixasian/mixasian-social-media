<?php

namespace Tests\Feature\Reports;

use App\Services\Reports\ReportConfig;
use Tests\TestCase;

class ReportConfigTest extends TestCase
{
    public function test_reports_and_ai_are_disabled_by_default(): void
    {
        config()->set('services.reports.enabled', false);
        config()->set('services.reports.ai_enabled', false);
        config()->set('services.reports.client_ids', '');

        $this->assertFalse(ReportConfig::enabled());
        $this->assertFalse(ReportConfig::aiEnabled());
        $this->assertSame([], ReportConfig::allowedClientIds());
        $this->assertFalse(ReportConfig::allowsClient(1));
    }

    public function test_pilot_client_ids_rejects_empty_wildcard_and_invalid_formats(): void
    {
        config()->set('services.reports.enabled', true);

        foreach (['', '   ', '*', '1,*', '1,abc', '0', '-1,2', '1,,2', '1.5'] as $invalid) {
            config()->set('services.reports.client_ids', $invalid);

            $this->assertSame([], ReportConfig::allowedClientIds(), "Format harus ditolak: {$invalid}");
            $this->assertFalse(ReportConfig::allowsClient(1), "Akses harus ditolak untuk: {$invalid}");
        }
    }

    public function test_pilot_client_ids_accepts_valid_comma_separated_positive_integers(): void
    {
        config()->set('services.reports.enabled', true);
        config()->set('services.reports.client_ids', '1, 2, 2, 10');

        $this->assertSame([1, 2, 10], ReportConfig::allowedClientIds());
        $this->assertTrue(ReportConfig::allowsClient(1));
        $this->assertTrue(ReportConfig::allowsClient(2));
        $this->assertTrue(ReportConfig::allowsClient(10));
        $this->assertFalse(ReportConfig::allowsClient(3));
    }

    public function test_disabled_flag_denies_even_listed_client(): void
    {
        config()->set('services.reports.enabled', false);
        config()->set('services.reports.client_ids', '1,2');

        $this->assertFalse(ReportConfig::allowsClient(1));
    }
}
