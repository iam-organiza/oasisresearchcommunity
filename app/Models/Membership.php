<?php

namespace App\Models;

use App\Enums\Membership\Grade;
use App\Membership\ResearchProfiles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A member on the register: their number, grade and chapter. They are an
 * active member once their induction fee is settled (paid, waived, or a
 * mix), which App\Account\Account keeps in activated_at.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $membership_application_id
 * @property string|null $number issued when the induction fee is settled
 * @property string $verify_code opens the public check (the QR on the certificate); never guessable
 * @property Grade $grade
 * @property CarbonImmutable|null $grade_since
 * @property int|null $state_id
 * @property CarbonImmutable $joined_on
 * @property CarbonImmutable|null $activated_at
 * @property CarbonImmutable|null $lapsed_at
 * @property CarbonImmutable|null $left_at their account was closed; the entry stays on the register
 * @property string|null $induction_delivery 'ceremony' or 'post'
 * @property string|null $delivery_address
 * @property string|null $delivery_city
 * @property int|null $delivery_state_id
 * @property string|null $delivery_phone
 * @property CarbonImmutable|null $pack_posted_at
 * @property CarbonImmutable|null $pack_delivered_at
 * @property int $dues_parts
 */
#[Fillable(['user_id', 'membership_application_id', 'number', 'grade', 'grade_since', 'state_id', 'joined_on', 'activated_at', 'lapsed_at', 'left_at', 'recorded_by'])]
class Membership extends Model
{
    /** Days after a subscription falls due before an unpaid member lapses (OASIS, 2026-11-27). */
    public const GRACE_DAYS = 30;

    protected static function booted(): void
    {
        // Every membership gets its check code when it is made, whichever way it is made.
        static::creating(function (Membership $membership): void {
            $membership->verify_code ??= Str::lower(Str::random(32));
        });

        // A new member's research profile starts from the application they were admitted on (phase 2).
        static::created(function (Membership $membership): void {
            ResearchProfiles::seed($membership->user()->firstOrFail(), $membership);
        });
    }

    /**
     * The public check for this member, as the certificate's QR opens it.
     */
    public function verifyUrl(): string
    {
        return route('verify.show', $this->verify_code);
    }

    /**
     * Where they stand, for the public check: 'current' (in good standing),
     * 'lapsed' (dues overdue past the grace period) or 'not_current'
     * (the induction fee is no longer settled, or they closed their account).
     */
    public function standing(): string
    {
        return match (true) {
            $this->hasLeft() => 'not_current',
            $this->isActive() => 'current',
            $this->isLapsed() => 'lapsed',
            default => 'not_current',
        };
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'grade' => Grade::class,
            'joined_on' => 'date',
            'grade_since' => 'date',
            'activated_at' => 'datetime',
            'lapsed_at' => 'datetime',
            'left_at' => 'datetime',
            'pack_posted_at' => 'datetime',
            'pack_delivered_at' => 'datetime',
            'dues_parts' => 'integer',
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
     * @return BelongsTo<State, $this>
     */
    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    /**
     * Where a posted induction pack goes; empty once it is delivered.
     *
     * @return BelongsTo<State, $this>
     */
    public function deliveryState(): BelongsTo
    {
        return $this->belongsTo(State::class, 'delivery_state_id');
    }

    /**
     * In good standing: induction fee settled and no subscription more than
     * 30 days overdue. A lapsed member loses the active status and most
     * member features until they pay (OASIS, 2026-11-27).
     */
    public function isActive(): bool
    {
        return $this->activated_at !== null && $this->lapsed_at === null && $this->left_at === null;
    }

    public function isLapsed(): bool
    {
        return $this->activated_at !== null && $this->lapsed_at !== null && $this->left_at === null;
    }

    /**
     * They closed their account: the entry stays on the register, no longer
     * current. Closing also sets lapsed_at, so every "current member" query
     * leaves them out too.
     */
    public function hasLeft(): bool
    {
        return $this->left_at !== null;
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->left_at !== null => 'Left',
            $this->activated_at === null => 'Awaiting induction fee',
            $this->lapsed_at !== null => 'Lapsed',
            default => 'Active',
        };
    }

    /**
     * Whole years on the current grade, for upgrade prices.
     */
    public function yearsOnGrade(): int
    {
        return (int) ($this->grade_since ?? $this->joined_on)->diffInYears(now(), absolute: true);
    }

    /**
     * The next number for a grade in a year, as in OASIS/FEL/2026/0012.
     * Each grade counts up on its own every year. Call inside a transaction.
     */
    public static function nextNumber(Grade $grade, int $year): string
    {
        $prefix = "OASIS/{$grade->code()}/{$year}/";

        $last = DB::table('memberships')
            ->where('number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('number')
            ->value('number');

        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
