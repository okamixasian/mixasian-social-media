<?php

namespace App\Http\Controllers;

use App\Models\ClientContentItem;
use App\Models\User;
use App\Models\VideoUpload;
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
        ]);

        $today = CarbonImmutable::today(ClientContentItem::TIMEZONE);
        $date = isset($filters['date']) ? CarbonImmutable::parse($filters['date'], ClientContentItem::TIMEZONE) : $today;
        $start = $date->startOfMonth();
        $start->locale('id');
        $end = $date->endOfMonth();
        $clientId = isset($filters['client']) ? (int) $filters['client'] : null;
        $uploaderId = isset($filters['uploader']) ? (int) $filters['uploader'] : null;

        $clients = $visibleClients->for($request, $request->user())->keyBy('id');
        abort_if($clientId !== null && ! $clients->has($clientId), 404);

        $uploads = VideoUpload::query()->whereIntegerInRaw('client_id', $clients->modelKeys());
        $uploaders = User::query()->whereIn('id', (clone $uploads)->select('user_id'))
            ->orderBy('name')->orderBy('id')->get(['id', 'name'])->keyBy('id');
        abort_if($uploaderId !== null && ! $uploaders->has($uploaderId), 404);

        if ($clientId !== null) {
            $uploads->where('client_id', $clientId);
        }
        if ($uploaderId !== null) {
            $uploads->where('user_id', $uploaderId);
        }

        $counts = (clone $uploads)
            ->whereBetween('wita_date', [
                $start->startOfWeek(CarbonInterface::MONDAY)->toDateString(),
                $end->endOfWeek(CarbonInterface::SUNDAY)->toDateString(),
            ])
            ->toBase()->selectRaw('wita_date, count(*) as total')
            ->groupBy('wita_date')->pluck('total', 'wita_date');

        $entries = $uploads->where('wita_date', $date->toDateString())
            ->with('contentItem:id,client_id,caption')
            ->latest('uploaded_at')->latest('id')->paginate(20)
            ->appends([...$filters, 'date' => $date->toDateString()])
            ->through(function (VideoUpload $upload) use ($clients): array {
                $item = $upload->contentItem?->client_id === $upload->client_id ? $upload->contentItem : null;
                $local = $upload->uploaded_at->timezone(ClientContentItem::TIMEZONE);

                return [
                    'id' => $upload->id,
                    'time' => $local->format('H:i'),
                    'uploadedAt' => $local->toIso8601String(),
                    'clientName' => $clients->get($upload->client_id)->name,
                    'uploaderName' => $upload->uploader_name,
                    'caption' => $item?->caption,
                    'format' => $upload->format,
                    'detailsUrl' => $item === null ? null : route('clients.show', [
                        'client' => $upload->client_id, 'tab' => 'content', 'preview' => $item->id,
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
            'filters' => ['client' => $clientId, 'uploader' => $uploaderId],
        ]);
    }
}
