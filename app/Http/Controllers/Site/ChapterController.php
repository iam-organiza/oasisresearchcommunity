<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Membership\DirectoryController;
use App\Membership\EventRegistrations;
use App\Models\Event;
use App\Models\Membership;
use App\Models\Region;
use App\Models\State;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The public chapter pages (phase 3, P3-4): every state chapter by region,
 * and each chapter's own page with its coordinator, its events and how
 * many current members it has. The list of local members shows only to
 * signed-in current members, and only members listed in the directory
 * (user's decision, 2026-11-29).
 */
class ChapterController extends Controller
{
    public const LOCAL_MEMBERS = 12;

    public function index(): View
    {
        $counts = self::currentMembers()->whereNotNull('state_id')
            ->selectRaw('state_id, count(*) as total')->groupBy('state_id')->pluck('total', 'state_id');

        $regions = Region::query()->orderBy('name')
            ->with(['states.coordinator.user'])
            ->get();

        return view('site.chapters', ['regions' => $regions, 'counts' => $counts]);
    }

    public function show(Request $request, string $slug): View
    {
        $state = State::query()->with(['region', 'coordinator.user'])->where('slug', $slug)->firstOrFail();
        $user = $request->user();
        $canSeeMembers = $user !== null && EventRegistrations::isCurrentMember($user);

        $local = $canSeeMembers
            ? DirectoryController::listed()
                ->where('memberships.state_id', $state->id)
                ->with(['user.researchProfile', 'state'])
                ->orderBy('users.last_name')->orderBy('users.first_name')
                ->select('memberships.*')
                ->limit(self::LOCAL_MEMBERS + 1)
                ->get()
                ->map(fn (Membership $membership) => DirectoryController::card($membership))
            : collect();

        return view('site.chapter', [
            'state' => $state,
            'coordinator' => $state->currentCoordinator(),
            'members' => self::currentMembers()->where('state_id', $state->id)->count(),
            'events' => Event::query()->visible()->with('state')
                ->where('state_id', $state->id)
                ->where('ends_at', '>=', now())
                ->orderBy('starts_at')
                ->get(),
            'canSeeMembers' => $canSeeMembers,
            'local' => $local->take(self::LOCAL_MEMBERS),
            'moreLocal' => $local->count() > self::LOCAL_MEMBERS,
            'signedIn' => $user !== null,
        ]);
    }

    /**
     * @return Builder<Membership>
     */
    private static function currentMembers(): Builder
    {
        return Membership::query()->whereNotNull('activated_at')->whereNull('lapsed_at');
    }
}
