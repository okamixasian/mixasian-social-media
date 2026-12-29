<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $client_id
 * @property string $title
 * @property string $format
 * @property string $status
 * @property list<string> $platforms
 * @property ?string $caption
 * @property ?string $link_label
 * @property list<array{path: string, name: string, mime: string}> $media
 * @property array{path: string, name: string, mime: string}|null $cover
 * @property array{path: string, name: string, mime: string}|null $music
 * @property CarbonImmutable|null $music_rendered_at
 * @property CarbonImmutable|null $proposed_at
 */
#[Fillable(['user_id', 'title', 'format', 'platforms', 'caption', 'link_label', 'media', 'cover', 'music', 'proposed_at'])]
#[Hidden(['media', 'cover', 'music'])]
class ClientContentItem extends Model
{
    public const SHARED_SCHEDULE_STATUSES = ['scheduled', 'publishing', 'published', 'partially_published'];

    public const TIMEZONE = 'Asia/Makassar';

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<ClientContentPublication, $this> */
    public function publications(): HasMany
    {
        return $this->hasMany(ClientContentPublication::class);
    }

    /** @return array{path: string, name: string, mime: string}|null */
    public function musicVideo(): ?array
    {
        if ($this->music === null || $this->media === []) {
            return null;
        }

        $signature = hash('sha256', $this->media[0]['path']."\0".$this->music['path']);

        return [
            'path' => dirname($this->music['path']).'/music-'.$signature.'.mp4',
            'name' => 'Video with music.mp4',
            'mime' => 'video/mp4',
        ];
    }

    /** @return list<array{path: string, name: string, mime: string}> */
    public function mediaForPublication(): array
    {
        $musicVideo = $this->musicVideo();

        return $musicVideo === null ? $this->media : [$musicVideo];
    }

    public function refreshPublicationStatus(): void
    {
        $statuses = $this->publications()->pluck('status');
        $status = match (true) {
            $statuses->intersect(ClientContentPublication::ACTIVE_STATUSES)->isNotEmpty() => 'publishing',
            $statuses->contains('review') => 'needs_review',
            $statuses->every(fn (string $status): bool => $status === 'published') => 'published',
            $statuses->contains('published') => 'partially_published',
            default => 'failed',
        };

        $this->forceFill(['status' => $status])->save();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'platforms' => 'array',
            'media' => 'array',
            'cover' => 'array',
            'music' => 'array',
            'music_rendered_at' => 'datetime',
            'proposed_at' => 'datetime',
        ];
    }
}
