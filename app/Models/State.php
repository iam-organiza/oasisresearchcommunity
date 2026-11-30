<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A state chapter: one of the 36 states or the FCT, in its region.
 *
 * @property int $id
 * @property int $region_id
 * @property string $name
 * @property string $slug
 * @property int|null $coordinator_id
 * @property-read Membership|null $coordinator
 */
class State extends Model
{
    /**
     * @return BelongsTo<Region, $this>
     */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /**
     * The chapter coordinator (phase 3, P3-4): a member staff choose.
     *
     * @return BelongsTo<Membership, $this>
     */
    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'coordinator_id');
    }

    /** The coordinator, only while their membership is current. */
    public function currentCoordinator(): ?Membership
    {
        $coordinator = $this->coordinator;

        return $coordinator !== null && $coordinator->isActive() ? $coordinator : null;
    }
}
