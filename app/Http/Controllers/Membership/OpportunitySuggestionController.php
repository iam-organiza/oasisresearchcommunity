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
 * Anyone signed in suggests an opportunity for the board (phase 4, P4-1; open to all since 2026-12-01),
 * and see what became of their suggestions.
 */
class OpportunitySuggestionController extends Controller
{
    public function show(Request $request): Response
    {
        // Open to anyone signed in (2026-12-01): the editors check every suggestion anyway.
        $member = EventRegistrations::isCurrentMember($request->user());

        return Inertia::render('membership/suggest-opportunity', [
            'kinds' => collect(OpportunityKind::options())->values(),
            'today' => today()->toDateString(),
            'board_url' => route('opportunities.index'),
            // What is open on the board, to warn about a link that is already there.
            // A members-only listing's link is for members, so it is left out for anyone else.
            'open' => Opportunity::query()->open()->whereNotNull('apply_url')
                ->when(! $member, fn ($query) => $query->where('members_only', false))
                ->get()
                ->map(fn (Opportunity $item) => [
                    'key' => Opportunities::linkKey((string) $item->apply_url),
                    'title' => $item->title,
                    'url' => route('opportunities.show', $item->slug),
                ])->values(),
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
                    'days' => (int) $item->created_at->startOfDay()->diffInDays(now()->startOfDay(), absolute: true),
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
