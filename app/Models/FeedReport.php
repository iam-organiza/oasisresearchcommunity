<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's report of a feed post or comment, for the editors.
 *
 * @property int $id
 * @property int $user_id who reported it
 * @property int|null $feed_post_id
 * @property int|null $feed_comment_id
 * @property string $reason
 * @property string|null $note
 * @property CarbonImmutable|null $resolved_at
 * @property int|null $resolved_by
 * @property string|null $outcome hidden or kept
 * @property CarbonImmutable $created_at
 */
class FeedReport extends Model
{
    public const REASONS = [
        'spam' => 'Spam or advertising',
        'abusive' => 'Abusive or unkind',
        'misleading' => 'False or misleading',
        'other' => 'Something else',
    ];

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<FeedPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(FeedPost::class, 'feed_post_id');
    }

    /**
     * @return BelongsTo<FeedComment, $this>
     */
    public function comment(): BelongsTo
    {
        return $this->belongsTo(FeedComment::class, 'feed_comment_id');
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }
}
