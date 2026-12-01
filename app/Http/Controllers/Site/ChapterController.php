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
use Illuminate\Http\RedirectResponse;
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

    /**
     * Where each state sits on the chapters tile map: column and row, roughly
     * as on a map of Nigeria (north at the top). 8 columns, 6 rows.
     */
    public const TILES = [
        'sokoto' => [1, 0, 'SO'], 'zamfara' => [2, 0, 'ZA'], 'katsina' => [3, 0, 'KT'], 'kano' => [4, 0, 'KN'], 'jigawa' => [5, 0, 'JI'], 'yobe' => [6, 0, 'YO'], 'borno' => [7, 0, 'BO'],
        'kebbi' => [1, 1, 'KE'], 'niger' => [2, 1, 'NI'], 'kaduna' => [3, 1, 'KD'], 'plateau' => [4, 1, 'PL'], 'bauchi' => [5, 1, 'BA'], 'gombe' => [6, 1, 'GO'], 'adamawa' => [7, 1, 'AD'],
        'oyo' => [0, 2, 'OY'], 'kwara' => [1, 2, 'KW'], 'federal-capital-territory' => [2, 2, 'FCT'], 'nasarawa' => [3, 2, 'NA'], 'benue' => [4, 2, 'BE'], 'taraba' => [5, 2, 'TA'],
        'ogun' => [0, 3, 'OG'], 'osun' => [1, 3, 'OS'], 'ekiti' => [2, 3, 'EK'], 'kogi' => [3, 3, 'KO'], 'enugu' => [4, 3, 'EN'], 'ebonyi' => [5, 3, 'EB'], 'cross-river' => [6, 3, 'CR'],
        'lagos' => [0, 4, 'LA'], 'ondo' => [1, 4, 'ON'], 'edo' => [2, 4, 'ED'], 'anambra' => [3, 4, 'AN'], 'imo' => [4, 4, 'IM'], 'abia' => [5, 4, 'AB'], 'akwa-ibom' => [6, 4, 'AK'],
        'delta' => [2, 5, 'DE'], 'bayelsa' => [3, 5, 'BY'], 'rivers' => [4, 5, 'RI'],
    ];

    public function index(Request $request): View|RedirectResponse
    {
        // "Find your chapter" without scripts: the chosen state goes to its page.
        $chosen = (string) $request->query('state', '');
        if ($chosen !== '' && State::query()->where('slug', $chosen)->exists()) {
            return redirect()->route('chapters.show', $chosen);
        }

        $counts = self::currentMembers()->whereNotNull('state_id')
            ->selectRaw('state_id, count(*) as total')->groupBy('state_id')->pluck('total', 'state_id');

        // The next event each chapter runs.
        $nextEvents = Event::query()->where('status', 'published')
            ->whereNotNull('state_id')
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')
            ->get()
            ->unique('state_id')
            ->keyBy('state_id');

        $regions = Region::query()->orderBy('name')
            ->with(['states.coordinator.user'])
            ->get();

        $user = $request->user();
        $mine = $user?->membership()->with('state')->first()?->state;

        return view('site.chapters', [
            'regions' => $regions,
            'counts' => $counts,
            'nextEvents' => $nextEvents,
            'states' => $regions->flatMap->states->sortBy('name')->values(),
            'mine' => $mine,
        ]);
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
            'isMember' => $canSeeMembers,
            // Whether this is the signed-in person's own chapter, and their chapter if not.
            'mine' => $user?->membership()->with('state')->first()?->state,
            // For the locator map: every state, with this region's picked out.
            'allStates' => State::query()->get(['id', 'slug', 'name', 'region_id']),
            // The other chapters in this region, with their current members.
            'neighbours' => State::query()->where('region_id', $state->region_id)->whereKeyNot($state->id)->orderBy('name')->get()
                ->map(fn (State $other) => ['state' => $other, 'members' => self::currentMembers()->where('state_id', $other->id)->count()]),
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
