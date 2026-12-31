<?php

namespace Tests\Feature\Reports;

class ReportClientSettingsTest extends ReportTestCase
{
    public function test_admin_can_update_client_report_timezone(): void
    {
        $this->actingAs($this->admin)
            ->put(route('clients.update', $this->clientA), [
                'name' => $this->clientA->name,
                'is_active' => true,
                'report_timezone' => 'Asia/Jakarta',
            ])
            ->assertRedirect(route('clients.show', ['client' => $this->clientA, 'tab' => 'detail']));

        $this->assertSame('Asia/Jakarta', $this->clientA->fresh()?->report_timezone);
    }

    public function test_invalid_report_timezone_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->put(route('clients.update', $this->clientA), [
                'name' => $this->clientA->name,
                'is_active' => true,
                'report_timezone' => 'Mars/Olympus',
            ])
            ->assertSessionHasErrors('report_timezone');
    }

    public function test_team_cannot_update_client_report_timezone(): void
    {
        $this->actingAs($this->team)
            ->put(route('clients.update', $this->clientA), [
                'name' => $this->clientA->name,
                'is_active' => true,
                'report_timezone' => 'Asia/Jakarta',
            ])
            ->assertForbidden();

        $this->assertSame('Asia/Makassar', $this->clientA->fresh()?->report_timezone);
    }
}
