<?php

namespace App\Membership;

use App\Enums\Events\RegistrationStatus;
use App\Enums\Membership\ApplicationStatus;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\MembershipApplication;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Staff mark who attended an event (phase 3, P3-3). Only people with a
 * confirmed place, and only once the event has started. Attending gives an
 * attendance certificate and counts as verified CPD. At one of the three
 * induction events, it also fills in the attendee's induction step on a
 * membership application still in progress.
 */
final class EventAttendance
{
    public static function canMark(Event $event): bool
    {
        return $event->isPublished() && $event->starts_at->isPast();
    }

    public static function mark(EventRegistration $registration, bool $attended, User $actor): void
    {
        $event = $registration->event;
        if (! self::canMark($event)) {
            throw ValidationException::withMessages(['attendance' => 'Attendance can be marked once the event has started.']);
        }
        if ($registration->status !== RegistrationStatus::Confirmed) {
            throw ValidationException::withMessages(['attendance' => 'Only people with a confirmed place can be marked as attended.']);
        }

        if (! $attended) {
            $registration->forceFill(['attended_at' => null, 'attendance_marked_by' => $actor->id])->save();

            return;
        }
        if ($registration->hasAttended()) {
            return;
        }

        $registration->forceFill([
            'attended_at' => now(),
            'attendance_marked_by' => $actor->id,
            // Kept if attendance is unticked and ticked again, so a printed certificate stays valid.
            'certificate_code' => $registration->certificate_code ?? self::newCode(),
        ])->save();

        self::fillInductionStep($registration);
    }

    /**
     * Marks every confirmed place not yet marked. Returns how many.
     */
    public static function markEveryone(Event $event, User $actor): int
    {
        $marked = 0;
        $event->registrations()->with('event')
            ->where('status', RegistrationStatus::Confirmed->value)
            ->whereNull('attended_at')
            ->get()
            ->each(function (EventRegistration $registration) use ($actor, &$marked) {
                self::mark($registration, true, $actor);
                $marked++;
            });

        return $marked;
    }

    /**
     * An applicant who attended an induction event at OASIS needs no longer
     * say so themselves: their application's induction step is filled in.
     * Approved and declined applications are left as they are.
     */
    private static function fillInductionStep(EventRegistration $registration): void
    {
        $induction = $registration->event->kind->induction();
        if ($induction === null) {
            return;
        }

        $application = MembershipApplication::query()
            ->where('user_id', $registration->user_id)
            ->whereNotIn('status', [ApplicationStatus::Approved->value, ApplicationStatus::Declined->value])
            ->latest('id')
            ->first();

        if ($application === null || $application->induction_status === 'attended') {
            return;
        }

        $application->forceFill([
            'induction_event' => $induction,
            'induction_status' => 'attended',
            'induction_attended_on' => $registration->event->starts_at->toDateString(),
        ])->save();
    }

    private static function newCode(): string
    {
        do {
            $code = Str::upper(Str::random(10));
        } while (EventRegistration::query()->where('certificate_code', $code)->exists());

        return $code;
    }
}
