<?php

namespace Tests\Feature\Reports;

use App\Models\Client;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

abstract class ReportTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $team;

    protected Client $clientA;

    protected Client $clientB;

    protected Client $clientC;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Storage::fake('reports');

        $this->travelTo('2026-11-15 04:00:00');

        $this->admin = User::factory()->create([
            'role' => UserRole::Admin,
            'is_active' => true,
        ]);

        $this->team = User::factory()->create([
            'role' => UserRole::Team,
            'is_active' => true,
        ]);

        $this->clientA = $this->createConnectedClient('Client Alpha', '100001', '200001');
        $this->clientB = $this->createConnectedClient('Client Beta', '100002', '200002');
        $this->clientC = $this->createConnectedClient('Client Gamma', '100003', '200003');

        $this->team->assignedClients()->attach([$this->clientA->id, $this->clientB->id]);

        $this->enableReportsFor([$this->clientA->id, $this->clientB->id, $this->clientC->id]);
    }

    protected function createConnectedClient(
        string $name,
        string $pageId,
        string $instagramId,
        ?string $timezone = 'Asia/Makassar',
        bool $isActive = true,
    ): Client {
        $client = Client::factory()->create([
            'name' => $name,
            'is_active' => $isActive,
            'report_timezone' => $timezone,
        ]);

        $client->metaConnection()->create([
            'facebook_page_id' => $pageId,
            'facebook_page_name' => $name.' Page',
            'instagram_account_id' => $instagramId,
            'instagram_username' => strtolower(str_replace(' ', '_', $name)),
            'access_token' => 'fake-page-token-'.$pageId,
            'instagram_user_access_token' => 'fake-user-token-'.$instagramId,
            'checked_at' => now(),
            'needs_reconnect' => false,
        ]);

        return $client;
    }

    /** @param list<int> $clientIds */
    protected function enableReportsFor(array $clientIds, bool $aiEnabled = false): void
    {
        config()->set('services.reports.enabled', true);
        config()->set('services.reports.client_ids', implode(',', $clientIds));
        config()->set('services.reports.ai_enabled', $aiEnabled);
        config()->set('services.reports.disk', 'reports');
    }
}
