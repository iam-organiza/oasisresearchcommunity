@extends('layouts.site')

@section('title', 'Chapters')
@section('description', 'OASIS Research Community chapters in every state and the FCT, grouped by region: coordinators, local events and members.')

@php
    $tiles = \App\Http\Controllers\Site\ChapterController::TILES;
    $members = fn ($state) => (int) ($counts[$state->id] ?? 0);
    // Shade by members: none, a few, some, many.
    $shade = fn (int $n) => match (true) {
        $n === 0 => 'bg-brand-paper text-brand-navy/55 ring-1 ring-brand-line ring-inset',
        $n <= 2 => 'bg-brand-navy/20 text-brand-navy',
        $n <= 5 => 'bg-brand-navy/55 text-white',
        default => 'bg-brand-navy text-white',
    };
    $soon = function ($event) {
        $days = (int) now()->startOfDay()->diffInDays($event->starts_at->startOfDay(), absolute: false);

        return match (true) {
            $days <= 0 => 'today',
            $days === 1 => 'tomorrow',
            default => 'in '.$days.' days',
        };
    };
@endphp

@section('content')
    <section class="page-section bg-brand-paper px-page py-12 lg:py-16">
        <div class="grid items-start gap-x-16 gap-y-10 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div>
                <h1 class="font-display text-hero02 font-black text-balance">Chapters</h1>
                <p class="mt-4 max-w-2xl text-body01 text-brand-navy/75">
                    Every member belongs to the chapter of the state they live in: 36 states and the FCT, in six regions. A chapter has a coordinator and runs local events.
                </p>

                {{-- The tile map: one square per state, roughly where it is. --}}
                <figure class="mt-10 max-w-xl">
                    <ul class="grid grid-cols-8 gap-1 sm:gap-1.5" aria-label="Chapters on a map of Nigeria">
                        @foreach ($states as $state)
                            @continue(! isset($tiles[$state->slug]))
                            @php
                                [$col, $row, $abbr] = $tiles[$state->slug];
                                $n = $members($state);
                                $event = $nextEvents[$state->id] ?? null;
                                $coordinator = $state->currentCoordinator();
                                $label = $state->name.': '.($n === 0 ? 'no members yet' : $n.' '.($n === 1 ? 'member' : 'members')).($coordinator ? ', coordinator '.$coordinator->user->name : '').($event ? ', event '.$soon($event) : '');
                            @endphp
                            <li style="grid-column: {{ $col + 1 }}; grid-row: {{ $row + 1 }};">
                                <a href="{{ route('chapters.show', $state->slug) }}" title="{{ $label }}"
                                   @class([
                                       'relative flex aspect-square items-center justify-center rounded-control text-[0.6rem] font-bold tracking-wide transition-transform sm:text-xs',
                                       'hover:scale-110 focus-visible:scale-110 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-crimson-strong',
                                       $shade($n),
                                       'ring-2 ring-brand-crimson-strong ring-offset-2 ring-offset-brand-paper' => $mine && $mine->is($state),
                                   ])>
                                    <span aria-hidden="true">{{ $abbr }}</span>
                                    <span class="sr-only">{{ $label }}</span>
                                    @if ($coordinator)
                                        <span class="absolute top-0.5 left-0.5 size-1.5 rounded-full bg-current opacity-80 sm:top-1 sm:left-1 sm:size-2" aria-hidden="true"></span>
                                    @endif
                                    @if ($event)
                                        <span class="absolute top-0.5 right-0.5 size-1.5 rounded-full bg-brand-crimson-strong ring-1 ring-white sm:top-1 sm:right-1 sm:size-2" aria-hidden="true"></span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    <figcaption class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-caption01 text-brand-navy/75">
                        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm bg-brand-paper ring-1 ring-brand-line" aria-hidden="true"></span>No members yet</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm bg-brand-navy/20" aria-hidden="true"></span>1&ndash;2</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm bg-brand-navy/55" aria-hidden="true"></span>3&ndash;5</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm bg-brand-navy" aria-hidden="true"></span>6 or more</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-brand-navy" aria-hidden="true"></span>Coordinator</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-brand-crimson-strong" aria-hidden="true"></span>Event coming up</span>
                    </figcaption>
                </figure>
            </div>

            <aside class="grid gap-4 lg:sticky lg:top-28">
                @if ($mine)
                    @php
                        $n = $members($mine);
                        $event = $nextEvents[$mine->id] ?? null;
                    @endphp
                    <div class="rounded-card bg-brand-navy p-6 text-white">
                        <p class="text-caption01 font-semibold text-brand-on-dark">Your chapter</p>
                        <p class="mt-1 font-display text-heading02 font-black">{{ $mine->name }}</p>
                        <p class="mt-2 text-brand-on-dark">
                            {{ $n }} {{ $n === 1 ? 'member' : 'members' }}@if ($event). {{ $event->title }}, {{ $soon($event) }}@endif.
                        </p>
                        <a href="{{ route('chapters.show', $mine->slug) }}" class="btn btn-light mt-4 min-h-12 w-full">Open your chapter</a>
                    </div>
                @endif
                <form method="get" action="{{ route('chapters.index') }}" class="grid gap-3 rounded-card bg-brand-sheet p-6 ring-1 ring-brand-line" data-chapter-finder>
                    <label for="find-chapter" class="font-semibold">{{ $mine ? 'Another chapter' : 'Find your chapter' }}</label>
                    <select id="find-chapter" name="state" class="min-h-12 w-full rounded-control border-0 bg-white px-3 ring-1 ring-brand-line ring-inset focus-visible:ring-2 focus-visible:ring-brand-navy">
                        <option value="">Choose your state</option>
                        @foreach ($states as $state)
                            <option value="{{ $state->slug }}">{{ $state->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-ink min-h-12">Open chapter</button>
                </form>
            </aside>
        </div>
    </section>

    <div class="page-section bg-brand-sheet px-page py-12 lg:py-16">
        <div class="grid gap-x-12 gap-y-14 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($regions as $region)
                @php
                    $total = $region->states->sum(fn ($state) => $members($state));
                    $active = $region->states->filter(fn ($state) => $members($state) > 0 || $state->currentCoordinator() || isset($nextEvents[$state->id]))->sortByDesc(fn ($state) => $members($state))->values();
                    $quiet = $region->states->reject(fn ($state) => $active->contains($state))->sortBy('name')->values();
                @endphp
                <section aria-labelledby="region-{{ $region->id }}">
                    <div class="flex items-baseline justify-between gap-4 border-b-2 border-brand-navy pb-2">
                        <h2 id="region-{{ $region->id }}" class="font-display text-heading03 font-black">{{ $region->name }}</h2>
                        <p class="shrink-0 text-caption01 text-brand-navy/70">{{ $total }} {{ $total === 1 ? 'member' : 'members' }}</p>
                    </div>
                    @if ($active->isNotEmpty())
                        <ul class="divide-y divide-brand-line">
                            @foreach ($active as $state)
                                @php
                                    $n = $members($state);
                                    $coordinator = $state->currentCoordinator();
                                    $event = $nextEvents[$state->id] ?? null;
                                @endphp
                                <li class="relative grid gap-0.5 py-3">
                                    <div class="flex items-baseline justify-between gap-4">
                                        <a href="{{ route('chapters.show', $state->slug) }}" class="font-semibold underline decoration-brand-line underline-offset-4 outline-none after:absolute after:inset-0 hover:decoration-current focus-visible:decoration-current">{{ $state->name }}</a>
                                        <p class="shrink-0 text-caption01 font-semibold">{{ $n }} {{ $n === 1 ? 'member' : 'members' }}</p>
                                    </div>
                                    @if ($coordinator)
                                        <p class="text-caption01 text-brand-navy/70">Coordinator: {{ $coordinator->user->name }}</p>
                                    @endif
                                    @if ($event)
                                        <p class="text-caption01 font-semibold text-brand-crimson-strong">{{ $event->title }}, {{ $soon($event) }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($quiet->isNotEmpty())
                        <p class="pt-3 text-caption01 text-brand-navy/70">
                            <span class="font-semibold">No members yet:</span>
                            @foreach ($quiet as $state)
                                <a href="{{ route('chapters.show', $state->slug) }}" class="underline decoration-brand-line underline-offset-4 hover:decoration-current">{{ $state->name }}</a>@if (! $loop->last), @endif
                            @endforeach
                        </p>
                    @endif
                </section>
            @endforeach
        </div>
    </div>

    <script>
        // Choosing a state opens its chapter at once; the button stays for browsers without scripts.
        document.querySelectorAll('[data-chapter-finder] select').forEach((select) => {
            select.addEventListener('change', () => { if (select.value) select.form.requestSubmit(); });
        });
    </script>
@endsection
