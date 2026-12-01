import { Head, Link, router } from '@inertiajs/react';
import { ChevronRight, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { naira } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { index } from '@/routes/admin/upgrade-requests';

type Row = {
    id: number;
    name: string;
    number: string | null;
    chapter: string | null;
    from: string;
    to: string;
    skips: boolean;
    status: 'pending' | 'approved' | 'declined' | 'withdrawn';
    status_label: string;
    approved: string | null;
    sent: string;
    days: number;
    decided: string | null;
    decider: string | null;
    fee: { amount: number; status: string } | null;
    files: number;
    publications: number | null;
    cpd_hours: number | null;
    url: string;
};

type Tab = 'waiting' | 'done';

const TABS: { value: Tab; label: string }[] = [
    { value: 'waiting', label: 'Waiting' },
    { value: 'done', label: 'Dealt with' },
];

const plural = (count: number, one: string, many = `${one}s`) =>
    `${count.toLocaleString('en-NG')} ${count === 1 ? one : many}`;

const waitingText = (days: number) =>
    days === 0 ? 'Today' : plural(days, 'day');

/** What a waiting request brings: files sent, publications and CPD on record. */
const brings = (row: Row) =>
    [
        row.files > 0 ? plural(row.files, 'file') : 'No files',
        row.publications !== null &&
            (row.publications > 0
                ? plural(row.publications, 'publication')
                : 'No publications'),
        row.cpd_hours !== null &&
            (row.cpd_hours > 0
                ? `${row.cpd_hours.toLocaleString('en-NG')} CPD hours`
                : 'No CPD'),
    ].filter(Boolean) as string[];

function GradeStep({ row }: { row: Row }) {
    return (
        <span className="grid gap-1">
            <span>
                {row.from} <span aria-hidden>&rarr;</span>
                <span className="sr-only"> to </span>{' '}
                <span className="font-semibold">{row.to}</span>
            </span>
            {row.skips && (
                <span className="w-fit rounded-full bg-brand-paper px-2 py-0.5 text-xs font-semibold ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10">
                    Skips a grade
                </span>
            )}
        </span>
    );
}

function WaitingChip({ days, stale }: { days: number; stale: boolean }) {
    return (
        <span
            className={cn(
                'inline-flex w-fit rounded-full px-2.5 py-0.5 text-sm font-semibold tabular-nums',
                stale
                    ? 'bg-brand-crimson-strong text-white'
                    : 'ring-1 ring-border ring-inset',
            )}
        >
            {waitingText(days)}
            {stale && <span className="sr-only">, overdue</span>}
        </span>
    );
}

function Outcome({ row }: { row: Row }) {
    const label =
        row.status === 'approved' && row.approved && row.approved !== row.to
            ? `Approved as ${row.approved}`
            : row.status_label;

    return (
        <span
            className={cn(
                'inline-flex w-fit rounded-full px-2.5 py-0.5 text-xs font-semibold',
                row.status === 'approved'
                    ? 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy'
                    : row.status === 'declined'
                      ? 'bg-muted text-foreground'
                      : 'text-muted-foreground ring-1 ring-border ring-inset',
            )}
        >
            {label}
        </span>
    );
}

function FeeLine({ row }: { row: Row }) {
    if (row.status !== 'approved' || !row.fee) {
        return <span className="text-muted-foreground">&ndash;</span>;
    }

    return (
        <span className="grid gap-0.5">
            <span className="tabular-nums">{naira(row.fee.amount)}</span>
            <span
                className={cn(
                    'text-sm',
                    row.fee.status === 'Paid' || row.fee.status === 'Waived'
                        ? 'text-muted-foreground'
                        : 'font-semibold',
                )}
            >
                {row.fee.status}
            </span>
        </span>
    );
}

function MemberCell({ row }: { row: Row }) {
    return (
        <span className="grid gap-0.5">
            <span className="font-semibold">{row.name}</span>
            <span className="text-sm text-muted-foreground">
                {[row.number, row.chapter].filter(Boolean).join(', ')}
            </span>
        </span>
    );
}

export default function UpgradeRequestsIndex({
    requests,
    show,
    search: initialSearch,
    stale_after: staleAfter,
    counts,
}: {
    requests: {
        data: Row[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    show: Tab;
    search: string;
    stale_after: number;
    counts: Record<Tab, number>;
}) {
    const [search, setSearch] = useState(initialSearch);
    const typed = useRef(false);
    const visit = (query: { show?: Tab; search?: string }) =>
        router.get(
            index.url({
                query: Object.fromEntries(
                    Object.entries({ show, search: initialSearch, ...query })
                        .filter(([, value]) => value !== '')
                        .filter(
                            ([key, value]) =>
                                !(key === 'show' && value === 'waiting'),
                        ),
                ),
            }),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );

    // Search as you type, once the typing pauses.
    useEffect(() => {
        if (!typed.current || search.trim() === initialSearch) {
            return;
        }

        const timer = window.setTimeout(
            () => visit({ search: search.trim() }),
            350,
        );

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const onSearch = (event: FormEvent) => {
        event.preventDefault();
        visit({ search: search.trim() });
    };

    const waiting = show === 'waiting';
    const rows = requests.data;
    const empty = initialSearch
        ? `No ${waiting ? 'waiting' : 'answered'} requests match “${initialSearch}”.`
        : waiting
          ? 'No requests are waiting.'
          : 'No requests have been dealt with yet.';

    return (
        <>
            <Head title="Upgrade requests" />
            <div className="@container w-full px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Upgrade requests"
                    description={
                        waiting
                            ? 'Members asking to move up a grade, oldest first.'
                            : 'Answered and withdrawn requests, newest first.'
                    }
                />

                <div className="rounded-card border border-border bg-background">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border p-4 md:px-6">
                        <nav aria-label="Requests" className="flex gap-2">
                            {TABS.map((tab) => {
                                const current = show === tab.value;

                                return (
                                    <Link
                                        key={tab.value}
                                        href={index.url({
                                            query: {
                                                ...(tab.value === 'done'
                                                    ? { show: 'done' }
                                                    : {}),
                                                ...(initialSearch
                                                    ? { search: initialSearch }
                                                    : {}),
                                            },
                                        })}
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
                                        {tab.label}
                                        <span
                                            className={cn(
                                                'flex h-6 min-w-6 items-center justify-center rounded-full px-1.5 text-xs tabular-nums',
                                                current
                                                    ? 'bg-white/20'
                                                    : tab.value === 'waiting' &&
                                                        counts.waiting > 0
                                                      ? 'bg-brand-crimson-strong text-white'
                                                      : 'bg-muted',
                                            )}
                                        >
                                            {counts[tab.value]}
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
                                Search by name or membership number
                            </label>
                            <Input
                                id="search"
                                type="search"
                                placeholder="Name or membership number"
                                value={search}
                                onChange={(e) => {
                                    typed.current = true;
                                    setSearch(e.target.value);
                                }}
                                className="pl-9"
                            />
                        </form>
                    </div>

                    {waiting && rows.length > 0 && (
                        <p className="border-b border-border px-4 py-3 text-sm text-muted-foreground md:px-6">
                            Approving offers the upgrade at the usual price;
                            declining needs a reason, which the member sees.
                            Requests waiting more than {staleAfter} days are
                            marked.
                        </p>
                    )}

                    {rows.length === 0 ? (
                        <p className="p-10 text-center text-muted-foreground">
                            {empty}
                        </p>
                    ) : (
                        <>
                            {/* Wide screens: a table. */}
                            <table className="hidden w-full text-left @3xl:table">
                                <thead className="border-b border-border text-sm text-muted-foreground">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="py-3 pr-4 pl-6 font-semibold"
                                        >
                                            Member
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 font-semibold"
                                        >
                                            Grade
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 font-semibold"
                                        >
                                            {waiting ? 'Brings' : 'Outcome'}
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 font-semibold"
                                        >
                                            {waiting ? 'Waiting' : 'Fee'}
                                        </th>
                                        <th scope="col" className="w-12 pr-6">
                                            <span className="sr-only">
                                                Open
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {rows.map((row) => (
                                        <tr
                                            key={row.id}
                                            className="relative align-top hover:bg-muted/60 has-[a:focus-visible]:bg-muted/60"
                                        >
                                            <td className="py-4 pr-4 pl-6">
                                                <MemberCell row={row} />
                                            </td>
                                            <td className="px-4 py-4">
                                                <GradeStep row={row} />
                                            </td>
                                            <td className="px-4 py-4 text-sm">
                                                {waiting ? (
                                                    <span className="grid gap-0.5">
                                                        {brings(row).map(
                                                            (line) => (
                                                                <span
                                                                    key={line}
                                                                >
                                                                    {line}
                                                                </span>
                                                            ),
                                                        )}
                                                    </span>
                                                ) : (
                                                    <span className="grid gap-1">
                                                        <Outcome row={row} />
                                                        <span className="text-muted-foreground">
                                                            {row.decided}
                                                            {row.decider &&
                                                                ` by ${row.decider}`}
                                                        </span>
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-4">
                                                {waiting ? (
                                                    <span className="grid gap-1">
                                                        <WaitingChip
                                                            days={row.days}
                                                            stale={
                                                                row.days >
                                                                staleAfter
                                                            }
                                                        />
                                                        <span className="text-sm text-muted-foreground">
                                                            Sent {row.sent}
                                                        </span>
                                                    </span>
                                                ) : (
                                                    <FeeLine row={row} />
                                                )}
                                            </td>
                                            <td className="py-4 pr-6 text-right">
                                                {/* The whole row opens the request. */}
                                                <Link
                                                    href={row.url}
                                                    className="inline-flex outline-none after:absolute after:inset-0"
                                                >
                                                    <ChevronRight
                                                        className="size-4 text-muted-foreground"
                                                        aria-hidden
                                                    />
                                                    <span className="sr-only">
                                                        Open {row.name}&rsquo;s
                                                        request
                                                    </span>
                                                </Link>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>

                            {/* Narrow screens: cards. */}
                            <ul className="divide-y divide-border @3xl:hidden">
                                {rows.map((row) => (
                                    <li key={row.id}>
                                        <Link
                                            href={row.url}
                                            className="grid gap-2 px-4 py-4 hover:bg-muted/60 focus-visible:bg-muted/60 focus-visible:outline-none"
                                        >
                                            <span className="flex items-start justify-between gap-3">
                                                <MemberCell row={row} />
                                                {waiting ? (
                                                    <WaitingChip
                                                        days={row.days}
                                                        stale={
                                                            row.days >
                                                            staleAfter
                                                        }
                                                    />
                                                ) : (
                                                    <Outcome row={row} />
                                                )}
                                            </span>
                                            <span className="text-sm">
                                                <GradeStep row={row} />
                                            </span>
                                            <span className="text-sm text-muted-foreground">
                                                {waiting
                                                    ? brings(row).join(', ')
                                                    : [
                                                          [
                                                              row.decided,
                                                              row.decider &&
                                                                  `by ${row.decider}`,
                                                          ]
                                                              .filter(Boolean)
                                                              .join(' '),
                                                          row.status ===
                                                              'approved' &&
                                                              row.fee &&
                                                              `${naira(row.fee.amount)}, ${row.fee.status.toLowerCase()}`,
                                                      ]
                                                          .filter(Boolean)
                                                          .join('. ')}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}

                    {(requests.prev_page_url || requests.next_page_url) && (
                        <div className="flex justify-between gap-3 border-t border-border p-4 md:px-6">
                            {requests.prev_page_url ? (
                                <Button asChild variant="outline">
                                    <Link href={requests.prev_page_url}>
                                        Previous
                                    </Link>
                                </Button>
                            ) : (
                                <span />
                            )}
                            {requests.next_page_url && (
                                <Button asChild variant="outline">
                                    <Link href={requests.next_page_url}>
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

UpgradeRequestsIndex.layout = {
    breadcrumbs: [{ title: 'Upgrade requests', href: index() }],
};
