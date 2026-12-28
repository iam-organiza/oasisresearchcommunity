@extends('layouts.site')

@section('title', $opportunity->title)
@section('description', $opportunity->members_only ? $opportunity->kind->label().' from '.$opportunity->organisation.', for OASIS members.' : $opportunity->summary)

@if ($opportunity->isClosed() || $opportunity->members_only)
    @push('head')
        <meta name="robots" content="noindex">
    @endpush
@endif

@php
    $closed = $opportunity->isClosed();
    $urgent = ! $closed && $daysLeft <= 7;
    $countdown = match (true) {
        $closed => 'Closed',
        $daysLeft === 0 => 'Closes today',
        $daysLeft === 1 => 'Closes tomorrow',
        default => 'Closes in '.$daysLeft.' days',
    };
    $canApply = $canSee && ! $closed && $opportunity->apply_url;
@endphp

@section('content')
    <section class="page-section bg-brand-paper px-page py-10 lg:py-14">
        <nav aria-label="Breadcrumb" class="text-caption01 font-semibold">
            <a href="{{ route('opportunities.index') }}" class="text-brand-navy/70 underline decoration-brand-line underline-offset-4 hover:text-brand-crimson-strong">Opportunities</a>
            <span class="text-brand-navy/40" aria-hidden="true">/</span>
            <a href="{{ route('opportunities.index', ['kind' => $opportunity->kind->value]) }}" class="text-brand-navy/70 underline decoration-brand-line underline-offset-4 hover:text-brand-crimson-strong">{{ $opportunity->kind->plural() }}</a>
        </nav>

        {{-- The ticket: what it is and who offers it, with the deadline and the way to apply on its stub. --}}
        <article class="mt-6 grid overflow-hidden rounded-card bg-brand-sheet ring-1 ring-brand-line lg:grid-cols-[minmax(0,1fr)_21rem]">
            <div class="grid content-start gap-5 p-6 sm:p-8 lg:p-10">
                <p class="flex flex-wrap items-center gap-2 font-semibold text-brand-navy/70">
                    {{ $opportunity->kind->label() }}
                    @if ($opportunity->members_only)
                        <span class="inline-flex items-center gap-1 rounded-full bg-brand-navy px-2.5 py-0.5 text-caption01 text-white">
                            <svg viewBox="0 0 24 24" class="size-3" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                            Members only
                        </span>
                    @endif
                    @if ($closed)
                        <span class="rounded-full bg-brand-line px-2.5 py-0.5 text-caption01 text-brand-navy">Closed</span>
                    @endif
                </p>
                <h1 class="font-display text-hero02 font-black text-balance break-words hyphens-auto">{{ $opportunity->title }}</h1>
                <p class="text-heading03 font-semibold">{{ $opportunity->organisation }}@if ($opportunity->location)<span class="font-normal text-brand-navy/75">, {{ $opportunity->location }}</span>@endif</p>
                @if ($canSee)
                    <p class="max-w-2xl border-t border-dashed border-brand-line pt-5 text-body01 text-brand-navy/80">{{ $opportunity->summary }}</p>
                @endif
            </div>

            <div id="apply" class="grid scroll-mt-28 content-start gap-5 bg-brand-navy p-6 text-white sm:p-8 lg:border-l-2 lg:border-dashed lg:border-white/30">
                <div>
                    <p class="text-caption01 font-semibold text-brand-on-dark">{{ $closed ? 'Closed on' : 'Closing date' }}</p>
                    <p class="mt-1 font-display text-heading02 font-black">{{ $opportunity->closes_on->format('D j M Y') }}</p>
                    <p @class([
                        'mt-2 inline-flex rounded-full px-2.5 py-0.5 text-caption01 font-semibold',
                        'bg-brand-crimson-strong text-white' => $urgent,
                        'bg-white/15 text-white' => ! $urgent,
                    ])>{{ $countdown }}</p>
                </div>

                @if ($closed)
                    <div role="status">
                        <p class="text-brand-on-dark">Applications have closed.</p>
                        <a href="{{ route('opportunities.index', ['kind' => $opportunity->kind->value]) }}" class="btn btn-light mt-4 min-h-12 w-full">See {{ strtolower($opportunity->kind->plural()) }} open now</a>
                    </div>
                @elseif (! $canSee)
                    <div>
                        <p class="font-display text-heading03 font-black">For OASIS members</p>
                        <p class="mt-1 text-brand-on-dark">Current members see the full details and how to apply, and hear about new opportunities first.</p>
                        @if ($signedIn)
                            <a href="{{ route('membership.show') }}" class="btn btn-light mt-4 min-h-12 w-full">Become a member</a>
                        @else
                            <a href="{{ route('opportunities.sign-in', $opportunity->slug) }}" class="btn btn-light mt-4 min-h-12 w-full">Sign in to see it</a>
                            <p class="mt-3 text-caption01 text-brand-on-dark">Not a member? <a href="{{ route('register') }}" class="font-semibold text-white underline underline-offset-4">Join OASIS</a>.</p>
                        @endif
                    </div>
                @elseif ($canApply)
                    <div>
                        <a href="{{ $opportunity->apply_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-light min-h-12 w-full">
                            Apply on their website
                            <span class="sr-only">(opens in a new tab)</span>
                        </a>
                        <p class="mt-3 text-caption01 text-brand-on-dark">You apply to {{ $opportunity->organisation }} directly, not through OASIS.</p>
                    </div>
                @else
                    <p class="text-brand-on-dark">See &ldquo;How to apply&rdquo; below.</p>
                @endif
            </div>
        </article>
    </section>

    @if ($canSee)
        <div class="page-section bg-brand-sheet px-page py-12 lg:py-16">
            <div class="grid items-start gap-x-16 gap-y-10 lg:grid-cols-12">
                <div class="lg:col-span-7">
                    @if ($paragraphs->isNotEmpty())
                        @include('site.partials.section-divider', ['label' => 'About this '.strtolower($opportunity->kind->label()), 'tag' => 'h2', 'tight' => true])
                        <div class="grid max-w-prose gap-5 text-body01 leading-relaxed">
                            @foreach ($paragraphs as $paragraph)
                                <p>{!! nl2br(e($paragraph)) !!}</p>
                            @endforeach
                        </div>
                    @endif
                </div>

                <aside class="grid gap-4 lg:sticky lg:top-28 lg:col-span-5">
                    @if ($opportunity->apply_note)
                        <div class="rounded-card bg-brand-paper p-5 ring-1 ring-brand-line sm:p-6">
                            <h2 class="text-caption01 font-semibold text-brand-navy/70">How to apply</h2>
                            <p class="mt-1">{{ $opportunity->apply_note }}</p>
                        </div>
                    @endif
                    @unless ($closed)
                        <div class="flex flex-wrap gap-3">
                            {{-- A file download, so a plain link. --}}
                            <a href="{{ route('opportunities.calendar', $opportunity->slug) }}" class="btn btn-quiet min-h-12 max-sm:flex-1">Add the deadline to your calendar</a>
                        </div>
                    @endunless
                    @unless ($closed)
                        <div class="mt-2">
                            <p class="mb-3 font-semibold">Share this {{ strtolower($opportunity->kind->label()) }}</p>
                            @include('site.partials.share-links', ['url' => route('opportunities.show', $opportunity->slug), 'title' => $opportunity->title])
                        </div>
                    @endunless
                    <p class="text-caption01 text-brand-navy/70">Shared by {{ config('app.name') }}. Questions about the opportunity itself go to {{ $opportunity->organisation }}.</p>
                </aside>
            </div>
        </div>
    @endif

    @if ($canApply)
        {{-- Phones: the deadline and Apply stay in reach. --}}
        <div class="h-20 lg:hidden" aria-hidden="true"></div>
        <div class="fixed inset-x-0 bottom-0 z-30 border-t border-brand-line bg-brand-paper/95 px-4 py-3 backdrop-blur lg:hidden">
            <div class="flex items-center gap-3">
                <p class="min-w-0 flex-1 text-caption01">
                    <span class="block truncate font-semibold">{{ $opportunity->title }}</span>
                    <span @class(['block', 'font-semibold text-brand-crimson-strong' => $urgent, 'text-brand-navy/70' => ! $urgent])>{{ $countdown }}</span>
                </p>
                <a href="{{ $opportunity->apply_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary min-h-11 shrink-0">Apply<span class="sr-only"> on their website (opens in a new tab)</span></a>
            </div>
        </div>
    @endif
@endsection
