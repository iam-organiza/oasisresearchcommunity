<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\View\View;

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

    public function show(string $slug): View
    {
        $event = Event::query()->visible()->with('state')->where('slug', $slug)->firstOrFail();

        return view('site.event', [
            'event' => $event,
            'paragraphs' => collect(preg_split('/\R{2,}/', trim((string) $event->description)) ?: [])
                ->map(fn (string $paragraph) => trim($paragraph))
                ->filter()
                ->values(),
        ]);
    }
}
