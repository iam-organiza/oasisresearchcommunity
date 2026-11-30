<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Events\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Membership\EventAttendance;
use App\Models\Event;
use App\Models\EventRegistration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who registered for an event (phase 3, P3-2), for the Registrar.
 */
class EventRegistrationController extends Controller
{
    private const TABS = ['confirmed', 'awaiting_payment', 'withdrawn'];

    public function index(Request $request, Event $event): Response
    {
        $show = in_array($request->query('show'), self::TABS, true) ? (string) $request->query('show') : 'confirmed';

        $registrations = $event->registrations()
            ->where('status', $show)
            ->with(['user.membership', 'charge.payments'])
            ->orderBy('created_at')
            ->get()
            ->map(fn (EventRegistration $registration) => $this->row($registration, $registration->charge?->paidAmount() ?? 0));

        $counts = $event->registrations()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return Inertia::render('admin/events/registrations', [
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'when' => $event->whenLabel(),
                'capacity' => $event->capacity,
                'places_left' => $event->placesLeft(),
                'status' => $event->status->value,
                // Attendance can be marked once the event has started (phase 3, P3-3).
                'can_mark' => EventAttendance::canMark($event),
                'attended' => $event->registrations()->whereNotNull('attended_at')->where('status', 'confirmed')->count(),
                'cpd' => $event->cpdLabel(),
                'edit_url' => route('admin.events.edit', $event),
            ],
            'show' => $show,
            'counts' => collect(self::TABS)->mapWithKeys(fn (string $tab) => [$tab => (int) ($counts[$tab] ?? 0)]),
            'labels' => collect(RegistrationStatus::cases())->mapWithKeys(fn (RegistrationStatus $status) => [$status->value => $status->label()]),
            'registrations' => $registrations,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(EventRegistration $registration, int $paid): array
    {
        return [
            'id' => $registration->id,
            'name' => $registration->user->name,
            'email' => $registration->user->email,
            'number' => $registration->user->membership?->number,
            'rate' => $registration->rate === 'member' ? 'Member' : 'Public',
            'price' => $registration->priceLabel(),
            'paid' => $paid > 0 ? '₦'.number_format($paid) : null,
            'registered' => $registration->created_at->format('j M Y'),
            'confirmed' => $registration->confirmed_at?->format('j M Y'),
            'account_url' => route('admin.accounts.show', $registration->user_id),
            'attended' => $registration->hasAttended(),
        ];
    }

    public function attendance(Request $request, Event $event, EventRegistration $registration): RedirectResponse
    {
        abort_unless($registration->event_id === $event->id, 404);
        $attended = $request->validate(['attended' => ['required', 'boolean']])['attended'];

        EventAttendance::mark($registration->setRelation('event', $event), (bool) $attended, $request->user());

        return back();
    }

    public function attendEveryone(Request $request, Event $event): RedirectResponse
    {
        if (! EventAttendance::canMark($event)) {
            return back()->withErrors(['attendance' => 'Attendance can be marked once the event has started.']);
        }
        $marked = EventAttendance::markEveryone($event, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => $marked === 0 ? 'Everyone with a place is already marked.' : "Marked {$marked} as attended."]);

        return back();
    }
}
