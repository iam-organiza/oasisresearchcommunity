{{--
    Share buttons for a public page: knowledge base posts, events and opportunities. Plain links to
    each site's own share page, so no third-party scripts or trackers load. Expects $url and $title;
    $compact gives an icon-only row, otherwise each button has its label. Copy link and the phone's
    own share sheet come from the script below, added to the page once however many rows it has.
--}}
@php
    $channels = [
        ['name' => 'WhatsApp', 'href' => 'https://wa.me/?text='.rawurlencode($title.' '.$url)],
        ['name' => 'LinkedIn', 'href' => 'https://www.linkedin.com/sharing/share-offsite/?url='.rawurlencode($url)],
        ['name' => 'Facebook', 'href' => 'https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($url)],
        ['name' => 'X', 'href' => 'https://x.com/intent/post?text='.rawurlencode($title).'&url='.rawurlencode($url)],
    ];
    $compact = $compact ?? false;
    $button = $compact
        ? 'inline-flex size-11 items-center justify-center rounded-control text-brand-navy ring-1 ring-brand-line transition-colors hover:bg-brand-navy hover:text-white hover:ring-brand-navy'
        : 'inline-flex min-h-11 items-center gap-2 rounded-control bg-brand-paper px-4 text-caption01 font-semibold transition-colors hover:bg-brand-navy hover:text-white';
    $icon = $compact ? 'size-5' : 'size-4';
@endphp
<div data-share data-share-url="{{ $url }}" data-share-title="{{ $title }}" @class(['flex flex-wrap items-center gap-2', $class ?? ''])>
    @foreach ($channels as $channel)
        <a href="{{ $channel['href'] }}" target="_blank" rel="noopener noreferrer" class="{{ $button }}" @if ($compact) aria-label="Share on {{ $channel['name'] }}" title="Share on {{ $channel['name'] }}" @endif>
            @include('site.partials.social-icon', ['name' => $channel['name'], 'class' => $icon])
            @unless ($compact)<span>{{ $channel['name'] }}</span>@endunless
        </a>
    @endforeach

    <a href="mailto:?subject={{ rawurlencode($title) }}&amp;body={{ rawurlencode($url) }}" class="{{ $button }}" @if ($compact) aria-label="Share by email" title="Share by email" @endif>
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

@pushOnce('scripts')
    <script>
        // Share rows: Copy link, and the phone's own share sheet where there is one.
        (() => {
            const canShare = typeof navigator.share === 'function' && matchMedia('(pointer: coarse)').matches;

            document.querySelectorAll('[data-share]').forEach((row) => {
                const url = row.dataset.shareUrl;
                const status = row.querySelector('[data-copy-status]');
                const native = row.querySelector('[data-native-share]');
                let timer;

                const say = (text) => {
                    status.textContent = text;
                    clearTimeout(timer);
                    timer = setTimeout(() => { status.textContent = ''; }, 4000);
                };

                row.querySelector('[data-copy-link]').addEventListener('click', async () => {
                    try {
                        await navigator.clipboard.writeText(url);
                        say('Link copied');
                    } catch {
                        // Older browsers, or a page that may not use the clipboard: the old way, then the link itself.
                        const field = Object.assign(document.createElement('textarea'), { value: url, readOnly: true });
                        field.style.cssText = 'position:fixed;opacity:0';
                        document.body.append(field);
                        field.select();
                        const copied = document.execCommand('copy');
                        field.remove();
                        say(copied ? 'Link copied' : `Copy this link: ${url}`);
                    }
                });

                if (canShare && native) {
                    native.hidden = false;
                    native.addEventListener('click', () => {
                        navigator.share({ title: row.dataset.shareTitle, url }).catch(() => {});
                    });
                }
            });
        })();
    </script>
@endPushOnce
