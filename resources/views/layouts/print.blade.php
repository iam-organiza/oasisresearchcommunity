{{-- A page made to be printed or saved as PDF: a slim bar on screen (back, title, print), the sheet itself, and
     a note on print settings. Printing shows the sheet alone. Private to the member, so not for search engines. --}}
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title') - {{ config('app.name') }}</title>
        <meta name="robots" content="noindex, nofollow">
        <link rel="icon" href="/favicon.ico" sizes="any">
        @fonts
        @vite(['resources/css/app.css'])
        @stack('styles')
    </head>
    <body class="min-h-dvh bg-brand-desk font-sans text-brand-navy antialiased print:bg-white">
        <header class="sticky top-0 z-10 border-b border-brand-line bg-brand-sheet print:hidden">
            <div @class([
                'mx-auto flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 sm:px-6',
                'max-w-[min(100%,90rem)]' => View::hasSection('print_panel'),
                'max-w-6xl' => ! View::hasSection('print_panel'),
            ])>
                <a href="{{ $backUrl ?? route('membership.show') }}" class="inline-flex min-h-11 items-center gap-2 font-semibold underline decoration-brand-line underline-offset-4 hover:decoration-current">
                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                    {{ $backLabel ?? 'My membership' }}
                </a>
                <p class="min-w-0 flex-1 truncate text-brand-navy/70">@yield('title')</p>
                @unless (View::hasSection('print_panel'))
                    <button type="button" onclick="window.print()" class="btn btn-ink min-h-11">Print or save as PDF</button>
                @endunless
            </div>
        </header>

        @hasSection('print_panel')
            {{-- The sheet with its print panel beside it from lg, below it on smaller screens. --}}
            <main class="mx-auto grid max-w-[min(100%,90rem)] items-start gap-8 px-4 py-8 sm:px-6 sm:py-12 lg:grid-cols-[minmax(0,1fr)_18rem] xl:grid-cols-[minmax(0,1fr)_20rem] print:block print:max-w-none print:p-0">
                <div class="min-w-0">@yield('content')</div>
                <aside class="lg:sticky lg:top-24 print:hidden">@yield('print_panel')</aside>
            </main>
        @else
            <main class="px-4 py-8 sm:px-6 sm:py-12 print:p-0">
                @yield('content')
            </main>
        @endif

        <aside class="mx-auto max-w-2xl px-4 pb-12 text-sm text-brand-navy/70 sm:px-6 print:hidden">
            @yield('print_note')
        </aside>
    </body>
</html>
