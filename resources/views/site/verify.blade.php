@extends('layouts.site')

@section('title', $membership || ($unknown ?? false) ? 'Membership check' : 'Verify a member')
@section('description', 'Check that someone is a current member of OASIS Research Community, from the QR code on their certificate or their membership number.')

@push('head')
    {{-- Checks are for the person holding a certificate, not for search engines. --}}
    <meta name="robots" content="noindex, nofollow">
@endpush


@section('content')
    @if ($membership || ($unknown ?? false))
        @php
            $standing = $membership?->standing() ?? 'unknown';
            $current = $standing === 'current';
            $user = $membership?->user;
            $verdict = match ($standing) {
                'current' => 'Current member',
                'lapsed' => 'Membership lapsed',
                'not_current' => 'Not a current member',
                default => 'No record',
            };
            // "Member since" would repeat for the Member grade, so the grade date gets its own wording.
            $gradeSince = $membership?->grade_since && ! $membership->grade_since->equalTo($membership->joined_on) ? $membership->grade_since : null;
        @endphp

        {{-- The answer first, as large as the page allows: someone has just scanned a certificate and wants one word. --}}
        <section @class([
            'page-section pt-section px-page text-white',
            'bg-brand-navy' => $current,
            'bg-brand-crimson-strong' => ! $current,
        ])>
            <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:gap-8">
                <span class="flex size-20 shrink-0 items-center justify-center rounded-full bg-white/15 sm:size-24" aria-hidden="true">
                    @if ($current)
                        <svg viewBox="0 0 24 24" class="size-11 sm:size-13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                    @else
                        <svg viewBox="0 0 24 24" class="size-11 sm:size-13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 7v6"/><path d="M12 16.5v.01"/><circle cx="12" cy="12" r="9.5"/></svg>
                    @endif
                </span>
                <div class="min-w-0">
                    <h1 class="font-display text-hero02 font-black text-balance">{{ $verdict }}</h1>
                    @if ($user)
                        <p class="mt-2 font-display text-heading02 font-bold text-balance">{{ $user->name }}</p>
                    @endif
                    <p class="mt-3 text-white/90">Checked {{ now()->format('j F Y, g:i a') }}</p>
                </div>
            </div>
        </section>

        <div class="page-section pt-section bg-brand-sheet px-page">
            <div class="max-w-3xl">
                @if ($membership)
                    <dl class="grid gap-x-10 gap-y-6 sm:grid-cols-2">
                        <div>
                            <dt class="text-caption01 font-semibold text-brand-navy/70">Grade</dt>
                            <dd class="mt-1 text-heading03 font-bold">{{ $membership->grade->label() }}</dd>
                        </div>
                        <div>
                            <dt class="text-caption01 font-semibold text-brand-navy/70">Membership number</dt>
                            <dd class="mt-1 text-heading03 font-bold break-all">{{ $membership->number }}</dd>
                        </div>
                        <div>
                            <dt class="text-caption01 font-semibold text-brand-navy/70">Joined</dt>
                            <dd class="mt-1 font-semibold">{{ $membership->joined_on->format('j F Y') }}</dd>
                        </div>
                        @if ($gradeSince)
                            <div>
                                <dt class="text-caption01 font-semibold text-brand-navy/70">On the {{ $membership->grade->label() }} grade since</dt>
                                <dd class="mt-1 font-semibold">{{ $gradeSince->format('j F Y') }}</dd>
                            </div>
                        @endif
                    </dl>

                    <p class="mt-10 text-body01">
                        @if ($current)
                            {{ $user->first_name }} is on the register of {{ config('app.name') }} and in good standing today.
                        @elseif ($standing === 'lapsed')
                            {{ $user->first_name }} is on the register, but their membership has lapsed, so they are not a current member today. It becomes current again once they renew.
                        @else
                            {{ $user->first_name }} is on the register, but is not a current member today.
                        @endif
                    </p>

                    <div class="mt-8 rounded-card bg-brand-paper p-5 ring-1 ring-brand-line sm:p-6">
                        <p class="font-semibold">Compare it with the paper</p>
                        <p class="mt-1 text-brand-navy/75">The name and the membership number on the certificate or card should match these exactly. This page always shows today's standing, whatever a printed certificate says.</p>
                    </div>
                @else
                    <p class="text-body01">
                        We have no member with this check code. It may have been copied wrongly, or the certificate or card did not come from {{ config('app.name') }}.
                    </p>
                    <p class="mt-4 text-brand-navy/75">Try checking with the membership number and surname instead.</p>
                @endif

                <div class="mt-10 flex flex-wrap items-center gap-x-6 gap-y-4">
                    <a href="{{ route('verify') }}" class="btn btn-ink min-h-12 max-sm:w-full">{{ $membership ? 'Check another member' : 'Check by number and surname' }}</a>
                    <p class="text-caption01 text-brand-navy/70">
                        Questions about a member: <a href="mailto:{{ config('oasis.support_email') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">{{ config('oasis.support_email') }}</a>
                    </p>
                </div>
            </div>
        </div>
    @else
        @php
            $field = 'mt-2 min-h-12 w-full rounded-control bg-brand-sheet px-4 ring-1 ring-brand-line focus:ring-2 focus:ring-brand-navy focus:outline-none aria-invalid:ring-2 aria-invalid:ring-brand-crimson-strong';
        @endphp
        <section class="page-section pt-section bg-brand-paper px-page">
            <div class="max-w-3xl">
                <h1 class="font-display text-hero02 font-black text-balance">Verify a member</h1>
                <p class="mt-5 text-body01 text-brand-navy/75">
                    Check that someone is a current member of {{ config('app.name') }}. Scan the QR code on their certificate or member card, or type in their membership number and surname.
                </p>
            </div>
        </section>

        <div class="page-section pt-section bg-brand-sheet px-page">
            <div class="grid items-start gap-x-16 gap-y-14 lg:grid-cols-12">
                <div class="lg:col-span-6 xl:col-span-5">
                    {{-- No match: the answer to the whole check, not a mistake in one field. --}}
                    @error('lookup')
                        <div role="alert" class="mb-8 flex gap-4 rounded-card bg-brand-paper p-5 ring-1 ring-brand-crimson-strong/50">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-crimson-strong font-black text-white" aria-hidden="true">!</span>
                            <div>
                                <p class="font-display text-heading03 font-black">No match</p>
                                <p class="mt-1 text-brand-navy/80">{{ $message }}</p>
                            </div>
                        </div>
                    @enderror

                    <form method="POST" action="{{ route('verify.lookup') }}" novalidate class="grid gap-6">
                        @csrf
                        <div>
                            <label for="number" class="font-semibold">Membership number</label>
                            <input id="number" name="number" type="text" required maxlength="40" autocomplete="off" spellcheck="false" placeholder="OASIS/MEM/2026/0001" value="{{ old('number') }}"
                                @if ($errors->has('number') || $errors->has('lookup')) aria-invalid="true" @endif
                                aria-describedby="number-hint @error('number') number-error @enderror"
                                class="{{ $field }} uppercase placeholder:normal-case">
                            <p id="number-hint" class="mt-2 text-caption01 text-brand-navy/70">Capitals, spaces and the OASIS/ at the start don't matter.</p>
                            @error('number') <p id="number-error" class="mt-1 text-caption01 font-semibold text-brand-crimson-strong">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="surname" class="font-semibold">Surname</label>
                            <input id="surname" name="surname" type="text" required maxlength="100" autocomplete="off" value="{{ old('surname') }}"
                                @if ($errors->has('surname') || $errors->has('lookup')) aria-invalid="true" @endif
                                @error('surname') aria-describedby="surname-error" @enderror
                                class="{{ $field }}">
                            @error('surname') <p id="surname-error" class="mt-2 text-caption01 font-semibold text-brand-crimson-strong">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <button type="submit" class="btn btn-ink min-h-12 max-sm:w-full">Check membership</button>
                        </div>
                    </form>
                    @if ($errors->any())
                        <script>document.querySelector('[aria-invalid="true"]')?.focus();</script>
                    @endif

                    <p class="mt-10 border-t border-brand-line pt-6 text-caption01 text-brand-navy/70">
                        Asking for the surname too keeps the register from being read one number at a time. Questions about a member: email
                        <a href="mailto:{{ config('oasis.support_email') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">{{ config('oasis.support_email') }}</a>.
                    </p>
                </div>

                {{-- Where the number and the code are printed, drawn from the real card and certificate. --}}
                <aside class="lg:col-span-6 xl:col-start-7" aria-labelledby="where-heading">
                    <h2 id="where-heading" class="font-display text-heading03 font-black">Where to find it</h2>
                    <p class="mt-2 text-brand-navy/75">Both are printed on the member's card and certificate.</p>

                    <div class="mt-6 grid gap-8 sm:grid-cols-2">
                        {{-- Each drawing is sized in shares of its own width (cqw), like the real card, so it scales cleanly. --}}
                        <figure>
                            <div class="@container relative aspect-[85.6/54] overflow-hidden rounded-[3.6cqw] bg-brand-navy shadow-page" aria-hidden="true">
                                <span class="absolute top-[9%] left-[6%] h-[7%] w-[22%] rounded-full bg-white/85"></span>
                                <span class="absolute top-[25%] left-[6%] h-[5%] w-[16%] rounded-full bg-white/40"></span>
                                <span class="absolute top-[35%] left-[6%] h-[8%] w-[36%] rounded-full bg-white/90"></span>
                                <span class="absolute top-[47%] left-[6%] h-[5%] w-[20%] rounded-full bg-white/60"></span>
                                <span class="absolute bottom-[14%] left-[6%] rounded-[1.5cqw] bg-white px-[1.6cqw] py-[1cqw] text-[3.6cqw] leading-none font-bold whitespace-nowrap text-brand-navy outline-[0.8cqw] outline-offset-[0.8cqw] outline-brand-crimson outline-solid">OASIS/MEM/2026/0001</span>
                                <span class="absolute top-[9%] right-[6%] aspect-square w-[28%] rounded-[1.8cqw] bg-white p-[1.6cqw] text-brand-navy outline-[0.8cqw] outline-offset-[0.8cqw] outline-brand-crimson outline-solid">
                                    @include('site.partials.fake-qr')
                                </span>
                                <span class="absolute inset-x-0 bottom-0 h-[4%] bg-brand-crimson"></span>
                            </div>
                            <figcaption class="mt-3 text-caption01 text-brand-navy/75"><span class="font-semibold text-brand-navy">Member card.</span> The number is at the bottom left, the QR code at the top right.</figcaption>
                        </figure>

                        <figure>
                            <div class="@container relative aspect-[297/210] rounded-[1.5cqw] bg-white shadow-page ring-1 ring-brand-line" aria-hidden="true">
                                <span class="absolute inset-[5%] rounded-[0.5cqw] border-[0.8cqw] border-brand-navy"></span>
                                <span class="absolute top-[14%] left-1/2 h-[4%] w-[14%] -translate-x-1/2 rounded-full bg-brand-navy/70"></span>
                                <span class="absolute top-[26%] left-1/2 h-[6%] w-[46%] -translate-x-1/2 rounded-full bg-brand-navy/85"></span>
                                <span class="absolute top-[37%] left-1/2 h-[7%] w-[36%] -translate-x-1/2 rounded-full bg-brand-navy"></span>
                                <span class="absolute top-[50%] left-1/2 h-[4%] w-[52%] -translate-x-1/2 rounded-full bg-brand-navy/30"></span>
                                <span class="absolute bottom-[12%] left-[10%] rounded-[1.2cqw] bg-brand-paper px-[1.4cqw] py-[0.9cqw] text-[3.2cqw] leading-none font-bold whitespace-nowrap text-brand-navy outline-[0.7cqw] outline-offset-[0.7cqw] outline-brand-crimson outline-solid">OASIS/MEM/2026/0001</span>
                                <span class="absolute right-[10%] bottom-[11%] aspect-square w-[15%] rounded-[1cqw] bg-white p-[1cqw] text-brand-navy outline-[0.7cqw] outline-offset-[0.7cqw] outline-brand-crimson outline-solid">
                                    @include('site.partials.fake-qr')
                                </span>
                            </div>
                            <figcaption class="mt-3 text-caption01 text-brand-navy/75"><span class="font-semibold text-brand-navy">Certificate.</span> Both are along the bottom: the number on the left, the QR code on the right.</figcaption>
                        </figure>
                    </div>

                    <div class="mt-10 rounded-card bg-brand-paper p-5 ring-1 ring-brand-line sm:p-6">
                        <p class="font-semibold">Scanning is quickest</p>
                        <p class="mt-1 text-brand-navy/75">Point a phone camera at the QR code. It opens this check with the answer, without any typing.</p>
                    </div>
                </aside>
            </div>
        </div>
    @endif
@endsection
