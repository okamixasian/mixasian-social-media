<?php

namespace App\Services;

use App\Models\ClientContentPublication;
use Illuminate\Database\Eloquent\Builder;

class SyncDuePublicationInsights
{
    public function __construct(private MetaPublicationInsights $insights) {}

    public function handle(int $limit = 5): int
    {
        $now = now();
        $publications = ClientContentPublication::query()->published()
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
            ->limit($limit)
            ->get();

        $publications->each(fn (ClientContentPublication $publication) => $this->insights->sync($publication));

        return $publications->count();
    }
}
