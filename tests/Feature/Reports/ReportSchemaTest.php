<?php

namespace Tests\Feature\Reports;

use App\Models\Report;
use App\Models\ReportEvent;
use App\Models\ReportItem;
use App\Models\ReportRun;
use App\Models\ReportVersion;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

class ReportSchemaTest extends ReportTestCase
{
    public function test_existing_users_default_to_active_and_role_is_not_mass_assignable(): void
    {
        $user = new User;
        $user->fill([
            'name' => 'Test User',
            'email' => 'mass-assign@example.com',
            'password' => 'secret-password',
            'role' => 'admin',
            'is_active' => false,
        ]);

        $this->assertFalse(in_array('role', $user->getFillable(), true));
        $this->assertFalse(in_array('is_active', $user->getFillable(), true));

        $user->save();
        $user->refresh();

        $this->assertTrue($user->is_active);
    }

    public function test_report_period_is_unique_per_client(): void
    {
        Report::factory()->create([
            'client_id' => $this->clientA->id,
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-12',
        ]);

        $this->expectException(QueryException::class);

        Report::factory()->create([
            'client_id' => $this->clientA->id,
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-12',
        ]);
    }

    public function test_report_item_deduplicates_by_run_platform_asset_and_external_id(): void
    {
        $report = Report::factory()->create(['client_id' => $this->clientA->id]);
        $run = ReportRun::factory()->create(['report_id' => $report->id]);

        ReportItem::factory()->create([
            'run_id' => $run->id,
            'platform' => 'instagram',
            'asset_id' => '200001',
            'external_id' => '999001',
            'views' => 0,
            'organic_views' => 0,
        ]);

        $zeroItem = ReportItem::query()->firstOrFail();
        $this->assertSame(0, $zeroItem->views);
        $this->assertSame(0, $zeroItem->organic_views);
        $this->assertNull($zeroItem->paid_views);

        $this->expectException(QueryException::class);

        ReportItem::factory()->create([
            'run_id' => $run->id,
            'platform' => 'instagram',
            'asset_id' => '200001',
            'external_id' => '999001',
        ]);
    }

    public function test_report_version_rejects_cross_report_run_reference(): void
    {
        $reportA = Report::factory()->create([
            'client_id' => $this->clientA->id,
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-07',
        ]);
        $reportB = Report::factory()->create([
            'client_id' => $this->clientB->id,
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-07',
        ]);

        $runB = ReportRun::factory()->create(['report_id' => $reportB->id]);

        $this->expectException(QueryException::class);

        ReportVersion::factory()->create([
            'report_id' => $reportA->id,
            'run_id' => $runB->id,
            'version_no' => 1,
        ]);
    }

    public function test_deleting_user_preserves_report_run_version_and_audit_event(): void
    {
        $actor = User::factory()->create(['is_active' => true]);
        $report = Report::factory()->create(['client_id' => $this->clientA->id]);
        $run = ReportRun::factory()->create([
            'report_id' => $report->id,
            'requested_by' => $actor->id,
        ]);
        $version = ReportVersion::factory()->create([
            'report_id' => $report->id,
            'run_id' => $run->id,
            'created_by' => $actor->id,
        ]);
        $requestId = (string) Str::uuid();
        $event = ReportEvent::recordSafe([
            'actor_id' => $actor->id,
            'client_id' => $this->clientA->id,
            'report_id' => $report->id,
            'run_id' => $run->id,
            'version_id' => $version->id,
            'kind' => 'generate_requested',
            'outcome' => 'accepted',
            'request_id' => $requestId,
            'context' => [
                'stage' => 'queued',
                'access_token' => 'must-never-be-saved',
                'prompt' => 'secret-prompt',
            ],
        ]);

        $actor->delete();

        $this->assertNull($run->fresh()?->requested_by);
        $this->assertNull($version->fresh()?->created_by);
        $this->assertNull($event->fresh()?->actor_id);
        $this->assertSame(['stage' => 'queued'], $event->fresh()?->context);
    }

    public function test_report_events_enforce_unique_request_id(): void
    {
        $requestId = (string) Str::uuid();

        ReportEvent::recordSafe([
            'kind' => 'generate_requested',
            'outcome' => 'accepted',
            'request_id' => $requestId,
        ]);

        $this->expectException(QueryException::class);

        ReportEvent::recordSafe([
            'kind' => 'generate_requested',
            'outcome' => 'joined',
            'request_id' => $requestId,
        ]);
    }
}
