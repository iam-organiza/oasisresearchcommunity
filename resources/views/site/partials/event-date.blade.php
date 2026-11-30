{{--
    An event's date as a calendar leaf: the month on a navy band, the day large below it.
    Expects $event. Optional: $small (for past events).
--}}
<div @class([
    'flex shrink-0 flex-col self-start overflow-hidden rounded-control text-center ring-1 ring-brand-line',
    'w-20' => empty($small),
    'w-16' => ! empty($small),
]) aria-hidden="true">
    <span @class([
        'bg-brand-navy font-semibold text-white',
        'py-1 text-caption01' => empty($small),
        'py-0.5 text-xs' => ! empty($small),
    ])>{{ $event->starts_at->format('M Y') }}</span>
    <span @class([
        'bg-brand-sheet font-display font-black leading-none tabular-nums',
        'py-3 text-4xl' => empty($small),
        'py-2 text-2xl' => ! empty($small),
    ])>{{ $event->starts_at->format('j') }}</span>
</div>
