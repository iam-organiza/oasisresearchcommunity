<?php

namespace App\Membership;

use App\Enums\MemberPostStatus;
use App\Enums\PostStatus;
use App\Enums\PostVisibility;
use App\Models\MemberPost;
use App\Models\Post;
use App\Models\User;
use App\Notifications\MemberPosts\MemberPostChangesRequested;
use App\Notifications\MemberPosts\MemberPostDeclined;
use App\Notifications\MemberPosts\MemberPostPublished;
use App\Notifications\MemberPosts\MemberPostSubmitted;
use App\Support\ArticleHtml;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Members writing for the Knowledge Base (phase 4, P4-2). Current members
 * write a post and send it to the editors, who publish it, ask for changes
 * or decline it (user's decision, 2026-11-30). Publishing makes it an
 * ordinary Knowledge Base post credited to the member, with their grade on
 * the byline.
 */
final class MemberPosts
{
    /** Posts a member can have with the editors at once. */
    public const MAX_WAITING = 3;

    public const MIN_WORDS = 150;

    /**
     * @return array<string, mixed>
     */
    public static function validate(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'excerpt' => ['nullable', 'string', 'max:300'],
            'content' => ['required', 'string', 'max:200000'],
            'post_category_id' => ['nullable', 'integer', Rule::exists('post_categories', 'id')],
        ], [
            'title.required' => 'Give your post a title.',
            'content.required' => 'Write your post.',
        ]);
        $data['content'] = ArticleHtml::clean($data['content']);

        return $data;
    }

    public static function canWrite(User $user): bool
    {
        return EventRegistrations::isCurrentMember($user);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function save(MemberPost $post, array $data): MemberPost
    {
        if ($post->exists && ! $post->status->isEditable()) {
            throw ValidationException::withMessages(['title' => 'This post is with the editors, so it cannot be changed now.']);
        }
        $post->fill($data);
        if (! $post->exists) {
            $post->status = MemberPostStatus::Draft;
        }
        $post->save();

        return $post;
    }

    /**
     * Refuses to send a post that is too short, or a member who cannot send
     * one now. Called before saving, so a refused send leaves nothing new.
     */
    public static function assertCanSend(User $user, string $content): void
    {
        if (! self::canWrite($user)) {
            throw ValidationException::withMessages(['submit' => 'Writing for the Knowledge Base is open to current members.']);
        }
        $words = str_word_count(strip_tags($content));
        if ($words < self::MIN_WORDS) {
            throw ValidationException::withMessages(['content' => 'Write at least '.self::MIN_WORDS.' words before you send it; it has '.$words.'.']);
        }
        $waiting = MemberPost::query()->where('user_id', $user->id)->where('status', MemberPostStatus::Submitted->value)->count();
        if ($waiting >= self::MAX_WAITING) {
            throw ValidationException::withMessages(['submit' => 'You have '.self::MAX_WAITING.' posts with the editors. Please wait for them to be looked at.']);
        }
    }

    public static function submit(MemberPost $post): void
    {
        if (! $post->status->isEditable()) {
            throw ValidationException::withMessages(['submit' => 'This post is already with the editors.']);
        }
        self::assertCanSend($post->user, $post->content);

        $post->forceFill(['status' => MemberPostStatus::Submitted, 'submitted_at' => now()])->save();
        MembershipMail::send(Opportunities::editors(), new MemberPostSubmitted($post));
    }

    /** The member takes a post back from the editors to change it. */
    public static function takeBack(MemberPost $post): void
    {
        if ($post->status !== MemberPostStatus::Submitted) {
            throw ValidationException::withMessages(['submit' => 'Only a post with the editors can be taken back.']);
        }
        $post->forceFill(['status' => MemberPostStatus::Draft])->save();
    }

    /**
     * Publishes the member's post as a Knowledge Base post, now, credited to
     * the member. The editors look after it from then on, like any post.
     */
    public static function publish(MemberPost $memberPost, ?int $categoryId, User $editor): Post
    {
        if ($memberPost->status !== MemberPostStatus::Submitted) {
            throw ValidationException::withMessages(['decision' => 'Only a post sent to the editors can be published.']);
        }

        $post = DB::transaction(function () use ($memberPost, $categoryId, $editor): Post {
            $content = ArticleHtml::clean($memberPost->content);
            $post = new Post([
                'title' => $memberPost->title,
                'slug' => self::uniqueSlug($memberPost->title),
                'excerpt' => $memberPost->excerpt,
                'content' => $content,
                'reading_time' => max(1, (int) ceil(str_word_count(strip_tags($content)) / 200)),
                'status' => PostStatus::Published,
                'visibility' => PostVisibility::Public,
                'author_name' => $memberPost->user->name,
                'post_category_id' => $categoryId,
                'allow_comments' => true,
                'published_at' => now(),
            ]);
            $post->author_id = $memberPost->user_id;
            $post->save();

            $memberPost->forceFill([
                'status' => MemberPostStatus::Published,
                'post_id' => $post->id,
                'post_category_id' => $categoryId,
                'decided_at' => now(),
                'decided_by' => $editor->id,
                'editor_note' => null,
            ])->save();

            return $post;
        });

        MembershipMail::send($memberPost->user, new MemberPostPublished($memberPost->refresh()));

        return $post;
    }

    public static function requestChanges(MemberPost $post, string $note, User $editor): void
    {
        self::decide($post, MemberPostStatus::ChangesRequested, $note, $editor);
        MembershipMail::send($post->user, new MemberPostChangesRequested($post));
    }

    public static function decline(MemberPost $post, string $note, User $editor): void
    {
        self::decide($post, MemberPostStatus::Declined, $note, $editor);
        MembershipMail::send($post->user, new MemberPostDeclined($post));
    }

    private static function decide(MemberPost $post, MemberPostStatus $status, string $note, User $editor): void
    {
        if ($post->status !== MemberPostStatus::Submitted) {
            throw ValidationException::withMessages(['decision' => 'Only a post sent to the editors can be decided on.']);
        }
        $post->forceFill(['status' => $status, 'editor_note' => $note, 'decided_at' => now(), 'decided_by' => $editor->id])->save();
    }

    private static function uniqueSlug(string $title): string
    {
        $base = trim(Str::limit(Str::slug($title), 200, ''), '-') ?: 'post';
        $slug = $base;
        $n = 2;
        while (Post::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
