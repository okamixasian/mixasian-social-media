<?php

namespace Tests\Feature\Reports;

use App\Models\ReportItem;
use App\Models\ReportRun;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AdvanceReportTest extends ReportTestCase
{
    public function test_tick_collects_from_meta_graph_and_finishes_awaiting_text_when_ai_disabled(): void
    {
        config()->set('services.reports.ai_enabled', false);

        Http::fake([
            'https://graph.facebook.com/*/100001/posts*' => Http::response([
                'data' => [
                    [
                        'id' => '100001_1',
                        'message' => 'Promo November FB',
                        'created_time' => '2026-11-08T10:00:00+0000',
                        'permalink_url' => 'https://www.facebook.com/100001_1',
                        'attachments' => ['data' => [['media_type' => 'photo', 'type' => 'photo']]],
                    ],
                ],
            ]),
            'https://graph.facebook.com/*/100001_1/insights*' => Http::response([
                'data' => [['name' => 'post_media_view', 'values' => [['value' => 1200]]]],
            ]),
            'https://graph.facebook.com/*/200001/media*' => Http::response([
                'data' => [
                    [
                        'id' => 'ig_media_1',
                        'caption' => 'Reel November IG',
                        'media_type' => 'VIDEO',
                        'media_product_type' => 'REELS',
                        'permalink' => 'https://www.instagram.com/reel/abc123/',
                        'timestamp' => '2026-11-09T12:00:00+0000',
                    ],
                ],
            ]),
            'https://graph.facebook.com/*/ig_media_1/insights*' => Http::response([
                'data' => [['name' => 'views', 'values' => [['value' => 3400]]]],
            ]),
        ]);

        $this->actingAs($this->admin)
            ->post(route('clients.reports.store', $this->clientA), [
                'start_date' => '2026-11-05',
                'end_date' => '2026-11-12',
                'request_id' => (string) Str::uuid(),
            ])
            ->assertStatus(303);

        $this->artisan('reports:tick --budget=20')->assertSuccessful();

        $run = ReportRun::query()->firstOrFail();
        $this->assertSame('awaiting_text', $run->state);
        $this->assertNotNull($run->finished_at);
        $this->assertSame(2, ReportItem::query()->where('run_id', $run->id)->count());
        $this->assertSame(1200, data_get($run->evidence, 'metrics.facebook.1.value'));
        $this->assertSame(3400, data_get($run->evidence, 'metrics.instagram.1.value'));
        $this->assertFalse((bool) data_get($run->draft, 'ai_generated'));
    }

    public function test_tick_produces_draft_ready_when_ai_enabled_and_falls_back_on_error(): void
    {
        config()->set('services.reports.ai_enabled', true);
        config()->set('services.reports.ai_api_key', 'test-ai-key');
        config()->set('services.reports.ai_base_url', 'https://ai.example.com/v1');
        config()->set('services.reports.ai_model', 'test-model');

        Http::fake([
            'https://graph.facebook.com/*/100001/posts*' => Http::response(['data' => []]),
            'https://graph.facebook.com/*/200001/media*' => Http::response(['data' => []]),
            'https://ai.example.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Ringkasan performa periode ini stabil.']]],
            ]),
        ]);

        $this->actingAs($this->admin)
            ->post(route('clients.reports.store', $this->clientA), [
                'start_date' => '2026-11-05',
                'end_date' => '2026-11-12',
                'request_id' => (string) Str::uuid(),
            ])
            ->assertStatus(303);

        $this->artisan('reports:tick --budget=20')->assertSuccessful();

        $run = ReportRun::query()->firstOrFail();
        $this->assertSame('draft_ready', $run->state);
        $this->assertTrue((bool) data_get($run->draft, 'ai_generated'));
        $this->assertSame('Ringkasan performa periode ini stabil.', data_get($run->draft, 'summary'));
    }

    public function test_tick_marks_run_failed_when_client_becomes_inactive(): void
    {
        $this->actingAs($this->admin)
            ->post(route('clients.reports.store', $this->clientA), [
                'start_date' => '2026-11-05',
                'end_date' => '2026-11-12',
                'request_id' => (string) Str::uuid(),
            ])
            ->assertStatus(303);

        $this->clientA->update(['is_active' => false]);

        $this->artisan('reports:tick --budget=20')->assertSuccessful();

        $run = ReportRun::query()->firstOrFail();
        $this->assertSame('failed', $run->state);
        $this->assertSame('client_inactive', $run->error_code);
    }

    public function test_reports_http_cron_requires_matching_cron_token(): void
    {
        config()->set('app.cron_token', 'secret-cron-token');

        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['data' => []]),
        ]);

        $this->postJson('/_cron/reports')->assertForbidden();
        $this->postJson('/_cron/reports', [], ['X-Cron-Token' => 'wrong'])->assertForbidden();

        $this->postJson('/_cron/reports', [], ['X-Cron-Token' => 'secret-cron-token'])
            ->assertOk()
            ->assertJson(['status' => 'ok', 'processed' => 0]);
    }
}
