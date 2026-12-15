<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClientScheduleContext;
use App\Http\Requests\StoreClientContentRequest;
use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\VideoUpload;
use App\Services\ScheduleClientContentPublication;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ClientContentController extends Controller
{
    public function store(StoreClientContentRequest $request, Client $client, ScheduleClientContentPublication $publication): RedirectResponse
    {
        $context = ClientScheduleContext::from($request);
        $this->validateAvailableClient($client);
        $data = $request->validated();
        $slot = isset($data['slot']) ? $this->parseSlot($data['slot']) : null;
        $directory = $client->contentStorageDirectory().'/'.Str::uuid();

        try {
            $media = array_map(fn (UploadedFile $file) => $this->storeFile($file, $directory), $data['media'] ?? []);
            $cover = isset($data['cover']) ? $this->storeFile($data['cover'], $directory) : null;
            $music = isset($data['music']) ? $this->storeFile($data['music'], $directory) : null;

            DB::transaction(function () use ($client, $request, $data, $media, $cover, $music, $slot, $publication): void {
                $lockedClient = $this->lockClient($client);
                $this->validateAvailableClient($lockedClient);

                $item = $lockedClient->contentItems()->create([
                    ...$this->contentFields($data),
                    'title' => $data['title'] ?? 'Untitled draft',
                    'user_id' => $request->user()->getAuthIdentifier(),
                    'media' => $media,
                    'cover' => $cover,
                    'music' => $music,
                    'proposed_at' => $slot ? $this->availableSlot($lockedClient, $slot) : null,
                ]);

                VideoUpload::recordVideos($item, $request->user(), $media);

                if ($slot !== null) {
                    $publication->schedule($lockedClient, $item, 'slot');
                }
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->deleteDirectory($directory);

            throw $exception;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $slot ? 'Automatic publication scheduled.' : 'Draft saved.']);

        return $context?->redirect($client, $slot)
            ?? ($slot ? $this->agendaRedirect($client, $slot) : $this->contentRedirect($client));
    }

    public function update(StoreClientContentRequest $request, Client $client, ClientContentItem $contentItem): RedirectResponse
    {
        $data = $request->validated();
        $directory = $client->contentStorageDirectory().'/'.Str::uuid();

        try {
            $media = isset($data['media']) ? array_map(fn (UploadedFile $file) => $this->storeFile($file, $directory), $data['media']) : null;
            $cover = isset($data['cover']) ? $this->storeFile($data['cover'], $directory) : null;
            $music = isset($data['music']) ? $this->storeFile($data['music'], $directory) : null;

            $replaced = DB::transaction(function () use ($client, $request, $contentItem, $data, $media, $cover, $music): array {
                $draft = $this->lockDraft($this->lockClient($client), $contentItem);

                if ($media === null && $draft->format !== $data['format']) {
                    throw ValidationException::withMessages(['media' => 'Choose new media when changing the content type.']);
                }

                $replaceCover = $cover !== null || $data['format'] !== 'reels' || ($data['remove_cover'] ?? false);
                $replaceMusic = $music !== null || $draft->format !== $data['format'] || ($data['remove_music'] ?? false);
                $replaced = $media === null ? [] : $draft->media;
                if ($replaceMusic && $draft->music !== null) {
                    $replaced[] = $draft->music;
                }
                $musicVideo = $draft->musicVideo();
                if (($replaceMusic || $media !== null) && $musicVideo !== null) {
                    $replaced[] = $musicVideo;
                }
                if ($replaceCover && $draft->cover !== null) {
                    $replaced[] = $draft->cover;
                }

                $draft->update([
                    ...$this->contentFields($data),
                    'media' => $media ?? $draft->media,
                    'cover' => $replaceCover ? $cover : $draft->cover,
                    'music' => $replaceMusic ? $music : $draft->music,
                ]);

                VideoUpload::recordVideos($draft, $request->user(), $media ?? []);

                return $replaced;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->deleteDirectory($directory);

            throw $exception;
        }

        Storage::disk('local')->delete(array_column($replaced, 'path'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft updated.']);

        return $this->contentRedirect($client);
    }

    public function destroy(Client $client, ClientContentItem $contentItem): RedirectResponse
    {
        $files = DB::transaction(function () use ($client, $contentItem): array {
            $draft = $this->lockDraft($this->lockClient($client), $contentItem);
            $files = array_filter([...$draft->media, $draft->cover, $draft->music, $draft->musicVideo()]);
            $draft->delete();

            return $files;
        });

        Storage::disk('local')->delete(array_column($files, 'path'));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft deleted.']);

        return $this->contentRedirect($client);
    }

    public function schedule(Request $request, Client $client, ClientContentItem $contentItem, ScheduleClientContentPublication $publication): RedirectResponse
    {
        $context = ClientScheduleContext::from($request);
        $data = $request->validate([
            'slot' => ['required', 'date_format:Y-m-d H:i'],
            'from_unscheduled' => ['sometimes', 'boolean'],
        ]);
        $slot = $this->parseSlot($data['slot']);

        DB::transaction(function () use ($client, $contentItem, $slot, $data, $publication): void {
            $lockedClient = $this->lockClient($client);
            $this->validateAvailableClient($lockedClient, field: 'slot');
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

            $item->proposed_at = $this->availableSlot($lockedClient, $slot, $item->id);
            if ($item->status === 'scheduled') {
                $item->publications()->where('status', 'pending')->update(['available_at' => $item->proposed_at]);
                $item->save();
            } else {
                $publication->schedule($lockedClient, $item, 'slot');
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Automatic publication scheduled.']);

        return $context?->redirect($client, $slot) ?? $this->agendaRedirect($client, $slot);
    }

    public function media(Client $client, ClientContentItem $contentItem, string $asset): BinaryFileResponse
    {
        return $this->mediaResponse(match ($asset) {
            'cover' => $contentItem->cover,
            'music' => $contentItem->music,
            default => $contentItem->media[(int) $asset] ?? null,
        });
    }

    public function publicationMedia(string $contentItem, string $asset): BinaryFileResponse
    {
        $item = ClientContentItem::query()->findOrFail($contentItem);

        return $this->mediaResponse($asset === 'cover' ? $item->cover : $item->mediaForPublication()[(int) $asset] ?? null);
    }

    /** @param array{path: string, name: string, mime: string}|null $file */
    private function mediaResponse(?array $file): BinaryFileResponse
    {
        abort_if($file === null, 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($file['path']), 404);

        return response()->file($disk->path($file['path']), [
            'Content-Type' => $file['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ])->setPrivate();
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function contentFields(array $data): array
    {
        return [
            ...Arr::only($data, ['title', 'format', 'platforms']),
            'caption' => $data['caption'] ?? null,
            'link_label' => $data['link_label'] ?? null,
        ];
    }

    private function lockClient(Client $client): Client
    {
        return Client::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();
    }

    private function lockDraft(Client $client, ClientContentItem $item): ClientContentItem
    {
        return $client->contentItems()->whereKey($item->id)->where('status', 'draft')->lockForUpdate()->firstOrFail();
    }

    private function parseSlot(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, ClientContentItem::TIMEZONE);
    }

    private function availableSlot(Client $client, CarbonImmutable $slot, ?int $contentId = null): CarbonImmutable
    {
        $day = $client->scheduleDays()[$slot->dayOfWeekIso - 1];
        if (! $slot->isFuture() || ! $day['enabled'] || ! in_array($slot->format('H:i'), $day['times'], true)) {
            throw ValidationException::withMessages(['slot' => 'This slot is no longer available. Choose another slot.']);
        }

        $utc = $slot->utc();
        if ($client->contentItems()->where('proposed_at', $utc)->when($contentId !== null, fn ($query) => $query->whereKeyNot($contentId))->exists()) {
            throw ValidationException::withMessages(['slot' => 'This slot already contains content. Choose another slot.']);
        }

        return $utc;
    }

    private function agendaRedirect(Client $client, CarbonImmutable $slot): RedirectResponse
    {
        return to_route('clients.show', ['client' => $client, 'week' => $slot->startOfWeek(CarbonInterface::MONDAY)->toDateString()]);
    }

    private function contentRedirect(Client $client): RedirectResponse
    {
        return to_route('clients.show', ['client' => $client, 'tab' => 'content']);
    }

    private function validateAvailableClient(Client $client, string $field = 'media'): void
    {
        if (! $client->is_active) {
            throw ValidationException::withMessages([$field => 'Activate this client before adding content.']);
        }
    }

    /** @return array{path: string, name: string, mime: string} */
    private function storeFile(UploadedFile $file, string $directory): array
    {
        $path = $file->store($directory, 'local');

        if ($path === false) {
            throw new RuntimeException('Unable to save the uploaded content.');
        }

        return [
            'path' => $path,
            'name' => Str::limit($file->getClientOriginalName(), 180, ''),
            'mime' => $file->getMimeType() ?? 'application/octet-stream',
        ];
    }
}
