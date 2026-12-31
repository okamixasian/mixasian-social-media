<?php

use App\Jobs\ConfirmInstagramPublication;
use App\Jobs\PublishClientContent;
use App\Models\ClientContentPublication;
use App\Services\MetaPublicationException;
use App\Services\ScheduleClientContentPublication;
use App\Services\SyncDuePublicationInsights;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('content:reconcile {publication} {--client=} {--apply}', function (ScheduleClientContentPublication $service): int {
    $publication = $this->argument('publication');
    $client = $this->option('client');
    $validId = static fn (mixed $value): bool => (is_int($value) || is_string($value)) && ctype_digit((string) $value);
    if (! $validId($publication) || ($client !== null && ! $validId($client))) {
        $this->error('Provide numeric publication and client IDs.');

        return 1;
    }
    $target = ClientContentPublication::query()->with('contentItem.client.metaConnection')
        ->when($client !== null, fn ($query) => $query->whereRelation('contentItem', 'client_id', $client))
        ->whereKey($publication)->first();
    if (! $target) {
        $this->error('Publication not found.');

        return 1;
    }
    try {
        $this->line($service->reconcile($target, (bool) $this->option('apply')));
    } catch (MetaPublicationException $error) {
        $this->error('Verification failed. No changes made. '.$error->getMessage());

        return 1;
    }

    return 0;
})->purpose('Check one publication without resending it. Only --apply saves confirmed results.');

Artisan::command('content:publish-due', function (): void {
    ClientContentPublication::query()->due()
        ->select(['id', 'client_content_item_id'])
        ->chunkById(100, function ($publications): void {
            foreach ($publications as $publication) {
                PublishClientContent::dispatch($publication->id, $publication->client_content_item_id)
                    ->onQueue(PublishClientContent::QUEUE);
            }
        });
})->purpose('Queue scheduled content whose publication time is due');

Artisan::command('content:confirm-instagram', function (): void {
    ClientContentPublication::query()->instagramConfirmationDue()
        ->select('id')
        ->chunkById(100, function ($publications): void {
            foreach ($publications as $publication) {
                ConfirmInstagramPublication::dispatch($publication->id)->onQueue(PublishClientContent::QUEUE);
            }
        });
})->purpose('Confirm Instagram publications whose send result was uncertain');

Artisan::command('content:sync-insights', function (SyncDuePublicationInsights $sync): void {
    $sync->handle(limit: 5);
})->purpose('Refresh saved Instagram and Facebook publication insights');

Schedule::command('content:sync-insights')->everyFifteenMinutes()->withoutOverlapping(10);
Schedule::command('content:publish-due')->everyMinute()->withoutOverlapping(5);
Schedule::command('content:confirm-instagram')->everyTwoMinutes()->withoutOverlapping(5);

if (config('services.reports.enabled') && config('services.reports.driver') === 'scheduler') {
    Schedule::command('reports:tick --budget=20')->everyMinute()->withoutOverlapping(5)->runInBackground();
}

// Pembersihan laporan tetap berjalan meski modul dimatikan.
Schedule::command('reports:purge')->daily()->withoutOverlapping(10);

if (app()->isLocal()) {
    Schedule::command('debugbar:clear')->hourly();
}
