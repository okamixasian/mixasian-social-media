<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $client_id
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable $end_date
 * @property int $last_version_no
 * @property int|null $latest_version_no
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['client_id', 'start_date', 'end_date', 'last_version_no', 'latest_version_no'])]
class Report extends Model
{
    /** @use HasFactory<ReportFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'last_version_no' => 'integer',
            'latest_version_no' => 'integer',
        ];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return HasMany<ReportRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(ReportRun::class);
    }

    /** @return HasOne<ReportRun, $this> */
    public function latestRun(): HasOne
    {
        return $this->hasOne(ReportRun::class)->latestOfMany();
    }

    /** @return HasMany<ReportVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ReportVersion::class)->orderByDesc('version_no');
    }

    /** @return HasOne<ReportVersion, $this> */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(ReportVersion::class)->ofMany('version_no', 'max');
    }

    /** @return HasMany<ReportEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ReportEvent::class);
    }

    /** @param Builder<Report> $query */
    #[Scope]
    protected function forPeriod(Builder $query, string $startDate, string $endDate): void
    {
        $query->whereDate('start_date', $startDate)
            ->whereDate('end_date', $endDate);
    }
}
