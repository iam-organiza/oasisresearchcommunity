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
        /* "Show the card": the same card as large as the screen allows, on navy, for showing on a phone. */
        .card-dialog { width: 100%; max-width: none; height: 100%; max-height: none; margin: 0; padding: 0; border: 0; background: var(--color-brand-night-deep); color: #fff; }
        .card-dialog::backdrop { background: var(--color-brand-night-deep); }
        .card-dialog[open] { display: grid; grid-template-rows: auto 1fr auto; }
        .card-dialog .card { width: min(calc(100vw - 2rem), calc((100dvh - 9rem) * 85.6 / 54)); box-shadow: none; }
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

    <dialog class="card-dialog print:hidden" aria-label="Member card for {{ $user->name }}" data-card-dialog>
        <div class="flex justify-end p-4">
            <button type="button" class="btn min-h-11 bg-white/10 text-white ring-1 ring-white/30 hover:bg-white/20" data-close-card>Close</button>
        </div>
        <div class="grid place-items-center px-4" data-card-slot></div>
        <p class="p-4 text-center text-caption01 text-white/80 landscape:hidden">Turn your phone sideways for a bigger card.</p>
    </dialog>
    <script>
        (() => {
            const dialog = document.querySelector('[data-card-dialog]');
            const slot = dialog.querySelector('[data-card-slot]');
            // The button is in the print panel, which comes later in the page, so listen on the document.
            document.addEventListener('click', (event) => {
                if (!event.target.closest('[data-show-card]')) return;
                if (!slot.firstElementChild) {
                    const card = document.querySelector('article.card').cloneNode(true);
                    card.removeAttribute('aria-label');
                    slot.append(card);
                }
                dialog.showModal();
                dialog.querySelector('[data-close-card]').focus();
            });
            dialog.querySelector('[data-close-card]').addEventListener('click', () => dialog.close());
        })();
    </script>
@endsection

@section('print_panel')
    @include('membership.partials.print-panel', [
        'showCard' => true,
        'settings' => ['<strong>A4</strong> paper', 'Scale <strong>100%</strong>, not "fit to page"', '<strong>Background graphics</strong> on'],
        'checkUrl' => $membership->verifyUrl(),
        'checkText' => 'Anyone with it can see whether you are a current member today. Add it to your CV or LinkedIn.',
        'extra' => 'It prints at bank-card size (85.6 × 54 mm), with a dashed line around it to cut along.',
    ])
@endsection
