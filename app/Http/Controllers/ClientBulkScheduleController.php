<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkScheduleRequest;
use App\Http\Requests\ClientScheduleContext;
use App\Http\Requests\SaveBulkScheduleDraftRequest;
use App\Models\Client;
use App\Models\ClientContentItem;
use App\Services\BulkScheduleDrafts;
use App\Services\ClientContentFiles;
use App\Services\MetaGraph;
use App\Services\ScheduleContentBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ClientBulkScheduleController extends Controller
{
    public function __construct(private BulkScheduleDrafts $drafts) {}

    public function create(Request $request, Client $client, MetaGraph $meta, ClientContentFiles $files): Response
    {
        $context = ClientScheduleContext::from($request);
        $connection = $client->metaConnection;
        $now = now(ClientContentItem::TIMEZONE);

        $direct = $files->usesDirectUploads();
        $draftLimits = [
            'files' => BulkScheduleRequest::fileLimit(),
            'items' => BulkScheduleRequest::itemLimit(),
            'fileBytes' => ini_parse_quantity((string) ini_get('upload_max_filesize')),
            'bodyBytes' => ini_parse_quantity((string) ini_get('post_max_size')),
        ];

        $draft = $this->drafts->find($client, $request->user());
        $resume = $request->boolean('draft');
        abort_if($resume && ! $draft, 404);

        return Inertia::render('clients/bulk-schedule', [
            'bulkDraft' => $resume ? $this->drafts->editor($client, $draft) : null,
            'existingDraft' => ! $resume && $draft ? $this->drafts->summary($draft) : null,
            'client' => $client->only(['id', 'name', 'is_active']),
            'connection' => $connection ? [
                ...$connection->only(['facebook_page_name', 'instagram_username']),
                'needs_reconnect' => $connection->requiresReconnect() || ! $meta->configured(),
            ] : null,
            'destination' => $connection?->profilePictureIdentity(),
            'publishAccountPictures' => Inertia::defer(fn (): ?array => $connection && ! $connection->requiresReconnect()
                ? $meta->profilePictures($connection) : null),
            'context' => $context?->toArray(),
            'now' => $now->format('Y-m-d H:i:s'),
            'directMediaUpload' => $direct,
            'draftLimits' => $draftLimits,
            'limits' => $direct ? [
                'files' => BulkScheduleRequest::itemLimit() * 12,
                'items' => BulkScheduleRequest::itemLimit(),
                'fileBytes' => 0,
                'bodyBytes' => 0,
            ] : $draftLimits,
        ]);
    }

    public function saveDraft(SaveBulkScheduleDraftRequest $request, Client $client): RedirectResponse
    {
        $context = ClientScheduleContext::from($request);
        $this->drafts->save($client, $request->user(), $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draf tersimpan']);

        return to_route('clients.bulk-schedule.create', [
            'client' => $client, 'draft' => 1,
            ...($context ? ['from_schedule' => 1, ...$context->toArray()] : []),
        ]);
    }

    public function destroyDraft(Request $request, Client $client): JsonResponse
    {
        $data = $request->validate(['draft_version' => ['required', 'uuid']]);
        $this->drafts->delete($client, $request->user(), $data['draft_version']);

        return response()->json(['deleted' => true]);
    }

    public function media(Request $request, Client $client, string $asset): BinaryFileResponse
    {
        $draft = $this->drafts->find($client, $request->user());
        $file = array_column($draft['files'] ?? [], null, 'id')[$asset] ?? null;
        abort_unless($file !== null, 404);
        abort_unless($this->drafts->available($file), 410);

        return response()->file(Storage::disk('local')->path($file['path']), [
            'Content-Type' => $file['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ])->setPrivate();
    }

    public function release(Request $request, Client $client, ScheduleContentBatch $batch): \Illuminate\Http\Response
    {
        $data = $request->validate([
            'paths' => ['required', 'array', 'list', 'max:'.(BulkScheduleRequest::itemLimit() * 12)],
            'paths.*' => ['required', 'string', 'max:512'],
        ]);
        $batch->release($client, $request->user(), $data['paths']);

        return response()->noContent();
    }

    public function store(BulkScheduleRequest $request, Client $client, ScheduleContentBatch $creator): RedirectResponse
    {
        $context = ClientScheduleContext::from($request);
        $items = $request->contents();
        $first = $creator->save($client, $request->user(), $items, destination: $request->validated('destination'), draftVersion: $request->validated('draft_version'));

        Inertia::flash('toast', ['type' => 'success', 'message' => count($items) === 1 ? '1 item scheduled.' : count($items).' items scheduled.']);

        return $context?->redirect($client, $first)
            ?? to_route('clients.show', ['client' => $client, 'tab' => 'content']);
    }
}
