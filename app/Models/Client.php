<?php

namespace App\Models;

use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property bool $is_active
 * @property string|null $report_timezone
 * @property string|null $schedule_share_token
 */
#[Fillable(['name', 'is_active', 'report_timezone'])]
#[Hidden(['schedule_share_token'])]
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'schedule_share_token' => 'encrypted'];
    }

    public function acceptsScheduleToken(string $token): bool
    {
        return $token !== '' && hash_equals($this->schedule_share_token ?? '', $token);
    }

    /** @return BelongsToMany<User, $this> */
    public function teamMembers(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** @return HasOne<ClientMetaConnection, $this> */
    public function metaConnection(): HasOne
    {
        return $this->hasOne(ClientMetaConnection::class);
    }

    /** @return HasMany<ClientMetaPhotoPublication, $this> */
    public function metaPhotoPublications(): HasMany
    {
        return $this->hasMany(ClientMetaPhotoPublication::class);
    }

    /** @return HasMany<ClientContentItem, $this> */
    public function contentItems(): HasMany
    {
        return $this->hasMany(ClientContentItem::class);
    }

    /** @return HasMany<Report, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    public function contentStorageDirectory(): string
    {
        return 'client-content/'.$this->id;
    }

    /** @param Builder<Client> $query */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->cannot('manage-workspace')) {
            $query->whereHas('teamMembers', fn (Builder $members) => $members->whereKey($user->getKey()));
        }
    }
}
