<?php

namespace App\Models;

use App\Enums\Membership\Grade;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A member asking to move up a grade (phase 2, P2-4). Pending until the
 * Registrar approves it (which offers the upgrade as a charge, `charge_id`)
 * or declines it with a reason, or the member withdraws it.
 *
 * @property int $id
 * @property int $membership_id
 * @property int $user_id
 * @property Grade $current_grade
 * @property Grade $requested_grade
 * @property string $reason
 * @property string $status pending, approved, declined or withdrawn
 * @property Grade|null $approved_grade
 * @property string|null $decision_note
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property int|null $charge_id
 * @property CarbonImmutable $created_at
 */
#[Fillable(['membership_id', 'user_id', 'current_grade', 'requested_grade', 'reason'])]
class UpgradeRequest extends Model
{
    public const MAX_DOCUMENTS = 5;

    public const MAX_KILOBYTES = 5120;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'current_grade' => Grade::class,
            'requested_grade' => Grade::class,
            'approved_grade' => Grade::class,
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
     * @return BelongsTo<Membership, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    /**
     * @return HasMany<UpgradeRequestDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(UpgradeRequestDocument::class);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending' => 'Waiting for the Registrar',
            'approved' => 'Approved',
            'declined' => 'Declined',
            default => 'Withdrawn',
        };
    }
}
