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

        $this->assertFalse(ReportConfig::enabled());
        $this->assertFalse(ReportConfig::aiEnabled());
        $this->assertFalse(ReportConfig::allowsClient(1));
    }

    public function test_enabled_reports_allows_all_positive_client_ids(): void
    {
        config()->set('services.reports.enabled', true);

        $this->assertTrue(ReportConfig::allowsClient(1));
        $this->assertTrue(ReportConfig::allowsClient(999));
        $this->assertFalse(ReportConfig::allowsClient(0));
        $this->assertFalse(ReportConfig::allowsClient(-1));
    }

    public function test_custom_ai_provider_configuration_is_supported(): void
    {
        config()->set('services.reports.ai_provider', 'openrouter');
        config()->set('services.reports.ai_base_url', 'https://openrouter.ai/api/v1/');
        config()->set('services.reports.ai_model', 'google/gemini-2.5-flash');
        config()->set('services.reports.ai_api_key', 'test-key');

        $this->assertSame('openrouter', ReportConfig::aiProvider());
        $this->assertSame('https://openrouter.ai/api/v1', ReportConfig::aiBaseUrl());
        $this->assertSame('google/gemini-2.5-flash', ReportConfig::aiModel());
        $this->assertSame('test-key', ReportConfig::aiApiKey());
    }
}
