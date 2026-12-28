<?php

use App\Jobs\ConfirmInstagramPublication;
use App\Jobs\PublishClientContent;
use App\Models\ClientContentPublication;
use App\Services\SyncDuePublicationInsights;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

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

if (app()->isLocal()) {
    Schedule::command('debugbar:clear')->hourly();
}
