@extends('layouts.site')

@section('title', $opportunity->title)
@section('description', $opportunity->members_only ? $opportunity->kind->label().' from '.$opportunity->organisation.', for OASIS members.' : $opportunity->summary)

@if ($opportunity->isClosed() || $opportunity->members_only)
    @push('head')
        <meta name="robots" content="noindex">
    @endpush
@endif

@section('content')
    <section class="page-section pt-section bg-brand-paper px-page">
        <nav aria-label="Breadcrumb" class="text-caption01 font-semibold">
            <a href="{{ route('opportunities.index') }}" class="text-brand-navy/70 underline decoration-brand-line underline-offset-4 hover:text-brand-crimson-strong">Opportunities</a>
            <span class="text-brand-navy/40" aria-hidden="true">/</span>
            <span aria-current="page">{{ $opportunity->kind->label() }}</span>
        </nav>
        <div class="mt-6 max-w-3xl">
            <p class="flex flex-wrap items-center gap-2 font-semibold text-brand-navy/70">
                {{ $opportunity->kind->label() }}
                @if ($opportunity->members_only)
                    <span class="rounded-full bg-brand-navy px-2 py-0.5 text-caption01 text-white">Members only</span>
                @endif
            </p>
            <h1 class="mt-1 font-display text-hero02 font-black text-balance">{{ $opportunity->title }}</h1>
            <p class="mt-4 text-heading03 font-semibold">{{ $opportunity->organisation }}@if ($opportunity->location)<span class="font-normal text-brand-navy/75">, {{ $opportunity->location }}</span>@endif</p>
        </div>
    </section>

    <div class="page-section pt-section bg-brand-sheet px-page">
        @if ($opportunity->isClosed())
            <p role="status" class="mb-10 max-w-3xl rounded-card bg-brand-paper p-5 font-semibold ring-1 ring-brand-line">This opportunity closed on {{ $opportunity->closes_on->format('j F Y') }}.</p>
        @endif

        @if (! $canSee)
            <div class="max-w-2xl rounded-card bg-brand-navy p-6 text-white sm:p-8">
                <p class="font-display text-heading03 font-black">For OASIS members</p>
                <p class="mt-2 text-white/85">The details and how to apply are for current members. It closes on {{ $opportunity->closes_on->format('j F Y') }}.</p>
                <div class="mt-5 flex flex-wrap gap-3">
                    @unless ($signedIn)
                        <a href="{{ route('opportunities.sign-in', $opportunity->slug) }}" class="btn btn-light min-h-12 max-sm:w-full">Sign in</a>
                    @endunless
                    <a href="{{ route('home') }}#membership" class="btn min-h-12 text-white ring-1 ring-white/40 hover:bg-white/10 max-sm:w-full">About membership</a>
                </div>
            </div>
        @else
            <div class="grid items-start gap-x-16 gap-y-12 lg:grid-cols-12">
                <div class="lg:col-span-7">
                    <p class="max-w-prose text-body01 font-semibold">{{ $opportunity->summary }}</p>
                    @if ($paragraphs->isNotEmpty())
                        <div class="mt-6 grid max-w-prose gap-5 text-body01 leading-relaxed">
                            @foreach ($paragraphs as $paragraph)
                                <p>{!! nl2br(e($paragraph)) !!}</p>
                            @endforeach
                        </div>
                    @endif
                </div>

                <aside class="-order-1 lg:sticky lg:top-28 lg:order-none lg:col-span-5">
                    <div class="overflow-hidden rounded-card bg-brand-paper ring-1 ring-brand-line">
                        <dl class="divide-y divide-brand-line">
                            <div class="grid gap-1 p-5 sm:px-7">
                                <dt class="text-caption01 font-semibold text-brand-navy/70">Closing date</dt>
                                <dd class="font-semibold">{{ $opportunity->closes_on->format('l j F Y') }}</dd>
                            </div>
                            @if ($opportunity->location)
                                <div class="grid gap-1 p-5 sm:px-7">
                                    <dt class="text-caption01 font-semibold text-brand-navy/70">Where</dt>
                                    <dd class="font-semibold">{{ $opportunity->location }}</dd>
                                </div>
                            @endif
                            @if ($opportunity->apply_note)
                                <div class="grid gap-1 p-5 sm:px-7">
                                    <dt class="text-caption01 font-semibold text-brand-navy/70">How to apply</dt>
                                    <dd>{{ $opportunity->apply_note }}</dd>
                                </div>
                            @endif
                        </dl>
                        @if ($opportunity->apply_url && ! $opportunity->isClosed())
                            <div class="bg-brand-navy p-5 sm:px-7">
                                <a href="{{ $opportunity->apply_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-light min-h-12 w-full">
                                    Apply on their website
                                    <span class="sr-only">(opens in a new tab)</span>
                                </a>
                                <p class="mt-3 text-caption01 text-white/80">You apply to {{ $opportunity->organisation }} directly, not through OASIS.</p>
                            </div>
                        @endif
                    </div>
                </aside>
            </div>
        @endif
    </div>
@endsection
