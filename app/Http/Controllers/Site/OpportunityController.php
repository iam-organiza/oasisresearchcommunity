<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Membership\EventRegistrations;
use App\Models\Opportunity;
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
    public function index(Request $request): View
    {
        return view('site.opportunities', [
            'opportunities' => Opportunity::query()->open()->orderBy('closes_on')->orderBy('title')->get(),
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
            'paragraphs' => collect(preg_split('/\R{2,}/', trim((string) $opportunity->description)) ?: [])
                ->map(fn (string $paragraph) => trim($paragraph))
                ->filter()
                ->values(),
        ]);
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
