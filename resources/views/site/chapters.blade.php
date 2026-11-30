@extends('layouts.site')

@section('title', 'Chapters')
@section('description', 'OASIS Research Community chapters in every state and the FCT, grouped by region: coordinators, local events and members.')

@section('content')
    <section class="page-section pt-section bg-brand-paper px-page">
        <div class="max-w-3xl">
            <h1 class="font-display text-hero02 font-black text-balance">Chapters</h1>
            <p class="mt-5 text-body01 text-brand-navy/75">
                Every member belongs to the chapter of the state they live in. Each of the 36 states and the FCT has one, grouped into six regions. Open a chapter for its coordinator and local events.
            </p>
        </div>
    </section>

    <div class="page-section pt-section bg-brand-sheet px-page">
        <div class="grid gap-x-12 gap-y-16 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($regions as $region)
                @php($total = $region->states->sum(fn ($state) => (int) ($counts[$state->id] ?? 0)))
                <section aria-labelledby="region-{{ $region->id }}">
                    <div class="flex items-baseline justify-between gap-4 border-b-2 border-brand-navy pb-2">
                        <h2 id="region-{{ $region->id }}" class="font-display text-heading03 font-black">{{ $region->name }}</h2>
                        <p class="shrink-0 text-caption01 text-brand-navy/70">{{ $total }} {{ $total === 1 ? 'member' : 'members' }}</p>
                    </div>
                    <ul class="divide-y divide-brand-line">
                        @foreach ($region->states as $state)
                            @php($members = (int) ($counts[$state->id] ?? 0))
                            @php($coordinator = $state->currentCoordinator())
                            <li class="relative flex items-baseline justify-between gap-4 py-3">
                                <div class="min-w-0">
                                    <a href="{{ route('chapters.show', $state->slug) }}" class="font-semibold underline decoration-brand-line underline-offset-4 outline-none after:absolute after:inset-0 hover:decoration-current focus-visible:decoration-current">{{ $state->name }}</a>
                                    @if ($coordinator)
                                        <p class="text-caption01 text-brand-navy/70">Coordinator: {{ $coordinator->user->name }}</p>
                                    @endif
                                </div>
                                <p @class(['shrink-0 text-caption01', 'font-semibold' => $members > 0, 'text-brand-navy/60' => $members === 0])>
                                    {{ $members > 0 ? $members.' '.($members === 1 ? 'member' : 'members') : 'No members yet' }}
                                </p>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    </div>
@endsection
