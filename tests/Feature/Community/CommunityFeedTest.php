<?php

namespace Tests\Feature\Community;

use App\Enums\Membership\Grade;
use App\Models\FeedComment;
use App\Models\FeedPost;
use App\Models\FeedReport;
use App\Models\Membership;
use App\Models\User;
use App\Notifications\Community\FeedItemHidden;
use App\Notifications\Community\FeedReported;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The members' community feed (unparked 2026-12-09): current members post,
 * like, comment and report; everyone else signed in sees it locked; editors
 * hide reported items with a note to the writer.
 */
class CommunityFeedTest extends TestCase
{
    use RefreshDatabase;

    private int $numbers = 0;

    private function member(string $first = 'Ada'): User
    {
        $user = User::factory()->create(['first_name' => $first, 'last_name' => 'Obi']);
        Membership::query()->create([
            'user_id' => $user->id, 'grade' => Grade::Member, 'joined_on' => '2026-01-10',
            'number' => sprintf('OASIS/MEM/2026/%04d', ++$this->numbers), 'activated_at' => now()->subMonth(),
        ]);

        return $user;
    }

    private function editor(): User
    {
        return User::factory()->create(['role' => 'editor']);
    }

    public function test_someone_who_is_not_a_member_sees_it_locked_and_cannot_post(): void
    {
        $outsider = User::factory()->create();
        FeedPost::query()->forceCreate(['user_id' => $this->member()->id, 'body' => 'Private to members.']);

        $this->actingAs($outsider)->get(route('membership.community'))->assertInertia(fn (Assert $page) => $page
            ->component('membership/locked')
            ->where('feature', 'community')
            ->where('facts.recent_posts', 1)
            ->missing('items'));
        $this->actingAs($outsider)->post(route('membership.community.posts.store'), ['body' => 'Hello'])->assertForbidden();
    }

    public function test_a_member_posts_and_sees_it_with_what_is_new_across_oasis(): void
    {
        $ada = $this->member();

        $this->actingAs($ada)->post(route('membership.community.posts.store'), ['body' => 'Looking for co-authors: https://example.org/call.'])
            ->assertRedirect(route('membership.community'));

        $this->actingAs($ada)->get(route('membership.community'))->assertInertia(fn (Assert $page) => $page
            ->component('membership/community/index')
            ->where('items.0.kind', 'post')
            ->where('items.0.body', 'Looking for co-authors: https://example.org/call.')
            ->where('items.0.author.name', 'Ada Obi')
            ->where('items.0.author.grade', 'Member')
            ->where('items.0.mine', true));
    }

    public function test_likes_toggle_and_comments_show_under_the_post(): void
    {
        $ada = $this->member();
        $ben = $this->member('Ben');
        $post = FeedPost::query()->forceCreate(['user_id' => $ada->id, 'body' => 'First post.']);

        $this->actingAs($ben)->post(route('membership.community.posts.like', $post))->assertRedirect();
        $this->actingAs($ben)->post(route('membership.community.posts.comment', $post), ['body' => 'Welcome!'])->assertRedirect();

        $this->actingAs($ben)->get(route('membership.community'))->assertInertia(fn (Assert $page) => $page
            ->where('items.0.likes', 1)
            ->where('items.0.liked', true)
            ->where('items.0.comments.0.body', 'Welcome!')
            ->where('items.0.comments.0.mine', true));

        $this->actingAs($ben)->post(route('membership.community.posts.like', $post));
        $this->assertSame(0, $post->likes()->count());
    }

    public function test_only_the_writer_can_delete_a_post_or_comment(): void
    {
        $ada = $this->member();
        $ben = $this->member('Ben');
        $post = FeedPost::query()->forceCreate(['user_id' => $ada->id, 'body' => 'Mine.']);
        $comment = FeedComment::query()->forceCreate(['feed_post_id' => $post->id, 'user_id' => $ben->id, 'body' => 'His.']);

        $this->actingAs($ben)->delete(route('membership.community.posts.destroy', $post))->assertNotFound();
        $this->actingAs($ada)->delete(route('membership.community.comments.destroy', $comment))->assertNotFound();

        $this->actingAs($ben)->delete(route('membership.community.comments.destroy', $comment))->assertRedirect();
        $this->actingAs($ada)->delete(route('membership.community.posts.destroy', $post))->assertRedirect();
        $this->assertSame(0, FeedPost::query()->count());
    }

    public function test_a_report_reaches_the_editors_once_and_hiding_tells_the_writer(): void
    {
        Notification::fake();
        $editor = $this->editor();
        $ada = $this->member();
        $ben = $this->member('Ben');
        $post = FeedPost::query()->forceCreate(['user_id' => $ada->id, 'body' => 'Buy cheap followers now.']);

        $this->actingAs($ben)->post(route('membership.community.reports.store'), ['post_id' => $post->id, 'reason' => 'spam', 'note' => 'Advert'])->assertRedirect();
        $this->actingAs($ben)->post(route('membership.community.reports.store'), ['post_id' => $post->id, 'reason' => 'spam']);
        $this->assertSame(1, FeedReport::query()->count());
        Notification::assertSentTo($editor, FeedReported::class);

        // Writers cannot report themselves.
        $this->actingAs($ada)->post(route('membership.community.reports.store'), ['post_id' => $post->id, 'reason' => 'spam'])->assertSessionHasErrors('reason');

        $this->actingAs($editor)->get(route('admin.community-reports.index'))->assertInertia(fn (Assert $page) => $page
            ->where('open', 1)
            ->where('items.0.kind', 'post')
            ->where('items.0.reports.0.reason', 'Spam or advertising'));

        $this->actingAs($editor)->post(route('admin.community-reports.hide'), ['kind' => 'post', 'id' => $post->id, 'reason' => 'Adverts are not allowed on the feed.'])->assertRedirect();

        $this->assertNotNull($post->fresh()->hidden_at);
        $this->assertSame('hidden', FeedReport::query()->sole()->outcome);
        Notification::assertSentTo($ada, FeedItemHidden::class);

        $this->actingAs($ben)->get(route('membership.community'))->assertInertia(fn (Assert $page) => $page->where('items', []));
        $this->actingAs($ben)->post(route('membership.community.posts.like', $post))->assertNotFound();

        // The writer still sees it, with the reason, and cannot like or comment on it, only delete it.
        $this->actingAs($ada)->get(route('membership.community'))->assertInertia(fn (Assert $page) => $page
            ->where('items.0.id', $post->id)
            ->where('items.0.hidden_reason', 'Adverts are not allowed on the feed.'));
        $this->actingAs($ada)->post(route('membership.community.posts.comment', $post), ['body' => 'But why?'])->assertNotFound();

        $this->actingAs($editor)->post(route('admin.community-reports.restore'), ['kind' => 'post', 'id' => $post->id]);
        $this->assertNull($post->fresh()->hidden_at);
    }

    public function test_keeping_closes_the_reports_on_a_comment(): void
    {
        Notification::fake();
        $editor = $this->editor();
        $ada = $this->member();
        $ben = $this->member('Ben');
        $post = FeedPost::query()->forceCreate(['user_id' => $ada->id, 'body' => 'A question.']);
        $comment = FeedComment::query()->forceCreate(['feed_post_id' => $post->id, 'user_id' => $ben->id, 'body' => 'I disagree.']);

        $this->actingAs($ada)->post(route('membership.community.reports.store'), ['comment_id' => $comment->id, 'reason' => 'abusive']);
        $this->actingAs($editor)->post(route('admin.community-reports.keep'), ['kind' => 'comment', 'id' => $comment->id])->assertRedirect();

        $this->assertSame('kept', FeedReport::query()->sole()->outcome);
        $this->assertNull($comment->fresh()->hidden_at);
        Notification::assertNotSentTo($ben, FeedItemHidden::class);
    }

    public function test_a_hidden_comment_shows_only_to_its_writer_who_can_delete_it(): void
    {
        Notification::fake();
        $editor = $this->editor();
        $ada = $this->member();
        $ben = $this->member('Ben');
        $post = FeedPost::query()->forceCreate(['user_id' => $ada->id, 'body' => 'A question.']);
        $comment = FeedComment::query()->forceCreate(['feed_post_id' => $post->id, 'user_id' => $ben->id, 'body' => 'Rude reply.']);

        $this->actingAs($editor)->post(route('admin.community-reports.hide'), ['kind' => 'comment', 'id' => $comment->id, 'reason' => 'Please keep it kind.']);

        $this->actingAs($ada)->get(route('membership.community'))->assertInertia(fn (Assert $page) => $page
            ->where('items.0.hidden_reason', null)
            ->has('items.0.comments', 0));
        $this->actingAs($ben)->get(route('membership.community'))->assertInertia(fn (Assert $page) => $page
            ->where('items.0.comments.0.hidden_reason', 'Please keep it kind.'));

        $this->actingAs($ben)->delete(route('membership.community.comments.destroy', $comment))->assertRedirect();
        $this->assertNull($comment->fresh());
    }

    public function test_members_cannot_open_the_editors_page(): void
    {
        $this->actingAs($this->member())->get(route('admin.community-reports.index'))->assertForbidden();
    }

    public function test_closing_an_account_takes_its_posts_comments_and_likes(): void
    {
        $ada = $this->member();
        $ben = $this->member('Ben');
        $post = FeedPost::query()->forceCreate(['user_id' => $ada->id, 'body' => 'Mine.']);
        FeedComment::query()->forceCreate(['feed_post_id' => $post->id, 'user_id' => $ben->id, 'body' => 'Reply.']);
        $theirs = FeedPost::query()->forceCreate(['user_id' => $ben->id, 'body' => 'Theirs.']);
        $this->actingAs($ada)->post(route('membership.community.posts.like', $theirs));

        $this->actingAs($ada)->delete(route('profile.destroy'), ['password' => 'password']);

        $this->assertTrue($ada->fresh()->isClosed());
        $this->assertSame(0, FeedPost::query()->where('user_id', $ada->id)->count());
        $this->assertSame(0, $theirs->likes()->count());
        $this->assertNotNull($theirs->fresh());
    }

    public function test_show_older_asks_for_more_items(): void
    {
        $ada = $this->member();
        foreach (range(1, 20) as $i) {
            FeedPost::query()->forceCreate(['user_id' => $ada->id, 'body' => "Post {$i}", 'created_at' => now()->subMinutes(30 - $i)]);
        }

        $this->actingAs($ada)->get(route('membership.community'))->assertInertia(fn (Assert $page) => $page
            ->has('items', 15)->where('more', true)->where('items.0.body', 'Post 20'));
        $this->actingAs($ada)->get(route('membership.community', ['shown' => 30]))->assertInertia(fn (Assert $page) => $page
            ->has('items', 20)->where('more', false));
    }

    public function test_posts_carry_their_day_and_news_sits_beside_them(): void
    {
        $ada = $this->member();
        FeedPost::query()->forceCreate(['user_id' => $ada->id, 'body' => 'Today.']);
        FeedPost::query()->forceCreate(['user_id' => $ada->id, 'body' => 'Yesterday.', 'created_at' => now()->subDay()]);
        FeedPost::query()->forceCreate(['user_id' => $ada->id, 'body' => 'Long ago.', 'created_at' => now()->subDays(30)]);

        $this->actingAs($ada)->get(route('membership.community'))->assertInertia(fn (Assert $page) => $page
            ->has('items', 3)
            ->where('items.0.day', 'Today')
            ->where('items.1.day', 'Yesterday')
            ->where('items.2.day', now()->subDays(30)->format('j F Y'))
            ->has('news.events')->has('news.opportunities')->has('news.articles')
            // Ada joined a month ago, so she shows as a new member only if she is in the directory.
            ->has('news.members'));
    }

    public function test_reports_wait_longest_first_with_the_writer_and_who_decided(): void
    {
        $ada = $this->member();
        $ben = $this->member('Ben');
        $editor = $this->editor();
        $old = FeedPost::query()->forceCreate(['user_id' => $ada->id, 'body' => 'Older report.']);
        $new = FeedPost::query()->forceCreate(['user_id' => $ada->id, 'body' => 'Newer report.']);
        FeedPost::query()->forceCreate(['user_id' => $ada->id, 'body' => 'Hidden before.', 'hidden_at' => now()->subWeek(), 'hidden_reason' => 'Off topic.']);
        FeedReport::query()->forceCreate(['user_id' => $ben->id, 'feed_post_id' => $new->id, 'reason' => 'spam']);
        FeedReport::query()->forceCreate(['user_id' => $ben->id, 'feed_post_id' => $old->id, 'reason' => 'abusive', 'created_at' => now()->subDays(5)]);

        $this->actingAs($editor)->get(route('admin.community-reports.index'))->assertInertia(fn (Assert $page) => $page
            ->where('items.0.body', 'Older report.')
            ->where('items.0.waiting_days', 5)
            ->where('items.0.writer.grade', 'Member')
            ->where('items.0.writer.written', 3)
            ->where('items.0.writer.hidden_before', 1)
            ->where('items.1.waiting_days', 0)
            ->where('starters.0.reason', 'Spam or advertising'));

        $this->actingAs($editor)->post(route('admin.community-reports.keep'), ['kind' => 'post', 'id' => $old->id]);
        $this->actingAs($editor)->get(route('admin.community-reports.index', ['show' => 'decided']))->assertInertia(fn (Assert $page) => $page
            ->where('items.0.outcome', 'kept')
            ->where('items.0.decider', $editor->name));
    }

    public function test_an_admin_without_a_membership_gets_into_the_member_areas(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'first_name' => 'Ola', 'last_name' => 'Admin']);
        $registrar = User::factory()->create(['role' => 'registrar']);

        $this->actingAs($admin)->post(route('membership.community.posts.store'), ['body' => 'Welcome, everyone.'])->assertRedirect();
        $this->actingAs($admin)->get(route('membership.community'))->assertInertia(fn (Assert $page) => $page
            ->component('membership/community/index')
            ->where('items.0.author.grade', 'Admin')
            ->where('auth.opensMemberAreas', true)
            ->where('auth.isCurrentMember', false));
        $this->actingAs($admin)->get(route('members.index'))->assertInertia(fn (Assert $page) => $page->component('directory/index'));
        $this->actingAs($admin)->get(route('membership.posts.index'))->assertInertia(fn (Assert $page) => $page->component('membership/posts/index'));
        $this->actingAs($admin)->get(route('membership.services.index'))->assertInertia(fn (Assert $page) => $page->component('membership/services'));

        // Other staff roles still need a membership.
        $this->actingAs($registrar)->get(route('membership.community'))->assertInertia(fn (Assert $page) => $page
            ->component('membership/locked')->where('auth.opensMemberAreas', false));
    }
}
