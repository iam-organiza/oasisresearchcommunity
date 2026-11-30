@extends('layouts.site')

@section('title', $event->title)
@section('description', $event->summary)

@if ($event->isCancelled() || $event->isOver())
    @push('head')
        <meta name="robots" content="noindex">
    @endpush
@endif

@section('content')
    <section class="page-section pt-section bg-brand-paper px-page">
        <nav aria-label="Breadcrumb" class="text-caption01 font-semibold">
            <a href="{{ route('events.index') }}" class="text-brand-navy/70 underline decoration-brand-line underline-offset-4 hover:text-brand-crimson-strong">Events</a>
            <span class="text-brand-navy/40" aria-hidden="true">/</span>
            <span aria-current="page">{{ $event->kind->label() }}</span>
        </nav>

        <div class="mt-6 flex items-start gap-6">
            <div class="hidden sm:block">@include('site.partials.event-date', ['event' => $event])</div>
            <div class="min-w-0 max-w-3xl">
                <p class="font-semibold text-brand-navy/70">{{ $event->kind->label() }}</p>
                <h1 class="mt-1 font-display text-hero02 font-black text-balance">{{ $event->title }}</h1>
                <p class="mt-5 text-body01 text-brand-navy/80">{{ $event->summary }}</p>
            </div>
        </div>
    </section>

    <div class="page-section pt-section bg-brand-sheet px-page">
        @if ($event->isCancelled())
            <div role="status" class="mb-10 max-w-3xl rounded-card bg-brand-crimson-strong p-6 text-white">
                <p class="font-display text-heading03 font-black">This event is cancelled</p>
                <p class="mt-2">{{ $event->cancel_reason }}</p>
            </div>
        @elseif ($event->isOver())
            <p role="status" class="mb-10 max-w-3xl rounded-card bg-brand-paper p-5 font-semibold ring-1 ring-brand-line">This event has taken place.</p>
        @endif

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

            <aside class="-order-1 lg:sticky lg:top-28 lg:order-none lg:col-span-5">
                <div class="overflow-hidden rounded-card bg-brand-paper ring-1 ring-brand-line">
                    <dl class="divide-y divide-brand-line">
                        <div class="grid gap-1 p-5 sm:px-7">
                            <dt class="text-caption01 font-semibold text-brand-navy/70">When</dt>
                            <dd class="font-semibold">{{ $event->whenLabel() }}</dd>
                        </div>
                        <div class="grid gap-1 p-5 sm:px-7">
                            <dt class="text-caption01 font-semibold text-brand-navy/70">Where</dt>
                            <dd class="font-semibold">{{ $event->placeLabel() }}</dd>
                            @if ($event->state && $event->format->hasVenue())
                                <dd class="text-caption01 text-brand-navy/70">Hosted by the <a href="{{ route('chapters.show', $event->state->slug) }}" class="underline decoration-brand-line underline-offset-4 hover:decoration-current">{{ $event->state->name }} chapter</a>.</dd>
                            @endif
                            @if ($event->hasOnlinePart())
                                <dd class="text-caption01 text-brand-navy/70">The online link goes to people with a confirmed place.</dd>
                            @endif
                        </div>
                        <div class="grid gap-1 p-5 sm:px-7">
                            <dt class="text-caption01 font-semibold text-brand-navy/70">Price</dt>
                            <dd class="font-semibold">{{ $event->priceLabel() }}</dd>
                        </div>
                        <div class="grid gap-1 p-5 sm:px-7">
                            <dt class="text-caption01 font-semibold text-brand-navy/70">Who can come</dt>
                            <dd class="font-semibold">{{ $event->access->value === 'members' ? 'Current OASIS members' : 'Everyone' }}</dd>
                        </div>
                        @if ($event->cpdLabel())
                            <div class="grid gap-1 p-5 sm:px-7">
                                <dt class="text-caption01 font-semibold text-brand-navy/70">Counts for</dt>
                                <dd class="font-semibold">{{ $event->cpdLabel() }}</dd>
                            </div>
                        @endif
                        @if ($event->capacity)
                            <div class="grid gap-1 p-5 sm:px-7">
                                <dt class="text-caption01 font-semibold text-brand-navy/70">Places</dt>
                                <dd class="font-semibold">{{ number_format($event->capacity) }}</dd>
                            </div>
                        @endif
                    </dl>
                    @if (! $event->isCancelled() && ! $event->isOver())
                        <div id="register" class="scroll-mt-28 bg-brand-navy p-5 text-white sm:px-7">
                            @switch($booking['state'])
                                @case('confirmed')
                                    <p class="font-display text-heading03 font-black">Your place is confirmed</p>
                                    <p class="mt-1 text-white/80">The details{{ $event->hasOnlinePart() ? ' and the online link' : '' }} are on My events.</p>
                                    <a href="{{ route('membership.events') }}" class="btn btn-light mt-4 min-h-12 max-sm:w-full">Open My events</a>
                                    @break
                                @case('awaiting')
                                    <p class="font-display text-heading03 font-black">You are registered</p>
                                    <p class="mt-1 text-white/80">Pay the {{ $booking['price'] }} to confirm your place. Places go to people who have paid.</p>
                                    <a href="{{ route('membership.account') }}" class="btn btn-light mt-4 min-h-12 max-sm:w-full">Pay {{ $booking['price'] }}</a>
                                    @break
                                @case('closed')
                                    <p class="font-semibold">Registration has closed.</p>
                                    @break
                                @case('refused')
                                    <p class="font-semibold">{{ $booking['reason'] }}</p>
                                    @if ($event->access->value === 'members' && $booking['places_left'] !== 0)
                                        <p class="mt-1 text-caption01 text-white/80">See <a href="{{ route('membership.show') }}" class="underline underline-offset-4">My membership</a> for where yours stands.</p>
                                    @endif
                                    @break
                                @case('guest')
                                    @if ($booking['places_left'] === 0)
                                        <p class="font-semibold">This event is fully booked.</p>
                                    @else
                                        <p class="font-display text-heading03 font-black">Register for this event</p>
                                        <p class="mt-1 text-white/80">Sign in to register{{ $event->access->value === 'members' ? '. This event is for current members.' : '. Members pay the member price.' }}</p>
                                        <a href="{{ route('events.register.start', $event->slug) }}" class="btn btn-light mt-4 min-h-12 max-sm:w-full">Sign in to register</a>
                                        @if ($event->access->value === 'open')
                                            <p class="mt-3 text-caption01 text-white/80">New here? <a href="{{ route('register') }}" class="underline underline-offset-4">Create an account</a>, then come back to this page.</p>
                                        @endif
                                    @endif
                                    @break
                                @default
                                    <p class="font-display text-heading03 font-black">Register for this event</p>
                                    <p class="mt-1 text-white/80">
                                        {{ $booking['price'] === 'Free' ? 'It is free.' : 'Your price: '.$booking['price'].($booking['member'] ? ' (member price).' : '.') }}
                                        @if ($booking['price'] !== 'Free')
                                            Your place is confirmed once you pay, online or by bank transfer.
                                        @endif
                                    </p>
                                    <form method="POST" action="{{ route('events.register', $event->slug) }}" class="mt-4">
                                        @csrf
                                        <button type="submit" class="btn btn-light min-h-12 max-sm:w-full">{{ $booking['price'] === 'Free' ? 'Register' : 'Register and pay '.$booking['price'] }}</button>
                                    </form>
                            @endswitch
                            @error('register')
                                <p role="alert" class="mt-3 font-semibold text-white">{{ $message }}</p>
                            @enderror
                            @if ($booking['places_left'] !== null && $booking['places_left'] > 0 && in_array($booking['state'], ['guest', 'can'], true))
                                <p class="mt-3 text-caption01 text-white/80">{{ number_format($booking['places_left']) }} {{ $booking['places_left'] === 1 ? 'place' : 'places' }} left</p>
                            @endif
                            <p class="mt-3 text-caption01 text-white/80">Questions: <a href="mailto:{{ config('oasis.support_email') }}" class="underline underline-offset-4">{{ config('oasis.support_email') }}</a></p>
                        </div>
                    @endif
                </div>
            </aside>
        </div>
    </div>
@endsection
