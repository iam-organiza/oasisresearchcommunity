@extends('layouts.site')

@section('title', 'Opportunities')
@section('description', 'Scholarships, grants, jobs and consultancies for researchers, gathered by OASIS Research Community.')

@section('content')
    <section class="page-section pt-section bg-brand-paper px-page">
        <div class="max-w-3xl">
            <h1 class="font-display text-hero02 font-black text-balance">Opportunities</h1>
            <p class="mt-5 text-body01 text-brand-navy/75">
                Scholarships, grants, jobs and consultancies for researchers. Some are for OASIS members only: their details show once you sign in as a current member.
            </p>
            @if ($isMember)
                <p class="mt-3 text-body01 text-brand-navy/75">
                    Know of one we should share? <a href="{{ route('membership.opportunities.suggest') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">Suggest an opportunity</a>.
                </p>
            @endif
        </div>
    </section>

    <div class="page-section pt-section bg-brand-sheet px-page">
        @include('site.partials.section-divider', ['label' => 'Open now', 'tag' => 'h2'])

        @if ($opportunities->isEmpty())
            <div class="max-w-2xl">
                <p class="font-display text-heading02 font-bold">Nothing is open right now.</p>
                <p class="mt-3 text-body01 text-brand-navy/75">New opportunities appear here as soon as they are shared. Members also hear about them in the monthly email.</p>
            </div>
        @else
            <ul class="grid gap-4 lg:grid-cols-2">
                @foreach ($opportunities as $opportunity)
                    @php($locked = $opportunity->members_only && ! $isMember)
                    @php($days = $opportunity->daysLeft())
                    <li class="relative flex flex-col rounded-card bg-brand-paper p-5 ring-1 ring-brand-line transition-colors focus-within:ring-2 focus-within:ring-brand-navy hover:ring-brand-navy/40 sm:p-6">
                        <p class="flex flex-wrap items-center gap-2 text-caption01 font-semibold text-brand-navy/70">
                            {{ $opportunity->kind->label() }}
                            @if ($opportunity->members_only)
                                <span class="rounded-full bg-brand-navy px-2 py-0.5 text-white">Members only</span>
                            @endif
                        </p>
                        <h3 class="mt-1 font-display text-heading03 font-bold text-balance">
                            <a href="{{ route('opportunities.show', $opportunity->slug) }}" class="outline-none after:absolute after:inset-0 after:rounded-card">{{ $opportunity->title }}</a>
                        </h3>
                        <p class="mt-1 font-semibold">{{ $opportunity->organisation }}@if ($opportunity->location)<span class="font-normal text-brand-navy/75">, {{ $opportunity->location }}</span>@endif</p>
                        @unless ($locked)
                            <p class="mt-2 text-body01 text-brand-navy/80">{{ $opportunity->summary }}</p>
                        @endunless
                        <p @class(['mt-4 text-caption01 font-semibold', 'text-brand-crimson-strong' => $days !== null && $days <= 3])>
                            {{ $opportunity->closesLabel() }}@if ($days !== null) ({{ $days === 0 ? 'today' : ($days === 1 ? 'tomorrow' : 'in '.$days.' days') }})@endif
                        </p>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
