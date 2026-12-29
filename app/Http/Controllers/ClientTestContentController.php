<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerateTestContentRequest;
use App\Models\Client;
use App\Services\TestContentBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ClientTestContentController extends Controller
{
    public function preview(GenerateTestContentRequest $request, Client $client, TestContentBatch $batch): JsonResponse
    {
        $data = $request->validated();
        $formats = [];
        foreach (GenerateTestContentRequest::FORMATS as $format) {
            array_push($formats, ...array_fill(0, (int) $data[$format], $format));
        }

        $slots = ! isset($data['end'])
            ? $batch->oneTimeSlots($client, $data['start'], $data['times'], count($formats))
            : array_keys($batch->freeSlots($client, $data['start'], $data['end'], $data['times']));
        $items = [];
        foreach ($batch->titles($formats) as $index => $title) {
            $items[] = [
                'title' => $title,
                'format' => $formats[$index],
                'slot' => $slots[$index] ?? null,
            ];
        }

        return response()->json([
            'slots' => $slots,
            'items' => $items,
            'end' => $data['end'] ?? ($slots === [] ? null : substr($slots[array_key_last($slots)], 0, 10)),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(GenerateTestContentRequest $request, Client $client, TestContentBatch $batch): RedirectResponse
    {
        $data = $request->validated();
        $created = $batch->save($client, $request->user(), $data['start'], $data['end'] ?? null, $data['items'], $data['media'] ?? [], $data['times'] ?? []);
        Inertia::flash('testDrafts', $created);

        return to_route('clients.show', ['client' => $client, 'tab' => 'content']);
    }
}
