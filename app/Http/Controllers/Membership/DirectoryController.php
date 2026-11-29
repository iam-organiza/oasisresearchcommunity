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

        $members = $this->listed()
            ->with(['user.researchProfile', 'state'])
            ->when($grade, fn (Builder $query) => $query->where('memberships.grade', $grade->value))
            ->when($chapter, fn (Builder $query) => $query->where('memberships.state_id', $chapter))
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
                                // JSON compares case-sensitively on MySQL and MariaDB, so both sides go to lower case;
                                // the stored JSON may spell accents as \u escapes, so that form is tried too.
                                ->orWhereRaw('lower(research_profiles.areas) like ?', [mb_strtolower($like)])
                                ->orWhereRaw('lower(research_profiles.areas) like ?', ['%'.mb_strtolower(trim((string) json_encode($word), '"')).'%']))));
                }
            })
            ->orderBy('users.last_name')
            ->orderBy('users.first_name')
            ->select('memberships.*')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Membership $membership) => $this->card($membership));

        $chapters = State::query()
            ->whereIn('id', $this->listed()->whereNotNull('memberships.state_id')->select('memberships.state_id'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (State $state) => ['value' => (string) $state->id, 'label' => $state->name]);

        return Inertia::render('directory/index', [
            'members' => $members,
            'filters' => ['search' => $search, 'grade' => $grade->value ?? '', 'chapter' => $chapter ? (string) $chapter : ''],
            'grades' => collect(Grade::cases())->map(fn (Grade $grade) => ['value' => $grade->value, 'label' => $grade->label()]),
            'chapters' => $chapters,
            'me' => [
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

        return Inertia::render('directory/show', [
            'member' => [
                ...$this->card($membership),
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
                'cv' => $profile->cvShared() ? route('members.cv', $user->user_ref) : null,
                'is_me' => $user->is($request->user()),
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
     * joined for searching and sorting.
     *
     * @return Builder<Membership>
     */
    private function listed(): Builder
    {
        return Membership::query()
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->join('research_profiles', 'research_profiles.user_id', '=', 'memberships.user_id')
            ->whereNotNull('memberships.activated_at')
            ->whereNull('memberships.lapsed_at')
            ->where('research_profiles.listed', true);
    }

    private function entry(string $ref): Membership
    {
        /** @var Membership $membership */
        $membership = $this->listed()
            ->where('users.user_ref', $ref)
            ->select('memberships.*')
            ->with(['user.researchProfile', 'state'])
            ->firstOrFail();

        return $membership;
    }

    /**
     * @return array<string, mixed>
     */
    private function card(Membership $membership): array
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
            'chapter' => $membership->state?->name,
            'position' => $details ? $profile->position : null,
            'department' => $details ? $profile->department : null,
            'institution' => $details ? $profile->institution : null,
            'areas' => $details ? ($profile->areas ?? []) : [],
            'shows_details' => $details,
        ];
    }
}
