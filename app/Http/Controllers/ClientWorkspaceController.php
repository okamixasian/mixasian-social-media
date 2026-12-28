<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerateTestContentRequest;
use App\Http\Requests\SaveWeeklyScheduleRequest;
use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Services\ClientContentFiles;
use App\Services\ClientInsights;
use App\Services\ClientMetaSession;
use App\Services\MetaGraph;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ClientWorkspaceController extends Controller
{
    public function __construct(private ClientContentFiles $files) {}

    public function show(Request $request, Client $client, MetaGraph $meta, ClientMetaSession $metaSession, ClientInsights $insights): Response
    {
        $filters = $request->validate([
            'tab' => ['nullable', 'in:publish,content,detail,meta,insight'],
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
        abort_if($tab === 'meta' && ! $canManage, 403);

        $connection = $client->metaConnection;
        $selectedDraft = $tab === 'publish' && isset($filters['draft'])
            ? $client->contentItems()->whereKey($filters['draft'])->firstOrFail(['id', 'title', 'format', 'status', 'media', 'proposed_at'])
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
            'client' => $client->only(['id', 'name', 'is_active']),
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
                'choices' => $metaSession->publicChoices($request, $client),
            ] : null,
            'canManage' => $canManage,
            'directMediaUpload' => $this->files->usesDirectUploads(),
            'testGenerator' => $tab === 'content' && $client->is_active && $request->user()->can('generate-test-content')
                ? [
                    'today' => $today->toDateString(),
                    'end' => $today->addDays(6)->toDateString(),
                    'maxItems' => GenerateTestContentRequest::MAX_ITEMS,
                    'maxDays' => GenerateTestContentRequest::MAX_DAYS,
                ]
                : null,
            'tab' => $tab,
            'insights' => $tab === 'insight' ? $insights->data(
                $client,
                $filters['insight_days'] ?? '30',
                $filters['insight_platform'] ?? 'all',
                isset($filters['insight_post']) ? (int) $filters['insight_post'] : null,
            ) : null,
            'selectedDraft' => $selectedDraft?->only(['id', 'title', 'format']),
            'draftUnavailable' => $draftUnavailable,
            'selectedPreview' => fn () => $tab === 'content' && isset($filters['preview'])
                ? $this->contentData($client, $client->contentItems()->with(['author:id,name', 'publications'])->whereKey($filters['preview'])->firstOrFail())
                : null,
            'unscheduledDrafts' => $tab === 'publish' && $client->is_active && $selectedDraft === null
                ? $client->contentItems()->whereIn('status', ['draft', 'scheduled'])->whereJsonLength('media', '>', 0)->whereNull('proposed_at')
                    ->latest('id')->limit(100)->get(['id', 'title', 'format'])
                : [],
            'weeklySchedule' => $tab === 'detail' ? $client->scheduleDays() : null,
            'agenda' => fn () => $tab === 'publish' ? [
                ...$this->agenda($client, $date, $today, $filters['view'] ?? 'week'),
                'layout' => $filters['layout'] ?? null,
            ] : null,
            'contents' => fn () => $tab === 'content' ? $client->contentItems()->with(['author:id,name', 'publications'])
                ->latest('id')->paginate(10)->appends(['tab' => 'content'])
                ->through(fn (ClientContentItem $item) => $this->contentData($client, $item)) : null,
        ]);
    }

    public function updateSchedule(SaveWeeklyScheduleRequest $request, Client $client): RedirectResponse
    {
        $days = array_map(function (array $day): array {
            $times = array_values(array_unique(array_filter($day['times'], is_string(...))));
            sort($times, SORT_STRING);

            return ['enabled' => (bool) $day['enabled'], 'times' => $times];
        }, array_values($request->validated('days')));

        DB::transaction(function () use ($client, $days): void {
            $lockedClient = Client::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();
            $lockedClient->weekly_schedule = $days;
            $lockedClient->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Weekly schedule saved.')]);

        return to_route('clients.show', ['client' => $client, 'tab' => 'detail']);
    }

    public function updateStatus(Request $request, Client $client): RedirectResponse
    {
        $client->update($request->validate(['is_active' => ['required', 'boolean']]));

        Inertia::flash('toast', ['type' => 'success', 'message' => __($client->is_active ? 'Client activated.' : 'Client deactivated.')]);

        return to_route('clients.show', ['client' => $client, 'tab' => 'detail']);
    }

    /** @return array<string, mixed> */
    private function agenda(Client $client, CarbonImmutable $date, CarbonImmutable $today, string $view): array
    {
        $month = $view === 'month';
        $start = $month ? $date->startOfMonth() : $date->startOfWeek(CarbonInterface::MONDAY);
        $start->locale('id');
        $end = $month ? $date->endOfMonth() : $start->addDays(6);
        $firstDay = $start->startOfWeek(CarbonInterface::MONDAY);
        $afterLastDay = $end->startOfWeek(CarbonInterface::MONDAY)->addWeek();
        $itemsByDay = $client->contentItems()
            ->with(['author:id,name', 'publications'])
            ->where('proposed_at', '>=', $firstDay->utc())
            ->where('proposed_at', '<', $afterLastDay->utc())
            ->orderBy('proposed_at')
            ->get()
            ->groupBy(fn (ClientContentItem $item): string => $item->proposed_at->copy()->timezone(ClientContentItem::TIMEZONE)->toDateString());

        $days = [];
        for ($day = $firstDay; $day->lessThan($afterLastDay); $day = $day->addDay()) {
            $dateKey = $day->toDateString();
            $times = $client->weeklyTimes($day);
            $slots = [];

            foreach ($times as $time) {
                $key = $dateKey.' '.$time;
                $slots[$key] = [
                    'time' => $time,
                    'slot' => $key,
                    'available' => $client->is_active && CarbonImmutable::parse($key, ClientContentItem::TIMEZONE)->isFuture(),
                    'content' => null,
                ];
            }

            foreach ($itemsByDay->get($dateKey, []) as $item) {
                $time = $item->proposed_at->copy()->timezone(ClientContentItem::TIMEZONE)->format('H:i');
                $key = $dateKey.' '.$time;
                $slots[$key] = [
                    'time' => $time,
                    'slot' => $key,
                    'available' => false,
                    'content' => $this->contentData($client, $item),
                ];
            }

            if ($slots !== []) {
                ksort($slots);
                $days[] = [
                    'date' => $dateKey,
                    'day' => $day->format('l'),
                    'dayNumber' => $day->format('d'),
                    'month' => $day->format('M'),
                    'slots' => array_values($slots),
                ];
            }
        }

        return [
            'date' => $date->toDateString(),
            'today' => $today->toDateString(),
            'view' => $view,
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'previous' => ($month ? $date->subMonthNoOverflow() : $date->subWeek())->toDateString(),
            'next' => ($month ? $date->addMonthNoOverflow() : $date->addWeek())->toDateString(),
            'label' => $month ? $start->translatedFormat('F Y') : $start->format('d M').' – '.$end->format('d M Y'),
            'days' => $days,
        ];
    }

    private function canReschedule(Client $client, ClientContentItem $item): bool
    {
        return $client->is_active && $item->media !== [] && in_array($item->status, ['draft', 'scheduled'], true);
    }

    /** @return array<string, mixed> */
    private function contentData(Client $client, ClientContentItem $item): array
    {
        $connection = $client->metaConnection;
        $proposedAt = $item->proposed_at?->toImmutable()->timezone(ClientContentItem::TIMEZONE);

        return [
            ...$item->only(['id', 'title', 'format', 'status', 'platforms', 'caption', 'link_label']),
            'author' => $item->author?->name,
            'insightUrl' => $item->publications->contains('status', 'published')
                ? route('clients.show', ['client' => $client, 'tab' => 'insight', 'insight_post' => $item->id], absolute: false)
                : null,
            'proposedAt' => $proposedAt?->format('d M Y, H:i'),
            'proposedAtIso' => $proposedAt?->toIso8601String(),
            'canPublish' => $item->status === 'draft' && $item->media !== [] && $client->is_active && ($item->proposed_at?->isFuture() ?? false),
            'canReschedule' => $this->canReschedule($client, $item),
            'publications' => $item->publications->map(fn (ClientContentPublication $publication): array => [
                'platform' => $publication->platform,
                'accountName' => match (true) {
                    $connection === null => null,
                    $publication->platform === 'facebook' && $publication->account_id === $connection->facebook_page_id => $connection->facebook_page_name,
                    $publication->platform === 'instagram' && $publication->account_id === $connection->instagram_account_id => '@'.$connection->instagram_username,
                    default => null,
                },
                'status' => $publication->status,
                'postId' => $publication->post_id,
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

        return route('clients.content.media', [$client, $item, $asset], absolute: false);
    }
}
