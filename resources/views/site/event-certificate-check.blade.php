@extends('layouts.site')

@section('title', 'Attendance certificate check')
@section('description', 'Check an OASIS Research Community attendance certificate from its QR code.')

@push('head')
    {{-- Checks are for the person holding a certificate, not for search engines. --}}
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
    <section class="pt-section bg-brand-paper px-page pb-section">
        <div class="mx-auto max-w-xl">
            <div class="overflow-hidden rounded-card border border-brand-line bg-brand-sheet">
                @if ($registration)
                    @php($event = $registration->event)
                    <div class="flex items-center gap-4 bg-brand-navy px-6 py-5 text-white sm:px-10">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-white/15" aria-hidden="true">
                            <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                        </span>
                        <div>
                            <p class="font-display text-heading03 font-black">Genuine certificate</p>
                            <p class="text-sm text-white/80">Certificate {{ $code }}</p>
                        </div>
                    </div>
                    <div class="p-6 sm:p-10">
                        <h1 class="font-display text-heading02 font-black text-balance">{{ $registration->user->name }}</h1>
                        <p class="mt-2 text-body01 text-brand-navy/80">attended this {{ strtolower($event->kind->label()) }} run by {{ config('app.name') }}.</p>
                        <dl class="mt-6 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <dt class="text-sm text-brand-navy/70">Event</dt>
                                <dd class="font-semibold">{{ $event->title }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm text-brand-navy/70">When</dt>
                                <dd class="font-semibold">{{ $event->starts_at->isSameDay($event->ends_at) ? $event->starts_at->format('j F Y') : $event->starts_at->format('j F Y').' to '.$event->ends_at->format('j F Y') }}</dd>
                            </div>
                            @if ($event->cpdLabel())
                                <div>
                                    <dt class="text-sm text-brand-navy/70">Counts for</dt>
                                    <dd class="font-semibold">{{ $event->cpdLabel() }}</dd>
                                </div>
                            @endif
                        </dl>
                    </div>
                @else
                    <div class="flex items-center gap-4 bg-brand-crimson-strong px-6 py-5 text-white sm:px-10">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-white/15" aria-hidden="true">
                            <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v5"/><path d="M12 16.5v.01"/><circle cx="12" cy="12" r="9"/></svg>
                        </span>
                        <p class="font-display text-heading03 font-black">No certificate found</p>
                    </div>
                    <div class="p-6 sm:p-10">
                        <h1 class="font-display text-heading02 font-black text-balance">We have no attendance certificate {{ $code }}</h1>
                        <p class="mt-3 text-body01 text-brand-navy/80">Check the code was copied exactly. If it was, this certificate was not issued by {{ config('app.name') }}, or it has been withdrawn.</p>
                    </div>
                @endif
                <p class="border-t border-brand-line px-6 py-4 text-sm text-brand-navy/70 sm:px-10">
                    Questions: email <a href="mailto:{{ config('oasis.support_email') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">{{ config('oasis.support_email') }}</a>.
                </p>
            </div>
        </div>
    </section>
@endsection
