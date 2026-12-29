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

    public function test_an_admin_can_edit_client_info_from_the_settings_tab_and_remove_clients(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $client = Client::factory()->create(['name' => 'Studio A', 'is_active' => true]);
        $detailUrl = route('clients.show', ['client' => $client, 'tab' => 'detail']);
        $settingsUrl = route('clients.show', ['client' => $client, 'tab' => 'settings']);

        $this->post(route('clients.index'), ['name' => 'Manual client', 'is_active' => true])
            ->assertMethodNotAllowed();
        $this->from($settingsUrl)
            ->put(route('clients.update', $client), ['name' => '', 'is_active' => 'other'])
            ->assertRedirect($settingsUrl)
            ->assertSessionHasErrors(['name', 'is_active']);

        $this->put(route('clients.update', $client), ['name' => 'Studio B', 'is_active' => '0'])
            ->assertRedirect($detailUrl);
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'name' => 'Studio B', 'is_active' => false]);

        $this->get($settingsUrl)
            ->assertInertia(fn (Assert $page) => $page
                ->where('tab', 'settings')
                ->where('client.name', 'Studio B')
                ->where('client.is_active', false)
                ->where('sidebarClients.0.name', 'Studio B'));
        $this->get(route('clients.index'))->assertRedirect(route('home'));

        $team = User::factory()->create();
        $team->assignedClients()->attach($client);
        $this->delete(route('clients.destroy', $client))->assertRedirect(route('home'));

        $this->assertModelMissing($client);
        $this->assertDatabaseMissing('client_user', ['client_id' => $client->id]);
    }

    public function test_legacy_clients_index_redirects_to_home(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->get(route('clients.index'))->assertRedirect(route('home'));
    }

    public function test_team_members_cannot_manage_clients_or_add_accounts(): void
    {
        $member = User::factory()->create();
        $assigned = Client::factory()->create(['name' => 'Assigned']);
        $member->assignedClients()->attach($assigned);

        $this->actingAs($member->refresh())
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('home')
                ->where('auth.user.role', 'team')
                ->where('auth.canManageWorkspace', false)
                ->has('sidebarClients', 1)
                ->where('sidebarClients.0.id', $assigned->id));

        $this->get(route('clients.show', ['client' => $assigned, 'tab' => 'settings']))->assertForbidden();
        $this->post(route('clients.meta.add.start'))->assertForbidden();
        $this->put(route('clients.update', $assigned), ['name' => 'Renamed', 'is_active' => false])->assertForbidden();
        $this->delete(route('clients.destroy', $assigned))->assertForbidden();
    }
}
