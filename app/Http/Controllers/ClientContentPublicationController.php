<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClientScheduleContext;
use App\Models\Client;
use App\Models\ClientContentItem;
use App\Services\ScheduleClientContentPublication;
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

    public function destroy(Request $request, Client $client, ClientContentItem $contentItem): RedirectResponse
    {
        $context = ClientScheduleContext::from($request);

        DB::transaction(function () use ($client, $contentItem): void {
            $item = $client->contentItems()->whereKey($contentItem->id)->lockForUpdate()->firstOrFail();
            if (! in_array($item->status, ['scheduled', 'failed'], true)) {
                throw ValidationException::withMessages(['publication' => 'This publication cannot be returned to draft because it has started or needs review.']);
            }

            $item->publications()->delete();
            $item->forceFill(['status' => 'draft', 'proposed_at' => null])->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Content returned to draft.')]);

        return $context?->redirect($client) ?? to_route('clients.show', ['client' => $client, 'tab' => 'content']);
    }
}
