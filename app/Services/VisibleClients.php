<?php

namespace App\Services;

use App\Models\Client;
use App\Models\User;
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
}
