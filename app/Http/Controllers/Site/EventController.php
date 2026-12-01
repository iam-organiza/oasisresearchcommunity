<?php

namespace App\Http\Controllers\Site;

use App\Enums\Events\EventFormat;
use App\Enums\Events\EventKind;
use App\Http\Controllers\Controller;
use App\Membership\EventRegistrations;
use App\Models\Event;
use App\Models\State;
use App\Support\CalendarFile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The public Events pages (phase 3, P3-1): what is coming up, what has
 * happened in the last year, and each event's own page. Drafts never show.
 */
class EventController extends Controller
{
    public function index(Request $request): View
    {
        // Filters: online or in person (hybrid counts as both), the kind, and a chapter's state.
        $format = in_array($request->query('format'), ['online', 'in_person'], true) ? (string) $request->query('format') : '';
        $kind = EventKind::tryFrom((string) $request->query('kind', ''));
        $chapter = (int) $request->query('chapter', 0) ?: null;

        $coming = Event::query()->visible()->with('state')->where('ends_at', '>=', now());
        $upcoming = (clone $coming)
            ->when($format === 'online', fn (Builder $query) => $query->where('format', '!=', EventFormat::InPerson->value))
            ->when($format === 'in_person', fn (Builder $query) => $query->where('format', '!=', EventFormat::Online->value))
            ->when($kind, fn (Builder $query) => $query->where('kind', $kind->value))
            ->when($chapter, fn (Builder $query) => $query->where('state_id', $chapter))
            ->orderBy('starts_at')
            ->get();

        // The soonest event still going ahead leads the page; the rest go by month.
        $next = $upcoming->first(fn (Event $event) => ! $event->isCancelled());
        $months = $upcoming->reject(fn (Event $event) => $next !== null && $event->is($next))
            ->groupBy(fn (Event $event) => $event->starts_at->format('F Y'));

        $past = Event::query()->visible()->with('state')
            ->where('status', 'published')
            ->where('ends_at', '<', now())
            ->where('ends_at', '>=', now()->subYear())
            ->orderByDesc('starts_at')
            ->limit(12)
            ->get();

        return view('site.events', [
            'next' => $next,
            'months' => $months,
            'past' => $past,
            'filters' => ['format' => $format, 'kind' => $kind->value ?? '', 'chapter' => $chapter ? (string) $chapter : ''],
            'filtered' => $format !== '' || $kind !== null || $chapter !== null,
            // Only kinds and chapters that have something coming up.
            'kinds' => collect(EventKind::cases())
                ->filter(fn (EventKind $case) => (clone $coming)->where('kind', $case->value)->exists())
                ->map(fn (EventKind $case) => ['value' => $case->value, 'label' => $case->label()])
                ->values(),
            'chapters' => State::query()
                ->whereIn('id', (clone $coming)->whereNotNull('state_id')->select('state_id'))
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, string $slug): View
    {
        $event = Event::query()->visible()->with('state')->where('slug', $slug)->firstOrFail();

        return view('site.event', [
            'event' => $event,
            'directions' => self::directionsUrl($event),
            'booking' => $this->booking($event, $request),
            'paragraphs' => collect(preg_split('/\R{2,}/', trim((string) $event->description)) ?: [])
                ->map(fn (string $paragraph) => trim($paragraph))
                ->filter()
                ->values(),
        ]);
    }

    /**
     * The event as a calendar file, for "Add to calendar". Only for events
     * still going ahead; the online link is never in it.
     */
    public function calendar(string $slug): SymfonyResponse
    {
        $event = Event::query()->where('status', 'published')->with('state')->where('slug', $slug)->firstOrFail();
        abort_if($event->isOver(), 404);

        $url = route('events.show', $event->slug);

        return CalendarFile::download([
            'uid' => 'event-'.$event->id,
            'starts' => $event->starts_at,
            'ends' => $event->ends_at,
            'summary' => $event->title,
            'description' => $event->summary."\n\n".$url,
            'location' => $event->placeLabel(),
            'url' => $url,
        ], $event->slug);
    }

    /**
     * Google Maps directions to an in-person venue, or null when there is none.
     */
    public static function directionsUrl(Event $event): ?string
    {
        if (! $event->format->hasVenue() || blank($event->venue) || $event->isCancelled()) {
            return null;
        }

        $place = collect([$event->venue, $event->state?->name, 'Nigeria'])->filter()->join(', ');

        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($place);
    }

    /**
     * People who are signed out follow "Sign in to register" through the
     * sign-in page back here, then on to the event page's register box.
     * The sign-in form is an Inertia page and the event page is not, so
     * this asks for a full page load rather than a redirect.
     */
    public function startRegistration(string $slug): SymfonyResponse
    {
        return Inertia::location(route('events.show', $slug).'#register');
    }

    public function register(Request $request, string $slug): RedirectResponse
    {
        $event = Event::query()->visible()->where('slug', $slug)->firstOrFail();
        $registration = EventRegistrations::register($event, $request->user());

        if ($registration->isConfirmed()) {
            Inertia::flash('toast', ['type' => 'success', 'message' => "Your place at {$event->title} is confirmed. We have emailed you the details."]);

            return to_route('membership.events');
        }

        return to_route('membership.account')->with('payment_notice', [
            'tone' => 'info',
            'message' => "You are registered for {$event->title}. Pay the {$registration->priceLabel()} below to confirm your place: places go to people who have paid.",
        ]);
    }

    /**
     * What the register box on the event page shows the visitor.
     *
     * @return array<string, mixed>
     */
    private function booking(Event $event, Request $request): array
    {
        $user = $request->user();
        $placesLeft = $event->placesLeft();
        $base = ['places_left' => $placesLeft, 'open' => $event->isOpenForRegistration()];

        if (! $event->isOpenForRegistration()) {
            return [...$base, 'state' => 'closed'];
        }
        if ($user === null) {
            return [...$base, 'state' => 'guest'];
        }

        $current = EventRegistrations::current($event, $user);
        if ($current !== null) {
            return [...$base, 'state' => $current->isConfirmed() ? 'confirmed' : 'awaiting', 'price' => $current->priceLabel()];
        }

        $refusal = EventRegistrations::refusal($event, $user);
        if ($refusal !== null) {
            return [...$base, 'state' => 'refused', 'reason' => $refusal];
        }

        $price = EventRegistrations::priceFor($event, $user);

        return [...$base, 'state' => 'can', 'price' => $price === 0 ? 'Free' : '₦'.number_format($price), 'member' => EventRegistrations::isCurrentMember($user)];
    }
}
