<?php

namespace App\Models;

use App\Enums\Events\RegistrationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person's place at an event (phase 3, P3-2). `rate` is "member" or
 * "public", and `price` the naira they were asked for when they
 * registered; a later change to the event's prices does not touch it.
 *
 * @property int $id
 * @property int $event_id
 * @property int $user_id
 * @property int|null $charge_id
 * @property string $rate
 * @property int $price
 * @property RegistrationStatus $status
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $withdrawn_at
 * @property CarbonImmutable|null $attended_at
 * @property int|null $attendance_marked_by
 * @property string|null $certificate_code
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Event $event
 * @property-read User $user
 * @property-read Charge|null $charge
 */
#[Fillable(['event_id', 'user_id', 'rate', 'price'])]
class EventRegistration extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RegistrationStatus::class,
            'price' => 'integer',
            'confirmed_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'reminded_at' => 'datetime',
            'attended_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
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

    public function isConfirmed(): bool
    {
        return $this->status === RegistrationStatus::Confirmed;
    }

    public function isAwaitingPayment(): bool
    {
        return $this->status === RegistrationStatus::AwaitingPayment;
    }

    public function hasAttended(): bool
    {
        return $this->attended_at !== null;
    }

    /** The public check for the attendance certificate, once attended. */
    public function certificateCheckUrl(): ?string
    {
        return $this->hasAttended() && $this->certificate_code !== null ? route('events.certificates.check', $this->certificate_code) : null;
    }

    public function priceLabel(): string
    {
        return $this->price === 0 ? 'Free' : '₦'.number_format($this->price);
    }
}
