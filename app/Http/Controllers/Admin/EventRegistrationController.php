<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Events\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Membership\EventAttendance;
use App\Models\Event;
use App\Models\EventRegistration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            ->get()
            // A to Z by surname, as people are found at the door.
            ->sortBy(fn (EventRegistration $registration) => mb_strtolower($registration->user->last_name.' '.$registration->user->first_name))
            ->values()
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
                'public_url' => route('events.show', $event->slug),
                'export_url' => route('admin.events.registrations.export', $event),
                'sheet_url' => route('admin.events.registrations.sheet', $event),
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
            'sort_name' => trim($registration->user->last_name.', '.$registration->user->first_name, ', '),
            'email' => $registration->user->email,
            'number' => $registration->user->membership?->number,
            'rate' => $registration->rate === 'member' ? 'Member' : 'Public',
            'price' => $registration->priceLabel(),
            'paid' => $paid > 0 ? '₦'.number_format($paid) : null,
            'registered' => $registration->created_at->format('j M Y'),
            'confirmed' => $registration->confirmed_at?->format('j M Y'),
            'account_url' => route('admin.accounts.show', $registration->user_id),
            'attended' => $registration->hasAttended(),
            'member' => $registration->rate === 'member',
            // For places still to pay: how long it has been owed and what is left.
            'days_owed' => $registration->status === RegistrationStatus::AwaitingPayment ? (int) $registration->created_at->startOfDay()->diffInDays(now()->startOfDay(), absolute: true) : null,
            'owed' => $registration->status === RegistrationStatus::AwaitingPayment ? ($registration->charge?->balance() ?? $registration->price) : null,
        ];
    }

    /**
     * Everyone with a place or still to pay, as a spreadsheet, A to Z.
     */
    public function export(Event $event): StreamedResponse
    {
        $rows = $this->people($event);
        $filename = $event->slug.'-registrations.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Surname', 'First name', 'Membership number', 'Email', 'Member or public', 'Status', 'Price', 'Paid', 'Attended'], escape: '\\');
            foreach ($rows as $registration) {
                $user = $registration->user;
                $row = [
                    $user->last_name,
                    $user->first_name,
                    $user->membership?->number,
                    $user->email,
                    $registration->rate === 'member' ? 'Member' : 'Public',
                    $registration->status->label(),
                    $registration->price,
                    $registration->charge?->paidAmount() ?? 0,
                    $registration->hasAttended() ? 'Yes' : '',
                ];
                // A text cell starting with = + - @ would be read as a formula by spreadsheets.
                fputcsv($out, array_map(fn ($value) => is_string($value) && preg_match('/^[=+\-@]/', $value) === 1 ? "'".$value : $value, $row), escape: '\\');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * A printable sign-in sheet of everyone with a confirmed place, A to Z.
     */
    public function sheet(Event $event): View
    {
        return view('admin.events.sign-in-sheet', [
            'event' => $event,
            'people' => $this->people($event)->filter(fn (EventRegistration $registration) => $registration->isConfirmed())->values(),
        ]);
    }

    /**
     * @return Collection<int, EventRegistration>
     */
    private function people(Event $event): Collection
    {
        return $event->registrations()
            ->whereIn('status', [RegistrationStatus::Confirmed->value, RegistrationStatus::AwaitingPayment->value])
            ->with(['user.membership', 'charge.payments'])
            ->get()
            ->sortBy(fn (EventRegistration $registration) => mb_strtolower($registration->user->last_name.' '.$registration->user->first_name))
            ->values();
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
