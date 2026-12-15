<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_clients_require_a_signed_in_user(): void
    {
        $this->get(route('clients.index'))->assertRedirect(route('login'));
        $this->get(route('users.index'))->assertRedirect(route('login'));
    }

    public function test_an_admin_can_edit_client_info_from_the_detail_tab_and_remove_clients(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $client = Client::factory()->create(['name' => 'Studio A', 'is_active' => true]);
        $detailUrl = route('clients.show', ['client' => $client, 'tab' => 'detail']);

        $this->post(route('clients.index'), ['name' => 'Manual client', 'is_active' => true])
            ->assertMethodNotAllowed();
        $this->from($detailUrl)
            ->put(route('clients.update', $client), ['name' => '', 'is_active' => 'other'])
            ->assertRedirect($detailUrl)
            ->assertSessionHasErrors(['name', 'is_active']);

        $this->put(route('clients.update', $client), ['name' => 'Studio B', 'is_active' => '0'])
            ->assertRedirect($detailUrl);
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'name' => 'Studio B', 'is_active' => false]);

        $this->get($detailUrl)
            ->assertInertia(fn (Assert $page) => $page
                ->where('tab', 'detail')
                ->where('client.name', 'Studio B')
                ->where('client.is_active', false)
                ->where('sidebarClients.0.name', 'Studio B'));
        $this->get(route('clients.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('clients.data.0.name', 'Studio B')
                ->where('clients.data.0.is_active', false));

        $team = User::factory()->create();
        $team->assignedClients()->attach($client);
        $this->delete(route('clients.destroy', $client))->assertRedirect(route('clients.index'));

        $this->assertModelMissing($client);
        $this->assertDatabaseMissing('client_user', ['client_id' => $client->id]);
    }

    public function test_admin_client_filters_are_applied_across_pages(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

        Client::factory()->count(9)->sequence(fn ($sequence) => ['name' => 'Studio '.($sequence->index + 1)])->create();
        Client::factory()->create(['name' => 'Studio Inactive', 'is_active' => false]);
        Client::factory()->create(['name' => 'Agency']);

        $this->get(route('clients.index', ['search' => 'studio', 'status' => 'active', 'page' => 2]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('clients/index')
                ->where('canManage', true)
                ->where('clients.total', 9)
                ->where('clients.current_page', 2)
                ->has('clients.data', 1)
                ->where('clients.data.0.name', 'Studio 9')
                ->where('filters.search', 'studio')
                ->where('filters.status', 'active'));
    }

    public function test_team_members_can_only_view_assigned_clients(): void
    {
        $member = User::factory()->create();
        $assigned = Client::factory()->create(['name' => 'Assigned']);
        $unassigned = Client::factory()->create(['name' => 'Private']);
        $member->assignedClients()->attach($assigned);

        $this->actingAs($member->refresh())
            ->get(route('clients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('clients/index')
                ->where('auth.user.role', 'team')
                ->where('canManage', false)
                ->has('clients.data', 1)
                ->where('clients.data.0.id', $assigned->id)
                ->missing('clients.data.0.team_members_count'));

        $this->get(route('clients.index', ['search' => $unassigned->name]))
            ->assertInertia(fn (Assert $page) => $page->has('clients.data', 0));

        $this->post(route('clients.meta.add.start'))->assertForbidden();
        $this->put(route('clients.update', $assigned), ['name' => 'Renamed', 'is_active' => false])->assertForbidden();
        $this->delete(route('clients.destroy', $assigned))->assertForbidden();
    }
}
