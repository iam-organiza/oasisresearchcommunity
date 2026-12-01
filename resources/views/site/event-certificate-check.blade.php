@extends('layouts.site')

@section('title', $form ? 'Check an attendance certificate' : 'Attendance certificate check')
@section('description', 'Check an OASIS Research Community attendance certificate from its QR code or its check code.')

@push('head')
    {{-- Checks are for the person holding a certificate, not for search engines. --}}
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
    @if ($form)
        <section class="page-section pt-section bg-brand-paper px-page pb-section">
            <div class="max-w-2xl">
                <h1 class="font-display text-hero02 font-black text-balance">Check an attendance certificate</h1>
                <p class="mt-5 text-body01 text-brand-navy/80">
                    Every attendance certificate from {{ config('app.name') }} has a QR code and a check code of 10 letters and numbers, printed beside &ldquo;Certificate&rdquo;. Scan the QR code, or type the check code here.
                </p>
                <div class="mt-8">@include('site.partials.certificate-code-form', ['label' => 'Check code', 'button' => 'Check it'])</div>
            </div>
        </section>
    @else
        @php
            $genuine = $registration !== null;
            $event = $registration?->event;
            $days = $event
                ? ($event->starts_at->isSameDay($event->ends_at) ? $event->starts_at->format('j F Y') : $event->starts_at->format('j F Y').' to '.$event->ends_at->format('j F Y'))
                : null;
        @endphp

        {{-- The answer first, as large as the page allows: someone has just scanned a certificate and wants one word. --}}
        <section @class([
            'page-section pt-section px-page text-white',
            'bg-brand-navy' => $genuine,
            'bg-brand-crimson-strong' => ! $genuine,
        ])>
            <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:gap-8">
                <span class="flex size-20 shrink-0 items-center justify-center rounded-full bg-white/15 sm:size-24" aria-hidden="true">
                    @if ($genuine)
                        <svg viewBox="0 0 24 24" class="size-11 sm:size-13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                    @else
                        <svg viewBox="0 0 24 24" class="size-11 sm:size-13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 7v6"/><path d="M12 16.5v.01"/><circle cx="12" cy="12" r="9.5"/></svg>
                    @endif
                </span>
                <div class="min-w-0">
                    <h1 class="font-display text-hero02 font-black text-balance">{{ $genuine ? 'Genuine certificate' : 'No certificate found' }}</h1>
                    @if ($genuine)
                        <p class="mt-2 font-display text-heading02 font-bold text-balance">{{ $registration->user->name }}</p>
                    @endif
                    <p class="mt-3 text-white/90">Checked {{ now()->format('j F Y, g:i a') }}</p>
                </div>
            </div>
        </section>

        <div class="page-section pt-section bg-brand-sheet px-page">
            <div class="max-w-3xl">
                @if ($genuine)
                    <p class="text-body01">{{ $registration->user->first_name }} attended this {{ strtolower($event->kind->label()) }} run by {{ config('app.name') }}.</p>

                    <dl class="mt-8 grid gap-x-10 gap-y-6 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <dt class="text-caption01 font-semibold text-brand-navy/70">Event</dt>
                            <dd class="mt-1 text-heading03 font-bold text-balance">{{ $event->title }}</dd>
                        </div>
                        <div>
                            <dt class="text-caption01 font-semibold text-brand-navy/70">Date</dt>
                            <dd class="mt-1 font-semibold">{{ $days }}</dd>
                        </div>
                        @if ($event->cpdLabel())
                            <div>
                                <dt class="text-caption01 font-semibold text-brand-navy/70">Counts for</dt>
                                <dd class="mt-1 font-semibold">{{ $event->cpdLabel() }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt class="text-caption01 font-semibold text-brand-navy/70">Check code</dt>
                            <dd class="mt-1 font-semibold tracking-wider tabular-nums">{{ $code }}</dd>
                        </div>
                    </dl>

                    <div class="mt-8 rounded-card bg-brand-paper p-5 ring-1 ring-brand-line sm:p-6">
                        <p class="font-semibold">Compare it with the paper</p>
                        <p class="mt-1 text-brand-navy/75">The name, the event, the date and the code on the certificate should match these exactly.</p>
                    </div>
                @else
                    <p class="text-body01">
                        We have no attendance certificate with the code <strong class="tracking-wider tabular-nums">{{ $code }}</strong>.
                    </p>
                    <p class="mt-3 text-brand-navy/75">
                        Check that the code was copied exactly: some letters and numbers look alike. If it was, this certificate was not issued by {{ config('app.name') }}, or it has been withdrawn.
                    </p>
                @endif

                <div class="mt-10 max-w-xl">@include('site.partials.certificate-code-form', ['label' => $genuine ? 'Check another certificate' : 'Try the code again', 'button' => 'Check'])</div>

                <p class="mt-8 text-caption01 text-brand-navy/70">
                    Questions about a certificate: <a href="mailto:{{ config('oasis.support_email') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">{{ config('oasis.support_email') }}</a>
                </p>
            </div>
        </div>
    @endif
@endsection
