@extends('layouts.site')

@section('title', $state->name.' chapter')
@section('description', 'The '.$state->name.' chapter of OASIS Research Community: its coordinator, local events and members.')

@section('content')
    <section class="page-section pt-section bg-brand-paper px-page">
        <nav aria-label="Breadcrumb" class="text-caption01 font-semibold">
            <a href="{{ route('chapters.index') }}" class="text-brand-navy/70 underline decoration-brand-line underline-offset-4 hover:text-brand-crimson-strong">Chapters</a>
            <span class="text-brand-navy/40" aria-hidden="true">/</span>
            <span>{{ $state->region->name }}</span>
        </nav>
        <div class="mt-6 max-w-3xl">
            <h1 class="font-display text-hero02 font-black text-balance">{{ $state->name }} chapter</h1>
            <p class="mt-5 text-body01 text-brand-navy/75">
                Part of the {{ $state->region->name }} region. Members who live in {{ $state->name }} belong to this chapter.
            </p>
        </div>

        <dl class="mt-10 grid max-w-3xl gap-4 sm:grid-cols-2">
            <div class="rounded-card bg-brand-sheet p-5 ring-1 ring-brand-line sm:p-6">
                <dt class="text-caption01 font-semibold text-brand-navy/70">Coordinator</dt>
                <dd class="mt-1 font-display text-heading03 font-bold text-balance">{{ $coordinator?->user->name ?? 'Not yet appointed' }}</dd>
                @if ($coordinator)
                    <dd class="text-caption01 text-brand-navy/70">{{ $coordinator->grade->label() }}</dd>
                @endif
            </div>
            <div class="rounded-card bg-brand-navy p-5 text-white sm:p-6">
                <dt class="text-caption01 font-semibold text-white/75">Current members</dt>
                <dd class="mt-1 font-display text-heading02 font-black">{{ number_format($members) }}</dd>
            </div>
        </dl>
    </section>

    <div class="page-section pt-section bg-brand-sheet px-page">
        @include('site.partials.section-divider', ['label' => 'Events in '.$state->name, 'tag' => 'h2'])

        @if ($events->isEmpty())
            <div class="max-w-2xl">
                <p class="font-display text-heading03 font-bold">No events planned in {{ $state->name }} yet.</p>
                <p class="mt-2 text-body01 text-brand-navy/75">Online events are open wherever you are. <a href="{{ route('events.index') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">See all events</a>.</p>
            </div>
        @else
            <ul class="grid gap-4 lg:grid-cols-2">
                @foreach ($events as $event)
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
                            <p class="mt-2 text-caption01 text-brand-navy/75">{{ $event->whenLabel() }}. {{ $event->placeLabel() }}.</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="mt-20 lg:mt-28">
            @include('site.partials.section-divider', ['label' => 'Members in '.$state->name, 'tag' => 'h2', 'tight' => true])

            @if (! $canSeeMembers)
                <p class="max-w-2xl text-body01 text-brand-navy/75">
                    Current members can see who else is in this chapter.
                    @unless ($signedIn)
                        <a href="{{ route('login') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">Sign in</a> to see them.
                    @endunless
                </p>
            @elseif ($local->isEmpty())
                <p class="max-w-2xl text-body01 text-brand-navy/75">No members from {{ $state->name }} are listed in the member directory yet.</p>
            @else
                <p class="mb-6 max-w-2xl text-body01 text-brand-navy/75">Members who chose to be listed in the member directory.</p>
                <ul class="grid gap-x-8 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($local as $member)
                        <li>
                            <a href="{{ $member['url'] }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">{{ $member['name'] }}</a>
                            <p class="text-caption01 text-brand-navy/70">{{ $member['grade'] }}@if ($member['institution']), {{ $member['institution'] }}@endif</p>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-8">
                    <a href="{{ route('members.index', ['chapter' => $state->id]) }}" class="btn btn-ink min-h-12">{{ $moreLocal ? 'See them all in the directory' : 'Open the directory' }}</a>
                </p>
            @endif
        </div>
    </div>
@endsection
