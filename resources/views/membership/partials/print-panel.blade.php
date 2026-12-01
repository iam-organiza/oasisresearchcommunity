{{--
    Beside a print-ready page: the Print button, the settings to choose in the print window (as ticks, so
    they are seen before printing), and, when given, the public check link to copy for a CV or LinkedIn.
    $settings: list of strings; $checkUrl: string|null; $checkText: string|null; $extra: string|null (a closing line);
    $showCard: bool (the member card: a "Show the card" button first, printing second).
--}}
<div class="grid gap-6 rounded-card bg-brand-sheet p-6 ring-1 ring-brand-line">
    @if (! empty($showCard))
        <div>
            <h2 class="font-display text-heading03 font-black">Show it</h2>
            <p class="mt-1 text-caption01 text-brand-navy/75">Fills the screen with just the card, to show someone on your phone.</p>
            <button type="button" class="btn btn-ink mt-4 min-h-12 w-full" data-show-card>Show the card</button>
        </div>
    @endif

    <div @class(['border-t border-brand-line pt-6' => ! empty($showCard)])>
        <h2 class="font-display text-heading03 font-black">Print or save it</h2>
        <button type="button" onclick="window.print()" @class(['btn mt-4 min-h-12 w-full', 'btn-quiet' => ! empty($showCard), 'btn-ink' => empty($showCard)])>Print or save as PDF</button>
        <p class="mt-2 text-caption01 text-brand-navy/70 lg:hidden">Printing works best from a computer.</p>
    </div>

    <div>
        <p class="font-semibold">In the print window, choose</p>
        <ul class="mt-3 grid gap-2">
            @foreach ($settings as $setting)
                <li class="flex items-start gap-2.5">
                    <svg viewBox="0 0 24 24" class="mt-0.5 size-5 shrink-0 text-brand-crimson-strong" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                    <span>{!! $setting !!}</span>
                </li>
            @endforeach
        </ul>
        <p class="mt-3 text-caption01 text-brand-navy/70">To keep a copy, choose <strong>Save as PDF</strong> as the printer.</p>
    </div>

    @if (! empty($checkUrl))
        <div class="border-t border-brand-line pt-6">
            <p class="font-semibold">Your check link</p>
            <p class="mt-1 text-caption01 text-brand-navy/75">{{ $checkText ?? 'Anyone with it can see whether you are a current member today.' }}</p>
            <div class="mt-3 flex gap-2" data-copy>
                <label for="check-link" class="sr-only">Your check link</label>
                <input id="check-link" type="text" readonly value="{{ $checkUrl }}" onfocus="this.select()"
                    class="min-h-11 w-full min-w-0 rounded-control bg-brand-paper px-3 text-caption01 ring-1 ring-brand-line focus:ring-2 focus:ring-brand-navy focus:outline-none">
                <button type="button" class="btn btn-quiet min-h-11 shrink-0" data-copy-button>Copy</button>
            </div>
            <p class="mt-2 h-5 text-caption01 font-semibold text-brand-navy" role="status" data-copy-status></p>
        </div>
        <script>
            (() => {
                const box = document.querySelector('[data-copy]');
                const button = box?.querySelector('[data-copy-button]');
                const status = document.querySelector('[data-copy-status]');
                button?.addEventListener('click', async () => {
                    const input = box.querySelector('input');
                    try {
                        await navigator.clipboard.writeText(input.value);
                        status.textContent = 'Copied.';
                    } catch {
                        // Older or locked-down browsers: select it and try the old copy command, else ask for the keys.
                        input.select();
                        status.textContent = document.execCommand('copy') ? 'Copied.' : 'Press Ctrl+C (or Cmd+C) to copy it.';
                    }
                });
            })();
        </script>
    @endif

    @if (! empty($extra))
        <p class="border-t border-brand-line pt-6 text-caption01 text-brand-navy/75">{{ $extra }}</p>
    @endif
</div>
