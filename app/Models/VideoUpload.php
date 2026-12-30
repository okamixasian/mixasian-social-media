<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\VideoUploadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $client_id
 * @property int|null $client_content_item_id
 * @property string $uploader_name
 * @property string $format
 * @property CarbonImmutable $uploaded_at
 */
#[Fillable(['client_id', 'client_content_item_id', 'user_id', 'uploader_name', 'format', 'uploaded_at'])]
class VideoUpload extends Model
{
    /** @use HasFactory<VideoUploadFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return BelongsTo<ClientContentItem, $this> */
    public function contentItem(): BelongsTo
    {
        return $this->belongsTo(ClientContentItem::class, 'client_content_item_id');
    }

    protected static function booted(): void
    {
        static::creating(function (self $upload): void {
            $upload->wita_date = $upload->uploaded_at->timezone(ClientContentItem::TIMEZONE)->toDateString();
        });
    }

    /** @param array<array{path: string, name: string, mime: string}> $newMedia */
    public static function recordVideos(ClientContentItem $item, User $uploader, array $newMedia): void
    {
        foreach ($newMedia as $file) {
            if (! str_starts_with($file['mime'], 'video/')) {
                continue;
            }

            self::query()->create([
                'client_id' => $item->client_id,
                'client_content_item_id' => $item->id,
                'user_id' => $uploader->id,
                'uploader_name' => $uploader->name,
                'format' => $item->format,
                'uploaded_at' => now()->utc(),
            ]);
        }
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['uploaded_at' => 'immutable_datetime'];
    }
}
