@extends('layouts.site')

@section('title', 'Stop an email change')
@section('description', 'Stop a change to the email address on your OASIS Research Community account.')

@php
    $mailLink = 'font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current';
    $support = config('oasis.support_email');
@endphp

@section('content')
    {{-- Reached from the email to the old address. One button, so a mail scanner opening the link changes nothing.
         States come from EmailChange::stopState, or "stopped" right after the button. --}}
    <section class="pt-section bg-brand-paper px-page pb-section">
        <div class="mx-auto max-w-2xl">
            <div class="rounded-card border border-brand-line bg-brand-sheet p-6 sm:p-10">
                @if ($state === 'waiting')
                    <h1 class="font-display text-heading02 font-black text-balance">Stop this change?</h1>
                    <p class="mt-4 text-body01 text-brand-navy/80">
                        {{ $user->first_name }}, someone signed in to your account asked to change its email address.
                    </p>

                    <dl class="mt-6 grid gap-3 sm:grid-cols-2">
                        <div class="rounded-card border border-brand-line bg-brand-paper p-4">
                            <dt class="text-sm text-brand-navy/70">Your account uses</dt>
                            <dd class="mt-1 font-semibold wrap-break-word text-brand-navy">{{ $user->email }}</dd>
                        </div>
                        {{-- Dashed: this address is not in use yet. --}}
                        <div class="rounded-card border border-dashed border-brand-navy/40 p-4">
                            <dt class="text-sm text-brand-navy/70">Waiting to switch to</dt>
                            <dd class="mt-1 font-semibold wrap-break-word text-brand-navy">{{ $user->pending_email }}</dd>
                        </div>
                    </dl>

                    <p class="mt-6 text-body01 text-brand-navy/80">
                        Nothing has changed yet. The switch happens only if someone clicks the link we sent to the new address.
                        Stop it and the account stays on <span class="wrap-break-word">{{ $user->email }}</span>.
                    </p>

                    <form method="POST" action="{{ $stopUrl }}" class="mt-8">
                        @csrf
                        <button type="submit" class="btn btn-ink min-h-11">Stop this change</button>
                    </form>
                    <p class="mt-4 text-sm text-brand-navy/70">If you asked for this change yourself, you don't need to do anything here.</p>
                @elseif ($state === 'stopped')
                    <span class="flex size-12 items-center justify-center rounded-full bg-brand-navy text-white" aria-hidden="true">
                        <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                    </span>
                    <h1 class="mt-6 font-display text-heading02 font-black text-balance">Change stopped</h1>
                    <p class="mt-4 text-body01 text-brand-navy/80">
                        The account stays on <strong class="font-semibold wrap-break-word text-brand-navy">{{ $user->email }}</strong>.
                        The link we sent to <span class="wrap-break-word">{{ $stoppedEmail }}</span> no longer works.
                    </p>
                    <p class="mt-4 text-body01 text-brand-navy/80">
                        If you didn't ask for this change, someone may know your password. Reset it now: that also signs out every other device.
                    </p>
                    <p class="mt-8 flex flex-wrap gap-3">
                        <a href="{{ route('password.request') }}" class="btn btn-ink min-h-11">Reset my password</a>
                        <a href="{{ url('/') }}" class="btn btn-quiet min-h-11">Go to the site</a>
                    </p>
                @elseif ($state === 'confirmed')
                    <span class="flex size-12 items-center justify-center rounded-full bg-brand-crimson-strong text-white" aria-hidden="true">
                        <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 7v6"/><path d="M12 17h.01"/></svg>
                    </span>
                    <h1 class="mt-6 font-display text-heading02 font-black text-balance">This change was already confirmed</h1>
                    <p class="mt-4 text-body01 text-brand-navy/80">
                        The account now uses <strong class="font-semibold wrap-break-word text-brand-navy">{{ $user->email }}</strong>, so it can't be stopped from here.
                    </p>
                    <p class="mt-4 text-body01 text-brand-navy/80">
                        If that wasn't you, write to us at <span class="font-semibold wrap-break-word text-brand-navy">{{ $support }}</span>
                        from the address that got this link, so we can look into it.
                    </p>
                    <p class="mt-8">
                        <a href="mailto:{{ $support }}" class="btn btn-ink min-h-11">Write to support</a>
                    </p>
                @else
                    <h1 class="font-display text-heading02 font-black text-balance">Nothing to stop</h1>
                    <p class="mt-4 text-body01 text-brand-navy/80">
                        This change was already stopped, or a newer change replaced it. The account has not switched to the address in that email.
                    </p>
                    <p class="mt-4 text-body01 text-brand-navy/80">
                        If you get more emails about a change you didn't ask for, use the link in the newest one, or write to us at
                        <a href="mailto:{{ $support }}" class="{{ $mailLink }}">{{ $support }}</a>.
                    </p>
                    <p class="mt-8">
                        <a href="{{ url('/') }}" class="font-semibold text-brand-navy underline decoration-brand-line underline-offset-4 hover:decoration-current">Go to the site</a>
                    </p>
                @endif
            </div>
        </div>
    </section>
@endsection
