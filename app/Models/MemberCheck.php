<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One membership check from another OASIS site (see the migration).
 *
 * @property int $id
 * @property string $source e.g. 'journals'
 * @property string $matched_by 'email', 'number' or 'none'
 * @property int|null $membership_id
 * @property bool $current
 * @property string|null $reference the asking site's own reference, e.g. a Journals article
 * @property string|null $ip
 */
class MemberCheck extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['current' => 'boolean', 'created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
