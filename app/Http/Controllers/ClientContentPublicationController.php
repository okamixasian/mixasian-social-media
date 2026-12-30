<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClientScheduleContext;
use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Services\FacebookSchedule;
use App\Services\ScheduleClientContentPublication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ClientContentPublicationController extends Controller
{
    public function store(Request $request, Client $client, ClientContentItem $contentItem, ScheduleClientContentPublication $publication): RedirectResponse
    {
        $context = ClientScheduleContext::from($request);

        DB::transaction(function () use ($client, $contentItem, $publication): void {
            $currentClient = Client::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();
            $item = $currentClient->contentItems()->whereKey($contentItem->id)->lockForUpdate()->firstOrFail();

            if ($item->status !== 'draft' || ! $item->proposed_at?->isFuture() || ! $currentClient->is_active) {
                throw ValidationException::withMessages(['publication' => 'An active client and a future agenda slot are required to schedule a draft.']);
            }

            $publication->schedule($currentClient, $item, 'publication');
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Automatic publication scheduled.')]);

        return $context?->redirect($client) ?? to_route('clients.show', ['client' => $client, 'tab' => 'content']);
    }

    public function refresh(Client $client, ClientContentItem $contentItem, ClientContentPublication $publication, ScheduleClientContentPublication $service): JsonResponse
    {
        return response()->json(['message' => $service->refreshStatus($client, $publication)]);
    }

    public function destroy(Request $request, Client $client, ClientContentItem $contentItem, FacebookSchedule $facebook): RedirectResponse
    {
        $context = ClientScheduleContext::from($request);

        $data = $request->validate([
            'scope' => ['sometimes', 'in:all,facebook,instagram'],
            'version' => ['sometimes', 'string', 'size:64'],
        ]);
        $scope = $data['scope'] ?? 'all';
        $message = DB::transaction(function () use ($client, $contentItem, $facebook, $data, $scope): string {
            $client = Client::query()->lockForUpdate()->findOrFail($client->id);
            $item = $client->contentItems()->whereKey($contentItem->id)->lockForUpdate()->firstOrFail();
            $item->setRelation('publications', $item->publications()->orderBy('id')->lockForUpdate()->get());
            $action = $item->cancellation($client);
            if (! $action || $action['scope'] !== $scope || (isset($data['version']) && ! hash_equals($action['version'], $data['version']))) {
                throw ValidationException::withMessages(['publication' => $action['reason'] ?? 'This publication changed. Reopen the details to check its status.']);
            }

            foreach ($item->publications as $target) {
                if (! $target->canCancel() || ($scope !== 'all' && $target->platform !== $scope)) {
                    continue;
                }
                $facebook->cancel($client, $item, $target, 'publication');
                if ($scope !== 'all') {
                    $target->update(['status' => 'cancelled', 'error' => null]);
                    $item->refreshPublicationStatus();

                    return ucfirst($scope).' was cancelled. '.$action['reason'];
                }
            }

            $item->publications()->delete();
            $item->forceFill(['status' => 'draft', 'proposed_at' => null])->save();

            return 'Schedule cancelled. Content returned to draft.';
        });

        Inertia::flash('toast', ['type' => $scope === 'all' ? 'success' : 'warning', 'message' => $message]);

        return $context?->redirect($client) ?? to_route('clients.show', ['client' => $client, 'tab' => 'content']);
    }
}
