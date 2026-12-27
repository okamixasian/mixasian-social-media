<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateClientAssignmentsRequest;
use App\Models\Client;
use App\Models\User;
use App\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'role' => ['nullable', Rule::in(['all', ...array_column(UserRole::cases(), 'value')])],
        ]);

        $search = $filters['search'] ?? '';
        $role = $filters['role'] ?? 'all';
        $pattern = '%'.$search.'%';

        $users = User::query()
            ->select(['id', 'name', 'email', 'role'])
            ->with('assignedClients:id,name')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('name', $pattern)
                ->orWhereLike('email', $pattern)))
            ->when($role !== 'all', fn ($query) => $query->where('role', $role))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10)
            ->appends($filters);

        return Inertia::render('users/index', [
            'users' => $users,
            'clients' => fn () => Client::query()->orderBy('name')->orderBy('id')->get(['id', 'name']),
            'filters' => ['search' => $search, 'role' => $role],
        ]);
    }

    public function store(Request $request, CreatesNewUsers $createUser): RedirectResponse
    {
        $createUser->create($request->only(['name', 'email', 'password', 'password_confirmation']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Team account created.')]);

        return to_route('users.index');
    }

    public function updateClients(UpdateClientAssignmentsRequest $request, User $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $user): void {
            $teamMember = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            abort_unless($teamMember->role === UserRole::Team, 404);

            $teamMember->assignedClients()->sync($request->validated('client_ids', []));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Client assignments updated.')]);

        return to_route('users.index');
    }
}
