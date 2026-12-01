@extends('layouts.site')

@section('title', 'Events')
@section('description', 'Workshops, webinars and induction events from OASIS Research Community: dates, places, member prices and CPD hours.')

@php
    // A link to this page with one filter changed, leaving out empty ones.
    $filterUrl = fn (array $change) => route('events.index', array_filter([...$filters, ...$change], fn ($value) => $value !== '' && $value !== null));
    $formats = ['' => 'All', 'online' => 'Online', 'in_person' => 'In person'];
    $placesLine = function ($event) {
        $left = $event->placesLeft();
        if ($left === null || $event->isCancelled()) {
            return null;
        }

        return $left === 0 ? 'Full' : ($left === 1 ? '1 place left' : number_format($left).' places left');
    };
    $days = fn ($event) => $event->starts_at->startOfDay()->diffInDays($event->ends_at->startOfDay()) + 1;
@endphp

@push('head')
    <script>
        // Choosing a kind or chapter applies it at once; the Show button stays for browsers without scripts.
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-auto-submit] select').forEach((select) => {
                select.addEventListener('change', () => select.form.requestSubmit());
            });
            document.querySelectorAll('[data-auto-submit] [data-submit]').forEach((button) => button.classList.add('sr-only'));
            // Leave empty choices out of the address.
            document.querySelectorAll('[data-auto-submit]').forEach((form) => {
                form.addEventListener('submit', () => {
                    form.querySelectorAll('select').forEach((select) => { select.disabled = select.value === ''; });
                });
            });
        });
    </script>
@endpush

@section('content')
    <section class="page-section bg-brand-paper px-page py-12 lg:py-16">
        <div class="flex flex-wrap items-end justify-between gap-x-10 gap-y-6">
            <div class="max-w-2xl">
                <h1 class="font-display text-hero02 font-black text-balance">Events</h1>
                <p class="mt-4 text-body01 text-brand-navy/75">
                    Workshops, webinars, forums and the national conference. Members pay the member price, and every event says how many CPD hours it counts for.
                    <a href="{{ route('chapters.index') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">Find your chapter</a>.
                </p>
            </div>

            <div class="grid gap-3">
                <nav aria-label="Online or in person" class="flex flex-wrap gap-2">
                    @foreach ($formats as $value => $label)
                        @php $current = $filters['format'] === $value; @endphp
                        <a href="{{ $filterUrl(['format' => $value]) }}"
                           @if ($current) aria-current="page" @endif
                           @class([
                               'inline-flex h-10 items-center rounded-full px-4 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy',
                               'bg-brand-navy text-white' => $current,
                               'bg-brand-sheet ring-1 ring-brand-line ring-inset hover:ring-brand-navy/40' => ! $current,
                           ])>{{ $label }}</a>
                    @endforeach
                </nav>
                @if ($kinds->count() > 1 || $chapters->isNotEmpty())
                    <form method="get" action="{{ route('events.index') }}" class="flex flex-wrap items-center gap-2" data-auto-submit>
                        @if ($filters['format'] !== '')
                            <input type="hidden" name="format" value="{{ $filters['format'] }}">
                        @endif
                        @if ($kinds->count() > 1)
                            <label for="kind" class="sr-only">Kind of event</label>
                            <select id="kind" name="kind" class="h-10 min-w-0 flex-1 rounded-control sm:flex-none border-0 bg-brand-sheet px-3 text-sm ring-1 ring-brand-line ring-inset focus-visible:ring-2 focus-visible:ring-brand-navy">
                                <option value="">Every kind</option>
                                @foreach ($kinds as $kind)
                                    <option value="{{ $kind['value'] }}" @selected($filters['kind'] === $kind['value'])>{{ $kind['label'] }}</option>
                                @endforeach
                            </select>
                        @endif
                        @if ($chapters->isNotEmpty())
                            <label for="chapter" class="sr-only">Chapter</label>
                            <select id="chapter" name="chapter" class="h-10 min-w-0 flex-1 rounded-control sm:flex-none border-0 bg-brand-sheet px-3 text-sm ring-1 ring-brand-line ring-inset focus-visible:ring-2 focus-visible:ring-brand-navy">
                                <option value="">Every chapter</option>
                                @foreach ($chapters as $state)
                                    <option value="{{ $state->id }}" @selected($filters['chapter'] === (string) $state->id)>{{ $state->name }}</option>
                                @endforeach
                            </select>
                        @endif
                        <button type="submit" data-submit class="btn btn-quiet h-10">Show</button>
                    </form>
                @endif
            </div>
        </div>
    </section>

    <div class="page-section bg-brand-sheet px-page py-12 lg:py-16">
        @if ($filtered)
            <p class="mb-6 text-body01 text-brand-navy/75" role="status">
                @php
                    $what = $filters['kind'] !== '' ? strtolower(\App\Enums\Events\EventKind::from($filters['kind'])->label()).'s' : 'events';
                    $how = ['online' => ' online', 'in_person' => ' in person'][$filters['format']] ?? '';
                    $where = $filters['chapter'] !== '' ? ' in '.($chapters->firstWhere('id', (int) $filters['chapter'])?->name ?? 'one chapter') : '';
                @endphp
                Showing {{ $what }}{{ $how }}{{ $where }}.
                <a href="{{ route('events.index') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">Show every event</a>
            </p>
        @endif

        @if ($next === null && $months->isEmpty())
            <div class="max-w-2xl">
                <p class="font-display text-heading02 font-bold">
                    {{ $filtered ? 'Nothing coming up matches.' : 'No events are scheduled right now.' }}
                </p>
                <p class="mt-3 text-body01 text-brand-navy/75">
                    @if ($filtered)
                        Try another choice above, or <a href="{{ route('events.index') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">see every event</a>.
                    @else
                        New workshops and webinars appear here as soon as they are announced. Members also hear about them in the monthly email.
                    @endif
                </p>
            </div>
        @endif

        @if ($next)
            @php $places = $placesLine($next); @endphp
            <section aria-labelledby="next-up" class="relative grid gap-6 overflow-hidden rounded-card bg-brand-navy p-6 text-white sm:p-8 lg:grid-cols-[auto_minmax(0,1fr)_auto] lg:items-center lg:gap-10 lg:p-10">
                <div class="flex items-center gap-5 lg:block">
                    <p id="next-up" class="text-caption01 font-semibold text-brand-on-dark lg:mb-3">Next up</p>
                    <div class="flex w-24 flex-col overflow-hidden rounded-control text-center ring-1 ring-white/25" aria-hidden="true">
                        <span class="bg-brand-crimson-strong py-1 text-caption01 font-semibold">{{ $next->starts_at->format('M Y') }}</span>
                        <span class="bg-white/10 py-3 font-display text-5xl leading-none font-black tabular-nums">{{ $next->starts_at->format('j') }}</span>
                    </div>
                </div>
                <div class="min-w-0">
                    <p class="text-caption01 font-semibold text-brand-on-dark">
                        {{ $next->kind->label() }}@if ($next->access->value === 'members'), members only @endif
                    </p>
                    <h2 class="mt-1 font-display text-heading02 font-black text-balance">{{ $next->title }}</h2>
                    <p class="mt-3 max-w-2xl text-body01 text-brand-on-dark">{{ $next->summary }}</p>
                    <dl class="mt-5 grid gap-x-8 gap-y-2 text-body01 sm:grid-cols-2">
                        <div><dt class="sr-only">When</dt><dd>{{ $next->whenLabel() }}</dd></div>
                        <div><dt class="sr-only">Where</dt><dd>{{ $next->placeLabel() }}</dd></div>
                        <div><dt class="sr-only">Price</dt><dd class="font-semibold">{{ $next->priceLabel() }}</dd></div>
                        <div><dt class="sr-only">CPD and places</dt><dd>{{ collect([$next->cpdLabel(), $places])->filter()->join('. ') }}</dd></div>
                    </dl>
                </div>
                <div>
                    <a href="{{ route('events.show', $next->slug) }}" class="btn btn-primary">See the event</a>
                </div>
            </section>
        @endif

        @foreach ($months as $month => $events)
            <section class="mt-12 lg:mt-16" aria-labelledby="month-{{ $loop->index }}">
                <h2 id="month-{{ $loop->index }}" class="mb-4 flex items-center gap-4 font-display text-heading03 font-bold after:h-px after:flex-1 after:bg-brand-line">{{ $month }}</h2>
                <ul class="divide-y divide-brand-line overflow-hidden rounded-card bg-brand-paper ring-1 ring-brand-line">
                    @foreach ($events as $event)
                        @php
                            $places = $placesLine($event);
                            $conference = $event->kind === \App\Enums\Events\EventKind::NationalConference;
                            $length = $days($event);
                        @endphp
                        @if ($event->isCancelled())
                            <li class="relative flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-3 text-body01 text-brand-navy/70 sm:px-6">
                                <span class="w-14 shrink-0 font-semibold tabular-nums">{{ $event->starts_at->format('D j') }}</span>
                                <a href="{{ route('events.show', $event->slug) }}" class="line-through decoration-brand-navy/40 outline-none after:absolute after:inset-0 hover:decoration-current focus-visible:underline">{{ $event->title }}</a>
                                <span class="rounded-full bg-brand-crimson-strong px-2 py-0.5 text-caption01 font-semibold text-white">Cancelled</span>
                            </li>
                        @else
                            <li @class([
                                'relative grid gap-x-6 gap-y-2 px-5 py-5 transition-colors focus-within:bg-brand-sheet hover:bg-brand-sheet sm:grid-cols-[3.5rem_minmax(0,1fr)] sm:px-6 lg:grid-cols-[3.5rem_minmax(0,1fr)_14rem_13rem]',
                                'border-l-4 border-brand-crimson-strong' => $conference,
                            ])>
                                <p class="flex items-baseline gap-2 sm:block">
                                    <span class="font-display text-heading02 leading-none font-black tabular-nums">{{ $event->starts_at->format('j') }}</span>
                                    <span class="text-caption01 font-semibold text-brand-navy/70 sm:block">{{ $event->starts_at->format('D') }}</span>
                                </p>
                                <div class="min-w-0">
                                    <p class="text-caption01 font-semibold text-brand-navy/70">
                                        {{ $event->kind->label() }}@if ($length > 1), {{ $length }} days @endif
                                        @if ($event->access->value === 'members')
                                            <span class="ml-1 rounded-full bg-brand-navy px-2 py-0.5 text-white">Members only</span>
                                        @endif
                                    </p>
                                    <h3 @class(['mt-1 font-display font-bold text-balance', 'text-heading02' => $conference, 'text-heading03' => ! $conference])>
                                        <a href="{{ route('events.show', $event->slug) }}" class="outline-none after:absolute after:inset-0">{{ $event->title }}</a>
                                    </h3>
                                    <p class="mt-1 text-caption01 text-brand-navy/75 lg:hidden">{{ $event->whenLabel() }}</p>
                                </div>
                                <p class="text-body01 sm:col-start-2 lg:col-start-auto">
                                    <span class="block">{{ $event->placeLabel() }}</span>
                                    @if ($event->format !== \App\Enums\Events\EventFormat::Online)
                                        <span class="block text-caption01 text-brand-navy/70">{{ $event->format->label() }}</span>
                                    @endif
                                </p>
                                <p class="text-body01 sm:col-start-2 lg:col-start-auto">
                                    <span class="block font-semibold">{{ $event->isFree() ? 'Free' : '₦'.number_format($event->member_price).' for members' }}</span>
                                    <span class="block text-caption01 text-brand-navy/70">{{ collect([$event->cpdLabel(), $places])->filter()->join('. ') }}</span>
                                </p>
                            </li>
                        @endif
                    @endforeach
                </ul>
            </section>
        @endforeach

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
