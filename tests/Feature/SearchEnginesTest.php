<?php

namespace Tests\Feature;

use App\Enums\Events\EventStatus;
use App\Models\Event;
use App\Models\Post;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use SimpleXMLElement;
use Tests\TestCase;

class SearchEnginesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_post_page_carries_valid_article_data(): void
    {
        $post = Post::factory()->create(['title' => 'What is a research gap?', 'meta_description' => 'How to find one.']);

        $html = $this->get(route('posts.show', $post->slug))->assertOk()->getContent();

        $this->assertSame(1, preg_match('#<script type="application/ld\+json">\s*(.*?)\s*</script>#s', $html, $match));
        $data = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('https://schema.org', $data['@context']);
        $this->assertSame('Article', $data['@type']);
        $this->assertSame('What is a research gap?', $data['headline']);
        $this->assertSame('How to find one.', $data['description']);
        $this->assertSame(route('posts.show', $post->slug), $data['mainEntityOfPage']);
        $this->assertSame(asset('images/oasis-logo.png'), $data['publisher']['logo']['url']);
        $this->assertStringNotContainsString('$__context', $html);
    }

    public function test_the_sitemap_lists_public_pages_and_live_posts_only(): void
    {
        $live = Post::factory()->create();
        $draft = Post::factory()->draft()->create();
        $coming = $this->event('Data cleaning webinar', '+10 days');
        $past = $this->event('Old webinar', '-10 days');
        $cancelled = $this->event('Called off webinar', '+12 days', EventStatus::Cancelled);

        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = simplexml_load_string($response->getContent());
        $locs = $this->locs($xml);

        $this->assertContains(route('home'), $locs);
        $this->assertContains(route('knowledge-base'), $locs);
        $this->assertContains(route('posts.show', $live->slug), $locs);
        $this->assertNotContains(route('posts.show', $draft->slug), $locs);
        $this->assertContains(route('events.show', $coming->slug), $locs);
        $this->assertNotContains(route('events.show', $past->slug), $locs);
        $this->assertNotContains(route('events.show', $cancelled->slug), $locs);
    }

    public function test_robots_points_at_the_sitemap_and_pages_may_be_indexed(): void
    {
        $this->get('/robots.txt')->assertOk()
            ->assertSee('Sitemap: '.route('sitemap'), false)
            ->assertDontSee('Disallow: /', false);

        $this->get('/')->assertOk()->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_with_indexing_off_every_page_says_noindex(): void
    {
        config(['app.search_indexing' => false]);
        Post::factory()->create();

        $this->get('/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/robots.txt')->assertOk()->assertDontSee('Sitemap:', false);

        $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());
        $this->assertCount(0, $xml->url);
    }

    private function event(string $title, string $when, EventStatus $status = EventStatus::Published): Event
    {
        $starts = CarbonImmutable::parse($when)->setTime(14, 0);
        $event = new Event([
            'title' => $title, 'kind' => 'webinar', 'format' => 'online', 'access' => 'members',
            'summary' => 'A test event.', 'starts_at' => $starts, 'ends_at' => $starts->addHours(2),
            'member_price' => 0, 'cpd_hours' => 2, 'online_link' => 'https://meet.example.test/room',
        ]);
        $event->forceFill(['slug' => Event::uniqueSlug($title, $starts), 'status' => $status, 'published_at' => now()])->save();

        return $event;
    }

    /**
     * @return list<string>
     */
    private function locs(SimpleXMLElement $xml): array
    {
        $locs = [];
        foreach ($xml->url as $url) {
            $locs[] = (string) $url->loc;
        }

        return $locs;
    }
}
