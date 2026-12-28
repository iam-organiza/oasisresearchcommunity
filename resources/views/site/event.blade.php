@extends('layouts.site')

@section('title', $event->title)
@section('description', $event->summary)

@if ($event->isCancelled() || $event->isOver())
    @push('head')
        <meta name="robots" content="noindex">
    @endpush
@endif

@unless ($event->isOver())
    @push('head')
        {{-- Built in the model: Blade reads "@context" in a template as its own directive. --}}
        <script type="application/ld+json">
            {!! json_encode($event->structuredData($booking['places_left']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
        </script>
    @endpush
@endunless

@php
    $cancelled = $event->isCancelled();
    $over = $event->isOver();
    $live = ! $cancelled && ! $over;
    $left = $booking['places_left'];
    $placesText = match (true) {
        $left === null => null,
        $left === 0 => 'Fully booked',
        $left === 1 => '1 place left',
        default => number_format($left).' places left',
    };
    // The phone bar repeats the stub's main action.
    $barAction = match ($booking['state'] ?? null) {
        'can' => ['label' => $booking['price'] === 'Free' ? 'Register' : 'Register, '.$booking['price'], 'href' => '#register'],
        'guest' => $left === 0 ? null : ['label' => 'Sign in to register', 'href' => route('events.register.start', $event->slug)],
        'awaiting' => ['label' => 'Pay '.$booking['price'], 'href' => route('membership.account')],
        'confirmed' => ['label' => 'Your place is confirmed', 'href' => route('membership.events')],
        default => null,
    };
@endphp

@section('content')
    <section class="page-section bg-brand-paper px-page py-10 lg:py-14">
        <nav aria-label="Breadcrumb" class="text-caption01 font-semibold">
            <a href="{{ route('events.index') }}" class="text-brand-navy/70 underline decoration-brand-line underline-offset-4 hover:text-brand-crimson-strong">Events</a>
            <span class="text-brand-navy/40" aria-hidden="true">/</span>
            <span aria-current="page">{{ $event->kind->label() }}</span>
        </nav>

        {{-- The ticket: what, when, where and the price, with the way to book on its stub. --}}
        <article @class([
            'mt-6 grid overflow-hidden rounded-card ring-1 lg:grid-cols-[minmax(0,1fr)_22rem]',
            'bg-brand-sheet ring-brand-line' => $live,
            'bg-brand-sheet ring-brand-line opacity-95' => ! $live,
        ])>
            <div class="grid gap-6 p-6 sm:p-8 lg:p-10">
                <div>
                    <p class="flex flex-wrap items-center gap-2 font-semibold text-brand-navy/70">
                        {{ $event->kind->label() }}
                        @if ($event->access->value === 'members')
                            <span class="rounded-full bg-brand-navy px-2.5 py-0.5 text-caption01 text-white">Members only</span>
                        @endif
                        @if ($cancelled)
                            <span class="rounded-full bg-brand-crimson-strong px-2.5 py-0.5 text-caption01 text-white">Cancelled</span>
                        @elseif ($over)
                            <span class="rounded-full bg-brand-line px-2.5 py-0.5 text-caption01 text-brand-navy">Has taken place</span>
                        @endif
                    </p>
                    <h1 @class(['mt-2 font-display text-hero02 font-black text-balance', 'line-through decoration-brand-crimson-strong/60 decoration-4' => $cancelled])>{{ $event->title }}</h1>
                    <p class="mt-4 max-w-2xl text-body01 text-brand-navy/80">{{ $event->summary }}</p>
                </div>

                <dl class="grid gap-x-10 gap-y-4 border-t border-dashed border-brand-line pt-6 sm:grid-cols-2">
                    <div class="grid gap-0.5">
                        <dt class="text-caption01 font-semibold text-brand-navy/70">When</dt>
                        <dd class="font-semibold">{{ $event->whenLabel() }}</dd>
                    </div>
                    <div class="grid gap-0.5">
                        <dt class="text-caption01 font-semibold text-brand-navy/70">Where</dt>
                        <dd class="font-semibold">{{ $event->placeLabel() }}</dd>
                    </div>
                    <div class="grid gap-0.5">
                        <dt class="text-caption01 font-semibold text-brand-navy/70">Price</dt>
                        <dd class="font-semibold">{{ $event->priceLabel() }}</dd>
                    </div>
                    <div class="grid gap-0.5">
                        <dt class="text-caption01 font-semibold text-brand-navy/70">{{ $event->cpdLabel() ? 'CPD and places' : 'Places' }}</dt>
                        <dd class="font-semibold">{{ collect([$event->cpdLabel(), $live ? $placesText : null])->filter()->join('. ') ?: 'No limit' }}</dd>
                    </div>
                </dl>
            </div>

            {{-- The stub, torn off along a dashed edge. --}}
            <div id="register" class="relative grid scroll-mt-28 content-start gap-5 bg-brand-navy p-6 text-white sm:p-8 lg:border-l-2 lg:border-dashed lg:border-white/30">
                <div class="flex items-center gap-4">
                    <div class="flex w-20 shrink-0 flex-col overflow-hidden rounded-control text-center ring-1 ring-white/25" aria-hidden="true">
                        <span @class(['py-1 text-caption01 font-semibold', 'bg-brand-crimson-strong' => $live, 'bg-white/20' => ! $live])>{{ $event->starts_at->format('M Y') }}</span>
                        <span class="bg-white/10 py-2.5 font-display text-4xl leading-none font-black tabular-nums">{{ $event->starts_at->format('j') }}</span>
                    </div>
                    <p class="text-caption01 text-brand-on-dark">{{ $event->starts_at->format('l') }}<br>{{ $event->starts_at->format('g:i a') }}</p>
                </div>

                @if ($cancelled)
                    <div role="status">
                        <p class="font-display text-heading03 font-black">This event is cancelled</p>
                        @if ($event->cancel_reason)
                            <p class="mt-2 text-brand-on-dark">{{ $event->cancel_reason }}</p>
                        @endif
                    </div>
                    <a href="{{ route('events.index') }}" class="btn btn-light min-h-12 w-full">See what's coming up</a>
                @elseif ($over)
                    <div role="status">
                        <p class="font-display text-heading03 font-black">This event has taken place</p>
                        <p class="mt-2 text-brand-on-dark">Members who attended find their certificate on My events.</p>
                    </div>
                    <a href="{{ route('events.index') }}" class="btn btn-light min-h-12 w-full">See what's coming up</a>
                @else
                    <div>
                        @switch($booking['state'])
                            @case('confirmed')
                                <p class="font-display text-heading03 font-black">Your place is confirmed</p>
                                <p class="mt-1 text-brand-on-dark">The details{{ $event->hasOnlinePart() ? ' and the online link' : '' }} are on My events.</p>
                                <a href="{{ route('membership.events') }}" class="btn btn-light mt-4 min-h-12 w-full">Open My events</a>
                                @break
                            @case('awaiting')
                                <p class="font-display text-heading03 font-black">You are registered</p>
                                <p class="mt-1 text-brand-on-dark">Pay the {{ $booking['price'] }} to confirm your place. Places go to people who have paid.</p>
                                <a href="{{ route('membership.account') }}" class="btn btn-light mt-4 min-h-12 w-full">Pay {{ $booking['price'] }}</a>
                                @break
                            @case('closed')
                                <p class="font-semibold">Registration has closed.</p>
                                @break
                            @case('refused')
                                <p class="font-semibold">{{ $booking['reason'] }}</p>
                                @if ($event->access->value === 'members' && $left !== 0)
                                    <p class="mt-1 text-caption01 text-brand-on-dark">See <a href="{{ route('membership.show') }}" class="underline underline-offset-4">My membership</a> for where yours stands.</p>
                                @endif
                                @break
                            @case('guest')
                                @if ($left === 0)
                                    <p class="font-display text-heading03 font-black">This event is fully booked</p>
                                @else
                                    <p class="font-display text-heading03 font-black">Register for this event</p>
                                    <p class="mt-1 text-brand-on-dark">Sign in to register{{ $event->access->value === 'members' ? '. This event is for current members.' : '. Members pay the member price.' }}</p>
                                    <a href="{{ route('events.register.start', $event->slug) }}" class="btn btn-light mt-4 min-h-12 w-full">Sign in to register</a>
                                    @if ($event->access->value === 'open')
                                        <p class="mt-3 text-caption01 text-brand-on-dark">New here? <a href="{{ route('register') }}" class="underline underline-offset-4">Create an account</a>, then come back to this page.</p>
                                    @endif
                                @endif
                                @break
                            @default
                                <p class="font-display text-heading03 font-black">Register for this event</p>
                                <p class="mt-1 text-brand-on-dark">
                                    {{ $booking['price'] === 'Free' ? 'It is free.' : 'Your price: '.$booking['price'].($booking['member'] ? ' (member price).' : '.') }}
                                    @if ($booking['price'] !== 'Free')
                                        Your place is confirmed once you pay, online or by bank transfer.
                                    @endif
                                </p>
                                <form method="POST" action="{{ route('events.register', $event->slug) }}" class="mt-4">
                                    @csrf
                                    <button type="submit" class="btn btn-light min-h-12 w-full">{{ $booking['price'] === 'Free' ? 'Register' : 'Register and pay '.$booking['price'] }}</button>
                                </form>
                        @endswitch
                        @error('register')
                            <p role="alert" class="mt-3 font-semibold text-white">{{ $message }}</p>
                        @enderror
                    </div>
                @endif
            </div>
        </article>
    </section>

    <div class="page-section bg-brand-sheet px-page py-12 lg:py-16">
        <div class="grid items-start gap-x-16 gap-y-12 lg:grid-cols-12">
            <div class="lg:col-span-7">
                @if ($paragraphs->isNotEmpty())
                    @include('site.partials.section-divider', ['label' => 'About this event', 'tag' => 'h2', 'tight' => true])
                    <div class="grid max-w-prose gap-5 text-body01 leading-relaxed">
                        @foreach ($paragraphs as $paragraph)
                            <p>{!! nl2br(e($paragraph)) !!}</p>
                        @endforeach
                    </div>
                @endif
            </div>

            <aside class="grid gap-6 lg:sticky lg:top-28 lg:col-span-5">
                <dl class="divide-y divide-brand-line overflow-hidden rounded-card bg-brand-paper ring-1 ring-brand-line">
                    <div class="grid gap-1 p-5 sm:px-7">
                        <dt class="text-caption01 font-semibold text-brand-navy/70">Who can come</dt>
                        <dd class="font-semibold">{{ $event->access->value === 'members' ? 'Current OASIS members' : 'Everyone. Members pay the member price.' }}</dd>
                    </div>
                    <div class="grid gap-1 p-5 sm:px-7">
                        <dt class="text-caption01 font-semibold text-brand-navy/70">How you take part</dt>
                        <dd class="font-semibold">{{ $event->format->label() }}</dd>
                        @if ($event->hasOnlinePart())
                            <dd class="text-caption01 text-brand-navy/70">The online link goes to people with a confirmed place, on My events.</dd>
                        @endif
                    </div>
                    @if ($event->state && $event->format->hasVenue())
                        <div class="grid gap-1 p-5 sm:px-7">
                            <dt class="text-caption01 font-semibold text-brand-navy/70">Hosted by</dt>
                            <dd class="font-semibold"><a href="{{ route('chapters.show', $event->state->slug) }}" class="underline decoration-brand-line underline-offset-4 hover:decoration-current">The {{ $event->state->name }} chapter</a></dd>
                        </div>
                    @endif
                    @if ($event->capacity)
                        <div class="grid gap-1 p-5 sm:px-7">
                            <dt class="text-caption01 font-semibold text-brand-navy/70">Places</dt>
                            <dd class="font-semibold">{{ number_format($event->capacity) }} in all{{ $live && $left !== null ? ', '.($left === 0 ? 'none' : number_format($left)).' left' : '' }}</dd>
                        </div>
                    @endif
                </dl>

                @if ($live || $directions)
                    <div class="flex flex-wrap gap-3">
                        @if ($live)
                            {{-- A file download, so a plain link. --}}
                            <a href="{{ route('events.calendar', $event->slug) }}" class="btn btn-quiet min-h-12 max-sm:flex-1">Add to calendar</a>
                        @endif
                        @if ($directions)
                            <a href="{{ $directions }}" target="_blank" rel="noopener noreferrer" class="btn btn-quiet min-h-12 max-sm:flex-1">Directions<span class="sr-only"> (opens Google Maps in a new tab)</span></a>
                        @endif
                    </div>
                @endif

                @if ($live)
                    <div>
                        <p class="mb-3 font-semibold">Share this event</p>
                        @include('site.partials.share-links', ['url' => route('events.show', $event->slug), 'title' => $event->title])
                    </div>
                @endif

                <p class="text-caption01 text-brand-navy/70">Questions: <a href="mailto:{{ config('oasis.support_email') }}" class="underline decoration-brand-line underline-offset-4 hover:decoration-current">{{ config('oasis.support_email') }}</a></p>
            </aside>
        </div>
    </div>

    @if ($live && $barAction)
        {{-- Phones: the main action stays in reach. --}}
        <div class="h-20 lg:hidden" aria-hidden="true"></div>
        <div class="fixed inset-x-0 bottom-0 z-30 border-t border-brand-line bg-brand-paper/95 px-4 py-3 backdrop-blur lg:hidden">
            <div class="flex items-center gap-3">
                <p class="min-w-0 flex-1 text-caption01">
                    <span class="block truncate font-semibold">{{ $event->title }}</span>
                    <span class="block text-brand-navy/70">{{ $event->starts_at->format('D j M') }}{{ $placesText ? ', '.lcfirst($placesText) : '' }}</span>
                </p>
                <a href="{{ $barAction['href'] }}" class="btn btn-primary min-h-11 shrink-0">{{ $barAction['label'] }}</a>
            </div>
        </div>
    @endif
@endsection
