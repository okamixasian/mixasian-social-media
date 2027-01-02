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
#[Fillable(['user_id', 'format', 'platforms', 'caption', 'link_label', 'media', 'cover', 'music', 'proposed_at'])]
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

    /** @return list<array{path: string, name: string, mime: string}> */
    public function instagramMedia(): array
    {
        return $this->mediaForPublication();
    }

    public function publicationAssetVersion(string $asset): string
    {
        $file = $asset === 'cover' ? $this->cover : ($this->mediaForPublication()[(int) $asset] ?? null);
        $identity = [$this->client_id, $this->id, $asset, $file['path'] ?? null, $file['mime'] ?? null];

        return hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
    }

    /** @return array{scope: string|null, reason: string|null, version: string}|null */
    public function cancellation(Client $client): ?array
    {
        if (in_array($this->status, ['draft', 'published'], true)) {
            return null;
        }

        $targets = $this->publications->sortBy('id');
        $version = hash('sha256', serialize([
            $this->id, $this->format, $this->proposed_at?->timestamp, $this->media, $this->cover, $this->music, $this->caption,
            $targets->map(fn (ClientContentPublication $target) => [...$target->only([
                'id', 'platform', 'account_id', 'status', 'facebook_schedule_id', 'post_id',
            ]), 'remote_ids' => $target->uploadIds()])->values()->all(),
        ]));
        $scope = null;
        $reason = null;
        if ($targets->isEmpty() || $targets->pluck('platform')->sort()->values()->all() !== collect($this->platforms)->sort()->values()->all()) {
            $reason = 'The scheduled destinations are incomplete. Review the publication results.';
        } else {
            $blocked = $targets->first(fn (ClientContentPublication $target) => ! $target->canCancel() && ! $target->failedBeforePublication());
            if (! $blocked) {
                $scope = 'all';
            } else {
                $reason = $blocked->blockReason();
                if ($blocked->hasPublished() || $blocked->status === 'review') {
                    $scope = $targets->first(fn (ClientContentPublication $target) => $target->canCancel())?->platform;
                }
            }
        }

        if ($scope === 'all' || $scope === 'facebook') {
            $facebook = $targets->firstWhere('platform', 'facebook');
            $error = $facebook?->facebookChangeError($this, $client->metaConnection);
            if ($error !== null) {
                $scope = null;
                $reason = $error;
            }
        }

        return compact('scope', 'reason', 'version');
    }

    public function refreshPublicationStatus(): void
    {
        $statuses = $this->publications()->pluck('status');
        if ($statuses->isEmpty()) {
            return;
        }

        $status = match (true) {
            $statuses->intersect(['processing', 'waiting', 'sending'])->isNotEmpty() => 'publishing',
            $statuses->contains('review') => 'needs_review',
            $statuses->every(fn (string $status): bool => $status === 'pending') => 'scheduled',
            $statuses->contains('pending') && $this->proposed_at?->isFuture() => 'scheduled',
            $statuses->contains('pending') => 'publishing',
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
