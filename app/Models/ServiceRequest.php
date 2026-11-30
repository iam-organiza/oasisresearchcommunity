<?php

namespace App\Models;

use App\Enums\Services\RequestStatus;
use App\Enums\Services\Service;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's request for one of OASIS's paid services (phase 4, P4-3).
 *
 * @property int $id
 * @property int $user_id
 * @property Service $service
 * @property string $details
 * @property CarbonImmutable|null $needed_by
 * @property RequestStatus $status
 * @property int|null $quote_amount
 * @property string|null $quote_note
 * @property CarbonImmutable|null $quoted_at
 * @property int|null $quoted_by
 * @property int|null $charge_id
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $completed_at
 * @property string|null $completion_note
 * @property string|null $decline_reason
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 * @property-read Charge|null $charge
 */
#[Fillable(['service', 'details', 'needed_by'])]
class ServiceRequest extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'service' => Service::class,
            'status' => RequestStatus::class,
            'needed_by' => 'date',
            'quote_amount' => 'integer',
            'quoted_at' => 'datetime',
            'accepted_at' => 'datetime',
            'completed_at' => 'datetime',
            'closed_at' => 'datetime',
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
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    public function reference(): string
    {
        return 'SR-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
