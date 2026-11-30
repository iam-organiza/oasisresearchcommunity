<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Membership\EventRegistrations;
use App\Models\Event;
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
    public function index(): View
    {
        $upcoming = Event::query()->visible()->with('state')
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')
            ->get();

        $past = Event::query()->visible()->with('state')
            ->where('status', 'published')
            ->where('ends_at', '<', now())
            ->where('ends_at', '>=', now()->subYear())
            ->orderByDesc('starts_at')
            ->limit(12)
            ->get();

        return view('site.events', ['upcoming' => $upcoming, 'past' => $past]);
    }

    public function show(Request $request, string $slug): View
    {
        $event = Event::query()->visible()->with('state')->where('slug', $slug)->firstOrFail();

        return view('site.event', [
            'event' => $event,
            'booking' => $this->booking($event, $request),
            'paragraphs' => collect(preg_split('/\R{2,}/', trim((string) $event->description)) ?: [])
                ->map(fn (string $paragraph) => trim($paragraph))
                ->filter()
                ->values(),
        ]);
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
