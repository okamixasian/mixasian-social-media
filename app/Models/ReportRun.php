<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ReportRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $report_id
 * @property int|null $requested_by
 * @property int|null $work_actor_id
 * @property int|null $base_version_no
 * @property string $timezone
 * @property string $client_name
 * @property string|null $page_id
 * @property string|null $page_name
 * @property string|null $instagram_id
 * @property string|null $instagram_username
 * @property CarbonImmutable $comparison_start
 * @property CarbonImmutable $comparison_end
 * @property CarbonImmutable $cutoff_at
 * @property bool $is_provisional
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property string $state
 * @property string $stage
 * @property CarbonImmutable|null $available_at
 * @property string|null $lease_id
 * @property CarbonImmutable|null $lease_until
 * @property int $attempts
 * @property string|null $error_code
 * @property array<string, mixed>|null $checkpoint
 * @property array<string, mixed>|null $evidence
 * @property array<string, mixed>|null $draft
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'report_id',
    'requested_by',
    'work_actor_id',
    'base_version_no',
    'timezone',
    'client_name',
    'page_id',
    'page_name',
    'instagram_id',
    'instagram_username',
    'comparison_start',
    'comparison_end',
    'cutoff_at',
    'is_provisional',
    'started_at',
    'finished_at',
    'state',
    'stage',
    'available_at',
    'lease_id',
    'lease_until',
    'attempts',
    'error_code',
    'checkpoint',
    'evidence',
    'draft',
])]
#[Hidden(['checkpoint', 'lease_id'])]
class ReportRun extends Model
{
    /** @use HasFactory<ReportRunFactory> */
    use HasFactory;

    public const ACTIVE_STATES = [
        'queued',
        'verifying',
        'collecting',
        'calculating',
        'narrating',
        'awaiting_text',
        'draft_ready',
    ];

    public const PROCESSING_STATES = [
        'queued',
        'verifying',
        'collecting',
        'calculating',
        'narrating',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'base_version_no' => 'integer',
            'comparison_start' => 'immutable_date',
            'comparison_end' => 'immutable_date',
            'cutoff_at' => 'immutable_datetime',
            'is_provisional' => 'boolean',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'available_at' => 'immutable_datetime',
            'lease_until' => 'immutable_datetime',
            'attempts' => 'integer',
            'checkpoint' => 'encrypted:array',
            'evidence' => 'array',
            'draft' => 'array',
        ];
    }

    /** @return BelongsTo<Report, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function workActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'work_actor_id');
    }

    /** @return HasMany<ReportItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ReportItem::class, 'run_id');
    }

    /** @return HasMany<ReportVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ReportVersion::class, 'run_id');
    }

    /** @return HasMany<ReportEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ReportEvent::class, 'run_id');
    }

    public function isExpiredDraft(): bool
    {
        if (! in_array($this->state, ['awaiting_text', 'draft_ready', 'failed', 'cancelled'], true)) {
            return false;
        }

        $reference = $this->finished_at ?? $this->updated_at ?? $this->created_at;

        return $reference !== null && $reference->lte(now()->subDays(30));
    }
}
