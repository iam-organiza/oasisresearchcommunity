{{-- A printable sign-in sheet for the door: everyone with a confirmed place, A to Z, with a box to sign. --}}
@extends('layouts.print', ['backUrl' => route('admin.events.registrations', $event), 'backLabel' => 'Registrations'])

@section('title', 'Sign-in sheet: '.$event->title)

@push('styles')
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        @media print {
            .sheet-table thead { display: table-header-group; }
            .sheet-table tr { break-inside: avoid; }
        }
    </style>
@endpush

@section('content')
    <article class="mx-auto max-w-4xl rounded-card bg-white p-6 text-brand-navy shadow-sm ring-1 ring-brand-line sm:p-10 print:max-w-none print:rounded-none print:p-0 print:shadow-none print:ring-0">
        <header class="flex flex-wrap items-end justify-between gap-4 border-b-2 border-brand-navy pb-4">
            <div>
                <p class="text-caption01 font-semibold text-brand-navy/70">OASIS Research Community, sign-in sheet</p>
                <h1 class="mt-1 font-display text-heading02 font-black text-balance">{{ $event->title }}</h1>
                <p class="mt-1">{{ $event->whenLabel() }}. {{ $event->placeLabel() }}.</p>
            </div>
            <p class="text-right text-caption01 text-brand-navy/70">
                {{ $people->count() }} {{ $people->count() === 1 ? 'place' : 'places' }} confirmed<br>
                Printed {{ now()->format('j M Y, g:i a') }}
            </p>
        </header>

        @if ($people->isEmpty())
            <p class="py-10 text-center text-brand-navy/70">Nobody has a confirmed place yet.</p>
        @else
            <table class="sheet-table mt-4 w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b border-brand-navy/40">
                        <th scope="col" class="w-8 py-2 pr-2 font-semibold">#</th>
                        <th scope="col" class="py-2 pr-4 font-semibold">Name</th>
                        <th scope="col" class="py-2 pr-4 font-semibold">Number</th>
                        <th scope="col" class="py-2 pr-4 font-semibold">Member or public</th>
                        <th scope="col" class="w-48 py-2 font-semibold">Signature</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($people as $registration)
                        <tr class="border-b border-brand-line">
                            <td class="py-3 pr-2 align-top text-brand-navy/60 tabular-nums">{{ $loop->iteration }}</td>
                            <td class="py-3 pr-4 align-top font-semibold">{{ $registration->user->last_name }}, {{ $registration->user->first_name }}</td>
                            <td class="py-3 pr-4 align-top tabular-nums">{{ $registration->user->membership?->number ?? '' }}</td>
                            <td class="py-3 pr-4 align-top">{{ $registration->rate === 'member' ? 'Member' : 'Public' }}</td>
                            <td class="py-3 align-bottom"><span class="block h-6 border-b border-brand-navy/40"></span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </article>
@endsection

@section('print_note')
    <p>Print on A4, portrait. People still waiting to pay are not on the sheet; their place is confirmed once the fee is settled.</p>
@endsection
