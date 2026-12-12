@extends('layouts.site')

@section('title', 'Stop an email change')
@section('description', 'Stop a change to the email address on your OASIS Research Community account.')

@section('content')
    {{-- Reached from the email to the old address. One button, so a mail scanner opening the link changes nothing. --}}
    <section class="pt-section bg-brand-paper px-page pb-section">
        <div class="mx-auto max-w-xl">
            <div class="rounded-card border border-brand-line bg-brand-sheet p-6 sm:p-10">
                @if ($stopped === 'yes')
                    <span class="flex size-12 items-center justify-center rounded-full bg-brand-navy text-white" aria-hidden="true">
                        <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                    </span>
                    <h1 class="mt-6 font-display text-heading02 font-black text-balance">Change stopped</h1>
                    <p class="mt-4 text-body01 text-brand-navy/80">
                        Your account keeps using this address. If you did not ask for the change, reset your password now: that logs everyone else out of the account.
                    </p>
                    <p class="mt-8 flex flex-wrap gap-3">
                        <a href="{{ route('password.request') }}" class="btn btn-ink min-h-11">Reset my password</a>
                        <a href="{{ url('/') }}" class="btn btn-quiet min-h-11">Go to the site</a>
                    </p>
                @elseif (! $waiting || $stopped === 'nothing')
                    <h1 class="font-display text-heading02 font-black text-balance">Nothing to stop</h1>
                    <p class="mt-4 text-body01 text-brand-navy/80">
                        This change was already confirmed, stopped or replaced. If the address on your account changed and it was not you,
                        write to us at <a href="mailto:{{ config('oasis.support_email') }}" class="font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">{{ config('oasis.support_email') }}</a>
                        from this address.
                    </p>
                    <p class="mt-8">
                        <a href="{{ url('/') }}" class="font-semibold text-brand-navy underline decoration-brand-line underline-offset-4 hover:decoration-current">Go to the site</a>
                    </p>
                @else
                    <p class="text-sm font-semibold text-brand-navy/70">Email change</p>
                    <h1 class="mt-2 font-display text-heading02 font-black text-balance">Stop the change to your email address?</h1>
                    <p class="mt-4 text-body01 text-brand-navy/80">
                        Your account, {{ $user->first_name }}, is waiting to switch to <strong class="font-semibold wrap-break-word text-brand-navy">{{ $user->pending_email }}</strong>.
                        Stop it and it keeps using this address.
                    </p>

                    <form method="POST" action="{{ $stopUrl }}" class="mt-8">
                        @csrf
                        <button type="submit" class="btn btn-ink min-h-11">Stop this change</button>
                    </form>
                @endif
            </div>
        </div>
    </section>
@endsection
