<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A member's update on the community feed: text and links only.
 *
 * @property int $id
 * @property int $user_id
 * @property string $body
 * @property CarbonImmutable|null $hidden_at hidden by the editors after a report
 * @property int|null $hidden_by
 * @property string|null $hidden_reason the note the writer was sent
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['body'])]
class FeedPost extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['hidden_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<FeedComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(FeedComment::class);
    }

    /**
     * @return HasMany<FeedLike, $this>
     */
    public function likes(): HasMany
    {
        return $this->hasMany(FeedLike::class);
    }

    /**
     * @return HasMany<FeedReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(FeedReport::class);
    }

    /**
     * @param  Builder<FeedPost>  $query
     */
    public function scopeShown(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }

    /**
     * What a member sees: everything shown, plus their own hidden items, so
     * they can read the editors' reason and delete them.
     *
     * @param  Builder<FeedPost>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('hidden_at')->orWhere('user_id', $viewer->id));
    }
}
