{{-- A member's CPD record as a statement for employers and other bodies: one year or every year, A4 portrait.
     Verified activities carry the code anyone can check on the site. --}}
@extends('layouts.print')

@php
    $hours = fn (float $value) => \App\Membership\CpdRecord::hours($value);
    $period = $year === null ? 'All years' : (string) $year;
@endphp

@section('title', 'CPD statement: '.$period)

@push('styles')
    <style>
        @page { size: A4 portrait; margin: 16mm; }
        @media print {
            .statement-table thead { display: table-header-group; }
            .statement-table tr { break-inside: avoid; }
        }
    </style>
@endpush

@section('content')
    <article class="mx-auto max-w-3xl rounded-card bg-white p-6 text-brand-navy shadow-sm ring-1 ring-brand-line sm:p-10 print:max-w-none print:rounded-none print:p-0 print:shadow-none print:ring-0">
        <header class="flex flex-wrap items-start justify-between gap-6 border-b-2 border-brand-navy pb-5">
            <div>
                <p class="text-caption01 font-semibold text-brand-navy/70">OASIS Research Community</p>
                <h1 class="mt-1 font-display text-heading02 font-black">Continuing professional development</h1>
                <p class="mt-1 text-body01">{{ $period === 'All years' ? 'Every activity on record' : 'Activities in '.$period }}</p>
            </div>
            <dl class="ml-auto grid gap-1 text-right text-sm">
                <div><dt class="sr-only">Name</dt><dd class="font-semibold">{{ $user->name }}</dd></div>
                @if ($membership)
                    <div><dt class="sr-only">Grade</dt><dd>{{ $membership->grade->label() }}</dd></div>
                @endif
                @if ($membership?->number)
                    <div><dt class="sr-only">Membership number</dt><dd class="tabular-nums">{{ $membership->number }}</dd></div>
                @endif
                <div><dt class="sr-only">Issued</dt><dd class="text-brand-navy/70">Issued {{ now()->format('j F Y') }}</dd></div>
            </dl>
        </header>

        <dl class="mt-6 grid grid-cols-3 gap-px overflow-hidden rounded-control bg-brand-line ring-1 ring-brand-line print:rounded-none">
            <div class="bg-brand-sheet p-4">
                <dt class="text-caption01 text-brand-navy/70">Total</dt>
                <dd class="font-display text-heading03 font-black">{{ $hours($totals['total']) }}</dd>
            </div>
            <div class="bg-brand-sheet p-4">
                <dt class="text-caption01 text-brand-navy/70">Verified by OASIS</dt>
                <dd class="font-display text-heading03 font-black">{{ $hours($totals['verified']) }}</dd>
            </div>
            <div class="bg-brand-sheet p-4">
                <dt class="text-caption01 text-brand-navy/70">Self-recorded</dt>
                <dd class="font-display text-heading03 font-black">{{ $hours($totals['self']) }}</dd>
            </div>
        </dl>

        @if ($items->isEmpty())
            <p class="py-10 text-center text-brand-navy/70">No activities on record for {{ $period === 'All years' ? 'any year' : $period }}.</p>
        @else
            <table class="statement-table mt-6 w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b border-brand-navy/40">
                        <th scope="col" class="py-2 pr-3 font-semibold">Date</th>
                        <th scope="col" class="py-2 pr-3 font-semibold">Activity</th>
                        <th scope="col" class="py-2 pr-3 font-semibold">Record</th>
                        <th scope="col" class="py-2 text-right font-semibold">Hours</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($items as $item)
                        <tr class="border-b border-brand-line align-top">
                            <td class="py-3 pr-3 whitespace-nowrap tabular-nums">{{ $item['on'] }}</td>
                            <td class="py-3 pr-3">
                                <span class="block font-semibold">{{ $item['title'] }}</span>
                                @if ($item['provider'])
                                    <span class="block text-brand-navy/70">{{ $item['provider'] }}</span>
                                @endif
                            </td>
                            <td class="py-3 pr-3">
                                @if ($item['source'] === 'verified')
                                    <span class="block font-semibold">Verified by OASIS</span>
                                    @if ($item['check_code'])
                                        <span class="block text-brand-navy/70">Check code {{ $item['check_code'] }}</span>
                                    @endif
                                @else
                                    <span class="block">Self-recorded</span>
                                @endif
                            </td>
                            <td class="py-3 text-right font-semibold whitespace-nowrap tabular-nums">{{ $hours($item['hours']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <footer class="mt-8 border-t border-brand-line pt-4 text-caption01 text-brand-navy/70">
            Verified activities are OASIS events the member attended. Anyone can check one by typing its check code at
            {{ preg_replace('#^https?://#', '', route('events.certificates.form')) }}.
            Self-recorded activities are the member's own account and are not checked by OASIS.
        </footer>
    </article>
@endsection

@section('print_panel')
    <div class="grid gap-5 rounded-card bg-brand-sheet p-5 ring-1 ring-brand-line">
        <div>
            <p class="font-semibold">Which years</p>
            <ul class="mt-2 flex flex-wrap gap-2">
                @foreach ([...array_map(fn ($row) => (string) $row['year'], $years), 'all'] as $choice)
                    @php $current = ($choice === 'all' && $year === null) || $choice === (string) $year; @endphp
                    <li>
                        <a href="{{ route('membership.cpd.statement', ['year' => $choice]) }}"
                           @if ($current) aria-current="page" @endif
                           @class([
                               'inline-flex min-h-10 items-center rounded-full px-3.5 text-sm font-semibold',
                               'bg-brand-navy text-white' => $current,
                               'ring-1 ring-brand-line ring-inset hover:ring-brand-navy/40' => ! $current,
                           ])>{{ $choice === 'all' ? 'All years' : $choice }}</a>
                    </li>
                @endforeach
            </ul>
        </div>
        <button type="button" onclick="window.print()" class="btn btn-ink min-h-12 w-full">Print or save as PDF</button>
        <ul class="grid gap-1.5 text-sm text-brand-navy/80">
            <li>Paper: A4, portrait.</li>
            <li>Scale: 100%.</li>
            <li>To save a file, choose "Save as PDF" as the printer.</li>
        </ul>
    </div>
@endsection
