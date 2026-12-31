<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\Report;
use App\Models\ReportRun;
use App\Models\ReportVersion;
use App\Models\User;
use App\Services\Reports\ReportConfig;
use Illuminate\Auth\Access\Response;

class ReportPolicy
{
    public function viewAny(User $user): Response
    {
        if (! $user->is_active || ! ReportConfig::enabled() || ReportConfig::allowedClientIds() === []) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }

    public function viewClient(User $user, Client $client): Response
    {
        if (! $this->canAccessClient($user, $client)) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }

    public function generate(User $user, Client $client): Response
    {
        if (! $this->canAccessClient($user, $client)) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }

    public function view(User $user, Report $report): Response
    {
        $client = $report->client;
        if ($client === null || ! $this->canAccessClient($user, $client)) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }

    public function viewRun(User $user, Client $client, ReportRun $run): Response
    {
        if (! $this->canAccessClient($user, $client)) {
            return Response::denyAsNotFound();
        }

        $report = $run->report;
        if ($report === null || $report->client_id !== $client->id) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }

    public function viewVersion(User $user, Client $client, Report $report, ReportVersion $version): Response
    {
        if (! $this->canAccessClient($user, $client)) {
            return Response::denyAsNotFound();
        }

        if ($report->client_id !== $client->id || $version->report_id !== $report->id) {
            return Response::denyAsNotFound();
        }

        if ($version->isExpired()) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }

    /**
     * Memeriksa hak akses laporan secara ketat.
     * Mengabaikan pengecualian DEV_UNRESTRICTED_WORKSPACE; hanya Admin asli atau Team yang ditugaskan.
     */
    public function canAccessClient(User $user, Client $client): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if (! ReportConfig::allowsClient($client->id)) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return $user->assignedClients()
            ->whereKey($client->id)
            ->exists();
    }
}
