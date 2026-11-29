@extends('layouts.site')

@section('title', $membership ? 'Membership check' : 'Verify a member')
@section('description', 'Check that someone is a current member of OASIS Research Community, from the QR code on their certificate or their membership number.')

@push('head')
    {{-- Checks are for the person holding a certificate, not for search engines. --}}
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
    <section class="pt-section bg-brand-paper px-page pb-section">
        <div class="mx-auto max-w-xl">
            @if ($membership)
                @php
                    $standing = $membership->standing();
                    $current = $standing === 'current';
                @endphp
                {{-- The result: who they are on the register and whether they are current today. --}}
                <div class="overflow-hidden rounded-card border border-brand-line bg-brand-sheet">
                    <div @class([
                        'flex items-center gap-4 px-6 py-5 sm:px-10',
                        'bg-brand-navy text-white' => $current,
                        'bg-brand-crimson-strong text-white' => ! $current,
                    ])>
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-white/15" aria-hidden="true">
                            @if ($current)
                                <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                            @else
                                <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v5"/><path d="M12 16.5v.01"/><circle cx="12" cy="12" r="9"/></svg>
                            @endif
                        </span>
                        <div>
                            <p class="font-display text-heading03 font-black">
                                {{ $current ? 'Current member' : ($standing === 'lapsed' ? 'Membership lapsed' : 'Not a current member') }}
                            </p>
                            <p class="text-sm text-white/80">Checked {{ now()->format('j F Y, g:i a') }}</p>
                        </div>
                    </div>

                    <div class="p-6 sm:p-10">
                        <h1 class="font-display text-heading02 font-black text-balance">{{ $membership->user->name }}</h1>
                        <dl class="mt-6 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                            <div>
                                <dt class="text-sm text-brand-navy/70">Grade</dt>
                                <dd class="font-semibold">{{ $membership->grade->label() }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm text-brand-navy/70">Membership number</dt>
                                <dd class="font-semibold break-all">{{ $membership->number }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm text-brand-navy/70">Member since</dt>
                                <dd class="font-semibold">{{ $membership->joined_on->format('j F Y') }}</dd>
                            </div>
                            @if ($membership->grade_since && ! $membership->grade_since->equalTo($membership->joined_on))
                                <div>
                                    <dt class="text-sm text-brand-navy/70">{{ $membership->grade->label() }} since</dt>
                                    <dd class="font-semibold">{{ $membership->grade_since->format('j F Y') }}</dd>
                                </div>
                            @endif
                        </dl>

                        <p class="mt-6 text-body01 text-brand-navy/80">
                            @if ($current)
                                {{ $membership->user->first_name }} is on the register of {{ config('app.name') }} and in good standing today.
                            @elseif ($standing === 'lapsed')
                                {{ $membership->user->first_name }} is on the register, but their membership has lapsed, so they are not a current member today. It becomes current again once they renew.
                            @else
                                {{ $membership->user->first_name }} is on the register, but is not a current member today.
                            @endif
                        </p>
                        <p class="mt-3 text-sm text-brand-navy/70">
                            This page always shows today's standing, whatever a printed certificate says. Questions about a member: email
                            <a href="mailto:{{ config('oasis.support_email') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">{{ config('oasis.support_email') }}</a>.
                        </p>
                    </div>
                </div>

                <p class="mt-6 text-center">
                    <a href="{{ route('verify') }}" class="font-semibold text-brand-navy underline decoration-brand-line underline-offset-4 hover:decoration-current">Check another member</a>
                </p>
            @else
                {{-- The form: number and surname together. --}}
                <div class="rounded-card border border-brand-line bg-brand-sheet p-6 sm:p-10">
                    <h1 class="font-display text-heading02 font-black text-balance">Verify a member</h1>
                    <p class="mt-4 text-body01 text-brand-navy/80">
                        Check that someone is a current member of {{ config('app.name') }}. Scan the QR code on their certificate or card, or enter their membership number and surname below.
                    </p>

                    <form method="POST" action="{{ route('verify.lookup') }}" novalidate class="mt-8 grid gap-5">
                        @csrf
                        <div>
                            <label for="number" class="font-semibold">Membership number</label>
                            <input id="number" name="number" type="text" required maxlength="40" autocomplete="off" spellcheck="false" placeholder="OASIS/MEM/2026/0001" value="{{ old('number') }}"
                                @error('number') aria-invalid="true" aria-describedby="number-error" @enderror
                                class="mt-2 min-h-12 w-full rounded-control bg-brand-sheet px-4 uppercase ring-1 ring-brand-line placeholder:normal-case focus:ring-2 focus:ring-brand-navy focus:outline-none">
                            @error('number') <p id="number-error" class="mt-1 text-caption01 font-semibold text-brand-crimson-strong">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="surname" class="font-semibold">Surname</label>
                            <input id="surname" name="surname" type="text" required maxlength="100" autocomplete="off" value="{{ old('surname') }}"
                                @error('surname') aria-invalid="true" aria-describedby="surname-error" @enderror
                                class="mt-2 min-h-12 w-full rounded-control bg-brand-sheet px-4 ring-1 ring-brand-line focus:ring-2 focus:ring-brand-navy focus:outline-none">
                            @error('surname') <p id="surname-error" class="mt-1 text-caption01 font-semibold text-brand-crimson-strong">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <button type="submit" class="btn btn-ink min-h-12">Check membership</button>
                        </div>
                    </form>
                    @if ($errors->any())
                        <script>document.querySelector('[aria-invalid="true"]')?.focus();</script>
                    @endif

                    <p class="mt-8 border-t border-brand-line pt-6 text-sm text-brand-navy/70">
                        Both are on the member's certificate and card. Asking for the surname too keeps the register from being read one number at a time.
                    </p>
                </div>
            @endif
        </div>
    </section>
@endsection
