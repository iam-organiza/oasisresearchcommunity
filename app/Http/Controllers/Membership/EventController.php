<?php

namespace App\Http\Controllers\Membership;

use App\Enums\Events\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Membership\EventRegistrations;
use App\Membership\Qr;
use App\Models\EventRegistration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My events (phase 3, P3-2): the events someone registered for, what is
 * still to pay, and the online link once their place is confirmed.
 */
class EventController extends Controller
{
    public function index(Request $request): Response
    {
        $registrations = EventRegistration::query()
            ->where('user_id', $request->user()->id)
            ->where('status', '!=', RegistrationStatus::Withdrawn->value)
            ->with(['event.state', 'charge.payments'])
            ->get()
            ->sortBy(fn (EventRegistration $registration) => $registration->event->starts_at)
            ->map(function (EventRegistration $registration) {
                $event = $registration->event;
                $live = ! $event->isCancelled() && ! $event->isOver();

                return [
                    'id' => $registration->id,
                    'title' => $event->title,
                    'kind' => $event->kind->label(),
                    'when' => $event->whenLabel(),
                    'place' => $event->placeLabel(),
                    'day' => $event->starts_at->format('j'),
                    'month' => $event->starts_at->format('M'),
                    'price' => $registration->priceLabel(),
                    'rate' => $registration->rate === 'member' ? 'Member price' : 'Public price',
                    'status' => $registration->status->value,
                    'status_label' => $registration->status->label(),
                    'cancelled' => $event->isCancelled(),
                    'cancel_reason' => $event->isCancelled() ? $event->cancel_reason : null,
                    'over' => $event->isOver(),
                    'cpd' => $event->cpdLabel(),
                    // The link only for a confirmed place, and only until the event ends.
                    'online_link' => $registration->isConfirmed() && $live && $event->hasOnlinePart() ? ($event->online_link ?: '') : null,
                    'has_online_part' => $event->hasOnlinePart(),
                    'url' => route('events.show', $event->slug),
                    'attended' => $registration->hasAttended(),
                    'certificate_url' => $registration->hasAttended() ? route('membership.events.certificate', $registration) : null,
                ];
            })
            ->values();

        return Inertia::render('membership/events', [
            'upcoming' => $registrations->where('over', false)->values(),
            'past' => $registrations->where('over', true)->values(),
            'events_url' => route('events.index'),
        ]);
    }

    public function withdraw(Request $request, EventRegistration $registration): RedirectResponse
    {
        abort_unless($registration->user_id === $request->user()->id, 404);

        EventRegistrations::withdraw($registration, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Withdrawn. The fee is off your account.']);

        return to_route('membership.events');
    }

    /**
     * The attendance certificate (phase 3, P3-3): a print-ready page with a
     * QR code that opens its public check.
     */
    public function certificate(Request $request, EventRegistration $registration): View
    {
        abort_unless($registration->user_id === $request->user()->id && $registration->hasAttended(), 404);
        $registration->load(['event', 'user']);

        return view('membership.event-certificate', [
            'registration' => $registration,
            'qr' => Qr::svg((string) $registration->certificateCheckUrl()),
            'backUrl' => route('membership.events'),
            'backLabel' => 'My events',
        ]);
    }
}
