<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ReportEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $actor_id
 * @property int|null $client_id
 * @property int|null $report_id
 * @property int|null $run_id
 * @property int|null $version_id
 * @property string $kind
 * @property string $outcome
 * @property string|null $request_id
 * @property CarbonImmutable $occurred_at
 * @property int|null $duration_ms
 * @property array<string, mixed>|null $context
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'actor_id',
    'client_id',
    'report_id',
    'run_id',
    'version_id',
    'kind',
    'outcome',
    'request_id',
    'occurred_at',
    'duration_ms',
    'context',
])]
class ReportEvent extends Model
{
    /** @use HasFactory<ReportEventFactory> */
    use HasFactory;

    private const ALLOWED_CONTEXT_KEYS = [
        'stage',
        'changed_fields',
        'count',
        'reason',
        'format',
        'version_no',
        'client_id',
        'report_id',
        'run_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'duration_ms' => 'integer',
            'context' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<Report, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    /** @return BelongsTo<ReportRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ReportRun::class, 'run_id');
    }

    /** @return BelongsTo<ReportVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ReportVersion::class, 'version_id');
    }

    /**
     * Mencatat peristiwa laporan dengan penyaringan atribut aman agar token, prompt, dan cursor tidak pernah tersimpan.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function recordSafe(array $attributes): self
    {
        $context = [];
        if (isset($attributes['context']) && is_array($attributes['context'])) {
            foreach (self::ALLOWED_CONTEXT_KEYS as $key) {
                if (array_key_exists($key, $attributes['context'])) {
                    $context[$key] = $attributes['context'][$key];
                }
            }
        }

        return self::query()->create([
            'actor_id' => $attributes['actor_id'] ?? null,
            'client_id' => $attributes['client_id'] ?? null,
            'report_id' => $attributes['report_id'] ?? null,
            'run_id' => $attributes['run_id'] ?? null,
            'version_id' => $attributes['version_id'] ?? null,
            'kind' => (string) $attributes['kind'],
            'outcome' => (string) $attributes['outcome'],
            'request_id' => $attributes['request_id'] ?? null,
            'occurred_at' => $attributes['occurred_at'] ?? now(),
            'duration_ms' => $attributes['duration_ms'] ?? null,
            'context' => $context === [] ? null : $context,
        ]);
    }
}
