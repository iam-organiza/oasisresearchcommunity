<?php

namespace App\Community;

use App\Enums\Events\EventStatus;
use App\Enums\Opportunities\OpportunityStatus;
use App\Http\Controllers\Membership\DirectoryController;
use App\Membership\EventRegistrations;
use App\Membership\MembershipMail;
use App\Membership\Opportunities;
use App\Models\Event;
use App\Models\FeedComment;
use App\Models\FeedLike;
use App\Models\FeedPost;
use App\Models\FeedReport;
use App\Models\Membership;
use App\Models\Opportunity;
use App\Models\Post;
use App\Models\User;
use App\Notifications\Community\FeedItemHidden;
use App\Notifications\Community\FeedReported;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The members' community feed (unparked 2026-12-09). Current members post
 * short updates in text and links, like them and comment; anyone else
 * signed in sees the feature locked. So that it never looks empty, the
 * feed also shows what is new across OASIS: Knowledge Base articles,
 * events, opportunities and new members who chose to be in the directory.
 * Posts go up at once; members report, editors hide with a note.
 */
final class Feed
{
    public const PER_PAGE = 15;

    public const MAX_SHOWN = 150;

    public const POST_MAX = 2000;

    public const COMMENT_MAX = 1000;

    public static function canTake(User $user): bool
    {
        return EventRegistrations::isCurrentMember($user);
    }

    /**
     * The newest items, as many as asked for: "Show older" asks for more
     * (the address keeps the number, so likes and comments on older posts
     * come back to the same list).
     *
     * @return array{items: list<array<array-key, mixed>>, more: bool}
     */
    public static function page(User $viewer, int $limit = self::PER_PAGE): array
    {
        $limit = max(self::PER_PAGE, min($limit, self::MAX_SHOWN));
        $before = now()->addSecond();
        $take = $limit + 1;

        $items = collect()
            ->concat(self::posts($viewer, $before, $take))
            ->concat(self::articles($before, $take))
            ->concat(self::events($before, $take))
            ->concat(self::opportunities($before, $take))
            ->concat(self::newMembers($before, $take))
            ->sortByDesc('at')
            ->values();

        return [
            'items' => array_values($items->take($limit)->map(fn (array $item) => [...$item, 'when' => self::when(CarbonImmutable::parse($item['at']))])->all()),
            'more' => $items->count() > $limit && $limit < self::MAX_SHOWN,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function posts(User $viewer, CarbonInterface $before, int $take): array
    {
        $posts = FeedPost::query()->visibleTo($viewer)
            ->where('created_at', '<', $before)
            ->with(['user.membership', 'comments' => fn ($query) => $query->visibleTo($viewer)->oldest()->with('user.membership')])
            ->withCount('likes')
            ->withExists(['likes as liked' => fn ($query) => $query->where('user_id', $viewer->id)])
            ->withExists(['reports as reported' => fn ($query) => $query->where('user_id', $viewer->id)])
            ->latest()->latest('id')
            ->limit($take)
            ->get();

        $authors = $posts->pluck('user_id')->merge($posts->flatMap(fn (FeedPost $post) => $post->comments->pluck('user_id')))->unique();
        $profiles = self::profileRefs($authors->all());
        $reportedComments = FeedReport::query()->where('user_id', $viewer->id)->whereIn('feed_comment_id', $posts->flatMap(fn (FeedPost $post) => $post->comments->pluck('id')))->pluck('feed_comment_id')->flip();

        return array_values($posts->map(fn (FeedPost $post) => [
            'kind' => 'post',
            'key' => "post-{$post->id}",
            'id' => $post->id,
            'at' => $post->created_at->toIso8601String(),
            'author' => self::author($post->user, $profiles),
            'body' => $post->body,
            'mine' => $post->user_id === $viewer->id,
            'likes' => (int) $post->getAttribute('likes_count'),
            'liked' => (bool) $post->getAttribute('liked'),
            'reported' => (bool) $post->getAttribute('reported'),
            // Only ever the viewer's own: everyone else's hidden items are left out above.
            'hidden_reason' => $post->hidden_at !== null ? $post->hidden_reason : null,
            'comments' => $post->comments->map(fn (FeedComment $comment) => [
                'id' => $comment->id,
                'author' => self::author($comment->user, $profiles),
                'body' => $comment->body,
                'when' => self::when($comment->created_at),
                'mine' => $comment->user_id === $viewer->id,
                'reported' => $reportedComments->has($comment->id),
                'hidden_reason' => $comment->hidden_at !== null ? $comment->hidden_reason : null,
            ])->all(),
        ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function articles(CarbonInterface $before, int $take): array
    {
        return array_values(Post::query()->live()->whereNotNull('published_at')->where('published_at', '<', $before)
            ->orderByDesc('published_at')->limit($take)->get()
            ->map(fn (Post $post) => [
                'kind' => 'article',
                'key' => "article-{$post->id}",
                'at' => $post->published_at->toIso8601String(),
                'label' => 'New in the Knowledge Base',
                'title' => $post->title,
                'text' => $post->excerpt ? Str::limit(strip_tags($post->excerpt), 180) : null,
                'meta' => $post->author_name ? "By {$post->author_name}" : null,
                'url' => route('posts.show', $post->slug),
            ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function events(CarbonInterface $before, int $take): array
    {
        return array_values(Event::query()->where('status', EventStatus::Published->value)->whereNotNull('published_at')->where('published_at', '<', $before)
            ->orderByDesc('published_at')->limit($take)->get()
            ->map(fn (Event $event) => [
                'kind' => 'event',
                'key' => "event-{$event->id}",
                'at' => $event->published_at->toIso8601String(),
                'label' => 'New event',
                'title' => $event->title,
                'text' => $event->summary ? Str::limit($event->summary, 180) : null,
                'meta' => $event->starts_at->format('j M Y, g:i a').($event->venue ? " · {$event->venue}" : ' · Online'),
                'url' => route('events.show', $event->slug),
            ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function opportunities(CarbonInterface $before, int $take): array
    {
        return array_values(Opportunity::query()->where('status', OpportunityStatus::Published->value)->whereNotNull('published_at')->where('published_at', '<', $before)
            ->orderByDesc('published_at')->limit($take)->get()
            ->map(fn (Opportunity $opportunity) => [
                'kind' => 'opportunity',
                'key' => "opportunity-{$opportunity->id}",
                'at' => $opportunity->published_at->toIso8601String(),
                'label' => "New opportunity: {$opportunity->kind->label()}",
                'title' => $opportunity->title,
                'text' => $opportunity->summary ? Str::limit($opportunity->summary, 180) : null,
                'meta' => trim(($opportunity->organisation ?? '').' · Closes '.$opportunity->closes_on->format('j M Y'), ' ·'),
                'url' => route('opportunities.show', $opportunity->slug),
            ])->all());
    }

    /**
     * New members, only those who chose to be in the directory.
     *
     * @return list<array<string, mixed>>
     */
    private static function newMembers(CarbonInterface $before, int $take): array
    {
        return array_values(DirectoryController::listed()->whereNotNull('memberships.number')->where('memberships.activated_at', '<', $before)
            ->select('memberships.*', 'users.user_ref', 'users.first_name', 'users.last_name')
            ->with('state')
            ->orderByDesc('memberships.activated_at')->limit($take)->get()
            ->map(fn (Membership $membership) => [
                'kind' => 'member',
                'key' => "member-{$membership->id}",
                'at' => $membership->activated_at->toIso8601String(),
                'label' => 'New member',
                'title' => trim($membership->getAttribute('first_name').' '.$membership->getAttribute('last_name')),
                'text' => null,
                'meta' => $membership->grade->label().($membership->state ? " · {$membership->state->name} chapter" : ''),
                'url' => route('members.show', $membership->getAttribute('user_ref')),
            ])->all());
    }

    /**
     * Directory links for the writers who are listed there.
     *
     * @param  array<mixed>  $userIds
     * @return Collection<int, string>
     */
    private static function profileRefs(array $userIds): Collection
    {
        return DirectoryController::listed()->whereIn('memberships.user_id', $userIds)->pluck('users.user_ref', 'memberships.user_id');
    }

    /**
     * @param  Collection<int, string>  $profiles
     * @return array{name: string, grade: string|null, profile_url: string|null}
     */
    private static function author(User $user, Collection $profiles): array
    {
        return [
            'name' => $user->name,
            'grade' => $user->membership?->grade->label(),
            'profile_url' => $profiles->has($user->id) ? route('members.show', $profiles->get($user->id)) : null,
        ];
    }

    private static function when(CarbonInterface $at): string
    {
        return $at->greaterThan(now()->subDays(7)) ? $at->diffForHumans() : $at->format('j M Y');
    }

    public static function post(User $user, string $body): FeedPost
    {
        $post = new FeedPost(['body' => trim($body)]);
        $post->user_id = $user->id;
        $post->save();

        return $post;
    }

    public static function comment(User $user, FeedPost $post, string $body): FeedComment
    {
        self::refuseHidden($post);
        $comment = new FeedComment(['body' => trim($body)]);
        $comment->feed_post_id = $post->id;
        $comment->user_id = $user->id;
        $comment->save();

        return $comment;
    }

    /**
     * Likes it, or takes the like back. Returns whether it is liked now.
     */
    public static function toggleLike(User $user, FeedPost $post): bool
    {
        self::refuseHidden($post);
        $deleted = FeedLike::query()->where('feed_post_id', $post->id)->where('user_id', $user->id)->delete();
        if ($deleted > 0) {
            return false;
        }
        FeedLike::query()->insertOrIgnore(['feed_post_id' => $post->id, 'user_id' => $user->id, 'created_at' => now()]);

        return true;
    }

    /**
     * A member's report. One report per person per item; the editors hear at once.
     */
    public static function report(User $user, FeedPost|FeedComment $item, string $reason, ?string $note): void
    {
        $column = $item instanceof FeedPost ? 'feed_post_id' : 'feed_comment_id';
        if ($item->hidden_at !== null) {
            return;
        }
        if ($item->user_id === $user->id) {
            throw ValidationException::withMessages(['reason' => 'You cannot report your own post. Delete it instead.']);
        }
        if (FeedReport::query()->where('user_id', $user->id)->where($column, $item->id)->exists()) {
            return;
        }

        $report = FeedReport::query()->create([
            'user_id' => $user->id,
            $column => $item->id,
            'reason' => $reason,
            'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
        ]);

        MembershipMail::send(Opportunities::editors(), new FeedReported($report));
    }

    /**
     * The editors hide a post or comment: every open report on it is resolved,
     * and the writer is told why.
     */
    public static function hide(FeedPost|FeedComment $item, User $editor, string $reason): void
    {
        DB::transaction(function () use ($item, $editor, $reason): void {
            $item->forceFill(['hidden_at' => now(), 'hidden_by' => $editor->id, 'hidden_reason' => $reason])->save();
            self::resolve($item, $editor, 'hidden');
        });

        MembershipMail::send($item->user, new FeedItemHidden($item));
    }

    /**
     * The editors keep it up: the open reports on it are closed.
     */
    public static function keep(FeedPost|FeedComment $item, User $editor): void
    {
        self::resolve($item, $editor, 'kept');
    }

    /**
     * Shown again after a mistaken hide.
     */
    public static function restore(FeedPost|FeedComment $item): void
    {
        $item->forceFill(['hidden_at' => null, 'hidden_by' => null, 'hidden_reason' => null])->save();
    }

    private static function resolve(FeedPost|FeedComment $item, User $editor, string $outcome): void
    {
        $item->reports()->whereNull('resolved_at')->update(['resolved_at' => now(), 'resolved_by' => $editor->id, 'outcome' => $outcome]);
    }

    /**
     * Posts and comments waiting for a decision, each counted once however often it was reported.
     */
    public static function openReportCount(): int
    {
        return FeedReport::query()->whereNull('resolved_at')->get(['feed_post_id', 'feed_comment_id'])
            ->map(fn (FeedReport $report) => $report->feed_post_id ? "p{$report->feed_post_id}" : "c{$report->feed_comment_id}")
            ->unique()->count();
    }

    private static function refuseHidden(FeedPost $post): void
    {
        abort_if($post->hidden_at !== null, 404);
    }
}
