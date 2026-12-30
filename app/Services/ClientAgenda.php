<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientContentItem;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;

class ClientAgenda
{
    /**
     * @param  Closure(ClientContentItem): array<string, mixed>  $contentData
     * @return array<string, mixed>
     */
    public function forPeriod(Client $client, CarbonImmutable $date, CarbonImmutable $today, string $view, Closure $contentData, bool $readOnly = false): array
    {
        $month = $view === 'month';
        $start = $month ? $date->startOfMonth() : $date->startOfWeek(CarbonInterface::MONDAY);
        $start->locale('id');
        $end = $month ? $date->endOfMonth() : $start->addDays(6);
        $firstDay = $start->startOfWeek(CarbonInterface::MONDAY);
        $afterLastDay = $end->startOfWeek(CarbonInterface::MONDAY)->addWeek();
        $items = $client->contentItems();
        if ($readOnly) {
            $items->whereIn('status', ClientContentItem::SHARED_SCHEDULE_STATUSES);
        } else {
            $items->with(['author:id,name', 'publications']);
        }

        $itemsByDay = $items
            ->where('proposed_at', '>=', $firstDay->utc())
            ->where('proposed_at', '<', $afterLastDay->utc())
            ->orderBy('proposed_at')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (ClientContentItem $item): string => $item->proposed_at->copy()->timezone(ClientContentItem::TIMEZONE)->toDateString());

        $days = [];
        for ($day = $firstDay; $day->lessThan($afterLastDay); $day = $day->addDay()) {
            $dateKey = $day->toDateString();
            $slots = [];

            foreach ($itemsByDay->get($dateKey, []) as $item) {
                $time = $item->proposed_at->copy()->timezone(ClientContentItem::TIMEZONE)->format('H:i');
                $key = $dateKey.' '.$time;
                $slots[] = [
                    'time' => $time,
                    'slot' => $key,
                    'available' => false,
                    'content' => $contentData($item),
                ];
            }

            if ($slots !== []) {
                $days[] = [
                    'date' => $dateKey,
                    'day' => $day->format('l'),
                    'dayNumber' => $day->format('d'),
                    'month' => $day->format('M'),
                    'slots' => $slots,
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
}
