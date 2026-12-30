<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Services\ClientAgenda;
use App\Services\ClientContentFiles;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ClientScheduleShareController extends Controller
{
    public function index(Client $client): JsonResponse
    {
        $token = $client->schedule_share_token;

        return response()->json([
            'url' => $token ? route('schedule.shared.show', [$client, $token]) : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Client $client): JsonResponse
    {
        $current = DB::transaction(function () use ($client): Client {
            $locked = Client::query()->lockForUpdate()->findOrFail($client->id);
            if ($locked->schedule_share_token === null) {
                $locked->schedule_share_token = Str::random(64);
                $locked->save();
            }

            return $locked;
        });

        return $this->index($current);
    }

    public function destroy(Client $client): JsonResponse
    {
        $client->forceFill(['schedule_share_token' => null])->save();

        return $this->index($client);
    }

    public function show(Request $request, Client $client, string $token, ClientAgenda $agenda): Response
    {
        abort_unless($client->acceptsScheduleToken($token), 404);
        $query = Validator::make($request->query(), [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'view' => ['nullable', 'in:week,month'],
            'layout' => ['nullable', 'in:list,schedule'],
        ]);
        abort_if($query->fails(), 404);
        $filters = $query->validated();
        $today = CarbonImmutable::today(ClientContentItem::TIMEZONE);
        $date = isset($filters['date']) ? CarbonImmutable::parse($filters['date'], ClientContentItem::TIMEZONE) : $today;

        Inertia::pullFlashed($request);
        $response = Inertia::render('shared-schedule', [
            'client' => $client->only(['id', 'name']),
            'token' => $token,
            'agenda' => [
                ...$agenda->forPeriod($client, $date, $today, $filters['view'] ?? 'week',
                    fn (ClientContentItem $item): array => $this->preview($client, $token, $item),
                    readOnly: true,
                ),
                'layout' => $filters['layout'] ?? null,
            ],
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');

        return $response;
    }

    public function media(Client $client, string $token, int $item, string $asset, ClientContentFiles $files): Response
    {
        abort_unless($client->acceptsScheduleToken($token), 404);
        $content = $client->contentItems()->whereIn('status', ClientContentItem::SHARED_SCHEDULE_STATUSES)
            ->whereNotNull('proposed_at')->findOrFail($item);
        $file = $asset === 'cover' ? $content->cover : ($content->mediaForPublication()[(int) $asset] ?? null);
        abort_unless($file && $files->isValidClientPath($client, $file['path'])
            && ! str_starts_with($file['path'], $client->contentStorageDirectory().'/bulk-drafts/')
            && in_array($file['mime'], ['image/jpeg', 'image/png', 'image/webp', 'video/mp4'], true), 404);

        $disk = $files->disk();
        abort_unless($disk->exists($file['path']), 404);
        $headers = [
            'Content-Type' => $file['mime'],
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, noarchive',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ];
        if (! $files->isRemote()) {
            return response()->file($disk->path($file['path']), $headers)->setPrivate();
        }

        // Jangan teruskan URL publik R2 agar pencabutan tautan juga berlaku untuk media.
        $stream = $disk->readStream($file['path']);
        abort_unless(is_resource($stream), 404);

        return response()->stream(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, $headers);
    }

    /** @return array<string, mixed> */
    private function preview(Client $client, string $token, ClientContentItem $item): array
    {
        $time = $item->proposed_at?->copy()->timezone(ClientContentItem::TIMEZONE);
        $url = fn (int|string $asset): string => route('schedule.shared.media', [$client, $token, $item->id, $asset], absolute: false);
        $media = $item->mediaForPublication();

        return [
            ...$item->only(['id', 'caption', 'format', 'platforms', 'status']),
            'proposedAt' => $time?->format('d M Y, H:i'),
            'proposedAtIso' => $time?->toIso8601String(),
            'media' => array_map(fn (array $file, int $index): array => [
                'url' => $url($index),
                'name' => 'Preview '.($index + 1),
                'video' => $file['mime'] === 'video/mp4',
            ], $media, array_keys($media)),
            'coverUrl' => $item->cover ? $url('cover') : null,
            'author' => null,
            'link_label' => null,
            'music' => null,
            'musicVideoReady' => false,
            'publications' => [],
            'canEditScheduled' => false,
            'canPublish' => false,
            'canReschedule' => false,
        ];
    }
}
