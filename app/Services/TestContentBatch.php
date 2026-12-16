<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientContentItem;
use App\Models\User;
use App\Models\VideoUpload;
use Carbon\CarbonImmutable;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class TestContentBatch
{
    public function __construct(private ClientContentFiles $files, private ScheduleClientContentPublication $publication) {}

    /**
     * @param  list<string>  $times
     * @return list<string>
     */
    public function oneTimeSlots(Client $client, string $start, array $times, int $count): array
    {
        $day = CarbonImmutable::parse($start, ClientContentItem::TIMEZONE)->max(CarbonImmutable::today(ClientContentItem::TIMEZONE));
        $slots = [];

        // Scan in windows so a fully booked month does not limit the batch.
        while (count($slots) < $count) {
            $last = $day->addDays(29);
            if ($last->year > 9999) {
                throw ValidationException::withMessages(['start' => 'Choose an earlier start date.']);
            }
            $available = $this->freeSlots($client, $day->toDateString(), $last->toDateString(), $times);
            array_push($slots, ...array_keys($available));
            $day = $last->addDay();
        }

        return array_slice($slots, 0, $count);
    }

    /**
     * @param  list<string>|null  $times
     * @return array<string, CarbonImmutable> WITA slot labels keyed to UTC timestamps.
     */
    public function freeSlots(Client $client, string $start, string $end, ?array $times = null): array
    {
        if (! $client->is_active) {
            throw ValidationException::withMessages(['items' => 'Activate this client before adding content.']);
        }

        $first = CarbonImmutable::parse($start, ClientContentItem::TIMEZONE);
        $after = CarbonImmutable::parse($end, ClientContentItem::TIMEZONE)->addDay();
        $occupied = $client->contentItems()
            ->where('proposed_at', '>=', $first->utc())
            ->where('proposed_at', '<', $after->utc())
            ->pluck('proposed_at')
            ->mapWithKeys(fn (CarbonImmutable $time): array => [
                $time->timezone(ClientContentItem::TIMEZONE)->format('Y-m-d H:i') => true,
            ]);

        $slots = [];
        for ($day = $first; $day->lessThan($after); $day = $day->addDay()) {
            foreach ($times ?? $client->weeklyTimes($day) as $time) {
                $key = $day->toDateString().' '.$time;
                $slot = $day->setTimeFromTimeString($time);
                if ($slot->isFuture() && ! $occupied->has($key)) {
                    $slots[$key] = $slot->utc();
                }
            }
        }

        ksort($slots);

        return $slots;
    }

    /**
     * @param  array<int, string|null>  $slots
     * @return array<string, CarbonImmutable>
     */
    private function availableProposals(Client $client, string $start, array $slots): array
    {
        if (! $client->is_active) {
            throw ValidationException::withMessages(['items' => 'Activate this client before adding content.']);
        }

        $available = [];
        foreach ($slots as $key) {
            if ($key === null || substr($key, 0, 10) < $start) {
                continue;
            }
            $time = CarbonImmutable::parse($key, ClientContentItem::TIMEZONE);
            if ($time->isFuture()) {
                $available[$key] = $time->utc();
            }
        }

        foreach ($client->contentItems()->whereIn('proposed_at', array_values($available))->pluck('proposed_at') as $occupied) {
            unset($available[$occupied->timezone(ClientContentItem::TIMEZONE)->format('Y-m-d H:i')]);
        }

        return $available;
    }

    /**
     * @param  list<string>  $formats
     * @return list<string>
     */
    public function titles(array $formats): array
    {
        $counts = [];
        $titles = [];
        foreach ($formats as $format) {
            $counts[$format] = ($counts[$format] ?? 0) + 1;
            $titles[] = sprintf('TEST %s %02d', ucfirst($format), $counts[$format]);
        }

        return $titles;
    }

    /**
     * @param  list<array{format: string, target: string, slot?: string|null}>  $items
     * @param  array<string, UploadedFile>  $media
     * @return list<array{id: int, title: string, status: string, slot: string|null}>
     */
    public function save(Client $client, User $user, string $start, ?string $end, array $items, array $media): array
    {
        $directory = $client->contentStorageDirectory().'/'.Str::uuid();
        $titles = $this->titles(array_column($items, 'format'));

        try {
            $files = [];
            foreach ($items as $index => $item) {
                $format = $item['format'];
                $sample = match ($format) {
                    'feed' => 'feed.jpg',
                    'reels' => 'reels.mp4',
                    'story' => 'story.jpg',
                };
                $source = $media[$format] ?? new File(resource_path('test-content/'.$sample));
                $files[] = $this->files->store($source, $directory.'/'.$index);
            }

            return DB::transaction(function () use ($client, $user, $start, $end, $items, $media, $titles, $files): array {
                $locked = Client::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();
                $available = $end === null
                    ? $this->availableProposals($locked, $start, array_column($items, 'slot'))
                    : $this->freeSlots($locked, $start, $end);
                $errors = [];
                foreach ($items as $index => $item) {
                    $slot = $item['slot'] ?? null;
                    if ($slot !== null && ! isset($available[$slot])) {
                        $errors["items.$index.slot"] = $end === null
                            ? 'Choose a free future time on or after the start date (WITA).'
                            : 'This slot is unavailable. Choose another time or save without a slot.';
                    }
                }
                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }

                $saved = [];
                foreach ($items as $index => $item) {
                    $format = $item['format'];
                    $slot = $item['slot'] ?? null;
                    $draft = $locked->contentItems()->create([
                        'user_id' => $user->id,
                        'title' => $titles[$index],
                        'format' => $format,
                        'caption' => $format === 'story' ? null : $titles[$index].' · Mixasian preview',
                        'platforms' => $item['target'] === 'both' ? ['facebook', 'instagram'] : [$item['target']],
                        'media' => [$files[$index]],
                        'proposed_at' => $slot === null ? null : $available[$slot],
                    ]);

                    if ($slot !== null) {
                        try {
                            $this->publication->schedule($locked, $draft, "items.$index.publication");
                        } catch (ValidationException $exception) {
                            $errors += $exception->errors();

                            continue;
                        }
                    }

                    // Each upload is counted once, even when several items use independent copies.
                    if (isset($media[$format])) {
                        VideoUpload::recordVideos($draft, $user, [$files[$index]]);
                        unset($media[$format]);
                    }
                    $saved[] = ['id' => $draft->id, 'title' => $draft->title, 'status' => $draft->status ?? 'draft', 'slot' => $slot];
                }

                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }

                return $saved;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->deleteDirectory($directory);

            throw $exception;
        }
    }
}
