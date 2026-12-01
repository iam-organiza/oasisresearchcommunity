import { Head, Link, router } from '@inertiajs/react';
import { ExternalLink, Plus, Search, Users } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { create, index } from '@/routes/admin/events';

type Row = {
    id: number;
    title: string;
    kind: string;
    date: string;
    when: string;
    days: number;
    place: string;
    format: string;
    price: string;
    access: string;
    members_only: boolean;
    status: 'draft' | 'published' | 'cancelled';
    placed: number;
    awaiting: number;
    attended: number;
    capacity: number | null;
    edit_url: string;
    registrations_url: string;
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

/** A draft this close to its start date gets a warning. */
const DRAFT_WARNING_DAYS = 14;

const plural = (count: number, one: string, many = `${one}s`) =>
    `${count.toLocaleString('en-NG')} ${count === 1 ? one : many}`;

const soon = (days: number) =>
    days === 0
        ? 'today'
        : days === 1
          ? 'tomorrow'
          : days > 1
            ? `in ${days} days`
            : days === -1
              ? 'yesterday'
              : `${-days} days ago`;

function Flag({
    tone = 'alert',
    children,
}: {
    tone?: 'alert' | 'quiet';
    children: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex w-fit rounded-full px-2 py-0.5 text-xs font-semibold',
                tone === 'alert'
                    ? 'bg-brand-crimson-strong text-white'
                    : 'bg-brand-paper ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10',
            )}
        >
            {children}
        </span>
    );
}

function EventCell({ row }: { row: Row }) {
    const draftSoon =
        row.status === 'draft' &&
        row.days >= 0 &&
        row.days <= DRAFT_WARNING_DAYS;

    return (
        <span className="grid gap-1">
            <span className="font-semibold">{row.title}</span>
            <span className="text-sm text-muted-foreground">
                {row.kind}. {row.date}
                {row.status !== 'cancelled' && `, ${soon(row.days)}`}
            </span>
            {(draftSoon || row.members_only) && (
                <span className="flex flex-wrap gap-1.5">
                    {draftSoon && (
                        <Flag>{`Starts ${soon(row.days)}, not published`}</Flag>
                    )}
                    {row.members_only && <Flag tone="quiet">Members only</Flag>}
                </span>
            )}
        </span>
    );
}

/** Confirmed, waiting to pay and free places as one bar, with the figures under it. */
function SignUps({ row }: { row: Row }) {
    const total = row.placed + row.awaiting;
    const full = row.capacity !== null && row.placed >= row.capacity;
    const nearly =
        row.capacity !== null && !full && row.placed >= row.capacity * 0.9;
    const left =
        row.capacity !== null ? Math.max(0, row.capacity - row.placed) : null;
    const share = (count: number) =>
        row.capacity ? `${Math.min(100, (count / row.capacity) * 100)}%` : '0%';

    if (row.status === 'draft') {
        return (
            <span className="text-sm text-muted-foreground">
                {row.capacity !== null
                    ? `${plural(row.capacity, 'place')}, opens when published`
                    : 'Opens when published'}
            </span>
        );
    }

    return (
        <span className="grid gap-1.5">
            {row.capacity !== null && (
                <span
                    aria-hidden
                    className="flex h-2 w-full max-w-56 overflow-hidden rounded-full bg-muted"
                >
                    <span
                        className="bg-brand-navy dark:bg-brand-on-dark"
                        style={{ width: share(row.placed) }}
                    />
                    <span
                        className="bg-brand-navy/35 dark:bg-brand-on-dark/40"
                        style={{ width: share(row.awaiting) }}
                    />
                </span>
            )}
            <span className="text-sm">
                <span className="font-semibold">
                    {row.placed} confirmed
                    {row.capacity !== null && ` of ${row.capacity}`}
                </span>
                {row.awaiting > 0 && (
                    <span className="text-muted-foreground">
                        , {row.awaiting} waiting to pay
                    </span>
                )}
                {total === 0 && (
                    <span className="text-muted-foreground">, no sign-ups</span>
                )}
            </span>
            {row.status === 'published' &&
                row.days >= 0 &&
                (full ? (
                    <Flag>Full</Flag>
                ) : nearly ? (
                    <Flag>{`Nearly full, ${plural(left ?? 0, 'place')} left`}</Flag>
                ) : null)}
        </span>
    );
}

function Attendance({ row }: { row: Row }) {
    if (row.placed === 0) {
        return (
            <span className="text-sm text-muted-foreground">
                No confirmed places
            </span>
        );
    }

    return (
        <span className="grid gap-1">
            <span className="text-sm font-semibold">
                {row.attended} of {row.placed} attended
            </span>
            {row.attended === 0 && <Flag>Attendance not marked</Flag>}
        </span>
    );
}

function Actions({ row }: { row: Row }) {
    return (
        <span className="flex flex-wrap gap-2">
            {row.status !== 'draft' && (
                <Button asChild size="sm" variant="outline">
                    <Link href={row.registrations_url}>
                        <Users />
                        Registrations
                    </Link>
                </Button>
            )}
            <Button asChild size="sm" variant="outline">
                <Link href={row.edit_url}>Edit</Link>
            </Button>
            {row.public_url && (
                <Button asChild size="sm" variant="ghost">
                    {/* The public page is not part of the staff app, so a plain link. */}
                    <a
                        href={row.public_url}
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        View
                        <ExternalLink />
                        <span className="sr-only">
                            {' '}
                            {row.title} on the site (opens in a new tab)
                        </span>
                    </a>
                </Button>
            )}
        </span>
    );
}

export default function EventsIndex({
    events,
    show,
    search: initialSearch,
    counts,
}: {
    events: {
        data: Row[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    show: Tab;
    search: string;
    counts: Record<Tab, number>;
}) {
    const tab = TABS.find((item) => item.value === show) ?? TABS[0];
    const [search, setSearch] = useState(initialSearch);
    const typed = useRef(false);
    const address = (query: { show?: Tab; search?: string }) => {
        const next = { show, search: initialSearch, ...query };

        return index.url({
            query: {
                ...(next.show !== 'upcoming' ? { show: next.show } : {}),
                ...(next.search ? { search: next.search } : {}),
            },
        });
    };
    const visit = (value: string) =>
        router.get(
            address({ search: value }),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );

    // Search as you type, once the typing pauses.
    useEffect(() => {
        if (!typed.current || search.trim() === initialSearch) {
            return;
        }

        const timer = window.setTimeout(() => visit(search.trim()), 350);

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const onSearch = (event: FormEvent) => {
        event.preventDefault();
        visit(search.trim());
    };

    const rows = events.data;
    const past = show === 'past';
    const empty = initialSearch
        ? `No ${tab.label.toLowerCase()} events match “${initialSearch}”.`
        : tab.empty;

    return (
        <>
            <Head title="Events" />
            <div className="@container w-full px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0 flex-1">
                        <Heading
                            title="Events"
                            description="Workshops, webinars, forums and the conference. New events start as drafts; publishing puts them on the public Events page."
                        />
                    </div>
                    <Button asChild>
                        <Link href={create()}>
                            <Plus />
                            New event
                        </Link>
                    </Button>
                </div>

                <div className="rounded-card border border-border bg-background">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border p-4 md:px-6">
                        <nav
                            aria-label="Events"
                            className="flex flex-wrap gap-2"
                        >
                            {TABS.map((item) => {
                                const current = show === item.value;

                                return (
                                    <Link
                                        key={item.value}
                                        href={address({ show: item.value })}
                                        aria-current={
                                            current ? 'page' : undefined
                                        }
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
                        <form
                            onSubmit={onSearch}
                            role="search"
                            className="relative w-full @2xl:w-72"
                        >
                            <Search
                                aria-hidden
                                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <label htmlFor="search" className="sr-only">
                                Search events by title
                            </label>
                            <Input
                                id="search"
                                type="search"
                                placeholder="Search by title"
                                value={search}
                                onChange={(e) => {
                                    typed.current = true;
                                    setSearch(e.target.value);
                                }}
                                className="pl-9"
                            />
                        </form>
                    </div>

                    {rows.length === 0 ? (
                        <p className="p-10 text-center text-muted-foreground">
                            {empty}
                        </p>
                    ) : (
                        <>
                            {/* Wide screens: a table. */}
                            <table className="hidden w-full text-left @4xl:table">
                                <thead className="border-b border-border text-sm text-muted-foreground">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="py-3 pr-4 pl-6 font-semibold"
                                        >
                                            Event
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 font-semibold"
                                        >
                                            Place
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 font-semibold"
                                        >
                                            {past ? 'Attendance' : 'Sign-ups'}
                                        </th>
                                        <th
                                            scope="col"
                                            className="py-3 pr-6 pl-4 font-semibold"
                                        >
                                            <span className="sr-only">
                                                Actions
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {rows.map((row) => (
                                        <tr key={row.id} className="align-top">
                                            <td className="py-4 pr-4 pl-6">
                                                <EventCell row={row} />
                                            </td>
                                            <td className="px-4 py-4">
                                                <span className="grid gap-0.5">
                                                    <span>{row.place}</span>
                                                    {row.place !==
                                                        row.format && (
                                                        <span className="text-sm text-muted-foreground">
                                                            {row.format}
                                                        </span>
                                                    )}
                                                </span>
                                            </td>
                                            <td className="w-72 px-4 py-4">
                                                {past ? (
                                                    <Attendance row={row} />
                                                ) : (
                                                    <SignUps row={row} />
                                                )}
                                            </td>
                                            <td className="py-4 pr-6 pl-4 [&>span]:flex-nowrap">
                                                <Actions row={row} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>

                            {/* Narrow screens: cards. */}
                            <ul className="divide-y divide-border @4xl:hidden">
                                {rows.map((row) => (
                                    <li
                                        key={row.id}
                                        className="grid gap-3 px-4 py-4 md:px-6"
                                    >
                                        <EventCell row={row} />
                                        <span className="text-sm text-muted-foreground">
                                            {row.place === row.format
                                                ? row.place
                                                : `${row.place}, ${row.format.toLowerCase()}`}
                                        </span>
                                        {past ? (
                                            <Attendance row={row} />
                                        ) : (
                                            <SignUps row={row} />
                                        )}
                                        <Actions row={row} />
                                    </li>
                                ))}
                            </ul>
                        </>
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
