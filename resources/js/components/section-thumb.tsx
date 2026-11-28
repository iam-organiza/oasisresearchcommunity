import { cn } from '@/lib/utils';

/**
 * A small drawing of one section of a public page, in the site's own
 * colours, so the editing screen and the page read as the same thing:
 * the four coloured service tiles, the navy and white halves of
 * Membership, the crimson Join Us band. Decorative; the label says what it is.
 */
export function SectionThumb({
    sectionKey,
    className,
}: {
    sectionKey: string;
    className?: string;
}) {
    return (
        <span
            aria-hidden
            className={cn(
                'relative block overflow-hidden rounded-md bg-brand-sheet ring-1 ring-brand-line',
                className,
            )}
        >
            {drawing(sectionKey)}
        </span>
    );
}

/** A line of text, as a bar. */
const Bar = ({ className }: { className: string }) => (
    <span className={cn('block rounded-full', className)} />
);

function drawing(key: string) {
    switch (key) {
        // The name, tagline and opening beside the OASIS fan.
        case 'home.hero':
            return (
                <span className="absolute inset-0 flex items-center gap-[8%] px-[8%]">
                    <span className="grid flex-1 gap-[3px]">
                        <Bar className="h-[5px] w-full bg-brand-navy" />
                        <Bar className="h-[3px] w-2/3 bg-brand-navy/70" />
                        <Bar className="mt-[2px] h-[2px] w-full bg-brand-line" />
                        <Bar className="h-[2px] w-4/5 bg-brand-line" />
                    </span>
                    <span className="relative aspect-square w-[26%]">
                        <span className="absolute inset-0 rounded-full border-[3px] border-brand-navy" />
                        <span className="absolute top-[12%] left-[-8%] h-[38%] w-[70%] -rotate-[28deg] rounded-[2px] bg-brand-crimson" />
                    </span>
                </span>
            );
        // The four services, each on its own colour.
        case 'home.services':
            return (
                <span className="absolute inset-0 grid grid-cols-4 gap-[4%] bg-brand-paper p-[7%]">
                    <span className="rounded-[2px] bg-brand-sheet ring-1 ring-brand-line" />
                    <span className="rounded-[2px] bg-brand-navy" />
                    <span className="rounded-[2px] bg-brand-crimson-strong" />
                    <span className="rounded-[2px] bg-brand-desk" />
                </span>
            );
        // Membership: the benefits are the navy half.
        case 'home.benefits':
            return (
                <span className="absolute inset-0 grid grid-cols-2">
                    <span className="grid content-center gap-[4px] bg-brand-navy px-[14%]">
                        {[0, 1, 2].map((i) => (
                            <Bar
                                key={i}
                                className="h-[2px] w-full bg-brand-crimson"
                            />
                        ))}
                    </span>
                    <span className="grid content-center gap-[4px] px-[14%] opacity-35">
                        {[0, 1, 2, 3].map((i) => (
                            <Bar
                                key={i}
                                className="h-[2px] w-full bg-brand-line"
                            />
                        ))}
                    </span>
                </span>
            );
        // Membership: the categories are the white half.
        case 'home.categories':
            return (
                <span className="absolute inset-0 grid grid-cols-2">
                    <span className="bg-brand-navy opacity-25" />
                    <span className="grid content-center gap-[4px] px-[14%]">
                        {[0, 1, 2].map((i) => (
                            <Bar
                                key={i}
                                className="h-[3px] w-full bg-brand-navy/70"
                            />
                        ))}
                        <Bar className="h-[3px] w-3/4 bg-brand-crimson-strong" />
                    </span>
                </span>
            );
        // The crimson Join Us band.
        case 'home.join':
            return (
                <span className="absolute inset-0 grid content-center gap-[5px] bg-brand-crimson-strong px-[8%]">
                    <Bar className="h-[5px] w-4/5 bg-white" />
                    <Bar className="h-[4px] w-1/4 bg-white/80" />
                </span>
            );
        // About Us: the core values set very large.
        case 'home.about':
            return (
                <span className="absolute inset-0 grid content-center gap-[5px] px-[8%]">
                    <Bar className="h-[2px] w-full bg-brand-navy" />
                    <span className="flex justify-between gap-[6%]">
                        {[0, 1, 2].map((i) => (
                            <Bar
                                key={i}
                                className="h-[6px] flex-1 bg-brand-navy"
                            />
                        ))}
                    </span>
                    <Bar className="h-[2px] w-full bg-brand-navy" />
                    <Bar className="h-[2px] w-2/3 bg-brand-line" />
                </span>
            );
        // The Knowledge Base heading beside its search box.
        case 'knowledge-base.intro':
            return (
                <span className="absolute inset-0 flex items-center gap-[8%] bg-brand-paper px-[8%]">
                    <span className="grid flex-1 gap-[3px]">
                        <Bar className="h-[5px] w-full bg-brand-navy" />
                        <Bar className="h-[2px] w-4/5 bg-brand-line" />
                    </span>
                    <span className="h-[30%] w-[36%] rounded-[3px] bg-brand-sheet ring-1 ring-brand-line" />
                </span>
            );
        // Contact & social: the address card laid over the map.
        case 'contact':
            return (
                <span className="absolute inset-0 bg-brand-desk">
                    <span className="absolute inset-x-[30%] top-0 h-full w-[6%] rotate-12 bg-brand-sheet/70" />
                    <span className="absolute inset-y-[45%] left-0 h-[8%] w-full bg-brand-sheet/70" />
                    <span className="absolute top-[18%] right-[8%] bottom-[18%] grid w-[46%] content-center gap-[3px] rounded-[2px] bg-brand-sheet px-[6%] shadow-sm">
                        <span className="block h-[3px] w-3/4 rounded-full bg-brand-navy" />
                        <span className="block h-[2px] w-full rounded-full bg-brand-line" />
                        <span className="block h-[2px] w-2/3 rounded-full bg-brand-line" />
                    </span>
                </span>
            );
        // A legal page: its contents beside the text.
        case 'legal.terms':
        case 'legal.privacy':
            return (
                <span className="absolute inset-0 flex gap-[8%] px-[8%] py-[10%]">
                    <span className="grid w-1/4 content-start gap-[3px]">
                        {[0, 1, 2, 3].map((i) => (
                            <Bar
                                key={i}
                                className={cn(
                                    'h-[2px] w-full',
                                    i === 0
                                        ? 'bg-brand-crimson'
                                        : 'bg-brand-line',
                                )}
                            />
                        ))}
                    </span>
                    <span className="grid flex-1 content-start gap-[3px]">
                        <Bar className="h-[3px] w-1/2 bg-brand-navy" />
                        {[0, 1, 2, 3].map((i) => (
                            <Bar
                                key={i}
                                className="h-[2px] w-full bg-brand-line"
                            />
                        ))}
                    </span>
                </span>
            );
        default:
            // A page in search results: the address, a blue title and a line of description.
            if (key.endsWith('.search')) {
                return (
                    <span className="absolute inset-0 grid content-center gap-[4px] bg-background px-[8%]">
                        <Bar className="h-[2px] w-1/3 bg-muted-foreground/40" />
                        <Bar className="h-[4px] w-3/4 bg-blue-700 dark:bg-blue-400" />
                        <Bar className="h-[2px] w-full bg-muted-foreground/30" />
                    </span>
                );
            }

            return (
                <span className="absolute inset-0 grid content-center gap-[4px] px-[8%]">
                    <Bar className="h-[3px] w-1/2 bg-brand-navy" />
                    <Bar className="h-[2px] w-full bg-brand-line" />
                </span>
            );
    }
}
