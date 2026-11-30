<?php

namespace App\Http\Controllers\Membership;

use App\Enums\Opportunities\OpportunityKind;
use App\Http\Controllers\Controller;
use App\Membership\EventRegistrations;
use App\Membership\Opportunities;
use App\Models\Opportunity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Current members suggest an opportunity for the board (phase 4, P4-1),
 * and see what became of their suggestions.
 */
class OpportunitySuggestionController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        if (! EventRegistrations::isCurrentMember($request->user())) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Suggesting opportunities is open to current members.']);

            return to_route('membership.show');
        }

        return Inertia::render('membership/suggest-opportunity', [
            'kinds' => collect(OpportunityKind::options())->values(),
            'today' => today()->toDateString(),
            'board_url' => route('opportunities.index'),
            'suggestions' => Opportunity::query()->where('suggested_by', $request->user()->id)->latest()->limit(20)->get()
                ->map(fn (Opportunity $item) => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'sent' => $item->created_at->format('j M Y'),
                    'status' => $item->status->value,
                    'status_label' => match (true) {
                        $item->isPublished() && $item->isClosed() => 'Was on the board (now closed)',
                        $item->isPublished() => 'On the board',
                        default => $item->status->label(),
                    },
                    'reason' => $item->decline_reason,
                    'url' => $item->isPublished() ? route('opportunities.show', $item->slug) : null,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Opportunities::suggest($request);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sent to the editors. We will email you when they decide.']);

        return to_route('membership.opportunities.suggest');
    }
}
