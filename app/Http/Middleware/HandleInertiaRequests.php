<?php

namespace App\Http\Middleware;

use App\Community\Feed;
use App\Enums\CommentStatus;
use App\Enums\MemberPostStatus;
use App\Enums\Opportunities\OpportunityStatus;
use App\Enums\Services\RequestStatus;
use App\Membership\MemberAccess;
use App\Models\MemberPost;
use App\Models\Opportunity;
use App\Models\PostComment;
use App\Models\ServiceRequest;
use App\Models\UpgradeRequest;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'tagline' => config('oasis.tagline'),
            'auth' => [
                'user' => $request->user(),
                // Which staff areas this person may open, for the sidebar.
                'can' => [
                    'manageContent' => (bool) $request->user()?->role->canManageContent(),
                    'manageMembers' => (bool) $request->user()?->role->canManageMembers(),
                    'manageStaff' => (bool) $request->user()?->role->canManageStaff(),
                ],
                // On the register (any standing), for the member-only links in the sidebar.
                'isMember' => (bool) $request->user()?->membership()->exists(),
                // Active and not lapsed: the member directory is theirs.
                'isCurrentMember' => (bool) $request->user()?->membership()->whereNotNull('activated_at')->whereNull('lapsed_at')->exists(),
                // Current members and admins: the member areas in the sidebar open for them.
                'opensMemberAreas' => $request->user() !== null && MemberAccess::opensMemberAreas($request->user()),
                // What a non-member still needs, for the locked member pages and the sidebar locks.
                'access' => fn () => $request->user() ? MemberAccess::for($request->user()) : null,
            ],
            // Service requests waiting for a quote (phase 4, P4-3).
            'pendingServiceRequests' => fn () => $request->user()?->role->canManageMembers()
                ? ServiceRequest::query()->where('status', RequestStatus::Sent->value)->count()
                : null,
            // Upgrade requests waiting for the Registrar, for the count beside "Upgrade requests".
            'pendingUpgrades' => fn () => $request->user()?->role->canManageMembers()
                ? UpgradeRequest::query()->where('status', 'pending')->count()
                : null,
            // Comments waiting for a decision, for the count beside "Comments" in the sidebar.
            'pendingComments' => fn () => $request->user()?->role->canManageContent()
                ? PostComment::query()->where('status', CommentStatus::Pending)->count()
                : null,
            // Members' posts waiting for the editors (phase 4, P4-2).
            'pendingMemberPosts' => fn () => $request->user()?->role->canManageContent()
                ? MemberPost::query()->where('status', MemberPostStatus::Submitted->value)->count()
                : null,
            // Reported community posts and comments waiting for the editors (2026-12-09).
            'pendingCommunityReports' => fn () => $request->user()?->role->canManageContent()
                ? Feed::openReportCount()
                : null,
            // Members' opportunity suggestions waiting for the editors (phase 4, P4-1).
            'pendingSuggestions' => fn () => $request->user()?->role->canManageContent()
                ? Opportunity::query()->where('status', OpportunityStatus::Suggested->value)->count()
                : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
