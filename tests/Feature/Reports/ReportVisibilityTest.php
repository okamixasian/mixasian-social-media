<?php

namespace Tests\Feature\Reports;

use App\Models\Report;
use App\Models\User;
use App\UserRole;
use Inertia\Testing\AssertableInertia as Assert;

class ReportVisibilityTest extends ReportTestCase
{
    public function test_reports_return_404_when_module_is_disabled(): void
    {
        config()->set('services.reports.enabled', false);

        $this->actingAs($this->admin)
            ->get(route('reports.index'))
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->get(route('clients.reports.index', $this->clientA))
            ->assertNotFound();
    }

    public function test_reports_index_redirects_to_first_accessible_client_and_shows_only_selected_client(): void
    {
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

        // Admin diarahkan ke klien pertama secara alfabetis (Client Alpha).
        $this->actingAs($this->admin)
            ->get(route('reports.index'))
            ->assertRedirect(route('clients.reports.index', $this->clientA));

        // Halaman laporan klien hanya menampilkan laporan milik klien tersebut.
        $this->actingAs($this->admin)
            ->get(route('clients.reports.index', $this->clientA))
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/index')
                ->where('client.id', $this->clientA->id)
                ->has('clients', 1)
                ->has('groups.data', 1)
                ->where('groups.data.0.client_id', $this->clientA->id)
                ->where('clientProfilePictures', [])
            );

        // Team hanya melihat klien yang ditugaskan di sidebarClients.
        $this->actingAs($this->team)
            ->get(route('clients.reports.index', $this->clientB))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/index')
                ->where('client.id', $this->clientB->id)
                ->has('groups.data', 1)
                ->where('groups.data.0.client_id', $this->clientB->id)
                ->has('sidebarClients', 2)
            );
    }

    public function test_team_cannot_access_unassigned_client_reports_even_with_dev_unrestricted_workspace(): void
    {
        config()->set('app.dev_unrestricted_workspace', true);

        $this->actingAs($this->team)
            ->get(route('reports.index', ['client' => $this->clientC->id]))
            ->assertNotFound();

        $this->actingAs($this->team)
            ->get(route('clients.reports.index', $this->clientC))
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
                ->where('client', null)
                ->has('clients', 0)
                ->has('groups.data', 0)
                ->has('sidebarClients', 0)
            );
    }

    public function test_revoked_assignment_immediately_hides_client_from_reports(): void
    {
        $this->team->assignedClients()->detach($this->clientB->id);

        $this->actingAs($this->team)
            ->get(route('clients.reports.index', $this->clientB))
            ->assertNotFound();

        $this->actingAs($this->team)
            ->get(route('clients.reports.index', $this->clientA))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('sidebarClients', 1)
                ->where('sidebarClients.0.id', $this->clientA->id)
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
