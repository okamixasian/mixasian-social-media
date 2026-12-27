<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientContentItem;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ScheduleController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $filters = $request->validate([
            'week' => ['nullable', 'date_format:Y-m-d'],
            'client' => ['nullable', 'integer', 'min:1'],
            'platform' => ['nullable', 'in:all,instagram,facebook'],
        ]);

        $today = CarbonImmutable::today(ClientContentItem::TIMEZONE);
        $date = isset($filters['week']) ? CarbonImmutable::parse($filters['week'], ClientContentItem::TIMEZONE) : $today;
        $week = $date->startOfWeek(CarbonInterface::MONDAY)->settings(['locale' => 'id']);
        $sunday = $week->addDays(6);
        $clientId = isset($filters['client']) ? (int) $filters['client'] : null;
        $platform = $filters['platform'] ?? 'all';

        $clients = Client::query()
            ->visibleTo($request->user())
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->keyBy('id');

        abort_if($clientId !== null && ! $clients->has($clientId), 404);

        $itemsByDay = ClientContentItem::query()
            ->whereIntegerInRaw('client_id', $clientId === null ? $clients->modelKeys() : [$clientId])
            ->where('status', '!=', 'draft')
            ->where('proposed_at', '>=', $week->utc())
            ->where('proposed_at', '<', $week->addWeek()->utc())
            ->when($platform !== 'all', fn (Builder $items) => $items->whereJsonContains('platforms', $platform))
            ->orderBy('proposed_at')
            ->orderBy('id')
            ->get(['id', 'client_id', 'title', 'proposed_at', 'format', 'platforms', 'status'])
            ->mapToGroups(function (ClientContentItem $item) use ($clients): array {
                $localTime = $item->proposed_at->copy()->timezone(ClientContentItem::TIMEZONE);

                return [$localTime->toDateString() => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'format' => $item->format,
                    'status' => $item->status,
                    'platforms' => $item->platforms,
                    'clientName' => $clients->get($item->client_id)->name,
                    'time' => $localTime->format('H:i'),
                    'scheduledAt' => $localTime->toIso8601String(),
                    'detailsUrl' => route('clients.show', [
                        'client' => $item->client_id, 'tab' => 'content', 'preview' => $item->id,
                    ], absolute: false),
                ]];
            });

        $days = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $day = $week->addDays($offset);
            $key = $day->toDateString();
            $days[] = [
                'date' => $key,
                'name' => $day->translatedFormat('l'),
                'label' => $day->translatedFormat('j M'),
                'items' => $itemsByDay->get($key)?->all() ?? [],
            ];
        }

        $startFormat = $week->isSameMonth($sunday) ? 'j' : ($week->isSameYear($sunday) ? 'j M' : 'j M Y');

        return Inertia::render('schedule', [
            'week' => [
                'start' => $week->toDateString(),
                'previous' => $week->subWeek()->toDateString(),
                'next' => $week->addWeek()->toDateString(),
                'today' => $today->toDateString(),
                'label' => $week->translatedFormat($startFormat).' – '.$sunday->translatedFormat('j M Y'),
            ],
            'days' => $days,
            'clients' => $clients->values(),
            'filters' => ['client' => $clientId, 'platform' => $platform],
        ]);
    }
}
