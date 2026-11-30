<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A CPD activity a member records themselves (phase 3, P3-3): a course,
 * conference or workshop outside OASIS. Shown as "self-recorded", beside
 * the OASIS events they attended, which count as verified.
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string|null $provider
 * @property CarbonImmutable $activity_on
 * @property string $hours
 * @property string|null $note
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['title', 'provider', 'activity_on', 'hours', 'note'])]
class CpdEntry extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activity_on' => 'date',
            'hours' => 'decimal:1',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
