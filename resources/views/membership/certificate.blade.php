@extends('layouts.print')

@php
    $user = $membership->user;
    $current = $membership->standing() === 'current';
    $gradeSince = $membership->grade_since && ! $membership->grade_since->equalTo($membership->joined_on) ? $membership->grade_since : null;
    $checkAddress = preg_replace('#^https?://(www\.)?#', '', route('verify'));
@endphp

@section('title', 'Membership certificate')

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
    @unless ($current)
        <p role="status" class="mx-auto mb-6 max-w-[297mm] rounded-card bg-brand-crimson-strong px-5 py-3 font-semibold text-white print:hidden">
            Your membership is not current, so this certificate is marked as such. It becomes current again once your account is paid up.
        </p>
    @endunless

    <article class="cert" aria-label="Certificate of membership for {{ $user->name }}">
        <div class="cert-frame" aria-hidden="true"></div>

        <div class="cert-body">
            <header>
                <img src="{{ asset('images/oasis-logo.png') }}" alt="OASIS Research Community" class="cert-logo">
                <p class="cert-org">Organization of Academic Scholars, Institutions and Societies</p>
            </header>

            <div class="cert-main">
                <h1 class="cert-title">Certificate of Membership</h1>
                <p class="cert-lead">This is to certify that</p>
                <p class="cert-name">{{ $user->name }}</p>
                <div class="cert-rule" aria-hidden="true"></div>
                <p class="cert-line">
                    is on the register of OASIS Research Community as a
                    <span class="cert-grade">{{ $membership->grade->label() }}</span>
                    and a Certified Research Professional, committed to excellence, ethics and integrity in research.
                </p>
            </div>

            <footer class="cert-foot">
                <dl class="cert-facts">
                    <div><dt>Membership number</dt><dd>{{ $membership->number }}</dd></div>
                    <div><dt>Member since</dt><dd>{{ $membership->joined_on->format('j F Y') }}</dd></div>
                    @if ($gradeSince)
                        <div><dt>{{ $membership->grade->label() }} since</dt><dd>{{ $gradeSince->format('j F Y') }}</dd></div>
                    @endif
                </dl>

                {{-- The seal: the society's name and its three values around the year they joined. --}}
                <svg class="cert-seal" viewBox="0 0 200 200" role="img" aria-label="Seal of OASIS Research Community: excellence, ethics, integrity, {{ $membership->joined_on->format('Y') }}">
                    <defs><path id="cert-seal-ring" d="M100,100 m-73,0 a73,73 0 1,1 146,0 a73,73 0 1,1 -146,0"/></defs>
                    <circle cx="100" cy="100" r="97" fill="none" stroke="var(--color-brand-navy)" stroke-width="3"/>
                    <circle cx="100" cy="100" r="90" fill="none" stroke="var(--color-brand-navy)" stroke-width="1"/>
                    <circle cx="100" cy="100" r="57" fill="var(--color-brand-navy)"/>
                    <text font-size="12.5" font-weight="800"><textPath href="#cert-seal-ring" startOffset="0" textLength="452" lengthAdjust="spacing">OASIS RESEARCH COMMUNITY ✦ EXCELLENCE ✦ ETHICS ✦ INTEGRITY ✦</textPath></text>
                    <text x="100" y="96" text-anchor="middle" font-size="15" font-weight="800" fill="#fff" style="fill:#fff">MEMBER</text>
                    <text x="100" y="124" text-anchor="middle" font-size="24" font-weight="900" fill="#fff" style="fill:#fff">{{ $membership->joined_on->format('Y') }}</text>
                    <rect x="78" y="104" width="44" height="2.5" rx="1" fill="var(--color-brand-crimson)"/>
                </svg>

                <div class="cert-check">
                    <p>
                        <strong>Check this certificate</strong>
                        Scan the code, or visit<br>{{ $checkAddress }}<br>with the number and surname.
                    </p>
                    <div class="cert-qr" aria-hidden="true">{!! $qr !!}</div>
                </div>
            </footer>
        </div>

        @unless ($current)
            <p class="cert-stamp">NOT CURRENT</p>
        @endunless
    </article>
@endsection

@section('print_panel')
    @include('membership.partials.print-panel', [
        'settings' => ['<strong>A4</strong> paper', '<strong>Landscape</strong>', 'Margins: <strong>None</strong>', '<strong>Background graphics</strong> on'],
        'checkUrl' => $membership->verifyUrl(),
        'checkText' => 'Anyone with it can see whether you are a current member today. Add it to your CV or LinkedIn.',
        'extra' => 'The certificate always shows your current grade. Scanning its code opens the same check.',
    ])
@endsection
