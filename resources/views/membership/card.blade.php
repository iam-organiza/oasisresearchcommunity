@extends('layouts.print')

@php
    $user = $membership->user;
    $current = $membership->standing() === 'current';
@endphp

@section('title', 'Member card')

@push('styles')
    <style>
        /* A bank-card-sized card (85.6 × 54 mm). Sizes are shares of its width (cqw): large on screen,
           true size on paper, with a cut line around it. */
        @page { size: A4 portrait; margin: 14mm; }
        .card {
            container-type: inline-size;
            position: relative;
            width: min(100%, 30rem);
            aspect-ratio: 85.6 / 54;
            margin: 0 auto;
            overflow: hidden;
            border-radius: 4.5cqw;
            background: var(--color-brand-navy);
            color: #fff;
            box-shadow: var(--shadow-page);
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .card-body { position: absolute; inset: 6cqw 6cqw 7.5cqw; display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 4cqw; }
        /* Left column top to bottom: logo, who they are, then the number pinned to the foot. A long name takes two lines at most. */
        .card-main { display: flex; flex-direction: column; min-height: 0; }
        .card-main > * { flex-shrink: 0; }
        .card-logo { height: 8cqw; width: auto; align-self: flex-start; }
        .card-label { margin-top: 3.4cqw; font-size: 3cqw; color: var(--color-brand-on-dark); }
        .card-name {
            margin-top: 0.5cqw; font-family: var(--font-display); font-weight: 900; font-size: 5.2cqw; line-height: 1.1;
            overflow-wrap: anywhere; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; line-clamp: 2; overflow: hidden;
        }
        .card-grade { margin-top: 1cqw; font-weight: 700; font-size: 4cqw; }
        .card-facts { margin-top: auto; display: grid; grid-template-columns: auto auto; justify-content: start; column-gap: 4cqw; font-size: 2.8cqw; }
        .card-facts dt { color: var(--color-brand-on-dark); white-space: nowrap; }
        .card-facts dd { font-weight: 700; font-size: 3.2cqw; letter-spacing: 0.02em; white-space: nowrap; }
        .card-side { display: grid; align-content: start; justify-items: center; gap: 1.6cqw; text-align: center; font-size: 2.7cqw; color: var(--color-brand-on-dark); }
        .card-qr { width: 25cqw; height: 25cqw; padding: 1.5cqw; border-radius: 2cqw; background: #fff; }
        .card-strip { position: absolute; left: 0; right: 0; bottom: 0; height: 2.4cqw; background: var(--color-brand-crimson); }
        .card-flag {
            justify-self: center; padding: 0.6cqw 2cqw; border-radius: 9cqw;
            background: var(--color-brand-crimson); color: #fff; font-weight: 800; font-size: 2.8cqw; white-space: nowrap;
        }
        /* On paper: a dashed cut line 3 mm around the card. */
        @media print {
            body { background: #fff; }
            .card-cut { width: fit-content; padding: 3mm; border: 0.3mm dashed #9a9cb4; border-radius: 6.5mm; }
            .card { width: 85.6mm; box-shadow: none; margin: 0; }
        }
    </style>
@endpush

@section('content')
    @unless ($current)
        <p role="status" class="mx-auto mb-6 max-w-[30rem] rounded-card bg-brand-crimson-strong px-5 py-3 font-semibold text-white print:hidden">
            Your membership is not current, so the card says so. It becomes current again once your account is paid up.
        </p>
    @endunless

    <div class="card-cut">
    <article class="card" aria-label="Member card for {{ $user->name }}">
        <div class="card-body">
            <div class="card-main">
                <img src="{{ asset('images/oasis-logo-white.png') }}" alt="OASIS Research Community" class="card-logo">
                <p class="card-label">Member card</p>
                <p class="card-name">{{ $user->name }}</p>
                <p class="card-grade">{{ $membership->grade->label() }}</p>
                <dl class="card-facts">
                    <div><dt>Number</dt><dd>{{ $membership->number }}</dd></div>
                    <div><dt>Member since</dt><dd>{{ $membership->joined_on->format('M Y') }}</dd></div>
                </dl>
            </div>
            <div class="card-side">
                <div class="card-qr" aria-hidden="true">{!! $qr !!}</div>
                <p>Scan to check</p>
                @unless ($current)
                    <p class="card-flag">Not current</p>
                @endunless
            </div>
        </div>
        <div class="card-strip" aria-hidden="true"></div>
    </article>
    </div>
@endsection

@section('print_note')
    <p class="mt-8">
        It prints at bank-card size (85.6 × 54 mm) on A4: choose <strong>A4</strong>, scale <strong>100%</strong> (not "fit to page"), and turn on <strong>background graphics</strong> if your browser asks. Cut along the dashed line.
    </p>
    <p class="mt-2">
        On a phone, keep this page or a screenshot to show. Anyone can scan the code to see whether you are a current member today.
    </p>
@endsection
