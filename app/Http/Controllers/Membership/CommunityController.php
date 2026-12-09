<?php

namespace App\Http\Controllers\Membership;

use App\Community\Feed;
use App\Http\Controllers\Controller;
use App\Membership\LockedFeature;
use App\Models\FeedComment;
use App\Models\FeedPost;
use App\Models\FeedReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The members' community feed (unparked 2026-12-09). Current members post,
 * like, comment and report; anyone else signed in gets the locked preview.
 */
class CommunityController extends Controller
{
    public function index(Request $request): Response
    {
        if (! Feed::canTake($request->user())) {
            return LockedFeature::render('community');
        }

        $shown = $request->integer('shown', Feed::PER_PAGE);
        $page = Feed::page($request->user(), $shown);

        return Inertia::render('membership/community/index', [
            'items' => $page['items'],
            'shown' => count($page['items']),
            'more' => $page['more'],
            'news' => Feed::news(),
            'step' => Feed::PER_PAGE,
            'limits' => ['post' => Feed::POST_MAX, 'comment' => Feed::COMMENT_MAX],
            'reasons' => collect(FeedReport::REASONS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
            'me' => ['name' => $request->user()->name, 'grade' => $request->user()->membership()->first()?->grade->label()],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->member($request);
        $data = $request->validate(
            ['body' => ['required', 'string', 'min:2', 'max:'.Feed::POST_MAX]],
            ['body.required' => 'Write something to post.', 'body.max' => 'Keep it under '.Feed::POST_MAX.' characters.'],
        );
        Feed::post($request->user(), $data['body']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Posted. Members can see it now.']);

        return to_route('membership.community');
    }

    public function destroy(Request $request, FeedPost $post): RedirectResponse
    {
        abort_unless($post->user_id === $request->user()->id, 404);
        $post->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your post is deleted.']);

        return back();
    }

    public function like(Request $request, FeedPost $post): RedirectResponse
    {
        $this->member($request);
        Feed::toggleLike($request->user(), $post);

        return back();
    }

    public function comment(Request $request, FeedPost $post): RedirectResponse
    {
        $this->member($request);
        $data = $request->validate(
            ['body' => ['required', 'string', 'min:1', 'max:'.Feed::COMMENT_MAX]],
            ['body.required' => 'Write a comment first.', 'body.max' => 'Keep it under '.Feed::COMMENT_MAX.' characters.'],
        );
        Feed::comment($request->user(), $post, $data['body']);

        return back();
    }

    public function destroyComment(Request $request, FeedComment $comment): RedirectResponse
    {
        abort_unless($comment->user_id === $request->user()->id, 404);
        $comment->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your comment is deleted.']);

        return back();
    }

    public function report(Request $request): RedirectResponse
    {
        $this->member($request);
        $data = $request->validate([
            'post_id' => ['required_without:comment_id', 'nullable', 'integer'],
            'comment_id' => ['required_without:post_id', 'nullable', 'integer'],
            'reason' => ['required', Rule::in(array_keys(FeedReport::REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['reason.required' => 'Choose why you are reporting it.']);

        $item = isset($data['post_id'])
            ? FeedPost::query()->findOrFail((int) $data['post_id'])
            : FeedComment::query()->findOrFail((int) $data['comment_id']);
        Feed::report($request->user(), $item, $data['reason'], $data['note'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Reported. The editors will look at it.']);

        return back();
    }

    private function member(Request $request): void
    {
        abort_unless(Feed::canTake($request->user()), 403);
    }
}
