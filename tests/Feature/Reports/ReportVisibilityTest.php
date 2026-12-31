<?php

namespace Tests\Feature\Reports;

use App\Models\Report;
use App\Models\User;
use App\UserRole;
use Inertia\Testing\AssertableInertia as Assert;

class ReportVisibilityTest extends ReportTestCase
{
    public function test_reports_return_404_when_module_is_disabled_or_pilot_list_invalid(): void
    {
        config()->set('services.reports.enabled', false);

        $this->actingAs($this->admin)
            ->get(route('reports.index'))
            ->assertNotFound();

        config()->set('services.reports.enabled', true);
        config()->set('services.reports.client_ids', '*');

        $this->actingAs($this->admin)
            ->get(route('reports.index'))
            ->assertNotFound();
    }

    public function test_admin_sees_only_pilot_clients_and_team_sees_only_assigned_pilot_clients(): void
    {
        $this->enableReportsFor([$this->clientA->id, $this->clientC->id]);

        Report::factory()->create([
            'client_id' => $this->clientA->id,
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-12',
        ]);
        Report::factory()->create([
            'client_id' => $this->clientB->id,
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-12',
        ]);
        Report::factory()->create([
            'client_id' => $this->clientC->id,
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-12',
        ]);

        $this->actingAs($this->admin)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/index')
                ->has('clients', 2)
                ->has('groups.data', 2)
                ->where('clientProfilePictures', [])
            );

        $this->actingAs($this->team)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/index')
                ->has('clients', 1)
                ->where('clients.0.id', $this->clientA->id)
                ->has('groups.data', 1)
                ->where('groups.data.0.client_id', $this->clientA->id)
                ->has('sidebarClients', 1)
                ->where('sidebarClients.0.id', $this->clientA->id)
            );
    }

    public function test_team_cannot_filter_by_unassigned_client_even_with_dev_unrestricted_workspace(): void
    {
        config()->set('app.dev_unrestricted_workspace', true);

        $this->actingAs($this->team)
            ->get(route('reports.index', ['client' => $this->clientC->id]))
            ->assertNotFound();
    }

    public function test_unassigned_team_member_sees_empty_state_with_zero_clients(): void
    {
        $unassigned = User::factory()->create([
            'role' => UserRole::Team,
            'is_active' => true,
        ]);

        $this->actingAs($unassigned)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/index')
                ->has('clients', 0)
                ->has('groups.data', 0)
                ->has('sidebarClients', 0)
            );
    }

    public function test_revoked_assignment_immediately_hides_client_from_reports(): void
    {
        $this->team->assignedClients()->detach($this->clientB->id);

        $this->actingAs($this->team)
            ->get(route('reports.index', ['client' => $this->clientB->id]))
            ->assertNotFound();

        $this->actingAs($this->team)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('clients', 1)
                ->where('clients.0.id', $this->clientA->id)
            );
    }

    public function test_inactive_user_cannot_access_reports(): void
    {
        $this->team->forceFill(['is_active' => false])->save();

        $this->actingAs($this->team)
            ->get(route('reports.index'))
            ->assertNotFound();
    }
}
