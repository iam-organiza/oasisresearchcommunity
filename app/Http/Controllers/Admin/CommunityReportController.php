<?php

namespace App\Http\Controllers\Admin;

use App\Community\Feed;
use App\Http\Controllers\Controller;
use App\Models\FeedComment;
use App\Models\FeedPost;
use App\Models\FeedReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reported posts and comments from the community feed, for the editors:
 * hide one with a note to the writer, or keep it up. Grouped by what was
 * reported, so several reports of one post are one decision.
 */
class CommunityReportController extends Controller
{
    public function index(Request $request): Response
    {
        $show = $request->query('show') === 'decided' ? 'decided' : 'open';

        $reports = FeedReport::query()
            ->when($show === 'open', fn ($query) => $query->whereNull('resolved_at'))
            ->when($show === 'decided', fn ($query) => $query->whereNotNull('resolved_at')->where('resolved_at', '>=', now()->subDays(90)))
            ->with(['user', 'post.user', 'comment.user', 'comment.post'])
            ->latest()
            ->limit(300)
            ->get();

        $items = $reports
            ->groupBy(fn (FeedReport $report) => $report->feed_post_id ? "post-{$report->feed_post_id}" : "comment-{$report->feed_comment_id}")
            ->map(fn (Collection $group, string $key) => $this->item($key, $group))
            ->filter()
            ->values();

        return Inertia::render('admin/community-reports/index', [
            'items' => $items,
            'show' => $show,
            'open' => Feed::openReportCount(),
        ]);
    }

    public function hide(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:post,comment'],
            'id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['reason.required' => 'Tell the writer why it is hidden.', 'reason.min' => 'Tell the writer why it is hidden.']);

        Feed::hide($this->find($data['kind'], (int) $data['id']), $request->user(), trim($data['reason']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Hidden. The writer has been emailed your reason.']);

        return back();
    }

    public function keep(Request $request): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', 'in:post,comment'], 'id' => ['required', 'integer']]);
        Feed::keep($this->find($data['kind'], (int) $data['id']), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kept. The reports are closed.']);

        return back();
    }

    public function restore(Request $request): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', 'in:post,comment'], 'id' => ['required', 'integer']]);
        Feed::restore($this->find($data['kind'], (int) $data['id']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'It is on the feed again.']);

        return back();
    }

    private function find(string $kind, int $id): FeedPost|FeedComment
    {
        return $kind === 'post' ? FeedPost::query()->findOrFail($id) : FeedComment::query()->findOrFail($id);
    }

    /**
     * @param  Collection<int, FeedReport>  $group
     * @return array<string, mixed>|null
     */
    private function item(string $key, Collection $group): ?array
    {
        $first = $group->first();
        $item = $first->post ?? $first->comment;
        if ($item === null) {
            return null;
        }
        $isPost = $item instanceof FeedPost;

        return [
            'key' => $key,
            'kind' => $isPost ? 'post' : 'comment',
            'id' => $item->id,
            'body' => $item->body,
            'writer' => $item->user->name,
            'written' => $item->created_at->format('j M Y, g:i a'),
            // A comment is judged with the post it answers.
            'on_post' => $isPost ? null : ['writer' => $item->post->user->name ?? null, 'body' => str($item->post->body)->limit(200)->toString()],
            'hidden' => $item->hidden_at !== null,
            'hidden_reason' => $item->hidden_reason,
            'outcome' => $first->outcome,
            'decided' => $first->resolved_at?->format('j M Y'),
            'reports' => $group->map(fn (FeedReport $report) => [
                'id' => $report->id,
                'by' => $report->user->name,
                'reason' => $report->reasonLabel(),
                'note' => $report->note,
                'when' => $report->created_at->format('j M Y, g:i a'),
            ])->values(),
        ];
    }
}
