<?php

namespace App\Services;

use App\Models\Client;
use App\Models\User;
use App\Services\Reports\ReportConfig;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

class VisibleClients
{
    /** @return Collection<int, Client> */
    public function for(Request $request, User $user): Collection
    {
        $key = 'visible_clients.'.$user->id;
        $cached = $request->attributes->get($key);
        if ($cached instanceof Collection) {
            return $cached;
        }

        $clients = Client::query()
            ->visibleTo($user)
            ->with('metaConnection:id,client_id,facebook_page_id,facebook_page_name,instagram_account_id,instagram_username,access_token,needs_reconnect,expires_at,profile_pictures_revision')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'is_active']);

        $request->attributes->set($key, $clients);

        return $clients;
    }

    /**
     * Daftar klien untuk modul laporan dengan aturan ketat:
     * fitur aktif dan pengguna aktif adalah Admin asli atau Team yang ditugaskan.
     *
     * @return Collection<int, Client>
     */
    public function forReports(Request $request, User $user): Collection
    {
        if (! $user->is_active || ! ReportConfig::enabled()) {
            return new Collection;
        }

        $key = 'visible_report_clients.'.$user->id;
        $cached = $request->attributes->get($key);
        if ($cached instanceof Collection) {
            return $cached;
        }

        $clients = Client::query()
            ->when(
                ! $user->isAdmin(),
                fn (Builder $query) => $query->whereHas('teamMembers', fn (Builder $members) => $members->whereKey($user->getKey())),
            )
            ->with('metaConnection:id,client_id,facebook_page_id,facebook_page_name,instagram_account_id,instagram_username,needs_reconnect,expires_at')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'is_active', 'report_timezone']);

        $request->attributes->set($key, $clients);

        return $clients;
    }
}
