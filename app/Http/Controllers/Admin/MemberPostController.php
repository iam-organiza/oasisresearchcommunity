<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MemberPostStatus;
use App\Http\Controllers\Controller;
use App\Membership\MemberPosts;
use App\Models\MemberPost;
use App\Models\PostCategory;
use App\Support\ArticleHtml;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Editors review members' posts (phase 4, P4-2): publish, ask for changes
 * or decline, each with an email to the member.
 */
class MemberPostController extends Controller
{
    private const TABS = [
        'waiting' => MemberPostStatus::Submitted,
        'changes' => MemberPostStatus::ChangesRequested,
        'published' => MemberPostStatus::Published,
        'declined' => MemberPostStatus::Declined,
    ];

    /** Posts waiting longer than this are marked, as in the upgrade queue. */
    public const STALE_DAYS = 7;

    public function index(Request $request): Response
    {
        $show = array_key_exists((string) $request->query('show'), self::TABS) ? (string) $request->query('show') : 'waiting';
        $search = Str::limit(trim((string) $request->query('search', '')), 100, '');

        $posts = MemberPost::query()->where('status', self::TABS[$show]->value)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('title', 'like', "%{$search}%")
                ->orWhereHas('user', fn (Builder $user) => $user
                    ->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%"))))
            ->with(['user.membership', 'decider', 'post'])
            ->orderBy($show === 'waiting' ? 'submitted_at' : 'decided_at', $show === 'waiting' ? 'asc' : 'desc')
            ->paginate(25)
            ->withQueryString();

        // Writers with nothing published yet get a "First post" mark.
        $published = MemberPost::query()->where('status', MemberPostStatus::Published->value)
            ->whereIn('user_id', $posts->getCollection()->pluck('user_id')->unique())
            ->distinct()->pluck('user_id')->flip();

        $posts->through(fn (MemberPost $post) => [
            'id' => $post->id,
            'title' => $post->title,
            'writer' => $post->user->name,
            'grade' => $post->user->membership?->grade->label(),
            'first' => ! $published->has($post->user_id),
            'words' => $post->wordCount(),
            'minutes' => max(1, (int) ceil($post->wordCount() / 200)),
            'days' => $post->submitted_at ? self::daysSince($post->submitted_at) : null,
            'sent' => $post->submitted_at?->format('j M Y'),
            'decided' => $post->decided_at?->format('j M Y'),
            'decided_days' => $post->decided_at ? self::daysSince($post->decided_at) : null,
            'decider' => $post->decider?->name,
            'note' => $post->editor_note,
            'public_url' => $post->post?->isLive() ? route('posts.show', $post->post->slug) : null,
            'url' => route('admin.member-posts.show', $post),
        ]);

        return Inertia::render('admin/member-posts/index', [
            'posts' => $posts,
            'show' => $show,
            'search' => $search,
            'stale_after' => self::STALE_DAYS,
            'counts' => collect(self::TABS)->map(fn (MemberPostStatus $status) => MemberPost::query()->where('status', $status->value)->count()),
        ]);
    }

    private static function daysSince(CarbonInterface $moment): int
    {
        return (int) $moment->startOfDay()->diffInDays(now()->startOfDay(), absolute: true);
    }

    public function show(MemberPost $memberPost): Response
    {
        $memberPost->load(['user.membership.state', 'post', 'category']);
        $membership = $memberPost->user->membership;

        return Inertia::render('admin/member-posts/show', [
            'post' => [
                'id' => $memberPost->id,
                'title' => $memberPost->title,
                'excerpt' => $memberPost->excerpt,
                // Cleaned again on the way out, whatever was stored.
                'html' => ArticleHtml::clean($memberPost->content),
                'words' => $memberPost->wordCount(),
                'status' => $memberPost->status->value,
                'status_label' => $memberPost->status->label(),
                'note' => $memberPost->editor_note,
                'sent' => $memberPost->submitted_at?->format('j M Y, g:i a'),
                'days' => $memberPost->submitted_at ? self::daysSince($memberPost->submitted_at) : null,
                'stale_after' => self::STALE_DAYS,
                // The same rule the published post uses.
                'minutes' => max(1, (int) ceil($memberPost->wordCount() / 200)),
                'post_category_id' => $memberPost->post_category_id ? (string) $memberPost->post_category_id : '',
                'writer' => [
                    'name' => $memberPost->user->name,
                    'grade' => $membership?->grade->label(),
                    'number' => $membership?->number,
                    'chapter' => $membership?->state?->name,
                    'member_since' => $membership?->joined_on->format('Y'),
                    'account_url' => route('admin.accounts.show', $memberPost->user_id),
                ],
                'edit_post_url' => $memberPost->post ? route('admin.posts.edit', $memberPost->post) : null,
                'public_url' => $memberPost->post?->isLive() ? route('posts.show', $memberPost->post->slug) : null,
            ],
            // The writer's other posts the editors have seen, newest first.
            'earlier' => MemberPost::query()->where('user_id', $memberPost->user_id)
                ->whereKeyNot($memberPost->id)
                ->where('status', '!=', MemberPostStatus::Draft->value)
                ->with('post')
                ->latest('submitted_at')->limit(5)->get()
                ->map(fn (MemberPost $earlier) => [
                    'id' => $earlier->id,
                    'title' => $earlier->title,
                    'status' => $earlier->status->value,
                    'status_label' => $earlier->status->label(),
                    'date' => ($earlier->decided_at ?? $earlier->submitted_at)?->format('j M Y'),
                    'note' => $earlier->status === MemberPostStatus::Published ? null : $earlier->editor_note,
                    'url' => route('admin.member-posts.show', $earlier),
                ]),
            'published_count' => MemberPost::query()->where('user_id', $memberPost->user_id)
                ->where('status', MemberPostStatus::Published->value)->count(),
            'categories' => PostCategory::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (PostCategory $category) => ['value' => (string) $category->id, 'label' => $category->name]),
        ]);
    }

    public function publish(Request $request, MemberPost $memberPost): RedirectResponse
    {
        $categoryId = $request->validate(['post_category_id' => ['nullable', 'integer', Rule::exists('post_categories', 'id')]])['post_category_id'] ?? null;

        $post = MemberPosts::publish($memberPost, $categoryId !== null ? (int) $categoryId : null, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Published, and the member is emailed. Add a featured image or tags from the post if you like.']);

        return to_route('admin.posts.edit', $post);
    }

    public function decide(Request $request, MemberPost $memberPost): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['changes', 'decline'])],
            'note' => ['required', 'string', 'max:3000'],
        ], ['note.required' => 'Write a note for the member. We email it to them.']);

        if ($data['decision'] === 'changes') {
            MemberPosts::requestChanges($memberPost, $data['note'], $request->user());
            $message = 'Sent back for changes. We emailed the member your note.';
        } else {
            MemberPosts::decline($memberPost, $data['note'], $request->user());
            $message = 'Declined. We emailed the member your reason.';
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.member-posts.index');
    }
}
