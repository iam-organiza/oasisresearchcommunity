<?php

namespace App\Http\Controllers\Admin;

use App\Community\Feed;
use App\Http\Controllers\Controller;
use App\Models\FeedComment;
use App\Models\FeedPost;
use App\Models\FeedReport;
use App\Models\User;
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
    /** Waiting longer than this shows in crimson. */
    public const STALE_DAYS = 3;

    /**
     * Starting wordings for the note to the writer, one per report reason;
     * the editor changes them before sending.
     */
    public const STARTERS = [
        'spam' => 'The feed is for research and OASIS news, not advertising or sales.',
        'abusive' => 'Please keep what you write on the feed kind and respectful to other members.',
        'misleading' => 'This makes claims other members could take as fact without a source to check.',
    ];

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

        $groups = $reports->groupBy(fn (FeedReport $report) => $report->feed_post_id ? "post-{$report->feed_post_id}" : "comment-{$report->feed_comment_id}");
        $writers = $this->writers($reports);
        $deciders = User::query()->whereIn('id', $reports->pluck('resolved_by')->filter()->unique())->get()->mapWithKeys(fn (User $user) => [$user->id => $user->name]);

        $items = $groups
            ->map(fn (Collection $group, string $key) => $this->item($key, $group, $writers, $deciders))
            ->filter()
            // To decide: longest waiting first. Decided: latest decision first.
            ->sortBy(fn (array $item) => $show === 'open' ? $item['first_reported'] : -$item['decided_ts'])
            ->values();

        return Inertia::render('admin/community-reports/index', [
            'items' => $items,
            'show' => $show,
            'open' => Feed::openReportCount(),
            'staleAfter' => self::STALE_DAYS,
            'starters' => collect(self::STARTERS)->map(fn (string $text, string $reason) => ['reason' => FeedReport::REASONS[$reason], 'text' => $text])->values(),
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
     * For each writer: their grade, how much they have written on the feed,
     * and how many of their items the editors hid before.
     *
     * @param  Collection<int, FeedReport>  $reports
     * @return Collection<int, array{grade: string|null, written: int, hidden: int}>
     */
    private function writers(Collection $reports): Collection
    {
        $ids = $reports->map(fn (FeedReport $report) => ($report->post ?? $report->comment)?->user_id)->filter()->unique()->values();
        $posts = FeedPost::query()->whereIn('user_id', $ids)->selectRaw('user_id, count(*) as written, sum(hidden_at is not null) as hidden')->groupBy('user_id')->get()->keyBy('user_id');
        $comments = FeedComment::query()->whereIn('user_id', $ids)->selectRaw('user_id, count(*) as written, sum(hidden_at is not null) as hidden')->groupBy('user_id')->get()->keyBy('user_id');
        $users = User::query()->whereIn('id', $ids)->with('membership')->get()->keyBy('id');

        return $ids->mapWithKeys(fn (int $id) => [$id => [
            'grade' => $users->get($id)?->membership?->grade->label(),
            'written' => (int) ($posts->get($id)?->getAttribute('written') ?? 0) + (int) ($comments->get($id)?->getAttribute('written') ?? 0),
            'hidden' => (int) ($posts->get($id)?->getAttribute('hidden') ?? 0) + (int) ($comments->get($id)?->getAttribute('hidden') ?? 0),
        ]]);
    }

    /**
     * @param  Collection<int, FeedReport>  $group
     * @param  Collection<int, array{grade: string|null, written: int, hidden: int}>  $writers
     * @param  Collection<int, string>  $deciders
     * @return array<string, mixed>|null
     */
    private function item(string $key, Collection $group, Collection $writers, Collection $deciders): ?array
    {
        $first = $group->first();
        $item = $first->post ?? $first->comment;
        if ($item === null) {
            return null;
        }
        $isPost = $item instanceof FeedPost;
        $oldest = $group->min('created_at');
        $writer = $writers->get($item->user_id) ?? ['grade' => null, 'written' => 0, 'hidden' => 0];

        return [
            'key' => $key,
            'kind' => $isPost ? 'post' : 'comment',
            'id' => $item->id,
            'body' => $item->body,
            'writer' => [
                'name' => $item->user->name,
                'grade' => $writer['grade'],
                'written' => $writer['written'],
                // Hidden before: this item itself is not counted.
                'hidden_before' => max(0, $writer['hidden'] - ($item->hidden_at !== null ? 1 : 0)),
            ],
            'written' => $item->created_at->format('j M Y, g:i a'),
            // A comment is judged with the post it answers.
            'on_post' => $isPost ? null : ['writer' => $item->post->user->name ?? null, 'body' => str($item->post->body)->limit(200)->toString()],
            'hidden' => $item->hidden_at !== null,
            'hidden_reason' => $item->hidden_reason,
            'first_reported' => $oldest->getTimestamp(),
            'waiting_days' => (int) $oldest->startOfDay()->diffInDays(today()),
            'outcome' => $first->outcome,
            'decided' => $first->resolved_at?->format('j M Y'),
            'decided_ts' => $first->resolved_at?->getTimestamp() ?? 0,
            'decider' => $first->resolved_by ? $deciders->get($first->resolved_by) : null,
            'reports' => $group->sortBy('created_at')->map(fn (FeedReport $report) => [
                'id' => $report->id,
                'by' => $report->user->name,
                'reason' => $report->reasonLabel(),
                'note' => $report->note,
                'when' => $report->created_at->format('j M Y, g:i a'),
            ])->values(),
        ];
    }
}
