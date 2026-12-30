@extends('layouts.site')

@section('title', 'Chapters')
@section('description', 'OASIS Research Community chapters in every state and the FCT, grouped by region: coordinators, local events and members.')

@php
    $tiles = \App\Http\Controllers\Site\ChapterController::TILES;
    // Member counts stay off the public pages while the membership is small
    // (user's decision, 2026-12-30): chapters are shaded by what they run instead.
    $active = fn ($state) => $state->currentCoordinator() !== null || isset($nextEvents[$state->id]);
    $shade = fn (bool $on) => $on
        ? 'bg-brand-navy text-white'
        : 'bg-brand-paper text-brand-navy/55 ring-1 ring-brand-line ring-inset';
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
                                $event = $nextEvents[$state->id] ?? null;
                                $coordinator = $state->currentCoordinator();
                                $label = $state->name.' chapter'.($coordinator ? ', coordinator '.$coordinator->user->name : '').($event ? ', event '.$soon($event) : '');
                            @endphp
                            <li style="grid-column: {{ $col + 1 }}; grid-row: {{ $row + 1 }};">
                                <a href="{{ route('chapters.show', $state->slug) }}" title="{{ $label }}"
                                   @class([
                                       'relative flex aspect-square items-center justify-center rounded-control text-[0.6rem] font-bold tracking-wide transition-transform sm:text-xs',
                                       'hover:scale-110 focus-visible:scale-110 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-crimson-strong',
                                       $shade($active($state)),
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
                        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm bg-brand-navy" aria-hidden="true"></span>Has a coordinator or an event coming up</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-brand-navy" aria-hidden="true"></span>Coordinator</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-brand-crimson-strong" aria-hidden="true"></span>Event coming up</span>
                    </figcaption>
                </figure>
            </div>

            <aside class="grid gap-4 lg:sticky lg:top-28">
                @if ($mine)
                    @php
                        $event = $nextEvents[$mine->id] ?? null;
                    @endphp
                    <div class="rounded-card bg-brand-navy p-6 text-white">
                        <p class="text-caption01 font-semibold text-brand-on-dark">Your chapter</p>
                        <p class="mt-1 font-display text-heading02 font-black">{{ $mine->name }}</p>
                        @if ($event)
                            <p class="mt-2 text-brand-on-dark">{{ $event->title }}, {{ $soon($event) }}.</p>
                        @endif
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
                    $running = $region->states->filter($active)->sortBy('name')->values();
                    $quiet = $region->states->reject(fn ($state) => $running->contains($state))->sortBy('name')->values();
                @endphp
                <section aria-labelledby="region-{{ $region->id }}">
                    <div class="border-b-2 border-brand-navy pb-2">
                        <h2 id="region-{{ $region->id }}" class="font-display text-heading03 font-black">{{ $region->name }}</h2>
                    </div>
                    @if ($running->isNotEmpty())
                        <ul class="divide-y divide-brand-line">
                            @foreach ($running as $state)
                                @php
                                    $coordinator = $state->currentCoordinator();
                                    $event = $nextEvents[$state->id] ?? null;
                                @endphp
                                <li class="relative grid gap-0.5 py-3">
                                    <a href="{{ route('chapters.show', $state->slug) }}" class="font-semibold underline decoration-brand-line underline-offset-4 outline-none after:absolute after:inset-0 hover:decoration-current focus-visible:decoration-current">{{ $state->name }}</a>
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
                            <span class="font-semibold">{{ $running->isNotEmpty() ? 'Other chapters:' : 'Chapters:' }}</span>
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
