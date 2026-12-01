<?php

namespace App\Models;

use App\Enums\MemberPostStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's post for the Knowledge Base, while they write it and the
 * editors review it (phase 4, P4-2).
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string|null $excerpt
 * @property string $content
 * @property int|null $post_category_id
 * @property MemberPostStatus $status
 * @property string|null $editor_note
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $decided_at
 * @property int|null $decided_by
 * @property int|null $post_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 * @property-read Post|null $post
 * @property-read PostCategory|null $category
 */
#[Fillable(['title', 'excerpt', 'content', 'post_category_id'])]
class MemberPost extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MemberPostStatus::class,
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The editor who published it, asked for changes or declined it.
     *
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /**
     * @return BelongsTo<PostCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PostCategory::class, 'post_category_id');
    }

    public function wordCount(): int
    {
        return str_word_count(strip_tags($this->content));
    }
}
