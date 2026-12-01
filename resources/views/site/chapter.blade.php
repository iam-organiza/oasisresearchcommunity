@extends('layouts.site')

@section('title', $state->name.' chapter')
@section('description', 'The '.$state->name.' chapter of OASIS Research Community: its coordinator, local events and members.')

@php
    $tiles = \App\Http\Controllers\Site\ChapterController::TILES;
    $isMine = $mine && $mine->is($state);
    $next = $events->first(fn ($event) => ! $event->isCancelled());
    $initials = function (string $name): string {
        $words = preg_split('/\s+/', trim($name)) ?: [];
        $first = mb_substr($words[0] ?? '', 0, 1);
        $last = count($words) > 1 ? mb_substr($words[count($words) - 1], 0, 1) : '';

        return mb_strtoupper($first.$last);
    };
@endphp

@section('content')
    <section class="page-section bg-brand-paper px-page py-12 lg:py-16">
        <nav aria-label="Breadcrumb" class="text-caption01 font-semibold">
            <a href="{{ route('chapters.index') }}" class="text-brand-navy/70 underline decoration-brand-line underline-offset-4 hover:text-brand-crimson-strong">Chapters</a>
            <span class="text-brand-navy/40" aria-hidden="true">/</span>
            <span>{{ $state->region->name }}</span>
        </nav>

        <div class="mt-6 grid items-start gap-x-16 gap-y-10 lg:grid-cols-[minmax(0,1fr)_18rem]">
            <div class="min-w-0">
                <h1 class="font-display text-hero02 font-black text-balance">{{ $state->name }} chapter</h1>
                <p class="mt-4 max-w-2xl text-body01 text-brand-navy/75">
                    Part of the {{ $state->region->name }} region. Members who live in {{ $state->name }} belong to this chapter.
                </p>

                <dl class="mt-8 grid max-w-3xl gap-px overflow-hidden rounded-card bg-brand-line ring-1 ring-brand-line sm:grid-cols-3">
                    <div class="bg-brand-sheet p-5">
                        <dt class="text-caption01 font-semibold text-brand-navy/70">Current members</dt>
                        <dd class="mt-1 font-display text-heading02 font-black tabular-nums">{{ number_format($members) }}</dd>
                    </div>
                    <div class="bg-brand-sheet p-5">
                        <dt class="text-caption01 font-semibold text-brand-navy/70">Coordinator</dt>
                        <dd class="mt-1 font-semibold text-balance">{{ $coordinator?->user->name ?? 'Not yet appointed' }}</dd>
                        @if ($coordinator)
                            <dd class="text-caption01 text-brand-navy/70">{{ $coordinator->grade->label() }}</dd>
                        @endif
                    </div>
                    <div class="bg-brand-sheet p-5">
                        <dt class="text-caption01 font-semibold text-brand-navy/70">Next event</dt>
                        @if ($next)
                            <dd class="mt-1 font-semibold text-balance"><a href="{{ route('events.show', $next->slug) }}" class="underline decoration-brand-line underline-offset-4 hover:decoration-current">{{ $next->title }}</a></dd>
                            <dd class="text-caption01 text-brand-navy/70">{{ $next->starts_at->format('D j M') }}</dd>
                        @else
                            <dd class="mt-1 font-semibold">None planned yet</dd>
                        @endif
                    </div>
                </dl>
            </div>

            {{-- Where the state is: the chapters tile map, this state solid, its region shaded. --}}
            <figure class="hidden lg:block" aria-hidden="true">
                <div class="grid grid-cols-8 gap-1">
                    @foreach ($allStates as $other)
                        @continue(! isset($tiles[$other->slug]))
                        @php
                            [$col, $row, $abbr] = $tiles[$other->slug];
                        @endphp
                        <span style="grid-column: {{ $col + 1 }}; grid-row: {{ $row + 1 }};"
                              @class([
                                  'flex aspect-square items-center justify-center rounded-[0.3rem] text-[0.55rem] font-bold',
                                  'bg-brand-crimson-strong text-white' => $other->is($state),
                                  'bg-brand-navy/30 text-brand-navy' => ! $other->is($state) && $other->region_id === $state->region_id,
                                  'bg-brand-line/70 text-transparent' => $other->region_id !== $state->region_id,
                              ])>{{ $abbr }}</span>
                    @endforeach
                </div>
                <figcaption class="mt-3 text-caption01 text-brand-navy/70">{{ $state->name }} in the {{ $state->region->name }} region</figcaption>
            </figure>
        </div>

        {{-- What this page can do for whoever is reading it. --}}
        @if ($isMine)
            <div class="mt-10 flex flex-wrap items-center justify-between gap-4 rounded-card bg-brand-navy p-6 text-white sm:px-8">
                <p>
                    <span class="block font-display text-heading03 font-black">This is your chapter</span>
                    <span class="text-brand-on-dark">Events here are near you, and the members below are your local colleagues.</span>
                </p>
                <a href="{{ route('members.index', ['chapter' => $state->id]) }}" class="btn btn-light min-h-12">Members in the directory</a>
            </div>
        @elseif (! $isMember)
            <div class="mt-10 flex flex-wrap items-center justify-between gap-4 rounded-card bg-brand-navy p-6 text-white sm:px-8">
                <p class="max-w-2xl">
                    <span class="block font-display text-heading03 font-black">
                        {{ $members === 0 ? 'Be among the first members in '.$state->name : 'Live in '.$state->name.'? Join OASIS' }}
                    </span>
                    <span class="text-brand-on-dark">
                        {{ $members === 0
                            ? 'Members who live in '.$state->name.' start this chapter: local events, colleagues nearby and, in time, a coordinator.'
                            : 'Members who live here belong to this chapter, with local events and colleagues nearby.' }}
                    </span>
                </p>
                <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                    @if ($signedIn)
                        <a href="{{ route('membership.show') }}" class="btn btn-light min-h-12">Become a member</a>
                    @else
                        <a href="{{ route('register') }}" class="btn btn-light min-h-12">Join OASIS</a>
                        <a href="{{ route('login') }}" class="font-semibold text-white underline underline-offset-4">Already a member? Sign in</a>
                    @endif
                </div>
            </div>
        @endif
    </section>

    <div class="page-section bg-brand-sheet px-page py-12 lg:py-16">
        @include('site.partials.section-divider', ['label' => 'Events in '.$state->name, 'tag' => 'h2'])

        @if ($events->isEmpty())
            <div class="max-w-2xl">
                <p class="font-display text-heading03 font-bold">No events planned in {{ $state->name }} yet.</p>
                <p class="mt-2 text-body01 text-brand-navy/75">Online events are open wherever you are. <a href="{{ route('events.index', ['format' => 'online']) }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">See online events</a>.</p>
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
                            <p class="mt-1 text-caption01 font-semibold">{{ $event->priceLabel() }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="mt-16 lg:mt-24">
            @include('site.partials.section-divider', ['label' => 'Members in '.$state->name, 'tag' => 'h2', 'tight' => true])

            @if (! $canSeeMembers)
                <p class="max-w-2xl text-body01 text-brand-navy/75">
                    Current members can see who else is in this chapter, if those members chose to be listed.
                    @unless ($signedIn)
                        <a href="{{ route('login') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">Sign in</a> to see them.
                    @endunless
                </p>
            @elseif ($local->isEmpty())
                <p class="max-w-2xl text-body01 text-brand-navy/75">No members from {{ $state->name }} are listed in the member directory yet.</p>
            @else
                <p class="mb-6 max-w-2xl text-body01 text-brand-navy/75">Members who chose to be listed in the member directory.</p>
                <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($local as $member)
                        <li class="relative flex min-w-0 items-center gap-3 rounded-card bg-brand-paper p-4 ring-1 ring-brand-line transition-colors focus-within:ring-2 focus-within:ring-brand-navy hover:ring-brand-navy/40">
                            <span @class([
                                'flex size-11 shrink-0 items-center justify-center rounded-full font-display text-sm font-bold',
                                'bg-brand-navy text-white' => $member['grade_key'] === 'fellow',
                                'bg-brand-sheet text-brand-navy ring-1 ring-brand-line' => $member['grade_key'] !== 'fellow',
                            ]) aria-hidden="true">{{ $initials($member['name']) }}</span>
                            <span class="min-w-0">
                                <a href="{{ $member['url'] }}" class="block truncate font-semibold outline-none after:absolute after:inset-0 after:rounded-card">{{ $member['name'] }}</a>
                                <span class="block truncate text-caption01 text-brand-navy/70">{{ $member['grade'] }}@if ($member['institution']), {{ $member['institution'] }}@endif</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-8">
                    <a href="{{ route('members.index', ['chapter' => $state->id]) }}" class="btn btn-ink min-h-12">{{ $moreLocal ? 'See them all in the directory' : 'Open the directory' }}</a>
                </p>
            @endif
        </div>

        @if ($neighbours->isNotEmpty())
            <nav aria-labelledby="neighbours" class="mt-16 border-t border-brand-line pt-8 lg:mt-24">
                <h2 id="neighbours" class="font-semibold">Other chapters in the {{ $state->region->name }} region</h2>
                <ul class="mt-3 flex flex-wrap gap-2">
                    @foreach ($neighbours as $neighbour)
                        <li>
                            <a href="{{ route('chapters.show', $neighbour['state']->slug) }}" class="inline-flex min-h-10 items-center gap-2 rounded-full bg-brand-paper px-4 text-sm font-semibold ring-1 ring-brand-line ring-inset hover:ring-brand-navy/40">
                                {{ $neighbour['state']->name }}
                                @if ($neighbour['members'] > 0)
                                    <span class="rounded-full bg-brand-sheet px-1.5 text-caption01 tabular-nums">{{ $neighbour['members'] }}</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif
    </div>
@endsection
