@extends('layouts.site')

@php
    $page = $opportunities->currentPage();
@endphp

@section('title', ($kind ? $kind->plural() : 'Opportunities').($page > 1 ? ', page '.$page : ''))
{{-- Each page and kind is its own address, so search engines do not take page 2 for a copy of page 1. --}}
@section('canonical', route('opportunities.index', array_filter(['kind' => $kind?->value, 'page' => $page > 1 ? $page : null])))
@section('description', 'Scholarships, grants, jobs and consultancies for researchers, gathered by OASIS Research Community.')

@php
    // How soon it closes, in words; red in the last week.
    $closing = function ($opportunity) {
        $days = (int) today()->diffInDays($opportunity->closes_on, false);

        return [
            'days' => $days,
            'text' => match (true) {
                $days <= 0 => 'Closes today',
                $days === 1 => 'Closes tomorrow',
                $days <= 60 => 'In '.$days.' days',
                default => 'In '.intdiv($days, 30).' months',
            },
        ];
    };
    $chip = fn (bool $current) => [
        'inline-flex h-10 items-center gap-2 rounded-full pr-1.5 pl-4 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy',
        'bg-brand-navy text-white' => $current,
        'bg-brand-sheet ring-1 ring-brand-line ring-inset hover:ring-brand-navy/40' => ! $current,
    ];
@endphp

@section('content')
    <section class="page-section bg-brand-paper px-page py-12 lg:py-14">
        <div class="flex flex-wrap items-end justify-between gap-x-10 gap-y-4">
            <div class="max-w-2xl">
                <h1 class="font-display text-hero02 font-black text-balance">Opportunities</h1>
                <p class="mt-4 text-body01 text-brand-navy/75">
                    Scholarships, grants, jobs and consultancies for researchers, soonest deadline first. Some are for OASIS members only.
                </p>
            </div>
            {{-- Suggestions are open to anyone signed in (2026-12-01), admins included; the editors check each one. --}}
            @if ($signedIn)
                <a href="{{ route('membership.opportunities.suggest') }}" class="btn btn-quiet min-h-11">Suggest an opportunity</a>
            @endif
        </div>

        @if ($kinds->count() > 1)
            <nav aria-label="Kind of opportunity" class="mt-8 flex flex-wrap gap-2">
                <a href="{{ route('opportunities.index') }}" @if (! $kind) aria-current="page" @endif @class($chip(! $kind))>
                    All <span @class(['flex h-7 min-w-7 items-center justify-center rounded-full px-1.5 text-xs tabular-nums', 'bg-white/20' => ! $kind, 'bg-brand-paper' => $kind])>{{ $total }}</span>
                </a>
                @foreach ($kinds as $row)
                    @php
                        $current = $kind === $row['kind'];
                    @endphp
                    <a href="{{ route('opportunities.index', ['kind' => $row['kind']->value]) }}" @if ($current) aria-current="page" @endif @class($chip($current))>
                        {{ $row['kind']->plural() }} <span @class(['flex h-7 min-w-7 items-center justify-center rounded-full px-1.5 text-xs tabular-nums', 'bg-white/20' => $current, 'bg-brand-paper' => ! $current])>{{ $row['count'] }}</span>
                    </a>
                @endforeach
            </nav>
        @endif
    </section>

    <div class="page-section bg-brand-sheet px-page py-12 lg:py-16">
        @if ($opportunities->isEmpty())
            <div class="max-w-2xl">
                <p class="font-display text-heading02 font-bold">{{ $kind ? 'No '.strtolower($kind->plural()).' are open right now.' : 'Nothing is open right now.' }}</p>
                <p class="mt-3 text-body01 text-brand-navy/75">
                    New opportunities appear here as soon as they are shared. Members also hear about them in the monthly email.
                    @if ($kind) <a href="{{ route('opportunities.index') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">See everything open</a>. @endif
                </p>
            </div>
        @else
            <ul class="divide-y divide-brand-line overflow-hidden rounded-card bg-brand-paper ring-1 ring-brand-line">
                @foreach ($opportunities as $opportunity)
                    @php
                        $locked = $opportunity->members_only && ! $isMember;
                        $close = $closing($opportunity);
                        $urgent = $close['days'] <= 7;
                        $new = $opportunity->published_at !== null && $opportunity->published_at->gte(now()->subDays(7));
                    @endphp
                    <li class="relative grid gap-x-8 gap-y-3 px-5 py-6 transition-colors focus-within:bg-brand-sheet hover:bg-brand-sheet sm:grid-cols-[8.5rem_minmax(0,1fr)] sm:px-8">
                        <p class="flex items-baseline gap-3 sm:block">
                            <span class="font-display text-heading03 leading-tight font-black tabular-nums">{{ $opportunity->closes_on->format('j M') }}</span>
                            <span @class(['text-caption01 font-semibold sm:mt-1 sm:block', 'text-brand-crimson-strong' => $urgent, 'text-brand-navy/70' => ! $urgent])>{{ $close['text'] }}</span>
                        </p>
                        <div class="min-w-0">
                            <p class="flex flex-wrap items-center gap-2 text-caption01 font-semibold text-brand-navy/70">
                                {{ $opportunity->kind->label() }}
                                @if ($new)
                                    <span class="rounded-full bg-brand-crimson-strong px-2 py-0.5 text-white">New</span>
                                @endif
                                @if ($opportunity->members_only)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-brand-navy px-2 py-0.5 text-white">
                                        <svg viewBox="0 0 24 24" class="size-3" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                                        Members only
                                    </span>
                                @endif
                            </p>
                            <h2 class="mt-1 font-display text-heading03 font-bold text-balance">
                                <a href="{{ route('opportunities.show', $opportunity->slug) }}" class="outline-none after:absolute after:inset-0">{{ $opportunity->title }}</a>
                            </h2>
                            <p class="mt-1 font-semibold">{{ $opportunity->organisation }}@if ($opportunity->location)<span class="font-normal text-brand-navy/75">, {{ $opportunity->location }}</span>@endif</p>
                            @if ($locked)
                                <p class="relative z-10 mt-2 text-body01 text-brand-navy/75">
                                    The details and how to apply are for current members.
                                    @if ($signedIn)
                                        <a href="{{ route('membership.show') }}" class="font-semibold text-brand-navy underline decoration-brand-line underline-offset-4 hover:decoration-current">Become a member</a> to see them.
                                    @else
                                        <a href="{{ route('opportunities.sign-in', $opportunity->slug) }}" class="font-semibold text-brand-navy underline decoration-brand-line underline-offset-4 hover:decoration-current">Sign in</a>
                                        or <a href="{{ route('register') }}" class="font-semibold text-brand-navy underline decoration-brand-line underline-offset-4 hover:decoration-current">join</a> to see them.
                                    @endif
                                </p>
                            @else
                                <p class="mt-2 max-w-3xl text-body01 text-brand-navy/80">{{ $opportunity->summary }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            @if ($opportunities->hasPages())
                <div class="mt-10 grid gap-4 sm:flex sm:items-center sm:justify-between">
                    <p class="text-caption01 font-semibold text-brand-navy/70">{{ $opportunities->firstItem() }} to {{ $opportunities->lastItem() }} of {{ $opportunities->total() }}, soonest deadline first</p>
                    {{ $opportunities->links('site.partials.pagination') }}
                </div>
            @endif
        @endif
    </div>
@endsection
