<?php

namespace App\Account;

use App\Enums\Account\ChargeKind;
use App\Models\Charge;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * How a member pays their yearly subscription (phase 2, P2-5, user's
 * decision 2026-11-29): all at once, or in 2, 4 or 10 equal parts on set
 * dates from the due date (every 6 months, every 3 months, or monthly for
 * 10 months). Each part gets a reminder a week before it; a member lapses
 * only when a part is 30 days late (Charge::graceEndsOn).
 *
 * A choice applies to subscriptions not yet due and to every one after.
 * One already due keeps its plan, so nobody can spread out a subscription
 * they are already late with.
 */
final class DuesPlan
{
    public const PARTS = [1, 2, 4, 10];

    /** Days before a part's date that its reminder goes. */
    public const REMINDER_DAYS = 7;

    public static function monthsBetween(int $parts): int
    {
        return match ($parts) {
            2 => 6,
            4 => 3,
            default => 1,
        };
    }

    public static function label(int $parts): string
    {
        return match ($parts) {
            1 => 'All at once',
            2 => 'In 2 parts, 6 months apart',
            4 => 'In 4 parts, every 3 months',
            10 => 'In 10 monthly parts',
            default => "In {$parts} parts",
        };
    }

    /**
     * The choices for a member, each with what one part of their grade's
     * dues comes to.
     *
     * @return list<array{value: string, label: string, part: int}>
     */
    public static function options(Membership $membership): array
    {
        $dues = $membership->grade->annualDues();

        return array_map(fn (int $parts) => [
            'value' => (string) $parts,
            'label' => self::label($parts),
            'part' => intdiv($dues, $parts),
        ], self::PARTS);
    }

    /**
     * Saves the member's choice and gives it to their subscriptions not yet
     * due, starting their reminders afresh. Returns how many changed.
     */
    public static function choose(Membership $membership, int $parts, ?User $actor): int
    {
        if (! in_array($parts, self::PARTS, true)) {
            throw ValidationException::withMessages(['parts' => 'Choose 1, 2, 4 or 10 parts.']);
        }

        return DB::transaction(function () use ($membership, $parts, $actor): int {
            $membership->forceFill(['dues_parts' => $parts])->save();

            $changed = 0;
            Charge::query()
                ->with('payments')
                ->where('user_id', $membership->user_id)
                ->where('kind', ChargeKind::Subscription->value)
                ->whereNull('cancelled_at')
                ->where('due_on', '>', today())
                ->lockForUpdate()
                ->get()
                ->filter(fn (Charge $charge) => $charge->balance() > 0 && $charge->parts !== $parts)
                ->each(function (Charge $charge) use ($parts, $actor, &$changed) {
                    $charge->forceFill(['parts' => $parts, 'reminded_part' => null, 'reminded_late_part' => null])->save();
                    Account::log($charge, $actor, 'plan_changed', null, self::label($parts));
                    $changed++;
                });

            return $changed;
        });
    }
}
