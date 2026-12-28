@extends('layouts.site')

@section('title', $post->meta_title ?: $post->title)
@section('description', $post->meta_description ?: $post->summary)
@section('og_type', 'article')
@section('og_title', $post->og_title ?: $post->title)
@section('og_description', $post->og_description ?: ($post->meta_description ?: $post->summary))
@section('canonical', $post->canonical_url ?: route('posts.show', $post->slug))
@if (\App\Models\Post::mediaUrl($post->og_image ?: $post->featured_image))
    @section('image', url(\App\Models\Post::mediaUrl($post->og_image ?: $post->featured_image)))
@endif

@push('head')
    <script type="application/ld+json">
        {!! json_encode($post->structuredData(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
    </script>
@endpush

@section('content')
    {{--
        Post page: a pale header band (breadcrumb, category, title, byline), the image straddling the band's edge, then
        the article, tags and comments in one centred column at a comfortable reading width, and a Keep reading band
        at the end with recent posts, search, categories and tags.
    --}}
    <section @class(['pt-section bg-brand-paper px-page', 'pb-40 sm:pb-56 lg:pb-72' => $post->featured_image_url, 'pb-16' => ! $post->featured_image_url])>
        <div class="mx-auto max-w-3xl">
            <nav aria-label="Breadcrumb" class="text-caption01 font-semibold">
                <a href="{{ route('knowledge-base') }}" class="text-brand-navy/70 underline decoration-brand-line underline-offset-4 hover:text-brand-crimson-strong">Knowledge Base</a>
                <span class="text-brand-navy/40" aria-hidden="true">/</span>
                <a href="{{ route('posts.index') }}" class="text-brand-navy/70 underline decoration-brand-line underline-offset-4 hover:text-brand-crimson-strong">Posts</a>
            </nav>

            @unless ($post->isLive())
                <p class="mt-6 rounded-control bg-brand-sheet px-4 py-3 font-semibold ring-2 ring-brand-crimson">@if ($post->visibility === \App\Enums\PostVisibility::Private)
                    Only editors and admins can see this post. Readers never see it.
                @elseif ($post->status === \App\Enums\PostStatus::Scheduled)
                    Only editors and admins can see this post until {{ $post->published_at?->format('j M Y, g:i a') }}, when it goes out.
                @else
                    Only editors and admins can see this post. {{ $post->status === \App\Enums\PostStatus::Draft ? 'It is a draft' : 'It is archived' }}, so readers cannot see it.
                @endif</p>
            @endunless

            @if ($post->category)
                <a href="{{ route('posts.index', ['category' => $post->category->slug]) }}" class="mt-10 inline-block font-semibold text-brand-crimson-strong capitalize hover:underline">{{ $post->category->name }}</a>
            @endif
            <h1 @class(['font-display text-heading01 font-black text-balance', 'mt-3' => $post->category, 'mt-10' => ! $post->category])>{{ $post->title }}</h1>
            <p class="mt-6 text-body01 text-brand-navy/75">
                By <span class="font-semibold text-brand-navy">{{ $post->author_name }}</span>@if ($grade = $post->writerGrade())<span class="sr-only"> (</span><span class="ml-1.5 inline-block rounded-full bg-brand-navy px-2 py-0.5 align-middle text-xs font-semibold text-white">{{ $grade }}</span><span class="sr-only">)</span>@endif,
                <time datetime="{{ $post->displayDate()?->toDateString() }}">{{ $post->displayDate()?->format('j F Y') }}</time>, {{ $post->readingMinutes() }} min read
            </p>
            @if ($post->isLive())
                @include('site.partials.share-post', ['compact' => true, 'class' => 'mt-5'])
            @endif
        </div>
    </section>

    <div class="page-section bg-brand-sheet px-page">
        @if ($post->featured_image_url)
            <img src="{{ $post->featured_image_url }}" alt="" class="mx-auto -mt-32 aspect-16/9 w-full max-w-6xl rounded-card bg-brand-desk object-cover sm:-mt-48 lg:-mt-64">
        @endif

        <div @class(['mx-auto max-w-3xl', 'mt-14 lg:mt-20' => $post->featured_image_url, 'pt-14' => ! $post->featured_image_url])>
            <article>
                {{-- Written by staff in the post editor, so it is shown as formatted HTML. --}}
                <div class="article-body">{{-- Cleaned again on the way out, so articles saved before cleaning existed are safe too. --}}{!! \App\Support\ArticleHtml::forReading($post->content) !!}</div>

                @if ($post->isLive() || $post->tags->isNotEmpty())
                    <footer class="mt-12 space-y-8 border-t border-brand-line pt-8">
                        @if ($post->isLive())
                            <div>
                                <p class="mb-3 font-semibold">Share this post</p>
                                @include('site.partials.share-post')
                            </div>
                        @endif

                        @if ($post->tags->isNotEmpty())
                            <ul class="flex flex-wrap items-center gap-2" aria-label="Tags">
                                @foreach ($post->tags as $tag)
                                    <li><a href="{{ route('posts.index', ['tag' => $tag->slug]) }}" class="inline-flex min-h-9 items-center rounded-control bg-brand-paper px-3 text-caption01 font-semibold transition-colors hover:bg-brand-navy hover:text-white">{{ $tag->name }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </footer>
                @endif
            </article>

            @if ($post->isLive())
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
            @endif

            <section id="comments" class="mt-20">
                @include('site.partials.section-divider', ['label' => $commentCount.' '.Str::plural('Comment', $commentCount), 'tag' => 'h2', 'tight' => true])

                @if ($comments->isNotEmpty())
                    <ul class="space-y-4">
                        @foreach ($comments as $comment)
                            @include('site.partials.comment', ['comment' => $comment])
                        @endforeach
                    </ul>
                @endif

                @if (session('comment_sent') === 'published')
                    <p role="status" class="mt-6 rounded-control bg-brand-paper px-4 py-3 font-semibold">Comment posted. It is on the post now.</p>
                @elseif (session('comment_sent'))
                    <p role="status" class="mt-6 rounded-control bg-brand-paper px-4 py-3 font-semibold">Comment sent. It will appear here once an editor has approved it.</p>
                @endif

                @if ($post->allow_comments && $post->isLive())
                    @php
                        // Signed-in members and staff are not asked for what the site knows.
                        $commenter = auth()->user();
                        $byStaff = (bool) $commenter?->role->canManageContent();
                        $askDetails = ! $commenter || $errors->hasAny(['author_name', 'author_email']);
                    @endphp
                    <div id="comment-form-home"></div>
                    {{-- novalidate: the site's own messages, in plain words, instead of the browser's pop-ups. --}}
                    <form id="comment-form" method="post" action="{{ route('posts.comments.store', $post->slug) }}" novalidate
                        data-label-comment="{{ $byStaff ? 'Post comment' : 'Send comment' }}" data-label-reply="{{ $byStaff ? 'Post reply' : 'Send reply' }}"
                        class="mt-12 scroll-mt-28 space-y-5 rounded-card bg-brand-sheet p-6 ring-1 ring-brand-line sm:p-8">
                        @csrf
                        <h3 id="comment-form-heading" class="font-display text-heading02 font-black">{{ $replyTo ? 'Reply to '.$replyTo->author_name : 'Leave a comment' }}</h3>

                        {{-- What the reply answers, with the way back to a plain comment. --}}
                        {{-- The hidden attribute, not a class: sm:flex outranked the hidden class, so Cancel reply showed on a plain comment. --}}
                        <div data-reply-context class="grid justify-items-start gap-1 sm:flex sm:items-start sm:justify-between sm:gap-6" @unless ($replyTo) hidden @endunless>
                            <blockquote data-reply-quote class="max-w-prose min-w-0 flex-1 border-l-2 border-brand-crimson pl-4 text-brand-navy/75">{{ $replyTo ? Str::limit($replyTo->content, 140) : '' }}</blockquote>
                            <a href="{{ route('posts.show', $post->slug) }}#comment-form" data-cancel-reply class="inline-flex min-h-11 items-center font-semibold underline decoration-brand-line underline-offset-4 hover:text-brand-crimson-strong">Cancel reply</a>
                        </div>
                        <input type="hidden" name="parent_id" value="{{ $replyTo?->id }}" data-reply-parent>

                        <div class="hidden" aria-hidden="true">
                            <label for="website">Website</label>
                            <input id="website" type="text" name="website" tabindex="-1" autocomplete="off">
                        </div>

                        @if ($askDetails)
                            <div class="grid gap-5 sm:grid-cols-2">
                                <div>
                                    <label for="author_name" class="font-semibold">Name</label>
                                    <input id="author_name" name="author_name" type="text" required maxlength="255" autocomplete="name" value="{{ old('author_name', $commenter?->name) }}" @error('author_name') aria-invalid="true" aria-describedby="author_name-error" @enderror class="mt-2 min-h-12 w-full rounded-control bg-brand-sheet px-4 ring-1 ring-brand-line focus:ring-2 focus:ring-brand-navy focus:outline-none">
                                    @error('author_name') <p id="author_name-error" class="mt-1 text-caption01 font-semibold text-brand-crimson-strong">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label for="author_email" class="font-semibold">Email <span class="font-normal text-brand-navy/60">(not shown)</span></label>
                                    <input id="author_email" name="author_email" type="email" required maxlength="255" autocomplete="email" value="{{ old('author_email', $commenter?->email) }}" @error('author_email') aria-invalid="true" aria-describedby="author_email-error" @enderror class="mt-2 min-h-12 w-full rounded-control bg-brand-sheet px-4 ring-1 ring-brand-line focus:ring-2 focus:ring-brand-navy focus:outline-none">
                                    @error('author_email') <p id="author_email-error" class="mt-1 text-caption01 font-semibold text-brand-crimson-strong">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        @else
                            <p class="text-brand-navy/75">Commenting as <span class="font-semibold text-brand-navy">{{ $commenter->name }}</span></p>
                        @endif
                        <div>
                            <label for="content" class="font-semibold">{{ $replyTo ? 'Your reply' : 'Comment' }}</label>
                            <textarea id="content" name="content" rows="5" required maxlength="5000" @error('content') aria-invalid="true" aria-describedby="content-error" @enderror class="mt-2 min-h-12 w-full rounded-control bg-brand-sheet px-4 py-3 ring-1 ring-brand-line focus:ring-2 focus:ring-brand-navy focus:outline-none">{{ old('content') }}</textarea>
                            @error('content') <p id="content-error" class="mt-1 text-caption01 font-semibold text-brand-crimson-strong">{{ $message }}</p> @enderror
                        </div>
                        <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
                            <button type="submit" data-submit class="btn btn-ink">{{ $replyTo ? ($byStaff ? 'Post reply' : 'Send reply') : ($byStaff ? 'Post comment' : 'Send comment') }}</button>
                            <p class="text-caption01 text-brand-navy/70">
                                @if ($byStaff)
                                    As an editor, your comment goes up straight away.
                                @else
                                    An editor approves comments before they appear.
                                @endif
                                To have a comment of yours removed, email <a href="mailto:{{ config('oasis.support_email') }}" class="font-semibold underline underline-offset-4">{{ config('oasis.support_email') }}</a>.
                            </p>
                        </div>
                    </form>
                    <script>
                        // Reply in place: the form moves in under the comment being answered, and back again on Cancel.
                        (() => {
                            const form = document.getElementById('comment-form');
                            const home = document.getElementById('comment-form-home');
                            const heading = document.getElementById('comment-form-heading');
                            const context = form.querySelector('[data-reply-context]');
                            const quote = form.querySelector('[data-reply-quote]');
                            const parent = form.querySelector('[data-reply-parent]');
                            const submit = form.querySelector('[data-submit]');
                            const label = form.querySelector('label[for="content"]');
                            const textarea = document.getElementById('content');
                            const base = location.pathname;

                            const replyTo = (link, focus) => {
                                const slot = document.querySelector(`[data-reply-slot="${link.dataset.replyTo}"]`);
                                if (!slot) return;
                                slot.append(form);
                                form.classList.replace('mt-12', 'mt-0');
                                heading.textContent = `Reply to ${link.dataset.replyName}`;
                                quote.textContent = link.dataset.replyExcerpt;
                                context.hidden = false;
                                parent.value = link.dataset.replyTo;
                                submit.textContent = form.dataset.labelReply;
                                label.textContent = 'Your reply';
                                history.replaceState(null, '', `${base}?reply=${link.dataset.replyTo}#comment-form`);
                                if (focus) {
                                    form.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
                                    textarea.focus({ preventScroll: true });
                                }
                            };

                            const backHome = () => {
                                const from = parent.value;
                                home.after(form);
                                form.classList.replace('mt-0', 'mt-12');
                                heading.textContent = 'Leave a comment';
                                context.hidden = true;
                                parent.value = '';
                                submit.textContent = form.dataset.labelComment;
                                label.textContent = 'Comment';
                                history.replaceState(null, '', `${base}#comments`);
                                // Back to the comment the reply was for, so the reader does not lose their place.
                                document.querySelector(`[data-reply-to="${from}"]`)?.focus();
                            };

                            document.addEventListener('click', (event) => {
                                if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) return;
                                const link = event.target.closest('[data-reply-to]');
                                if (link) {
                                    event.preventDefault();
                                    replyTo(link, true);
                                } else if (event.target.closest('[data-cancel-reply]')) {
                                    event.preventDefault();
                                    backHome();
                                }
                            });

                            // Opened as a reply (a shared link, or back after a mistake): show it under that comment.
                            const opened = parent.value && document.querySelector(`[data-reply-to="${parent.value}"]`);
                            if (opened) replyTo(opened, false);
                        })();
                    </script>
                    @if ($errors->hasAny(['author_name', 'author_email', 'content']))
                        {{-- The first field with a problem takes the cursor, so it is read out as well as seen. --}}
                        <script>document.querySelector('#comment-form [aria-invalid="true"]')?.focus();</script>
                    @endif
                @elseif (! $post->allow_comments)
                    <p class="mt-6 text-brand-navy/75">Comments are closed on this post.</p>
                @endif
            </section>
        </div>
    </div>

    {{-- Keep reading: recent posts beside the search, categories and tags. --}}
    <section class="page-section pt-section bg-brand-paper px-page">
        @include('site.partials.section-divider', ['label' => 'Keep reading', 'tag' => 'h2'])
        <div class="grid gap-x-16 gap-y-14 lg:grid-cols-12">
            @if ($recentPosts->isNotEmpty())
                <div class="lg:col-span-7">
                    <h3 class="mb-6 font-display text-heading03 font-bold">Recent Posts</h3>
                    <div class="grid gap-x-8 gap-y-6 sm:grid-cols-2">
                        @foreach ($recentPosts as $recent)
                            @include('site.partials.post-card', ['post' => $recent, 'compact' => true])
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="lg:col-span-5">
                @include('site.partials.sidebar', ['showRecent' => false])
            </div>
        </div>
    </section>
@endsection
