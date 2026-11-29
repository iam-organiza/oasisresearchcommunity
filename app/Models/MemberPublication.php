<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One publication on a member's research profile, in their order.
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string $venue
 * @property int $year
 * @property string|null $link
 * @property int $position
 */
#[Fillable(['title', 'venue', 'year', 'link', 'position'])]
class MemberPublication extends Model {}
