<?php

namespace App\Http\Controllers\Site;

use App\Enums\Events\EventStatus;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Opportunity;
use App\Models\Post;
use App\Models\State;
use Illuminate\Http\Response;

/**
 * sitemap.xml and robots.txt for search engines.
 *
 * The sitemap lists the public pages a search engine should index: the
 * main pages, every live Knowledge Base post, upcoming events, open
 * opportunities and the chapter pages. Past and cancelled events and
 * closed opportunities are left out, as their pages ask not to be indexed.
 *
 * Where search indexing is switched off (the development site), robots.txt
 * names no sitemap, the sitemap is empty and every page says noindex.
 */
final class SitemapController extends Controller
{
    public function sitemap(): Response
    {
        $urls = config('app.search_indexing') ? $this->urls() : [];

        return response()
            ->view('site.sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        $lines = ['User-agent: *', 'Disallow:'];

        if (config('app.search_indexing')) {
            $lines[] = '';
            $lines[] = 'Sitemap: '.route('sitemap');
        }

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    /**
     * @return list<array{loc: string, lastmod: string|null}>
     */
    private function urls(): array
    {
        $page = fn (string $loc, mixed $lastmod = null): array => [
            'loc' => $loc,
            'lastmod' => $lastmod?->toAtomString(),
        ];

        $urls = [
            $page(route('home')),
            $page(route('knowledge-base'), Post::query()->live()->latest('updated_at')->first(['updated_at'])?->updated_at),
            $page(route('events.index')),
            $page(route('opportunities.index')),
            $page(route('chapters.index')),
            $page(route('terms')),
            $page(route('privacy')),
        ];

        foreach (Post::query()->live()->orderByDesc('published_at')->get(['slug', 'updated_at']) as $post) {
            $urls[] = $page(route('posts.show', $post->slug), $post->updated_at);
        }

        $events = Event::query()->where('status', EventStatus::Published->value)->where('ends_at', '>=', now())
            ->orderBy('starts_at')->get(['slug', 'updated_at']);
        foreach ($events as $event) {
            $urls[] = $page(route('events.show', $event->slug), $event->updated_at);
        }

        foreach (Opportunity::query()->open()->orderBy('closes_on')->get(['slug', 'updated_at']) as $opportunity) {
            $urls[] = $page(route('opportunities.show', $opportunity->slug), $opportunity->updated_at);
        }

        foreach (State::query()->orderBy('name')->get(['slug']) as $state) {
            $urls[] = $page(route('chapters.show', $state->slug));
        }

        return $urls;
    }
}
