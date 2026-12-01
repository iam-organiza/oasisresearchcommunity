<?php

namespace Tests\Feature\KnowledgeBase;

use App\Account\Account;
use App\Enums\Account\PaymentMethod;
use App\Enums\MemberPostStatus;
use App\Enums\Membership\Grade;
use App\Enums\PostStatus;
use App\Enums\UserRole;
use App\Models\MemberPost;
use App\Models\Membership;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\User;
use App\Notifications\MemberPosts\MemberPostChangesRequested;
use App\Notifications\MemberPosts\MemberPostDeclined;
use App\Notifications\MemberPosts\MemberPostPublished;
use App\Notifications\MemberPosts\MemberPostSubmitted;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Members writing for the Knowledge Base (phase 4, P4-2).
 */
class MemberPostTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Africa/Lagos'));
    }

    private function editor(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => UserRole::Editor])->save();

        return $user;
    }

    private function member(Grade $grade = Grade::Fellow): User
    {
        $membership = Membership::query()->create([
            'user_id' => User::factory()->create(['first_name' => 'Amaka', 'last_name' => 'Nwosu'])->id,
            'number' => Membership::nextNumber($grade, 2026),
            'grade' => $grade,
            'grade_since' => today()->toDateString(),
            'joined_on' => today()->toDateString(),
        ]);
        $induction = Account::addInductionFee($membership, null);
        Account::recordPayment($induction, $induction->amount, PaymentMethod::BankTransfer, CarbonImmutable::now(), null);

        return $membership->user->refresh();
    }

    private function body(int $words = 200): string
    {
        return '<p>'.trim(str_repeat('Sampling matters in survey research. ', (int) ceil($words / 5))).'</p>';
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function form(array $changes = []): array
    {
        return ['title' => 'Choosing a sample size', 'excerpt' => '', 'content' => $this->body(), 'post_category_id' => '', ...$changes];
    }

    public function test_a_member_writes_a_draft_then_sends_it_to_the_editors(): void
    {
        $editor = $this->editor();
        $member = $this->member();

        $this->actingAs($member)->post(route('membership.posts.store'), $this->form())->assertSessionHasNoErrors();
        $post = MemberPost::query()->sole();
        $this->assertSame(MemberPostStatus::Draft, $post->status);
        Notification::assertNothingSentTo($editor);

        $this->actingAs($member)->put(route('membership.posts.update', $post), $this->form(['send' => true]))
            ->assertRedirect(route('membership.posts.index'));
        $this->assertSame(MemberPostStatus::Submitted, $post->refresh()->status);
        Notification::assertSentTo($editor, MemberPostSubmitted::class);

        // Locked while the editors read it, unless taken back.
        $this->actingAs($member)->put(route('membership.posts.update', $post), $this->form(['title' => 'Changed']))->assertSessionHasErrors('title');
        $this->actingAs($member)->post(route('membership.posts.take-back', $post));
        $this->assertSame(MemberPostStatus::Draft, $post->refresh()->status);
    }

    public function test_a_post_must_be_long_enough_and_its_html_is_cleaned(): void
    {
        $member = $this->member();

        $this->actingAs($member)->post(route('membership.posts.store'), $this->form(['content' => '<p>Too short.</p>', 'send' => true]))
            ->assertSessionHasErrors('content');
        // A refused send saves nothing, so trying again does not leave a copy behind.
        $this->assertSame(0, MemberPost::query()->count());

        $this->actingAs($member)->post(route('membership.posts.store'), $this->form([
            'title' => 'Safe one', 'content' => $this->body().'<script>alert(1)</script><p onclick="x()">Hi</p>',
        ]));
        $content = MemberPost::query()->where('title', 'Safe one')->value('content');
        $this->assertStringNotContainsString('<script', (string) $content);
        $this->assertStringNotContainsString('onclick', (string) $content);
    }

    public function test_editors_publish_it_with_the_members_grade_on_the_byline(): void
    {
        $editor = $this->editor();
        $member = $this->member();
        $category = PostCategory::query()->create(['name' => 'Methods', 'slug' => 'methods']);
        $this->actingAs($member)->post(route('membership.posts.store'), $this->form(['send' => true]));
        $memberPost = MemberPost::query()->sole();

        $this->actingAs($editor)->get(route('admin.member-posts.index'))->assertInertia(fn (Assert $page) => $page
            ->component('admin/member-posts/index')
            ->where('counts.waiting', 1)
            ->where('posts.data.0.grade', 'Fellow')
            ->where('posts.data.0.first', true)
            ->where('posts.data.0.days', 0)
            ->where('posts.data.0.minutes', fn ($minutes) => $minutes >= 1)
            ->where('stale_after', 7));
        $this->actingAs($editor)->get(route('admin.member-posts.index', ['search' => 'Nwosu']))
            ->assertInertia(fn (Assert $page) => $page->where('search', 'Nwosu')->has('posts.data', 1));
        $this->actingAs($editor)->get(route('admin.member-posts.index', ['search' => 'nobody here']))
            ->assertInertia(fn (Assert $page) => $page->has('posts.data', 0));

        $this->actingAs($editor)->get(route('admin.member-posts.show', $memberPost))->assertInertia(fn (Assert $page) => $page
            ->component('admin/member-posts/show')
            ->where('post.days', 0)
            ->where('post.stale_after', 7)
            ->where('post.minutes', fn ($minutes) => $minutes >= 1)
            ->where('post.writer.member_since', today()->format('Y'))
            ->where('published_count', 0)
            ->has('earlier', 0));

        $this->actingAs($editor)->post(route('admin.member-posts.publish', $memberPost), ['post_category_id' => $category->id])->assertSessionHasNoErrors();

        $post = Post::query()->sole();
        $this->assertSame(PostStatus::Published, $post->status);
        $this->assertSame($member->id, $post->author_id);
        $this->assertSame('Amaka Nwosu', $post->author_name);
        $this->assertSame($category->id, $post->post_category_id);
        $this->assertSame(MemberPostStatus::Published, $memberPost->refresh()->status);
        Notification::assertSentTo($member, MemberPostPublished::class);
        $this->actingAs($editor)->get(route('admin.member-posts.index', ['show' => 'published']))
            ->assertInertia(fn (Assert $page) => $page->where('posts.data.0.public_url', route('posts.show', $post->slug))
                ->where('posts.data.0.first', false)
                ->where('posts.data.0.decided_days', 0));

        $this->get(route('posts.show', $post->slug))->assertOk()->assertSee('Amaka Nwosu')->assertSee('Fellow');
        $this->actingAs($member)->get(route('membership.posts.index'))
            ->assertInertia(fn (Assert $page) => $page->where('posts.0.public_url', route('posts.show', $post->slug))
                ->where('posts.0.published_on', $post->published_at?->format('j M Y'))
                ->where('posts.0.comments', 0)
                ->where('posts.0.waiting_days', null)
                ->where('posts.0.words', fn ($words) => $words >= 150)
                ->where('min_words', 150)
                ->where('max_waiting', 3));
    }

    public function test_staff_posts_have_no_grade_on_the_byline(): void
    {
        $editor = $this->editor();
        $post = Post::factory()->create(['author_id' => $editor->id, 'author_name' => 'The Editors', 'status' => PostStatus::Published]);

        $this->assertNull($post->refresh()->writerGrade());
    }

    public function test_editors_ask_for_changes_or_decline_with_a_note(): void
    {
        $editor = $this->editor();
        $member = $this->member();
        $this->actingAs($member)->post(route('membership.posts.store'), $this->form(['send' => true]));
        $post = MemberPost::query()->sole();

        $this->actingAs($editor)->post(route('admin.member-posts.decide', $post), ['decision' => 'changes', 'note' => ''])
            ->assertSessionHasErrors('note');
        $this->actingAs($editor)->post(route('admin.member-posts.decide', $post), ['decision' => 'changes', 'note' => 'Add a worked example.'])
            ->assertSessionHasNoErrors();
        $this->assertSame(MemberPostStatus::ChangesRequested, $post->refresh()->status);
        Notification::assertSentTo($member, MemberPostChangesRequested::class);
        $this->actingAs($editor)->get(route('admin.member-posts.index', ['show' => 'changes']))
            ->assertInertia(fn (Assert $page) => $page->where('posts.data.0.note', 'Add a worked example.')
                ->where('posts.data.0.decider', $editor->name));

        // The member sees the note, changes it and sends it again.
        $this->actingAs($member)->get(route('membership.posts.edit', $post))
            ->assertInertia(fn (Assert $page) => $page->where('post.note', 'Add a worked example.')->where('post.editable', true));
        $this->actingAs($member)->put(route('membership.posts.update', $post), $this->form(['send' => true]))->assertSessionHasNoErrors();

        $this->actingAs($editor)->post(route('admin.member-posts.decide', $post), ['decision' => 'decline', 'note' => 'We covered this last month.']);
        $this->assertSame(MemberPostStatus::Declined, $post->refresh()->status);
        Notification::assertSentTo($member, MemberPostDeclined::class);

        // A later post shows the editors this one and why it was declined; drafts stay private.
        $this->actingAs($member)->post(route('membership.posts.store'), $this->form(['title' => 'A second try', 'send' => true]));
        $this->actingAs($member)->post(route('membership.posts.store'), $this->form(['title' => 'Still a draft']));
        $second = MemberPost::query()->where('title', 'A second try')->sole();
        $this->actingAs($editor)->get(route('admin.member-posts.show', $second))->assertInertia(fn (Assert $page) => $page
            ->has('earlier', 1)
            ->where('earlier.0.status', 'declined')
            ->where('earlier.0.note', 'We covered this last month.'));
        $this->assertSame(0, Post::query()->count());
    }

    public function test_only_current_members_write_and_only_their_own_posts(): void
    {
        $outsider = User::factory()->create();
        $this->assertLocked($this->actingAs($outsider)->get(route('membership.posts.index')), 'posts');
        $this->assertLocked($this->actingAs($outsider)->get(route('membership.posts.create')), 'posts');
        $this->actingAs($outsider)->post(route('membership.posts.store'), $this->form())->assertForbidden();

        $member = $this->member();
        $this->actingAs($member)->post(route('membership.posts.store'), $this->form());
        $post = MemberPost::query()->sole();
        $this->actingAs($this->member())->get(route('membership.posts.edit', $post))->assertNotFound();
        $this->actingAs($member)->get(route('admin.member-posts.index'))->assertForbidden();
    }

    public function test_members_upload_pictures_into_their_posts(): void
    {
        Storage::fake('media');

        $this->actingAs($this->member())->post(route('membership.posts.image'), ['image' => UploadedFile::fake()->image('chart.png')])
            ->assertOk()->assertJsonStructure(['url']);
        $this->actingAs(User::factory()->create())->post(route('membership.posts.image'), ['image' => UploadedFile::fake()->image('chart.png')])
            ->assertForbidden();
    }
}
