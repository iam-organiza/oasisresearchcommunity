@extends('layouts.print')

@php
    $event = $registration->event;
    $user = $registration->user;
    $days = $event->starts_at->isSameDay($event->ends_at)
        ? $event->starts_at->format('j F Y')
        : $event->starts_at->format('j F Y').' to '.$event->ends_at->format('j F Y');
@endphp

@section('title', 'Attendance certificate')

@push('styles')
    <style>
        /* The sheet is A4 landscape. Every size is a share of its width (cqw), so it scales to the screen
           and prints at true size. Backgrounds and colours print as shown. */
        @page { size: A4 landscape; margin: 0; }
        .cert {
            container-type: inline-size;
            position: relative;
            width: min(100%, 297mm);
            aspect-ratio: 297 / 210;
            margin: 0 auto;
            overflow: hidden;
            background: #fff;
            color: var(--color-brand-navy);
            box-shadow: var(--shadow-page);
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .cert-frame { position: absolute; inset: 2.4cqw; border: 0.55cqw solid var(--color-brand-navy); pointer-events: none; }
        .cert-frame::after { content: ''; position: absolute; inset: 0.7cqw; border: 0.12cqw solid var(--color-brand-crimson-strong); }
        .cert-body {
            position: absolute; inset: 5.2cqw 7cqw 4.6cqw;
            display: grid; grid-template-rows: auto 1fr auto; text-align: center;
        }
        .cert-logo { height: 5.4cqw; width: auto; margin: 0 auto; }
        .cert-org { margin-top: 1cqw; font-size: 1.12cqw; letter-spacing: 0.02em; color: color-mix(in srgb, var(--color-brand-navy) 72%, transparent); }
        .cert-main { align-self: center; }
        .cert-title { font-family: var(--font-display); font-weight: 900; font-size: 4.3cqw; line-height: 1; }
        .cert-lead { margin-top: 2.2cqw; font-size: 1.5cqw; color: color-mix(in srgb, var(--color-brand-navy) 78%, transparent); }
        .cert-name {
            margin: 0.9cqw auto 0; max-width: 72cqw;
            font-family: var(--font-display); font-weight: 900; font-size: 5.4cqw; line-height: 1.05;
            text-wrap: balance; overflow-wrap: anywhere;
        }
        .cert-rule { width: 9cqw; height: 0.32cqw; margin: 1.6cqw auto; background: var(--color-brand-crimson-strong); border-radius: 1cqw; }
        .cert-line { font-size: 1.5cqw; line-height: 1.45; max-width: 64cqw; margin: 0 auto; text-wrap: balance; color: color-mix(in srgb, var(--color-brand-navy) 82%, transparent); }
        .cert-grade { display: block; margin: 0.5cqw 0; font-family: var(--font-display); font-weight: 900; font-size: 3cqw; color: var(--color-brand-crimson-strong); }
        .cert-foot { display: grid; grid-template-columns: 1fr auto 1fr; align-items: end; gap: 3cqw; text-align: left; }
        .cert-facts { display: grid; gap: 0.7cqw; font-size: 1.1cqw; }
        .cert-facts dt { color: color-mix(in srgb, var(--color-brand-navy) 65%, transparent); }
        .cert-facts dd { font-weight: 700; font-size: 1.3cqw; }
        .cert-seal { width: 13.5cqw; height: 13.5cqw; }
        .cert-seal text { font-family: var(--font-display); fill: var(--color-brand-navy); }
        .cert-check { display: flex; gap: 1.3cqw; align-items: end; justify-content: end; text-align: right; font-size: 1.05cqw; line-height: 1.4; }
        .cert-check strong { display: block; font-size: 1.2cqw; }
        .cert-qr { width: 10cqw; height: 10cqw; flex: none; padding: 0.5cqw; border: 0.12cqw solid var(--color-brand-line); background: #fff; }
        .cert-stamp {
            position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%) rotate(-16deg);
            padding: 1cqw 3cqw; border: 0.5cqw solid var(--color-brand-crimson-strong); border-radius: 1.2cqw;
            font-family: var(--font-display); font-weight: 900; font-size: 6cqw; letter-spacing: 0.04em; white-space: nowrap;
            color: var(--color-brand-crimson-strong); opacity: 0.22; pointer-events: none;
        }
        @media print {
            html, body { width: 297mm; height: 210mm; background: #fff; }
            .cert { width: 297mm; box-shadow: none; }
        }
    </style>
@endpush

@section('content')
    <article class="cert" aria-label="Certificate of attendance for {{ $user->name }}">
        <div class="cert-frame" aria-hidden="true"></div>

        <div class="cert-body">
            <header>
                <img src="{{ asset('images/oasis-logo.png') }}" alt="OASIS Research Community" class="cert-logo">
                <p class="cert-org">Organization of Academic Scholars, Institutions and Societies</p>
            </header>

            <div class="cert-main">
                <h1 class="cert-title">Certificate of Attendance</h1>
                <p class="cert-lead">This is to certify that</p>
                <p class="cert-name">{{ $user->name }}</p>
                <div class="cert-rule" aria-hidden="true"></div>
                <p class="cert-line">
                    attended the {{ strtolower($event->kind->label()) }}
                    <span class="cert-grade">{{ $event->title }}</span>
                    held {{ $event->format->value === 'online' ? 'online' : 'at '.$event->placeLabel() }} on {{ $days }}.
                </p>
            </div>

            <footer class="cert-foot">
                <dl class="cert-facts">
                    <div><dt>Date</dt><dd>{{ $days }}</dd></div>
                    @if ($event->cpdLabel())
                        <div><dt>CPD</dt><dd>{{ $event->cpdLabel() }}</dd></div>
                    @endif
                    <div><dt>Certificate</dt><dd>{{ $registration->certificate_code }}</dd></div>
                </dl>

                {{-- The seal: the society's name and its three values around the year they joined. --}}
                <svg class="cert-seal" viewBox="0 0 200 200" role="img" aria-label="Seal of OASIS Research Community: excellence, ethics, integrity, {{ $event->starts_at->format('Y') }}">
                    <defs><path id="cert-seal-ring" d="M100,100 m-73,0 a73,73 0 1,1 146,0 a73,73 0 1,1 -146,0"/></defs>
                    <circle cx="100" cy="100" r="97" fill="none" stroke="var(--color-brand-navy)" stroke-width="3"/>
                    <circle cx="100" cy="100" r="90" fill="none" stroke="var(--color-brand-navy)" stroke-width="1"/>
                    <circle cx="100" cy="100" r="57" fill="var(--color-brand-navy)"/>
                    <text font-size="12.5" font-weight="800"><textPath href="#cert-seal-ring" startOffset="0" textLength="452" lengthAdjust="spacing">OASIS RESEARCH COMMUNITY ✦ EXCELLENCE ✦ ETHICS ✦ INTEGRITY ✦</textPath></text>
                    <text x="100" y="96" text-anchor="middle" font-size="13" font-weight="800" fill="#fff" style="fill:#fff">ATTENDED</text>
                    <text x="100" y="124" text-anchor="middle" font-size="24" font-weight="900" fill="#fff" style="fill:#fff">{{ $event->starts_at->format('Y') }}</text>
                    <rect x="78" y="104" width="44" height="2.5" rx="1" fill="var(--color-brand-crimson)"/>
                </svg>

                <div class="cert-check">
                    <p>
                        <strong>Check this certificate</strong>
                        Scan the code to see<br>it on our website.
                    </p>
                    <div class="cert-qr" aria-hidden="true">{!! $qr !!}</div>
                </div>
            </footer>
        </div>
    </article>
@endsection

@section('print_panel')
    <div class="grid gap-4">
        @include('membership.partials.print-panel', [
            'settings' => ['<strong>A4</strong> paper', '<strong>Landscape</strong>', 'Margins: <strong>None</strong>', '<strong>Background graphics</strong> on'],
            'checkUrl' => $checkUrl,
            'checkText' => 'Anyone with it can see that you attended this event. Add it to your CV, or to LinkedIn below. Scanning the QR code opens the same page.',
        ])

        <div class="grid gap-4 rounded-card bg-brand-sheet p-6 ring-1 ring-brand-line">
            <div>
                <h2 class="font-display text-heading03 font-black">Share it</h2>
                <p class="mt-1 text-caption01 text-brand-navy/75">Opens LinkedIn's form for adding a certification, with the name, OASIS, the date and the check link filled in where LinkedIn allows.</p>
                <a href="{{ $linkedinUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-quiet mt-4 min-h-12 w-full">Add to LinkedIn<span class="sr-only"> (opens LinkedIn in a new tab)</span></a>
                <p class="mt-2 text-caption01 text-brand-navy/70">If a field comes up empty, the certificate code is <strong class="tabular-nums">{{ $registration->certificate_code }}</strong>.</p>
            </div>
            @if ($registration->event->cpdLabel())
                <div class="border-t border-brand-line pt-4">
                    <p class="font-semibold">{{ $registration->event->cpdLabel() }} on your record</p>
                    <p class="mt-1 text-caption01 text-brand-navy/75">
                        Verified on <a href="{{ $cpdUrl }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">My CPD</a>,
                        and on your <a href="{{ $statementUrl }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">CPD statement</a> for {{ $registration->event->starts_at->format('Y') }}.
                    </p>
                </div>
            @endif
        </div>
    </div>
@endsection
