<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostShareTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_live_post_offers_share_links_to_its_own_address(): void
    {
        $post = Post::factory()->create(['title' => 'Grants & you']);
        $url = rawurlencode(route('posts.show', $post->slug));

        $response = $this->get(route('posts.show', $post->slug))->assertOk();

        $html = $response->getContent();
        $this->assertSame(2, substr_count($html, 'data-share '));
        $response
            ->assertSee('Share this post')
            ->assertSee('https://wa.me/?text='.rawurlencode('Grants & you').'%20'.$url, false)
            ->assertSee('https://www.linkedin.com/sharing/share-offsite/?url='.$url, false)
            ->assertSee('https://www.facebook.com/sharer/sharer.php?u='.$url, false)
            ->assertSee('https://x.com/intent/post?text='.rawurlencode('Grants & you').'&amp;url='.$url, false)
            ->assertSee('mailto:?subject='.rawurlencode('Grants & you').'&amp;body='.$url, false)
            ->assertSee('aria-label="Share on WhatsApp"', false)
            ->assertSee('data-copy-link', false);
    }

    public function test_a_draft_preview_has_no_share_buttons(): void
    {
        $post = Post::factory()->draft()->create();
        $editor = User::factory()->create();
        $editor->forceFill(['role' => UserRole::Editor])->save();

        $this->actingAs($editor)->get(route('posts.show', $post->slug))
            ->assertOk()
            ->assertDontSee('Share this post')
            ->assertDontSee('data-share ', false);
    }

    public function test_the_reply_box_is_hidden_until_a_reply_is_started(): void
    {
        $post = Post::factory()->create();

        $plain = $this->get(route('posts.show', $post->slug))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<div data-reply-context class="[^"]*"\s+hidden\s*>/', $plain);

        $parent = $post->comments()->create(['author_name' => 'Ada', 'author_email' => 'zz-ada@example.test', 'content' => 'Useful.', 'status' => 'approved']);
        $reply = $this->get(route('posts.show', ['slug' => $post->slug, 'reply' => $parent->id]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<div data-reply-context class="[^"]*"\s*>/', $reply);
    }
}
