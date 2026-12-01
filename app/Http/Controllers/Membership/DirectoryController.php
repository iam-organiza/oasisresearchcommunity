<?php

namespace App\Http\Controllers\Membership;

use App\Enums\Membership\Grade;
use App\Http\Controllers\Controller;
use App\Models\MemberPublication;
use App\Models\Membership;
use App\Models\ResearchProfile;
use App\Models\State;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The member directory (phase 2, P2-3), for signed-in current members only.
 * It lists current members who chose to be listed, with their name, grade
 * and chapter; their work, areas, ORCID, links, bio and publications only
 * when they chose to show them, and their CV only when they chose to share
 * it. Email addresses, phone numbers and membership numbers never appear.
 */
class DirectoryController extends Controller
{
    public const PER_PAGE = 24;

    public function index(Request $request): Response
    {
        $search = Str::limit(trim((string) $request->query('search', '')), 100, '');
        $grade = Grade::tryFrom((string) $request->query('grade', ''));
        $chapter = (int) $request->query('chapter', 0) ?: null;
        // One research area, matched whole (any case) among members who show their areas.
        $area = Str::limit(trim(str_replace(['"', '\\', '%', '_'], '', (string) $request->query('area', ''))), 80, '');

        $members = self::listed()
            ->with(['user.researchProfile', 'state'])
            ->when($grade, fn (Builder $query) => $query->where('memberships.grade', $grade->value))
            ->when($chapter, fn (Builder $query) => $query->where('memberships.state_id', $chapter))
            ->when($area !== '', fn (Builder $query) => $query
                ->where('research_profiles.show_details', true)
                ->whereRaw('lower(research_profiles.areas) like ?', ['%"'.mb_strtolower($area).'"%']))
            // Every word must match a name, or the work or areas of members who show them.
            ->when($search !== '', function (Builder $query) use ($search): void {
                // Wildcards are dropped, not escaped: SQLite and MySQL escape them differently.
                $words = array_filter(array_map(fn (string $word) => str_replace(['%', '_', '\\'], '', $word), preg_split('/\s+/', $search) ?: []));
                foreach (array_slice($words, 0, 5) as $word) {
                    $like = '%'.$word.'%';
                    $query->where(fn (Builder $match) => $match
                        ->where('users.first_name', 'like', $like)
                        ->orWhere('users.last_name', 'like', $like)
                        ->orWhere(fn (Builder $details) => $details
                            ->where('research_profiles.show_details', true)
                            ->where(fn (Builder $fields) => $fields
                                ->where('research_profiles.institution', 'like', $like)
                                // JSON compares case-sensitively on MySQL and MariaDB, so both sides go to lower case.
                                // Areas are stored with accents as written (json:unicode), so "yorùbá" matches too.
                                ->orWhereRaw('lower(research_profiles.areas) like ?', [mb_strtolower($like)]))));
                }
            })
            ->orderBy('users.last_name')
            ->orderBy('users.first_name')
            ->select('memberships.*')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Membership $membership) => self::card($membership));

        $chapters = State::query()
            ->whereIn('id', self::listed()->whereNotNull('memberships.state_id')->select('memberships.state_id'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (State $state) => ['value' => (string) $state->id, 'label' => $state->name]);

        return Inertia::render('directory/index', [
            'members' => $members,
            'filters' => ['search' => $search, 'grade' => $grade->value ?? '', 'chapter' => $chapter ? (string) $chapter : '', 'area' => $area],
            'grades' => collect(Grade::cases())->map(fn (Grade $grade) => ['value' => $grade->value, 'label' => $grade->label()]),
            'chapters' => $chapters,
            'areas' => self::popularAreas(),
            'me' => [
                'ref' => $request->user()->user_ref,
                'listed' => (bool) $request->user()->researchProfile()->value('listed'),
                'url' => route('members.show', $request->user()->user_ref),
            ],
        ]);
    }

    public function show(Request $request, string $ref): Response
    {
        $membership = $this->entry($ref);
        $user = $membership->user;
        /** @var ResearchProfile $profile */
        $profile = $user->researchProfile;
        $details = $profile->show_details;
        $isMe = $user->is($request->user());

        return Inertia::render('directory/show', [
            'member' => [
                ...self::card($membership),
                'bio' => $details ? $profile->bio : null,
                'orcid' => $details ? $profile->orcid : null,
                'links' => $details ? collect(ResearchProfile::LINKS)
                    ->filter(fn (array $link, string $key) => isset($profile->links[$key]))
                    ->map(fn (array $link, string $key) => ['label' => $link['label'], 'url' => $profile->links[$key]])
                    ->values() : [],
                'publications' => $details ? $user->publications()->get()->map(fn (MemberPublication $publication) => [
                    'title' => $publication->title,
                    'venue' => $publication->venue,
                    'year' => $publication->year,
                    'link' => $publication->link,
                ])->values() : [],
                'cv' => $profile->cvShared() ? [
                    'url' => route('members.cv', $user->user_ref),
                    'type' => Str::upper(pathinfo((string) $profile->cv_name, PATHINFO_EXTENSION)) ?: null,
                    'size' => $profile->cv_size,
                ] : null,
                'member_since' => $membership->joined_on->year,
                'chapter_url' => $membership->state_id ? route('members.index', ['chapter' => $membership->state_id]) : null,
                'is_me' => $isMe,
                // Only on their own entry: what other members don't see.
                'hidden' => $isMe ? [
                    'details' => ! $details,
                    'cv' => $profile->cv_path !== null && ! $profile->cvShared(),
                    'no_cv' => $profile->cv_path === null,
                ] : null,
            ],
        ]);
    }

    /**
     * A member's CV, for other current members, only while they share it.
     */
    public function cv(string $ref): StreamedResponse
    {
        $profile = $this->entry($ref)->user->researchProfile;
        abort_unless($profile instanceof ResearchProfile && $profile->cvShared(), 404);

        return ResearchProfileCvController::download($profile);
    }

    /**
     * Current members who chose to be listed, with their user and profile
     * joined for searching and sorting. The chapter pages use the same rule
     * for their local members list (phase 3, P3-4).
     *
     * @return Builder<Membership>
     */
    public static function listed(): Builder
    {
        return Membership::query()
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->join('research_profiles', 'research_profiles.user_id', '=', 'memberships.user_id')
            ->whereNotNull('memberships.activated_at')
            ->whereNull('memberships.lapsed_at')
            ->where('research_profiles.listed', true);
    }

    /**
     * The research areas most listed members share, for browsing by interest.
     * Areas are counted once per member, ignoring case; the most common
     * spelling is the one shown.
     *
     * @return list<array{label: string, count: int}>
     */
    private static function popularAreas(int $limit = 12): array
    {
        $counts = [];
        $spellings = [];
        self::listed()
            ->where('research_profiles.show_details', true)
            ->pluck('research_profiles.areas')
            ->each(function (mixed $json) use (&$counts, &$spellings): void {
                $areas = is_string($json) ? json_decode($json, true) : $json;
                $seen = [];
                foreach (is_array($areas) ? $areas : [] as $area) {
                    $label = is_string($area) ? trim($area) : '';
                    $key = mb_strtolower($label);
                    if ($label === '' || isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                    $spellings[$key][$label] = ($spellings[$key][$label] ?? 0) + 1;
                }
            });

        arsort($counts);
        $popular = [];
        foreach (array_slice($counts, 0, $limit, true) as $key => $count) {
            arsort($spellings[$key]);
            $popular[] = ['label' => (string) array_key_first($spellings[$key]), 'count' => $count];
        }

        return $popular;
    }

    private function entry(string $ref): Membership
    {
        /** @var Membership $membership */
        $membership = self::listed()
            ->where('users.user_ref', $ref)
            ->select('memberships.*')
            ->with(['user.researchProfile', 'state'])
            ->firstOrFail();

        return $membership;
    }

    /**
     * @return array<string, mixed>
     */
    public static function card(Membership $membership): array
    {
        /** @var User $user */
        $user = $membership->user;
        $profile = $user->researchProfile;
        $details = $profile?->show_details === true;

        return [
            'ref' => $user->user_ref,
            'url' => route('members.show', $user->user_ref),
            'name' => $user->name,
            'grade' => $membership->grade->label(),
            'grade_key' => $membership->grade->value,
            'chapter' => $membership->state?->name,
            'position' => $details ? $profile->position : null,
            'department' => $details ? $profile->department : null,
            'institution' => $details ? $profile->institution : null,
            'areas' => $details ? ($profile->areas ?? []) : [],
            'shows_details' => $details,
        ];
    }
}
