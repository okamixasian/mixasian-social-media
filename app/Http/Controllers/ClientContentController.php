<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClientScheduleContext;
use App\Http\Requests\StoreClientContentRequest;
use App\Models\Client;
use App\Models\ClientContentItem;
use App\Services\ClientContentFiles;
use App\Services\CreateClientContent;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ClientContentController extends Controller
{
    public function __construct(private ClientContentFiles $files, private CreateClientContent $creator) {}

    public function presignMedia(Request $request, Client $client): JsonResponse
    {
        abort_unless($this->files->usesDirectUploads(), 404);
        $this->creator->validateAvailableClient($client);

        $data = $request->validate([
            'format' => ['required', 'in:feed,reels,story'],
            'files' => ['required', 'array', 'list', 'min:1', 'max:12'],
            'files.*.purpose' => ['required', 'in:media,cover,music'],
            'files.*.name' => ['required', 'string', 'max:255'],
            'files.*.mime' => ['required', 'string', 'max:100'],
            'files.*.size' => ['required', 'integer', 'min:1', 'max:'.StoreClientContentRequest::MAX_VIDEO_BYTES],
        ]);

        $format = $data['format'];
        $prefix = $request->routeIs('clients.bulk-schedule.presign') ? '/bulk-' : '/';
        $directory = $client->contentStorageDirectory().$prefix.Str::uuid();
        $total = 0;
        $mediaCount = 0;
        $coverCount = 0;
        $musicCount = 0;
        $targets = [];

        foreach ($data['files'] as $index => $file) {
            $purpose = $file['purpose'];
            $mime = $file['mime'];
            $size = (int) $file['size'];
            $total += $size;

            if ($purpose === 'media') {
                $mediaCount++;
                $allowed = StoreClientContentRequest::allowedMediaMimes($format);
                $max = StoreClientContentRequest::maxBytesForMime($mime);
                if (! in_array($mime, $allowed, true)) {
                    throw ValidationException::withMessages(["files.$index.mime" => 'Choose a file in a supported format.']);
                }
                if ($size > $max) {
                    throw ValidationException::withMessages(["files.$index.size" => 'A selected media file exceeds the allowed size limit.']);
                }
            } elseif ($purpose === 'cover') {
                $coverCount++;
                if ($format !== 'reels' || ! in_array($mime, StoreClientContentRequest::IMAGE_MIMES, true) || $size > StoreClientContentRequest::MAX_IMAGE_BYTES) {
                    throw ValidationException::withMessages(["files.$index.mime" => 'Reels cover must be a JPEG, PNG, or WebP image up to 8 MB.']);
                }
            } else {
                $musicCount++;
                if ($format === 'feed' || ! in_array($mime, StoreClientContentRequest::AUDIO_MIMES, true) || $size > StoreClientContentRequest::MAX_AUDIO_BYTES) {
                    throw ValidationException::withMessages(["files.$index.mime" => 'Music must be an MP3 or WAV file up to 8 MB.']);
                }
            }

            $target = $this->files->presignUpload($client, $directory, $file['name'], $mime, $size);
            $this->files->registerPresignedUpload($client, (int) $request->user()->getAuthIdentifier(), $target['path']);

            $targets[] = [
                'purpose' => $purpose,
                'index' => $index,
                ...$target,
            ];
        }

        $maxMedia = $format === 'feed' ? 10 : 1;
        if ($mediaCount > $maxMedia || $coverCount > 1 || $musicCount > 1) {
            throw ValidationException::withMessages(['files' => 'Too many files selected for this content type.']);
        }
        if ($total > StoreClientContentRequest::MAX_TOTAL_BYTES) {
            throw ValidationException::withMessages(['files' => 'The total upload must be 48 MB or smaller.']);
        }

        return response()->json(['uploads' => $targets])->header('Cache-Control', 'private, no-store');
    }

    public function store(StoreClientContentRequest $request, Client $client): RedirectResponse
    {
        $context = ClientScheduleContext::from($request);
        $slot = $this->creator->save($client, $request->user(), $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __($slot ? 'Automatic publication scheduled.' : 'Draft saved.')]);

        return $context?->redirect($client, $slot)
            ?? ($slot ? $this->agendaRedirect($client, $slot) : $this->contentRedirect($client));
    }

    public function update(StoreClientContentRequest $request, Client $client, ClientContentItem $contentItem): RedirectResponse
    {
        $context = ClientScheduleContext::from($request);
        $slot = $this->creator->save($client, $request->user(), $request->validated(), $contentItem);
        Inertia::flash('toast', ['type' => 'success', 'message' => __($slot ? 'Schedule updated.' : 'Draft updated.')]);

        return $context?->redirect($client, $slot) ?? $this->contentRedirect($client);
    }

    public function destroy(Client $client, ClientContentItem $contentItem): RedirectResponse
    {
        [$files, $isDraft] = DB::transaction(function () use ($client, $contentItem): array {
            $item = $this->lockDeletable($this->lockClient($client), $contentItem);
            $files = array_filter([...$item->media, $item->cover, $item->music, $item->musicVideo()]);
            $isDraft = $item->status === 'draft';
            $item->delete();

            return [$files, $isDraft];
        });

        $this->files->removeUnused($client, array_column($files, 'path'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __($isDraft ? 'Draft deleted.' : 'Content deleted.')]);

        return $this->contentRedirect($client);
    }

    public function schedule(Request $request, Client $client, ClientContentItem $contentItem): RedirectResponse
    {
        $context = ClientScheduleContext::from($request);
        $data = $request->validate([
            'slot' => ['required', 'date_format:Y-m-d H:i'],
            'from_unscheduled' => ['sometimes', 'boolean'],
        ]);
        $slot = $this->creator->parseSlot($data['slot']);

        DB::transaction(function () use ($client, $contentItem, $slot, $data): void {
            $lockedClient = $this->lockClient($client);
            $lockedClient->setRelation('metaConnection', $lockedClient->metaConnection()->lockForUpdate()->first());
            $item = $lockedClient->contentItems()->whereKey($contentItem->id)->lockForUpdate()->firstOrFail();

            if (! in_array($item->status, ['draft', 'scheduled'], true)) {
                throw ValidationException::withMessages(['slot' => 'This content can no longer be rescheduled.']);
            }
            if ($item->media === []) {
                throw ValidationException::withMessages(['slot' => 'Add media before scheduling this draft.']);
            }
            if (($data['from_unscheduled'] ?? false) && $item->proposed_at !== null && ! $item->proposed_at->equalTo($slot)) {
                throw ValidationException::withMessages(['slot' => 'This draft is already on the schedule. Choose another draft.']);
            }

            if ($item->status === 'scheduled') {
                $this->creator->checkScheduledItem($lockedClient, $item);
            }
            $this->creator->savePublishingTime($lockedClient, $item, $slot, 'slot');
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Automatic publication scheduled.']);

        return $context?->redirect($client, $slot) ?? $this->contentRedirect($client);
    }

    public function media(Client $client, ClientContentItem $contentItem, string $asset): BinaryFileResponse|RedirectResponse
    {
        return $this->mediaResponse(match ($asset) {
            'cover' => $contentItem->cover,
            'music' => $contentItem->music,
            default => $contentItem->media[(int) $asset] ?? null,
        });
    }

    public function publicationMedia(string $contentItem, string $asset): BinaryFileResponse|RedirectResponse
    {
        abort_if($this->files->isRemote(), 404);

        $item = ClientContentItem::query()->findOrFail($contentItem);

        return $this->mediaResponse($asset === 'cover' ? $item->cover : $item->mediaForPublication()[(int) $asset] ?? null);
    }

    /** @param array{path: string, name: string, mime: string}|null $file */
    private function mediaResponse(?array $file): BinaryFileResponse|RedirectResponse
    {
        abort_if($file === null, 404);

        if ($this->files->isRemote()) {
            $url = $this->files->publicUrl($file['path']);
            abort_if($url === null, 404);

            return redirect()->away($url);
        }

        $disk = $this->files->disk();
        abort_unless($disk->exists($file['path']), 404);

        return response()->file($disk->path($file['path']), [
            'Content-Type' => $file['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ])->setPrivate();
    }

    private function lockClient(Client $client): Client
    {
        return Client::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();
    }

    private function lockDeletable(Client $client, ClientContentItem $item): ClientContentItem
    {
        $locked = $client->contentItems()->whereKey($item->id)->whereIn('status', ['draft', 'scheduled', 'failed'])->lockForUpdate()->firstOrFail();

        if ($locked->status === 'scheduled') {
            $publications = $locked->publications()->orderBy('id')->lockForUpdate()->get();
            if ($publications->contains(fn ($target) => ! $target->isUnstarted())) {
                throw ValidationException::withMessages(['content' => __('Publishing has already started. This content can no longer be deleted.')]);
            }
        }

        return $locked;
    }

    private function agendaRedirect(Client $client, CarbonImmutable $slot): RedirectResponse
    {
        return to_route('clients.show', ['client' => $client, 'week' => $slot->startOfWeek(CarbonInterface::MONDAY)->toDateString()]);
    }

    private function contentRedirect(Client $client): RedirectResponse
    {
        return to_route('clients.show', ['client' => $client, 'tab' => 'content']);
    }
}
