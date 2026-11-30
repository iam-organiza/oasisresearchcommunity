<?php

namespace App\Membership;

use App\Account\Account;
use App\Enums\Account\ChargeKind;
use App\Enums\Events\EventAccess;
use App\Enums\Events\RegistrationStatus;
use App\Models\Charge;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use App\Notifications\Events\EventCancelled;
use App\Notifications\Events\EventPlaceConfirmed;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registering for events (phase 3, P3-2).
 *
 * Current members pay the member price; anyone else with an account pays
 * the public price, and only for events open to everyone. A free place is
 * confirmed at once. A paid place becomes a charge on the person's account,
 * paid like any other fee, and is confirmed when that charge is settled,
 * so it counts towards the places only once paid. The confirmation email
 * carries the online link.
 */
final class EventRegistrations
{
    public static function isCurrentMember(User $user): bool
    {
        return $user->membership()->whereNotNull('activated_at')->whereNull('lapsed_at')->exists();
    }

    /**
     * Why this person cannot register, or null when they can. Someone
     * already registered gets null too; `register` hands back their place.
     */
    public static function refusal(Event $event, User $user): ?string
    {
        if (! $event->isOpenForRegistration()) {
            return $event->isCancelled() ? 'This event is cancelled.' : 'Registration has closed.';
        }
        if (self::current($event, $user) !== null) {
            return null;
        }
        if ($event->access === EventAccess::MembersOnly && ! self::isCurrentMember($user)) {
            return 'This event is for current OASIS members.';
        }
        if ($event->placesLeft() === 0) {
            return 'This event is fully booked.';
        }

        return null;
    }

    /**
     * The person's registration that still counts (waiting for payment or
     * confirmed), if any.
     */
    public static function current(Event $event, User $user): ?EventRegistration
    {
        return EventRegistration::query()
            ->where('event_id', $event->id)
            ->where('user_id', $user->id)
            ->where('status', '!=', RegistrationStatus::Withdrawn->value)
            ->first();
    }

    public static function priceFor(Event $event, User $user): int
    {
        return self::isCurrentMember($user) ? $event->member_price : (int) $event->public_price;
    }

    public static function register(Event $event, User $user): EventRegistration
    {
        $refusal = self::refusal($event, $user);
        if ($refusal !== null) {
            throw ValidationException::withMessages(['register' => $refusal]);
        }

        return DB::transaction(function () use ($event, $user): EventRegistration {
            $existing = EventRegistration::query()->where('event_id', $event->id)->where('user_id', $user->id)->lockForUpdate()->first();
            if ($existing !== null && $existing->status !== RegistrationStatus::Withdrawn) {
                return $existing;
            }

            $member = self::isCurrentMember($user);
            $registration = $existing ?? new EventRegistration(['event_id' => $event->id, 'user_id' => $user->id]);
            $registration->forceFill([
                'rate' => $member ? 'member' : 'public',
                'price' => self::priceFor($event, $user),
                'status' => RegistrationStatus::AwaitingPayment,
                'charge_id' => null,
                'confirmed_at' => null,
                'withdrawn_at' => null,
                'reminded_at' => null,
            ])->save();

            if ($registration->price === 0) {
                self::confirm($registration);

                return $registration;
            }

            $charge = Account::addCharge($user, ChargeKind::Event, $registration->price, $user);
            $charge->forceFill(['event_id' => $event->id])->save();
            $registration->forceFill(['charge_id' => $charge->id])->save();

            return $registration;
        });
    }

    /**
     * Takes back an unpaid registration and cancels its charge. A paid place
     * is given up through the Registrar, who handles any refund.
     */
    public static function withdraw(EventRegistration $registration, User $actor): void
    {
        if (! $registration->isAwaitingPayment()) {
            throw ValidationException::withMessages(['withdraw' => 'Your place is paid for. To give it up, contact the Registrar.']);
        }

        DB::transaction(function () use ($registration, $actor): void {
            if ($registration->charge !== null && ! $registration->charge->isCancelled()) {
                Account::cancel($registration->charge, 'Registration withdrawn by the member.', $actor);
            }
            $registration->forceFill(['status' => RegistrationStatus::Withdrawn, 'withdrawn_at' => now()])->save();
        });
    }

    /**
     * Brings a person's registrations in line with their account: a place
     * whose charge is settled is confirmed (and the email sent); one whose
     * payment was voided goes back to waiting. Called after every change to
     * an account.
     */
    public static function sync(User $user): void
    {
        $registrations = EventRegistration::query()
            ->where('user_id', $user->id)
            ->whereNotNull('charge_id')
            ->where('status', '!=', RegistrationStatus::Withdrawn->value)
            ->with('charge.payments')
            ->get();

        foreach ($registrations as $registration) {
            /** @var Charge $charge */
            $charge = $registration->charge;
            if ($registration->isAwaitingPayment() && $charge->isSettled()) {
                self::confirm($registration);
            } elseif ($registration->isConfirmed() && ! $charge->isSettled() && ! $charge->isCancelled()) {
                $registration->forceFill(['status' => RegistrationStatus::AwaitingPayment, 'confirmed_at' => null])->save();
            }
        }
    }

    /**
     * OASIS cancelled the event: unpaid registrations are withdrawn and their
     * charges cancelled; people with a place are told by email, and the
     * Registrar refunds anyone who paid.
     */
    public static function eventCancelled(Event $event, User $actor): void
    {
        $registrations = $event->registrations()->with(['charge.payments', 'user'])
            ->where('status', '!=', RegistrationStatus::Withdrawn->value)->get();

        foreach ($registrations as $registration) {
            if ($registration->isAwaitingPayment()) {
                DB::transaction(function () use ($registration, $actor): void {
                    if ($registration->charge !== null && ! $registration->charge->isCancelled() && $registration->charge->paidAmount() === 0) {
                        Account::cancel($registration->charge, 'The event was cancelled.', $actor);
                    }
                    $registration->forceFill(['status' => RegistrationStatus::Withdrawn, 'withdrawn_at' => now()])->save();
                });

                continue;
            }

            MembershipMail::send($registration->user, new EventCancelled($registration));
        }
    }

    private static function confirm(EventRegistration $registration): void
    {
        $registration->forceFill(['status' => RegistrationStatus::Confirmed, 'confirmed_at' => now()])->save();

        DB::afterCommit(fn () => MembershipMail::send($registration->user, new EventPlaceConfirmed($registration->fresh(['event', 'user']))));
    }
}
