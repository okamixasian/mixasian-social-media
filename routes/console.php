<?php

use App\Jobs\ConfirmInstagramPublication;
use App\Jobs\PublishClientContent;
use App\Models\ClientContentPublication;
use App\Services\MetaPublicationInsights;
use Illuminate\Database\Eloquent\Builder;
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

Artisan::command('content:sync-insights', function (MetaPublicationInsights $insights): void {
    $now = now();

    ClientContentPublication::query()->published()
        ->whereNotNull('post_id')
        ->whereNotNull('published_at')
        ->where(function (Builder $due) use ($now): void {
            $due->whereNull('insight_checked_at')
                ->orWhere(fn (Builder $story) => $story
                    ->where('platform', 'instagram')
                    ->whereRelation('contentItem', 'format', 'story')
                    ->where('published_at', '>', $now->copy()->subDay())
                    ->where('insight_checked_at', '<=', $now->copy()->subHour()))
                ->orWhere(fn (Builder $other) => $other
                    ->where('published_at', '>', $now->copy()->subDays(90))
                    ->where(fn (Builder $query) => $query
                        ->where('platform', 'facebook')
                        ->orWhereRelation('contentItem', 'format', '!=', 'story'))
                    ->where(fn (Builder $query) => $query
                        ->where('insight_checked_at', '<=', $now->copy()->subHours(6))
                        ->orWhere(fn (Builder $retry) => $retry->whereIn('insight_status', ['reconnect', 'error', 'unavailable'])
                            ->where('insight_checked_at', '<=', $now->copy()->subMinutes(30)))));
        })
        ->with('contentItem.client.metaConnection')
        ->orderByRaw('CASE WHEN insight_checked_at IS NULL THEN 0 ELSE 1 END')
        ->orderBy('insight_checked_at')
        ->orderByDesc('published_at')
        ->orderBy('id')
        ->limit(5)
        ->get()
        ->each(fn (ClientContentPublication $publication) => $insights->sync($publication));
})->purpose('Refresh saved Instagram and Facebook publication insights');

Schedule::command('content:sync-insights')->everyFifteenMinutes()->withoutOverlapping(10);
Schedule::command('content:publish-due')->everyMinute()->withoutOverlapping(5);
Schedule::command('content:confirm-instagram')->everyTwoMinutes()->withoutOverlapping(5);
