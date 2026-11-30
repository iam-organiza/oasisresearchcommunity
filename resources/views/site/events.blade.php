@extends('layouts.site')

@section('title', 'Events')
@section('description', 'Workshops, webinars and induction events from OASIS Research Community: dates, places, member prices and CPD hours.')

@section('content')
    <section class="page-section pt-section bg-brand-paper px-page">
        <div class="max-w-3xl">
            <h1 class="font-display text-hero02 font-black text-balance">Events</h1>
            <p class="mt-5 text-body01 text-brand-navy/75">
                Workshops, webinars and the three induction events every new member attends. Members pay the member price, and each event says how many CPD hours it counts for.
            </p>
            <p class="mt-3 text-body01 text-brand-navy/75">
                Looking for events near you? <a href="{{ route('chapters.index') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">Find your chapter</a>.
            </p>
        </div>
    </section>

    <div class="page-section pt-section bg-brand-sheet px-page">
        @include('site.partials.section-divider', ['label' => 'Coming up', 'tag' => 'h2'])

        @if ($upcoming->isEmpty())
            <div class="max-w-2xl">
                <p class="font-display text-heading02 font-bold">No events are scheduled right now.</p>
                <p class="mt-3 text-body01 text-brand-navy/75">New workshops and webinars appear here as soon as they are announced. Members also hear about them in the monthly email.</p>
            </div>
        @else
            <ul class="grid gap-4 lg:grid-cols-2">
                @foreach ($upcoming as $event)
                    <li @class([
                        'relative flex gap-5 rounded-card bg-brand-paper p-5 ring-1 ring-brand-line transition-colors focus-within:ring-2 focus-within:ring-brand-navy hover:ring-brand-navy/40 sm:p-6',
                        'opacity-75' => $event->isCancelled(),
                    ])>
                        @include('site.partials.event-date', ['event' => $event])
                        <div class="min-w-0">
                            <p class="text-caption01 font-semibold text-brand-navy/70">
                                {{ $event->kind->label() }}
                                @if ($event->isCancelled())
                                    <span class="ml-1 rounded-full bg-brand-crimson-strong px-2 py-0.5 text-white">Cancelled</span>
                                @endif
                            </p>
                            <h3 class="mt-1 font-display text-heading03 font-bold text-balance">
                                <a href="{{ route('events.show', $event->slug) }}" class="outline-none after:absolute after:inset-0 after:rounded-card">{{ $event->title }}</a>
                            </h3>
                            <p class="mt-2 text-body01 text-brand-navy/80">{{ $event->summary }}</p>
                            <dl class="mt-4 grid gap-1 text-caption01 text-brand-navy/75">
                                <div><dt class="sr-only">When</dt><dd>{{ $event->whenLabel() }}</dd></div>
                                <div><dt class="sr-only">Where</dt><dd>{{ $event->placeLabel() }}</dd></div>
                                <div><dt class="sr-only">Price</dt><dd class="font-semibold text-brand-navy">{{ $event->priceLabel() }}@if ($event->access->value === 'members') <span class="font-normal text-brand-navy/75">(members only)</span>@endif</dd></div>
                                @if ($event->cpdLabel())
                                    <div><dt class="sr-only">CPD</dt><dd>{{ $event->cpdLabel() }}</dd></div>
                                @endif
                            </dl>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($past->isNotEmpty())
            <div class="mt-20 lg:mt-28">
                @include('site.partials.section-divider', ['label' => 'In the past year', 'tag' => 'h2', 'tight' => true])
                <ul class="grid gap-x-8 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($past as $event)
                        <li class="relative flex items-center gap-4">
                            @include('site.partials.event-date', ['event' => $event, 'small' => true])
                            <div class="min-w-0">
                                <a href="{{ route('events.show', $event->slug) }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">{{ $event->title }}</a>
                                <p class="text-caption01 text-brand-navy/70">{{ $event->kind->label() }}, {{ $event->placeLabel() }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
@endsection
