{{--
    Share buttons for a knowledge base post. Plain links to each site's own share page: no third-party
    scripts or trackers load on the post. $compact gives the icon-only row under the byline; otherwise
    the labelled row at the end of the article. Copy link and the phone's own share sheet are handled
    by the script on the post page.
--}}
@php
    $shareUrl = route('posts.show', $post->slug);
    $shareTitle = $post->title;
    $channels = [
        ['name' => 'WhatsApp', 'href' => 'https://wa.me/?text='.rawurlencode($shareTitle.' '.$shareUrl)],
        ['name' => 'LinkedIn', 'href' => 'https://www.linkedin.com/sharing/share-offsite/?url='.rawurlencode($shareUrl)],
        ['name' => 'Facebook', 'href' => 'https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($shareUrl)],
        ['name' => 'X', 'href' => 'https://x.com/intent/post?text='.rawurlencode($shareTitle).'&url='.rawurlencode($shareUrl)],
    ];
    $compact = $compact ?? false;
    $button = $compact
        ? 'inline-flex size-11 items-center justify-center rounded-control text-brand-navy ring-1 ring-brand-line transition-colors hover:bg-brand-navy hover:text-white hover:ring-brand-navy'
        : 'inline-flex min-h-11 items-center gap-2 rounded-control bg-brand-paper px-4 text-caption01 font-semibold transition-colors hover:bg-brand-navy hover:text-white';
    $icon = $compact ? 'size-5' : 'size-4';
@endphp
<div data-share data-share-url="{{ $shareUrl }}" data-share-title="{{ $shareTitle }}" @class(['flex flex-wrap items-center gap-2', $class ?? ''])>
    @foreach ($channels as $channel)
        <a href="{{ $channel['href'] }}" target="_blank" rel="noopener noreferrer" class="{{ $button }}" @if ($compact) aria-label="Share on {{ $channel['name'] }}" title="Share on {{ $channel['name'] }}" @endif>
            @include('site.partials.social-icon', ['name' => $channel['name'], 'class' => $icon])
            @unless ($compact)<span>{{ $channel['name'] }}</span>@endunless
        </a>
    @endforeach

    <a href="mailto:?subject={{ rawurlencode($shareTitle) }}&amp;body={{ rawurlencode($shareUrl) }}" class="{{ $button }}" @if ($compact) aria-label="Share by email" title="Share by email" @endif>
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $icon }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2" /><path d="m22 7-10 6L2 7" /></svg>
        @unless ($compact)<span>Email</span>@endunless
    </a>

    <button type="button" data-copy-link class="{{ $button }}" @if ($compact) aria-label="Copy link" title="Copy link" @endif>
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $icon }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71" /><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71" /></svg>
        @unless ($compact)<span>Copy link</span>@endunless
    </button>

    {{-- Shown only where the device has its own share sheet (most phones). --}}
    <button type="button" data-native-share hidden class="{{ $button }}" @if ($compact) aria-label="More ways to share" title="More ways to share" @endif>
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $icon }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8" /><path d="m16 6-4-4-4 4" /><path d="M12 2v13" /></svg>
        @unless ($compact)<span>More</span>@endunless
    </button>

    <p data-copy-status role="status" aria-live="polite" class="text-caption01 font-semibold text-brand-navy/75"></p>
</div>
