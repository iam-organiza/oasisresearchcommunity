<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CommentStatus;
use App\Http\Controllers\Controller;
use App\Models\PostComment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CommentController extends Controller
{
    public function index(Request $request): Response
    {
        $status = CommentStatus::tryFrom($request->string('status')->value()) ?? CommentStatus::Pending;

        $comments = PostComment::query()
            ->with(['post:id,title,slug', 'parent:id,author_name,content,status'])
            ->withCount(['replies as approved_replies_count' => fn (Builder $q) => $q->where('status', CommentStatus::Approved)])
            ->where('status', $status)
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (PostComment $comment): array => [
                'id' => $comment->id,
                'author_name' => $comment->author_name,
                'author_email' => $comment->author_email,
                'content' => $comment->content,
                'status' => $comment->status->value,
                'is_reply' => $comment->parent_id !== null,
                // To group the queue by post, with replies under the comment they answer.
                'post_id' => $comment->post_id,
                'parent_id' => $comment->parent_id,
                // What a reply answers, so it can be judged in context.
                'parent' => $comment->parent ? [
                    'author_name' => $comment->parent->author_name,
                    'excerpt' => Str::limit($comment->parent->content, 160),
                    'status' => $comment->parent->status->value,
                ] : null,
                'approved_replies' => (int) $comment->approved_replies_count,
                'date' => $comment->created_at?->format('j M Y, g:i a'),
                'post_title' => $comment->post->title,
                'post_slug' => $comment->post->slug,
            ]);

        return Inertia::render('admin/comments/index', [
            'comments' => $comments,
            'status' => $status->value,
            'counts' => collect(CommentStatus::cases())->mapWithKeys(fn (CommentStatus $s): array => [
                $s->value => PostComment::query()->where('status', $s)->count(),
            ]),
        ]);
    }

    public function update(Request $request, PostComment $comment): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(CommentStatus::class)],
            // From Undo: replies a rejection sent back to Waiting, to put up again.
            'reopen' => ['array'],
            'reopen.*' => ['integer'],
            // "Approve both": a reply and the comment it answers, which has to be up for the reply to show.
            'with_parent' => ['boolean'],
            // From Undo of "Approve both": what the parent was before.
            'parent_status' => ['nullable', Rule::enum(CommentStatus::class)],
            // Sent by Undo: the toast says "Undone" and offers no Undo of the Undo.
            'undoing' => ['boolean'],
        ]);
        $previous = $comment->status;
        $next = CommentStatus::from($data['status']);

        $parent = $comment->parent;
        $parentPrevious = null;

        // A reply shows only under an approved comment, so it is approved on its own only once that comment is up.
        if ($next === CommentStatus::Approved && $parent !== null && $parent->status !== CommentStatus::Approved && $request->boolean('with_parent')) {
            $parentPrevious = $parent->status;
            $parent->update(['status' => CommentStatus::Approved]);
        } elseif ($next === CommentStatus::Approved && $parent !== null && $parent->status !== CommentStatus::Approved) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => "Approve the comment by {$comment->parent->author_name} first. A reply shows only under an approved comment.",
            ]);

            return back();
        }

        $comment->update(['status' => $next]);

        // Undo of "Approve both" takes the parent back to where it was too.
        if ($parent !== null && isset($data['parent_status'])) {
            $parent->update(['status' => CommentStatus::from($data['parent_status'])]);
        }

        // A reply should not stay visible under a comment that was taken down.
        $sentBack = [];
        if ($next !== CommentStatus::Approved) {
            $sentBack = PostComment::query()
                ->where('parent_id', $comment->id)
                ->where('status', CommentStatus::Approved)
                ->pluck('id')
                ->all();
            PostComment::query()->whereKey($sentBack)->update(['status' => CommentStatus::Pending]);
        }

        if ($next === CommentStatus::Approved && ! empty($data['reopen'])) {
            PostComment::query()
                ->where('parent_id', $comment->id)
                ->whereKey($data['reopen'])
                ->where('status', CommentStatus::Pending)
                ->update(['status' => CommentStatus::Approved]);
        }

        $replies = count($sentBack) === 1 ? 'Its reply went' : 'Its '.count($sentBack).' replies went';

        if ($request->boolean('undoing')) {
            Inertia::flash('toast', [
                'type' => 'success',
                'undone' => true,
                'message' => match ($next) {
                    CommentStatus::Approved => 'Undone: it is on the post again.',
                    CommentStatus::Rejected => 'Undone: rejected again.',
                    CommentStatus::Pending => 'Undone: back to Waiting.',
                }.($sentBack !== [] ? " {$replies} back to Waiting." : ''),
            ]);

            return back();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => match (true) {
                $parentPrevious !== null => "Approved, with the comment by {$parent->author_name} it answers. Both are on the post now.",
                default => match ($next) {
                    CommentStatus::Approved => 'Approved. It is on the post now.',
                    CommentStatus::Rejected => 'Rejected. It stays off the site.',
                    CommentStatus::Pending => 'Moved back to Waiting.',
                },
            }.($sentBack !== [] ? " {$replies} back to Waiting." : ''),
            // Undo puts it back as it was, replies included.
            'undo' => [
                'url' => route('admin.comments.update', $comment),
                'data' => ['status' => $previous->value, 'reopen' => $sentBack]
                    + ($parentPrevious !== null ? ['parent_status' => $parentPrevious->value] : []),
            ],
        ]);

        return back();
    }

    public function destroy(PostComment $comment): RedirectResponse
    {
        $comment->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Comment deleted.']);

        return back();
    }
}
