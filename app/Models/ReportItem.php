<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ReportItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $run_id
 * @property string $platform
 * @property string $asset_id
 * @property string $external_id
 * @property CarbonImmutable $published_at
 * @property string $format
 * @property string|null $permalink
 * @property string|null $excerpt
 * @property CarbonImmutable|null $measured_at
 * @property int|null $views
 * @property string $scope
 * @property int|null $organic_views
 * @property int|null $paid_views
 * @property string|null $eligibility_reason
 * @property string $source_status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'run_id',
    'platform',
    'asset_id',
    'external_id',
    'published_at',
    'format',
    'permalink',
    'excerpt',
    'measured_at',
    'views',
    'scope',
    'organic_views',
    'paid_views',
    'eligibility_reason',
    'source_status',
])]
class ReportItem extends Model
{
    /** @use HasFactory<ReportItemFactory> */
    use HasFactory;

    public const FORMATS = [
        'photo',
        'video',
        'reel',
        'carousel',
        'text_link',
        'story',
        'other',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'published_at' => 'immutable_datetime',
            'measured_at' => 'immutable_datetime',
            'views' => 'integer',
            'organic_views' => 'integer',
            'paid_views' => 'integer',
        ];
    }

    /** @return BelongsTo<ReportRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ReportRun::class, 'run_id');
    }

    public function hasMeasuredOrganicViews(): bool
    {
        return $this->organic_views !== null && $this->scope === 'organic';
    }

    public function hasMeasuredPaidViews(): bool
    {
        return $this->paid_views !== null;
    }
}
