<?php

namespace App\Http\Controllers\Site;

use App\Enums\Opportunities\OpportunityKind;
use App\Http\Controllers\Controller;
use App\Membership\EventRegistrations;
use App\Models\Opportunity;
use App\Support\CalendarFile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The public opportunities board (phase 4, P4-1). Members-only
 * opportunities show their title, who offers them and the closing date to
 * everyone; the details and how to apply only to signed-in current members.
 */
class OpportunityController extends Controller
{
    /** Opportunities on each page of the board, soonest deadline first. */
    public const PER_PAGE = 24;

    public function index(Request $request): View|RedirectResponse
    {
        $kind = OpportunityKind::tryFrom((string) $request->query('kind', ''));
        $open = Opportunity::query()->open()->get(['id', 'kind']);
        $opportunities = Opportunity::query()->open()
            ->when($kind, fn (Builder $query) => $query->where('kind', $kind->value))
            ->orderBy('closes_on')->orderBy('title')->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A page that emptied as opportunities closed: go to the last one there is, or the first without "?page=1".
        if ($opportunities->isEmpty() && $opportunities->currentPage() > 1) {
            return redirect()->to($opportunities->lastPage() > 1
                ? $opportunities->url($opportunities->lastPage())
                : route('opportunities.index', array_filter(['kind' => $kind?->value])));
        }

        return view('site.opportunities', [
            'opportunities' => $opportunities,
            'kind' => $kind,
            // Kinds with something open, and how many, for the filter chips.
            'kinds' => collect(OpportunityKind::cases())
                ->map(fn (OpportunityKind $case) => ['kind' => $case, 'count' => $open->where('kind', $case)->count()])
                ->filter(fn (array $row) => $row['count'] > 0)
                ->values(),
            'total' => $open->count(),
            'isMember' => $request->user() !== null && EventRegistrations::isCurrentMember($request->user()),
            'signedIn' => $request->user() !== null,
        ]);
    }

    public function show(Request $request, string $slug): View
    {
        $opportunity = Opportunity::query()->where('status', 'published')->where('slug', $slug)->firstOrFail();
        $isMember = $request->user() !== null && EventRegistrations::isCurrentMember($request->user());

        return view('site.opportunity', [
            'opportunity' => $opportunity,
            // Members-only details stay hidden from everyone else.
            'canSee' => ! $opportunity->members_only || $isMember,
            'signedIn' => $request->user() !== null,
            // Whole days until it closes: 0 on the day, negative once closed.
            'daysLeft' => (int) today()->diffInDays($opportunity->closes_on, false),
            'paragraphs' => collect(preg_split('/\R{2,}/', trim((string) $opportunity->description)) ?: [])
                ->map(fn (string $paragraph) => trim($paragraph))
                ->filter()
                ->values(),
        ]);
    }

    /**
     * The closing date as an all-day calendar reminder. Members-only ones
     * only for current members (anyone else goes to the locked page); never
     * once closed.
     */
    public function calendar(Request $request, string $slug): SymfonyResponse
    {
        $opportunity = Opportunity::query()->where('status', 'published')->where('slug', $slug)->firstOrFail();
        $isMember = $request->user() !== null && EventRegistrations::isCurrentMember($request->user());
        abort_if($opportunity->isClosed(), 404);

        $url = route('opportunities.show', $opportunity->slug);
        // Members-only: the page shows it locked, with what they need, rather than a dead end.
        if ($opportunity->members_only && ! $isMember) {
            return redirect($url);
        }

        return CalendarFile::download([
            'uid' => 'opportunity-'.$opportunity->id,
            'day' => $opportunity->closes_on,
            'summary' => 'Closes: '.$opportunity->title,
            'description' => $opportunity->organisation.'. '.$opportunity->summary."\n\n".$url,
            'url' => $url,
        ], $opportunity->slug.'-deadline');
    }

    /**
     * "Sign in" on a members-only opportunity: through the sign-in page and
     * back to the opportunity, as a full page load (the sign-in form is an
     * Inertia page and this one is not).
     */
    public function signIn(string $slug): SymfonyResponse
    {
        return Inertia::location(route('opportunities.show', $slug));
    }
}
