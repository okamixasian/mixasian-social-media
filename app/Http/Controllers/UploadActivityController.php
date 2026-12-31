<?php

namespace App\Http\Controllers;

use App\Models\ClientContentItem;
use App\Models\User;
use App\Services\VisibleClients;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UploadActivityController extends Controller
{
    public function __invoke(Request $request, VisibleClients $visibleClients): Response
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'client' => ['nullable', 'integer', 'min:1'],
            'uploader' => ['nullable', 'integer', 'min:1'],
            'format' => ['nullable', 'in:feed,reels,story'],
        ]);

        $today = CarbonImmutable::today(ClientContentItem::TIMEZONE);
        $date = isset($filters['date']) ? CarbonImmutable::parse($filters['date'], ClientContentItem::TIMEZONE) : $today;
        $start = $date->startOfMonth();
        $start->locale('id');
        $end = $date->endOfMonth();
        $clientId = isset($filters['client']) ? (int) $filters['client'] : null;
        $uploaderId = isset($filters['uploader']) ? (int) $filters['uploader'] : null;
        $format = isset($filters['format']) ? (string) $filters['format'] : null;

        $clients = $visibleClients->for($request, $request->user())->keyBy('id');
        abort_if($clientId !== null && ! $clients->has($clientId), 404);

        $uploads = ClientContentItem::query()->whereIntegerInRaw('client_id', $clients->modelKeys());
        $uploaders = User::query()->whereIn('id', (clone $uploads)->select('user_id'))
            ->orderBy('name')->orderBy('id')->get(['id', 'name'])->keyBy('id');
        abort_if($uploaderId !== null && ! $uploaders->has($uploaderId), 404);

        if ($clientId !== null) {
            $uploads->where('client_id', $clientId);
        }
        if ($uploaderId !== null) {
            $uploads->where('user_id', $uploaderId);
        }
        if ($format !== null) {
            $uploads->where('format', $format);
        }

        $rangeStartUtc = $start->startOfWeek(CarbonInterface::MONDAY)->startOfDay()->utc();
        $rangeEndUtc = $end->endOfWeek(CarbonInterface::SUNDAY)->addDay()->startOfDay()->utc();

        $counts = (clone $uploads)
            ->where('created_at', '>=', $rangeStartUtc)
            ->where('created_at', '<', $rangeEndUtc)
            ->get(['created_at'])
            ->countBy(fn (ClientContentItem $item): string => $item->created_at
                ->toImmutable()
                ->timezone(ClientContentItem::TIMEZONE)
                ->toDateString())
            ->all();

        $dayStartUtc = $date->startOfDay()->utc();
        $dayEndUtc = $date->addDay()->startOfDay()->utc();

        $entries = $uploads
            ->where('created_at', '>=', $dayStartUtc)
            ->where('created_at', '<', $dayEndUtc)
            ->with('author:id,name')
            ->latest('created_at')->latest('id')
            ->paginate(20)
            ->appends([...$filters, 'date' => $date->toDateString()])
            ->through(function (ClientContentItem $item) use ($clients): array {
                $local = $item->created_at->toImmutable()->timezone(ClientContentItem::TIMEZONE);

                return [
                    'id' => $item->id,
                    'time' => $local->format('H:i'),
                    'uploadedAt' => $local->toIso8601String(),
                    'clientName' => $clients->get($item->client_id)->name,
                    'uploaderName' => $item->author->name ?? 'Unknown',
                    'caption' => $item->caption,
                    'format' => $item->format,
                    'detailsUrl' => route('clients.show', [
                        'client' => $item->client_id,
                        'tab' => 'content',
                        'preview' => $item->id,
                    ], absolute: false),
                ];
            });

        return Inertia::render('upload-activity', [
            'calendar' => [
                'date' => $date->toDateString(),
                'today' => $today->toDateString(),
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
                'previous' => $date->subMonthNoOverflow()->toDateString(),
                'next' => $date->addMonthNoOverflow()->toDateString(),
                'label' => $start->translatedFormat('F Y'),
            ],
            'counts' => $counts,
            'uploads' => $entries,
            'clients' => $clients->values(),
            'uploaders' => $uploaders->values(),
            'filters' => [
                'client' => $clientId,
                'uploader' => $uploaderId,
                'format' => $format,
            ],
        ]);
    }
}
