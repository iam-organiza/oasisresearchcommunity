<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $feed_post_id
 * @property int $user_id
 */
class FeedLike extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];
}
