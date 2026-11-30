<?php

namespace App\Models;

use App\Account\DuesPlan;
use App\Enums\Account\ChargeKind;
use App\Enums\Account\WaiverType;
use App\Enums\Membership\Grade;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One fee on a person's account: an exam fee, an induction fee or a year's
 * subscription. The amount is fixed when the charge is added, so a later
 * change to the fees does not touch it. A waiver takes some or all of it
 * off; payments go against what is left.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $membership_id
 * @property int|null $event_id
 * @property ChargeKind $kind
 * @property int|null $year
 * @property CarbonImmutable|null $due_on
 * @property int $parts
 * @property Grade|null $grade
 * @property int $amount
 * @property WaiverType|null $waiver_type
 * @property int|null $waiver_value
 * @property int $waived_amount
 * @property string|null $waiver_reason
 * @property int|null $waived_by
 * @property CarbonImmutable|null $waived_at
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancel_reason
 * @property CarbonImmutable|null $reminded_due_at
 * @property CarbonImmutable|null $reminded_final_at
 * @property int|null $reminded_part
 * @property int|null $reminded_late_part
 * @property CarbonImmutable|null $applied_at
 * @property CarbonImmutable $created_at
 */
#[Fillable(['user_id', 'membership_id', 'kind', 'year', 'due_on', 'grade', 'amount', 'created_by'])]
class Charge extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ChargeKind::class,
            'grade' => Grade::class,
            'waiver_type' => WaiverType::class,
            'due_on' => 'date',
            'parts' => 'integer',
            'reminded_part' => 'integer',
            'reminded_late_part' => 'integer',
            'waived_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminded_due_at' => 'datetime',
            'reminded_final_at' => 'datetime',
            'applied_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function waivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waived_by');
    }

    /**
     * The event a registration fee is for (phase 3, P3-2).
     *
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * The service request a service fee is for (phase 4, P4-3).
     *
     * @return HasOne<ServiceRequest, $this>
     */
    public function serviceRequest(): HasOne
    {
        return $this->hasOne(ServiceRequest::class);
    }

    /**
     * Every payment, voided ones included, oldest first.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_on')->orderBy('id');
    }

    public function label(): string
    {
        return match ($this->kind) {
            ChargeKind::Subscription => $this->due_on ? "Subscription due {$this->due_on->format('j M Y')}" : "Subscription {$this->year}",
            ChargeKind::Upgrade => 'Upgrade to '.($this->grade?->label() ?? 'a higher grade'),
            ChargeKind::Induction => $this->grade ? "Induction fee, {$this->grade->label()}" : 'Induction fee',
            ChargeKind::Exam => 'Exam fee',
            ChargeKind::Postage => 'Induction pack postage',
            ChargeKind::Event => 'Event: '.($this->event->title ?? 'registration'),
            ChargeKind::Service => 'Service: '.($this->serviceRequest?->service->label() ?? 'request').($this->serviceRequest ? ' ('.$this->serviceRequest->reference().')' : ''),
        };
    }

    /**
     * The parts a subscription is paid in (phase 2, P2-5): what is left
     * after any waiver, in equal parts on set dates from its due date, the
     * odd naira on the first. `through` is the running total up to and
     * including the part. A charge without a due date is one part.
     *
     * @return list<array{part: int, of: int, due_on: CarbonImmutable|null, amount: int, through: int}>
     */
    public function instalments(): array
    {
        $net = max(0, $this->amount - $this->waived_amount);
        $parts = $this->due_on === null ? 1 : max(1, $this->parts);
        $share = intdiv($net, $parts);
        $months = DuesPlan::monthsBetween($parts);

        $list = [];
        $through = 0;
        for ($part = 1; $part <= $parts; $part++) {
            $amount = $part === 1 ? $net - $share * ($parts - 1) : $share;
            $through += $amount;
            $list[] = [
                'part' => $part,
                'of' => $parts,
                'due_on' => $this->due_on?->addMonthsNoOverflow($months * ($part - 1)),
                'amount' => $amount,
                'through' => $through,
            ];
        }

        return $list;
    }

    /**
     * The oldest part not yet fully paid, or null once nothing is left.
     *
     * @return array{part: int, of: int, due_on: CarbonImmutable|null, amount: int, through: int, left: int}|null
     */
    public function currentInstalment(): ?array
    {
        if ($this->balance() === 0) {
            return null;
        }
        $paid = $this->paidAmount();
        foreach ($this->instalments() as $instalment) {
            if ($instalment['through'] > $paid) {
                return [...$instalment, 'left' => min($instalment['amount'], $instalment['through'] - $paid)];
            }
        }

        return null;
    }

    /**
     * The next part whose date is still ahead and is not yet paid off.
     *
     * @return array{part: int, of: int, due_on: CarbonImmutable, amount: int, through: int, left: int}|null
     */
    public function upcomingInstalment(): ?array
    {
        if ($this->due_on === null || $this->balance() === 0) {
            return null;
        }
        $paid = $this->paidAmount();
        foreach ($this->instalments() as $instalment) {
            if ($instalment['due_on'] !== null && $instalment['due_on']->isFuture() && $instalment['through'] > $paid) {
                return [...$instalment, 'due_on' => $instalment['due_on'], 'left' => min($instalment['amount'], $instalment['through'] - $paid)];
            }
        }

        return null;
    }

    /**
     * What has fallen due and is unpaid: the whole balance of a fee with no
     * due date, nothing for a subscription not yet due, and for one paid in
     * parts only the parts whose dates have come.
     */
    public function dueNowAmount(): int
    {
        if ($this->due_on === null) {
            return $this->balance();
        }
        $due = 0;
        foreach ($this->instalments() as $instalment) {
            if ($instalment['due_on'] !== null && ! $instalment['due_on']->isFuture()) {
                $due = $instalment['through'];
            }
        }

        return min($this->balance(), max(0, $due - $this->paidAmount()));
    }

    /**
     * The date the oldest unpaid part fell or falls due (the due date itself
     * when paid in one go).
     */
    public function currentDueOn(): ?CarbonImmutable
    {
        return $this->currentInstalment()['due_on'] ?? $this->due_on;
    }

    /**
     * The last day of the 30 days' grace after a subscription, or the oldest
     * unpaid part of one, falls due (OASIS, 2026-11-27; parts 2026-11-29). A
     * subscription added after its due date, for example on catching up,
     * gets its 30 days from when it was added.
     */
    public function graceEndsOn(): ?CarbonImmutable
    {
        $due = $this->currentDueOn();
        if ($due === null) {
            return null;
        }
        $start = $due->max($this->created_at->startOfDay());

        return $start->addDays(Membership::GRACE_DAYS);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function paidAmount(): int
    {
        return (int) $this->payments->whereNull('voided_at')->sum('amount');
    }

    /**
     * What is still to pay. Nothing for a cancelled charge.
     */
    public function balance(): int
    {
        return $this->isCancelled() ? 0 : max(0, $this->amount - $this->waived_amount - $this->paidAmount());
    }

    public function isSettled(): bool
    {
        return ! $this->isCancelled() && $this->balance() === 0;
    }

    /**
     * Due, Part paid, Paid, Waived or Cancelled.
     */
    public function status(): string
    {
        return match (true) {
            $this->isCancelled() => 'Cancelled',
            $this->waived_amount >= $this->amount => 'Waived',
            $this->balance() === 0 => 'Paid',
            $this->paidAmount() > 0 || $this->waived_amount > 0 => 'Part paid',
            default => 'Due',
        };
    }

    public function waiverDescription(): ?string
    {
        if ($this->waiver_type === null) {
            return null;
        }

        return match ($this->waiver_type) {
            WaiverType::Full => 'Waived in full',
            WaiverType::Amount => '₦'.number_format($this->waived_amount).' waived',
            WaiverType::Percent => "{$this->waiver_value}% waived (₦".number_format($this->waived_amount).')',
        };
    }
}
