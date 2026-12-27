<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveClientRequest;
use App\Models\Client;
use App\Services\ClientContentFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    public function __construct(private ClientContentFiles $files) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['all', 'active', 'inactive'])],
        ]);

        $search = $filters['search'] ?? '';
        $status = $filters['status'] ?? 'all';
        $user = $request->user();
        $canManage = $user->can('manage-workspace');

        $clients = Client::query()
            ->select(['id', 'name', 'is_active'])
            ->visibleTo($user)
            ->with('metaConnection:id,client_id,facebook_page_name,instagram_username')
            ->when($canManage, fn ($query) => $query->withCount('teamMembers'))
            ->when($search !== '', fn ($query) => $query->whereLike('name', '%'.$search.'%'))
            ->when($status !== 'all', fn ($query) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(8)
            ->appends(['search' => $search, 'status' => $status]);

        return Inertia::render('clients/index', [
            'clients' => $clients,
            'filters' => ['search' => $search, 'status' => $status],
            'canManage' => $canManage,
            'today' => now('Asia/Makassar')->format('l d-m-Y'),
        ]);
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

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Client removed.')]);

        return to_route('clients.index');
    }
}
