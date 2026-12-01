<?php

namespace App\Http\Controllers\Membership;

use App\Enums\MemberPostStatus;
use App\Http\Controllers\Controller;
use App\Membership\MemberPosts;
use App\Models\MemberPost;
use App\Models\PostCategory;
use App\Support\ArticleImages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A member's own posts for the Knowledge Base (phase 4, P4-2): write, send
 * to the editors, take back, and see what the editors decided.
 */
class MemberPostController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->refuse($request)) {
            return $redirect;
        }

        return Inertia::render('membership/posts/index', [
            'posts' => MemberPost::query()->where('user_id', $request->user()->id)->with(['post' => fn ($query) => $query->withCount('approvedComments')])->latest('updated_at')->get()
                ->map(fn (MemberPost $post) => [
                    'id' => $post->id,
                    'title' => $post->title,
                    'status' => $post->status->value,
                    'status_label' => $post->status->label(),
                    'updated' => $post->updated_at->format('j M Y'),
                    'note' => in_array($post->status, [MemberPostStatus::ChangesRequested, MemberPostStatus::Declined], true) ? $post->editor_note : null,
                    'edit_url' => $post->status->isEditable() || $post->status === MemberPostStatus::Submitted ? route('membership.posts.edit', $post) : null,
                    'public_url' => $post->post?->isLive() ? route('posts.show', $post->post->slug) : null,
                    'words' => str_word_count(strip_tags($post->content)),
                    // Days since it went to the editors, while it is with them.
                    'waiting_days' => $post->status === MemberPostStatus::Submitted && $post->submitted_at
                        ? (int) $post->submitted_at->startOfDay()->diffInDays(now()->startOfDay(), absolute: true) : null,
                    'published_on' => $post->post?->isLive() ? $post->post->published_at?->format('j M Y') : null,
                    'comments' => $post->post?->isLive() ? (int) $post->post->getAttribute('approved_comments_count') : null,
                ]),
            'min_words' => MemberPosts::MIN_WORDS,
            'max_waiting' => MemberPosts::MAX_WAITING,
            'kb_url' => route('knowledge-base'),
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->refuse($request)) {
            return $redirect;
        }

        return Inertia::render('membership/posts/form', [...$this->options(), 'byline' => $this->byline($request), 'post' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(MemberPosts::canWrite($request->user()), 403);

        $data = MemberPosts::validate($request);
        if ($request->boolean('send')) {
            MemberPosts::assertCanSend($request->user(), $data['content']);
        }
        $post = new MemberPost;
        $post->user_id = $request->user()->id;
        MemberPosts::save($post, $data);

        return $this->afterSave($request, $post);
    }

    public function edit(Request $request, MemberPost $post): Response
    {
        $this->own($request, $post);

        return Inertia::render('membership/posts/form', [
            ...$this->options(),
            'byline' => $this->byline($request),
            'post' => [
                'id' => $post->id,
                'title' => $post->title,
                'excerpt' => $post->excerpt ?? '',
                'content' => $post->content,
                'post_category_id' => $post->post_category_id ? (string) $post->post_category_id : '',
                'status' => $post->status->value,
                'status_label' => $post->status->label(),
                'note' => $post->status === MemberPostStatus::ChangesRequested ? $post->editor_note : null,
                'editable' => $post->status->isEditable(),
                'words' => $post->wordCount(),
            ],
        ]);
    }

    public function update(Request $request, MemberPost $post): RedirectResponse
    {
        $this->own($request, $post);
        $data = MemberPosts::validate($request);
        if ($request->boolean('send') && $post->status->isEditable()) {
            MemberPosts::assertCanSend($request->user(), $data['content']);
        }
        MemberPosts::save($post, $data);

        return $this->afterSave($request, $post);
    }

    public function takeBack(Request $request, MemberPost $post): RedirectResponse
    {
        $this->own($request, $post);
        MemberPosts::takeBack($post);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Taken back. Change it, then send it again.']);

        return to_route('membership.posts.edit', $post);
    }

    public function destroy(Request $request, MemberPost $post): RedirectResponse
    {
        $this->own($request, $post);
        abort_unless(in_array($post->status, [MemberPostStatus::Draft, MemberPostStatus::Declined], true), 403);
        $post->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Deleted.']);

        return to_route('membership.posts.index');
    }

    /** A picture placed inside the post. */
    public function image(Request $request): JsonResponse
    {
        abort_unless(MemberPosts::canWrite($request->user()), 403);
        $request->validate(ArticleImages::RULES, ArticleImages::MESSAGES);

        /** @var UploadedFile $file */
        $file = $request->file('image');

        return response()->json(['url' => '/'.ArticleImages::store($file)]);
    }

    private function afterSave(Request $request, MemberPost $post): RedirectResponse
    {
        if ($request->boolean('send')) {
            MemberPosts::submit($post->refresh());
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Sent to the editors. We will email you when they have read it.']);

            return to_route('membership.posts.index');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft saved. Only you can see it.']);

        return to_route('membership.posts.edit', $post);
    }

    private function own(Request $request, MemberPost $post): void
    {
        abort_unless($post->user_id === $request->user()->id, 404);
    }

    private function refuse(Request $request): ?RedirectResponse
    {
        if (MemberPosts::canWrite($request->user())) {
            return null;
        }
        Inertia::flash('toast', ['type' => 'info', 'message' => 'Writing for the Knowledge Base is open to current members.']);

        return to_route('membership.show');
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'categories' => PostCategory::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (PostCategory $category) => ['value' => (string) $category->id, 'label' => $category->name]),
            'upload_url' => route('membership.posts.image'),
            'min_words' => MemberPosts::MIN_WORDS,
        ];
    }

    /**
     * How the byline will read once published: the writer's name and grade.
     *
     * @return array{name: string, grade: string|null}
     */
    private function byline(Request $request): array
    {
        $user = $request->user();

        return ['name' => $user->name, 'grade' => $user->membership()->first()?->grade->label()];
    }
}
