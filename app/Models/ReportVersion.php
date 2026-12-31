<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ReportVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $report_id
 * @property int $run_id
 * @property int $version_no
 * @property int|null $parent_version_no
 * @property int|null $created_by
 * @property string $origin
 * @property array<string, mixed> $narrative
 * @property string|null $model_name
 * @property string|null $prompt_version
 * @property string $layout_version
 * @property list<array{id: string, visible: bool}> $template
 * @property CarbonImmutable $expires_at
 * @property string $pdf_state
 * @property string|null $file_key
 * @property int|null $page_count
 * @property int|null $file_size
 * @property string|null $render_id
 * @property CarbonImmutable|null $render_until
 * @property string|null $error_code
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'report_id',
    'run_id',
    'version_no',
    'parent_version_no',
    'created_by',
    'origin',
    'narrative',
    'model_name',
    'prompt_version',
    'layout_version',
    'template',
    'expires_at',
    'pdf_state',
    'file_key',
    'page_count',
    'file_size',
    'render_id',
    'render_until',
    'error_code',
])]
#[Hidden(['file_key'])]
class ReportVersion extends Model
{
    /** @use HasFactory<ReportVersionFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version_no' => 'integer',
            'parent_version_no' => 'integer',
            'narrative' => 'array',
            'template' => 'array',
            'expires_at' => 'immutable_datetime',
            'page_count' => 'integer',
            'file_size' => 'integer',
            'render_until' => 'immutable_datetime',
        ];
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

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ReportEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ReportEvent::class, 'version_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at->lte(now());
    }

    public function isPdfReady(): bool
    {
        return $this->pdf_state === 'ready'
            && is_string($this->file_key)
            && $this->file_key !== ''
            && ($this->page_count ?? 0) > 0;
    }
}
