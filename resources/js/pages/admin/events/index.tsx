import { Head, Link } from '@inertiajs/react';
import { ChevronRight, Plus } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { create, index } from '@/routes/admin/events';

type Row = {
    id: number;
    title: string;
    kind: string;
    when: string;
    place: string;
    price: string;
    access: string;
    status: string;
    placed: number;
    capacity: number | null;
    edit_url: string;
    public_url: string | null;
};

type Tab = 'upcoming' | 'past' | 'drafts' | 'cancelled';

const TABS: { value: Tab; label: string; empty: string }[] = [
    {
        value: 'upcoming',
        label: 'Upcoming',
        empty: 'No published events are coming up.',
    },
    { value: 'past', label: 'Past', empty: 'No events have taken place yet.' },
    { value: 'drafts', label: 'Drafts', empty: 'No drafts.' },
    { value: 'cancelled', label: 'Cancelled', empty: 'No cancelled events.' },
];

export default function EventsIndex({
    events,
    show,
    counts,
}: {
    events: {
        data: Row[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    show: Tab;
    counts: Record<Tab, number>;
}) {
    const tab = TABS.find((item) => item.value === show) ?? TABS[0];

    return (
        <>
            <Head title="Events" />
            <div className="@container w-full px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Events"
                        description="Induction events, workshops and webinars. A new event starts as a draft; publishing puts it on the public Events page."
                    />
                    <Button asChild>
                        <Link href={create()}>
                            <Plus />
                            New event
                        </Link>
                    </Button>
                </div>

                <div className="rounded-card border border-border bg-background">
                    <nav
                        aria-label="Events"
                        className="flex flex-wrap gap-2 border-b border-border p-4 md:px-6"
                    >
                        {TABS.map((item) => {
                            const current = show === item.value;

                            return (
                                <Link
                                    key={item.value}
                                    href={index.url({
                                        query: { show: item.value },
                                    })}
                                    aria-current={current ? 'page' : undefined}
                                    className={cn(
                                        'flex h-9 items-center gap-2 rounded-full pr-1.5 pl-4 text-sm font-semibold transition-colors',
                                        'focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none',
                                        current
                                            ? 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy'
                                            : 'ring-1 ring-border ring-inset hover:bg-muted',
                                    )}
                                >
                                    {item.label}
                                    <span
                                        className={cn(
                                            'flex h-6 min-w-6 items-center justify-center rounded-full px-1.5 text-xs tabular-nums',
                                            current
                                                ? 'bg-white/20'
                                                : 'bg-muted',
                                        )}
                                    >
                                        {counts[item.value]}
                                    </span>
                                </Link>
                            );
                        })}
                    </nav>

                    {events.data.length === 0 ? (
                        <p className="p-10 text-center text-muted-foreground">
                            {tab.empty}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {events.data.map((row) => (
                                <li key={row.id}>
                                    <Link
                                        href={row.edit_url}
                                        className="flex items-center gap-4 px-4 py-4 hover:bg-muted/60 focus-visible:bg-muted/60 focus-visible:outline-none md:px-6"
                                    >
                                        <span className="grid min-w-0 flex-1 gap-0.5">
                                            <span className="font-semibold">
                                                {row.title}
                                            </span>
                                            <span className="text-sm text-muted-foreground">
                                                {row.kind}. {row.when}.{' '}
                                                {row.place}.
                                            </span>
                                            <span className="text-sm text-muted-foreground">
                                                {row.price}. {row.access}.
                                            </span>
                                            {row.status !== 'draft' && (
                                                <span className="text-sm font-semibold">
                                                    {row.placed}
                                                    {row.capacity !== null
                                                        ? ` of ${row.capacity}`
                                                        : ''}{' '}
                                                    {row.placed === 1 &&
                                                    row.capacity === null
                                                        ? 'place'
                                                        : 'places'}{' '}
                                                    confirmed
                                                </span>
                                            )}
                                        </span>
                                        <ChevronRight
                                            className="size-4 shrink-0 text-muted-foreground"
                                            aria-hidden
                                        />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}

                    {(events.prev_page_url || events.next_page_url) && (
                        <div className="flex justify-between gap-3 border-t border-border p-4 md:px-6">
                            {events.prev_page_url ? (
                                <Button asChild variant="outline">
                                    <Link href={events.prev_page_url}>
                                        Previous
                                    </Link>
                                </Button>
                            ) : (
                                <span />
                            )}
                            {events.next_page_url && (
                                <Button asChild variant="outline">
                                    <Link href={events.next_page_url}>
                                        Next
                                    </Link>
                                </Button>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

EventsIndex.layout = {
    breadcrumbs: [{ title: 'Events', href: index() }],
};
