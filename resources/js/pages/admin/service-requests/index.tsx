import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import Heading from '@/components/heading';
import { naira } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { index } from '@/routes/admin/service-requests';

type Row = {
    id: number;
    reference: string;
    service: string;
    summary: string;
    member: string;
    grade: string | null;
    number: string | null;
    sent: string;
    needed_by: string | null;
    due_in: number | null;
    status: string;
    status_label: string;
    quote: number | null;
    balance: number | null;
    paid_on: string | null;
    days: number | null;
    closed: string | null;
    note: string | null;
    url: string;
};

type Tab = 'to_quote' | 'quoted' | 'to_pay' | 'in_progress' | 'closed';

const TABS: {
    value: Tab;
    label: string;
    empty: string;
    waiting: string;
    middle: string;
}[] = [
    {
        value: 'to_quote',
        label: 'To quote',
        empty: 'No requests are waiting for a quote.',
        waiting: 'Waiting',
        middle: 'Needed by',
    },
    {
        value: 'quoted',
        label: 'Quoted',
        empty: 'No quotes are waiting for an answer.',
        waiting: 'With the member',
        middle: 'Quote',
    },
    {
        value: 'to_pay',
        label: 'To pay',
        empty: 'Nothing is waiting to be paid.',
        waiting: 'Unpaid for',
        middle: 'To pay',
    },
    {
        value: 'in_progress',
        label: 'In progress',
        empty: 'Nothing is in progress.',
        waiting: 'Working for',
        middle: 'Paid',
    },
    {
        value: 'closed',
        label: 'Closed',
        empty: 'Nothing closed yet.',
        waiting: 'Note',
        middle: 'Outcome',
    },
];

const plural = (count: number, one: string) =>
    `${count} ${count === 1 ? one : `${one}s`}`;

const daysText = (days: number) => (days === 0 ? 'today' : plural(days, 'day'));

function Chip({
    tone,
    children,
}: {
    tone: 'alert' | 'quiet' | 'solid';
    children: ReactNode;
}) {
    return (
        <span
            className={cn(
                'inline-flex w-fit rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap tabular-nums',
                tone === 'alert' && 'bg-brand-crimson-strong text-white',
                tone === 'quiet' && 'ring-1 ring-border ring-inset',
                tone === 'solid' &&
                    'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy',
            )}
        >
            {children}
        </span>
    );
}

function DueChip({ days, soon }: { days: number; soon: number }) {
    if (days > soon) {
        return null;
    }

    const text =
        days < 0
            ? `${plural(-days, 'day')} late`
            : days === 0
              ? 'Due today'
              : `Due in ${plural(days, 'day')}`;

    return <Chip tone="alert">{text}</Chip>;
}

/** The middle column: what matters at this step. */
function Middle({ row, show, soon }: { row: Row; show: Tab; soon: number }) {
    if (show === 'to_quote') {
        return row.needed_by ? (
            <span className="grid gap-1 text-sm">
                <span className="whitespace-nowrap">{row.needed_by}</span>
                {row.due_in !== null && (
                    <DueChip days={row.due_in} soon={soon} />
                )}
            </span>
        ) : (
            <span className="text-sm text-muted-foreground">No date</span>
        );
    }
    if (show === 'quoted') {
        return (
            <span className="font-semibold whitespace-nowrap">
                {naira(row.quote ?? 0)}
            </span>
        );
    }
    if (show === 'to_pay') {
        return (
            <span className="font-semibold whitespace-nowrap">
                {naira(row.balance ?? row.quote ?? 0)}
            </span>
        );
    }
    if (show === 'in_progress') {
        return (
            <span className="grid gap-1 text-sm">
                <span className="whitespace-nowrap">
                    {row.paid_on ?? 'No fee'}
                </span>
                {row.due_in !== null && (
                    <DueChip days={row.due_in} soon={soon} />
                )}
            </span>
        );
    }

    return (
        <span className="grid gap-1 text-sm">
            <Chip tone={row.status === 'completed' ? 'solid' : 'quiet'}>
                {row.status_label}
            </Chip>
            <span className="whitespace-nowrap text-muted-foreground">
                {row.closed}
            </span>
        </span>
    );
}

function Waiting({
    row,
    show,
    staleAfter,
}: {
    row: Row;
    show: Tab;
    staleAfter: number;
}) {
    if (show === 'closed') {
        return row.note ? (
            <span className="line-clamp-2 text-sm">{row.note}</span>
        ) : (
            <span className="text-sm text-muted-foreground">
                {row.status === 'withdrawn' ? 'Withdrawn by the member' : '—'}
            </span>
        );
    }
    if (row.days === null) {
        return null;
    }
    // Work takes as long as it takes; only the waiting steps are marked.
    const stale = show !== 'in_progress' && row.days > staleAfter;

    return (
        <Chip tone={stale ? 'alert' : 'quiet'}>
            {daysText(row.days)}
            {stale && <span className="sr-only">, overdue</span>}
        </Chip>
    );
}

function Th({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <th scope="col" className={cn('py-3 pr-4 font-semibold', className)}>
            {children}
        </th>
    );
}

export default function ServiceRequestsIndex({
    items,
    show,
    search: initialSearch,
    stale_after: staleAfter,
    due_soon: dueSoon,
    counts,
}: {
    items: {
        data: Row[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    show: Tab;
    search: string;
    stale_after: number;
    due_soon: number;
    counts: Record<Tab, number>;
}) {
    const tab = TABS.find((item) => item.value === show) ?? TABS[0];
    const rows = items.data;
    const [search, setSearch] = useState(initialSearch);
    const typed = useRef(false);

    const tabUrl = (value: Tab, term: string) =>
        index.url({
            query: {
                ...(value !== 'to_quote' ? { show: value } : {}),
                ...(term ? { search: term } : {}),
            },
        });

    const visit = (term: string) =>
        router.get(
            tabUrl(show, term),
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

    const empty = initialSearch
        ? `No requests in “${tab.label}” match “${initialSearch}”.`
        : tab.empty;

    const member = (row: Row) => (
        <span className="grid gap-0.5">
            <span className="font-semibold">{row.member}</span>
            <span className="text-sm text-muted-foreground">
                {[row.grade, row.number].filter(Boolean).join(', ')}
            </span>
        </span>
    );

    return (
        <>
            <Head title="Service requests" />
            <div className="@container w-full px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Service requests"
                    description={
                        show === 'closed'
                            ? 'Completed, declined and withdrawn requests, newest first.'
                            : 'Members asking for services at member rates, oldest first. Send each a quote; once they accept and pay, it is in progress until you mark it completed.'
                    }
                />

                <div className="rounded-card border border-border bg-background">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border p-4 md:px-6">
                        <nav
                            aria-label="Service requests"
                            className="flex flex-wrap gap-2"
                        >
                            {TABS.map((item) => {
                                const current = show === item.value;

                                return (
                                    <Link
                                        key={item.value}
                                        href={tabUrl(item.value, initialSearch)}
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
                                                    : item.value ===
                                                            'to_quote' &&
                                                        counts.to_quote > 0
                                                      ? 'bg-brand-crimson-strong text-white'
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
                            className="relative w-full @5xl:w-72"
                        >
                            <Search
                                aria-hidden
                                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <label htmlFor="search" className="sr-only">
                                Search by name, membership number or reference
                            </label>
                            <Input
                                id="search"
                                type="search"
                                placeholder="Name, number or SR-"
                                value={search}
                                onChange={(e) => {
                                    typed.current = true;
                                    setSearch(e.target.value);
                                }}
                                className="pl-9"
                            />
                        </form>
                    </div>

                    {show !== 'closed' && rows.length > 0 && (
                        <p className="border-b border-border px-4 py-3 text-sm text-muted-foreground md:px-6">
                            {show === 'in_progress'
                                ? `Days since it was paid. A needed-by date within ${dueSoon} days is marked.`
                                : `Days at this step; more than ${staleAfter} is marked.${show === 'to_quote' ? ` So is a needed-by date within ${dueSoon} days.` : ''}`}
                        </p>
                    )}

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
                                        <Th className="pl-6">Request</Th>
                                        <Th>Member</Th>
                                        <Th>{tab.middle}</Th>
                                        <Th className="pr-6">{tab.waiting}</Th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {rows.map((row) => (
                                        <tr
                                            key={row.id}
                                            className="relative align-top hover:bg-muted/60"
                                        >
                                            <td className="max-w-xl py-4 pr-4 pl-6">
                                                <Link
                                                    href={row.url}
                                                    className="font-semibold after:absolute after:inset-0 focus-visible:underline focus-visible:outline-none"
                                                >
                                                    {row.service}
                                                </Link>{' '}
                                                <span className="text-sm whitespace-nowrap text-muted-foreground">
                                                    {row.reference}
                                                </span>
                                                <span className="mt-0.5 line-clamp-1 block text-sm text-muted-foreground">
                                                    {row.summary}
                                                </span>
                                            </td>
                                            <td className="py-4 pr-4">
                                                {member(row)}
                                            </td>
                                            <td className="py-4 pr-4">
                                                <Middle
                                                    row={row}
                                                    show={show}
                                                    soon={dueSoon}
                                                />
                                            </td>
                                            <td className="max-w-xs py-4 pr-6">
                                                <Waiting
                                                    row={row}
                                                    show={show}
                                                    staleAfter={staleAfter}
                                                />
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
                                        className="relative grid gap-2 px-4 py-4 hover:bg-muted/60 md:px-6"
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <p className="min-w-0">
                                                <Link
                                                    href={row.url}
                                                    className="font-semibold after:absolute after:inset-0 focus-visible:underline focus-visible:outline-none"
                                                >
                                                    {row.service}
                                                </Link>{' '}
                                                <span className="text-sm whitespace-nowrap text-muted-foreground">
                                                    {row.reference}
                                                </span>
                                            </p>
                                            {show !== 'closed' && (
                                                <Waiting
                                                    row={row}
                                                    show={show}
                                                    staleAfter={staleAfter}
                                                />
                                            )}
                                        </div>
                                        <p className="line-clamp-2 text-sm text-muted-foreground">
                                            {row.summary}
                                        </p>
                                        <p className="text-sm">
                                            {row.member}
                                            <span className="text-muted-foreground">
                                                {row.grade && `, ${row.grade}`}
                                            </span>
                                        </p>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="text-sm text-muted-foreground">
                                                {tab.middle}
                                            </span>
                                            <Middle
                                                row={row}
                                                show={show}
                                                soon={dueSoon}
                                            />
                                        </div>
                                        {show === 'closed' && row.note && (
                                            <p className="text-sm">
                                                {row.note}
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}

                    {(items.prev_page_url || items.next_page_url) && (
                        <div className="flex justify-between gap-3 border-t border-border p-4 md:px-6">
                            {items.prev_page_url ? (
                                <Button asChild variant="outline">
                                    <Link href={items.prev_page_url}>
                                        Previous
                                    </Link>
                                </Button>
                            ) : (
                                <span />
                            )}
                            {items.next_page_url && (
                                <Button asChild variant="outline">
                                    <Link href={items.next_page_url}>Next</Link>
                                </Button>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

ServiceRequestsIndex.layout = {
    breadcrumbs: [{ title: 'Service requests', href: index() }],
};
