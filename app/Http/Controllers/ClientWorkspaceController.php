<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Services\BulkScheduleDrafts;
use App\Services\ClientAgenda;
use App\Services\ClientContentFiles;
use App\Services\ClientInsights;
use App\Services\ClientMetaSession;
use App\Services\FacebookReelCover;
use App\Services\FacebookSchedule;
use App\Services\MetaGraph;
use App\Services\ScheduleClientContentPublication;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ClientWorkspaceController extends Controller
{
    public function __construct(private ClientContentFiles $files, private ScheduleClientContentPublication $publication) {}

    public function show(Request $request, Client $client, MetaGraph $meta, ClientMetaSession $metaSession, ClientInsights $insights, ClientAgenda $agenda): Response
    {
        $filters = $request->validate([
            'tab' => ['nullable', 'in:publish,content,detail,settings,meta,insight'],
            'insight_days' => ['nullable', 'in:7,30,90,all'],
            'insight_platform' => ['nullable', 'in:all,instagram,facebook'],
            'insight_post' => ['nullable', 'integer', 'min:1'],
            'week' => ['nullable', 'date_format:Y-m-d'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'view' => ['nullable', 'in:week,month'],
            'layout' => ['nullable', 'in:list,schedule'],
            'draft' => ['nullable', 'integer', 'min:1'],
            'preview' => ['nullable', 'integer', 'min:1'],
        ]);

        $tab = $filters['tab'] ?? 'publish';
        $canManage = $request->user()->can('manage-workspace');
        abort_if(in_array($tab, ['meta', 'settings'], true) && ! $canManage, 403);

        $connection = $client->metaConnection;
        $selectedDraft = $tab === 'publish' && isset($filters['draft'])
            ? $client->contentItems()->with(['author:id,name', 'publications'])->whereKey($filters['draft'])->firstOrFail()
            : null;

        $today = CarbonImmutable::today(ClientContentItem::TIMEZONE);
        $requestedDate = $filters['date'] ?? $filters['week'] ?? null;
        $date = $requestedDate === null
            ? ($selectedDraft?->proposed_at?->toImmutable()->timezone(ClientContentItem::TIMEZONE)->startOfDay() ?? $today)
            : CarbonImmutable::parse($requestedDate, ClientContentItem::TIMEZONE);

        $draftUnavailable = $selectedDraft !== null && ! $this->canReschedule($client, $selectedDraft);
        if ($draftUnavailable) {
            $selectedDraft = null;
        }

        return Inertia::render('clients/show', [
            'client' => $client->only(['id', 'name', 'is_active', 'report_timezone']),
            'reportTimezones' => $tab === 'settings' ? DateTimeZone::listIdentifiers(DateTimeZone::ALL) : null,
            'connection' => $connection ? [
                ...$connection->only(['facebook_page_name', 'instagram_username']),
                'needs_reconnect' => $connection->requiresReconnect(),
            ] : null,
            'publishAccountPictures' => Inertia::optional(fn (): ?array => $connection && in_array($tab, ['publish', 'content'], true)
                ? $meta->profilePictures($connection)
                : null),
            'metaManagement' => $tab === 'meta' ? [
                'configured' => $meta->configured(),
                'connection' => $connection ? $meta->connectionDetails($connection) : null,
                'choices' => $metaSession->publicChoices($request, $client, 'meta'),
            ] : null,
            'metaActions' => $canManage && in_array($tab, ['detail', 'settings'], true) ? [
                'configured' => $meta->configured(),
                'choices' => $metaSession->publicChoices($request, $client, $tab),
            ] : null,
            'canManage' => $canManage,
            'canShareSchedule' => $request->user()->can('share-client-schedule'),
            'directMediaUpload' => $this->files->usesDirectUploads(),
            'tab' => $tab,
            'insights' => $tab === 'insight' ? $insights->data(
                $client,
                $filters['insight_days'] ?? '30',
                $filters['insight_platform'] ?? 'all',
                isset($filters['insight_post']) ? (int) $filters['insight_post'] : null,
            ) : null,
            'selectedDraft' => $selectedDraft ? $this->contentData($client, $selectedDraft) : null,
            'draftUnavailable' => $draftUnavailable,
            'selectedPreview' => fn () => $tab === 'content' && isset($filters['preview'])
                ? $this->contentData($client, $client->contentItems()->with(['author:id,name', 'publications'])->whereKey($filters['preview'])->firstOrFail())
                : null,
            'agenda' => fn () => $tab === 'publish' ? [
                ...$agenda->forPeriod($client, $date, $today, $filters['view'] ?? 'week',
                    fn (ClientContentItem $item): array => $this->contentData($client, $item),
                ),
                'layout' => $filters['layout'] ?? null,
            ] : null,
            'bulkDraftSummary' => function () use ($tab, $request, $client): ?array {
                if ($tab !== 'content') {
                    return null;
                }
                $drafts = app(BulkScheduleDrafts::class);
                $draft = $drafts->find($client, $request->user());

                return $draft ? $drafts->summary($draft) : null;
            },
            'contents' => fn () => $tab === 'content' ? $client->contentItems()->with(['author:id,name', 'publications'])
                ->latest('id')->paginate(10)->appends(['tab' => 'content'])
                ->through(fn (ClientContentItem $item) => $this->contentData($client, $item)) : null,
        ]);
    }

    public function updateStatus(Request $request, Client $client, FacebookSchedule $facebook): RedirectResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $client = DB::transaction(function () use ($client, $data, $facebook): Client {
            $locked = Client::query()->lockForUpdate()->findOrFail($client->id);
            if ($locked->is_active && ! $data['is_active']) {
                $facebook->cancelForClient($locked, 'is_active', 'deactivate');
            }
            $locked->update($data);

            return $locked;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __($client->is_active ? 'Client activated.' : 'Client deactivated.')]);

        return to_route('clients.show', ['client' => $client, 'tab' => 'detail']);
    }

    private function canReschedule(Client $client, ClientContentItem $item): bool
    {
        return $client->is_active && $item->media !== [] && ($item->status === 'draft' || $this->publication->scheduledEditError($client, $item) === null);
    }

    /** @return array<string, mixed> */
    private function contentData(Client $client, ClientContentItem $item): array
    {
        $connection = $client->metaConnection;
        $proposedAt = $item->proposed_at?->toImmutable()->timezone(ClientContentItem::TIMEZONE);

        return [
            ...$item->only(['id', 'format', 'status', 'platforms', 'caption', 'link_label']),
            'author' => $item->author?->name,
            'insightUrl' => $item->publications->contains('status', 'published')
                ? route('clients.show', ['client' => $client, 'tab' => 'insight', 'insight_post' => $item->id], absolute: false)
                : null,
            'proposedAt' => $proposedAt?->format('d M Y, H:i'),
            'proposedAtIso' => $proposedAt?->toIso8601String(),
            'canPublish' => $item->status === 'draft' && $item->media !== [] && $client->is_active && ($item->proposed_at?->isFuture() ?? false),
            'cancellation' => $item->cancellation($client),
            'canEditScheduled' => $this->publication->scheduledEditError($client, $item) === null,
            'canReschedule' => $this->canReschedule($client, $item),
            'publications' => $item->publications->map(fn (ClientContentPublication $publication): array => [
                'platform' => $publication->platform,
                'accountName' => match (true) {
                    $connection === null => null,
                    $publication->platform === 'facebook' && $publication->account_id === $connection->facebook_page_id => $connection->facebook_page_name,
                    $publication->platform === 'instagram' && $publication->account_id === $connection->instagram_account_id => '@'.$connection->instagram_username,
                    default => null,
                },
                'status' => $publication->wasCancelled() ? 'cancelled' : $publication->status,
                'postId' => $publication->post_id,
                'refreshId' => $publication->canRefreshStatus($item) ? $publication->id : null,
                'coverMessage' => FacebookReelCover::message($item, $publication),
                'error' => $publication->error,
            ])->values()->all(),
            'media' => array_map(fn (array $file, int $index) => [
                'url' => $this->assetUrl($client, $item, (string) $index, $file['path']),
                'name' => $file['name'],
                'video' => $file['mime'] === 'video/mp4',
            ], $item->media, array_keys($item->media)),
            'coverUrl' => $item->cover ? $this->assetUrl($client, $item, 'cover', $item->cover['path']) : null,
            'music' => $item->music === null ? null : [
                'name' => $item->music['name'],
                'url' => $this->assetUrl($client, $item, 'music', $item->music['path']),
            ],
            'musicVideoReady' => $item->music !== null && $item->music_rendered_at !== null,
        ];
    }

    private function assetUrl(Client $client, ClientContentItem $item, string $asset, string $path): string
    {
        if ($this->files->isRemote()) {
            $url = $this->files->publicUrl($path);
            if ($url !== null) {
                return $url;
            }
        }

        return route('clients.content.media', [$client, $item, $asset, 'v' => substr(hash('sha256', $path), 0, 12)], absolute: false);
    }
}
