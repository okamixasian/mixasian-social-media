<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveClientRequest;
use App\Models\Client;
use App\Services\ClientContentFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class ClientController extends Controller
{
    public function __construct(private ClientContentFiles $files) {}

    public function index(): RedirectResponse
    {
        return to_route('home');
    }

    public function update(SaveClientRequest $request, Client $client): RedirectResponse
    {
        $client->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Client updated.')]);

        return to_route('clients.show', ['client' => $client, 'tab' => 'detail']);
    }

    public function destroy(Client $client): RedirectResponse
    {
        $client->delete();
        $this->files->deleteDirectory($client->contentStorageDirectory());
        if ($this->files->diskName() !== 'local' && ! Storage::disk('local')->deleteDirectory($client->contentStorageDirectory().'/bulk-drafts')) {
            logger()->warning('Gagal menghapus media draf klien.', ['client_id' => $client->id]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Client removed.')]);

        return to_route('home');
    }
}
