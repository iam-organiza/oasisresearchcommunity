<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A member's comment under a feed post.
 *
 * @property int $id
 * @property int $feed_post_id
 * @property int $user_id
 * @property string $body
 * @property CarbonImmutable|null $hidden_at
 * @property int|null $hidden_by
 * @property string|null $hidden_reason
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['body'])]
class FeedComment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['hidden_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<FeedPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(FeedPost::class, 'feed_post_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<FeedReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(FeedReport::class);
    }

    /**
     * @param  Builder<FeedComment>  $query
     */
    public function scopeShown(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }

    /**
     * What a member sees: everything shown, plus their own hidden items, so
     * they can read the editors' reason and delete them.
     *
     * @param  Builder<FeedComment>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('hidden_at')->orWhere('user_id', $viewer->id));
    }
}
