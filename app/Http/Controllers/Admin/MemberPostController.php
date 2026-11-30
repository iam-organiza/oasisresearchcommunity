<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MemberPostStatus;
use App\Http\Controllers\Controller;
use App\Membership\MemberPosts;
use App\Models\MemberPost;
use App\Models\PostCategory;
use App\Support\ArticleHtml;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function index(Request $request): Response
    {
        $show = array_key_exists((string) $request->query('show'), self::TABS) ? (string) $request->query('show') : 'waiting';

        $posts = MemberPost::query()->where('status', self::TABS[$show]->value)
            ->with(['user.membership'])
            ->orderBy($show === 'waiting' ? 'submitted_at' : 'decided_at', $show === 'waiting' ? 'asc' : 'desc')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (MemberPost $post) => [
                'id' => $post->id,
                'title' => $post->title,
                'writer' => $post->user->name,
                'grade' => $post->user->membership?->grade->label(),
                'words' => $post->wordCount(),
                'sent' => $post->submitted_at?->format('j M Y'),
                'url' => route('admin.member-posts.show', $post),
            ]);

        return Inertia::render('admin/member-posts/index', [
            'posts' => $posts,
            'show' => $show,
            'counts' => collect(self::TABS)->map(fn (MemberPostStatus $status) => MemberPost::query()->where('status', $status->value)->count()),
        ]);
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
                'post_category_id' => $memberPost->post_category_id ? (string) $memberPost->post_category_id : '',
                'writer' => [
                    'name' => $memberPost->user->name,
                    'grade' => $membership?->grade->label(),
                    'number' => $membership?->number,
                    'chapter' => $membership?->state?->name,
                    'account_url' => route('admin.accounts.show', $memberPost->user_id),
                ],
                'edit_post_url' => $memberPost->post ? route('admin.posts.edit', $memberPost->post) : null,
                'public_url' => $memberPost->post?->isLive() ? route('posts.show', $memberPost->post->slug) : null,
            ],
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
