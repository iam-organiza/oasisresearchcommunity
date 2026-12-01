import { Head, Link, router } from '@inertiajs/react';
import { ChevronRight, ExternalLink, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { index } from '@/routes/admin/member-posts';

type Row = {
    id: number;
    title: string;
    writer: string;
    grade: string | null;
    first: boolean;
    words: number;
    minutes: number;
    days: number | null;
    sent: string | null;
    decided: string | null;
    decided_days: number | null;
    decider: string | null;
    note: string | null;
    public_url: string | null;
    url: string;
};

type Tab = 'waiting' | 'changes' | 'published' | 'declined';

const TABS: { value: Tab; label: string; empty: string; when: string }[] = [
    {
        value: 'waiting',
        label: 'To review',
        empty: 'No member posts are waiting for you.',
        when: 'Waiting',
    },
    {
        value: 'changes',
        label: 'Changes asked for',
        empty: 'No posts are back with their writers.',
        when: 'Asked',
    },
    {
        value: 'published',
        label: 'Published',
        empty: 'No member posts published yet.',
        when: 'Published',
    },
    {
        value: 'declined',
        label: 'Declined',
        empty: 'None declined.',
        when: 'Declined',
    },
];

const daysText = (days: number) =>
    days === 0 ? 'today' : `${days} ${days === 1 ? 'day' : 'days'}`;

const agoText = (days: number) =>
    days === 0 ? 'today' : `${daysText(days)} ago`;

function WaitingChip({ days, stale }: { days: number; stale: boolean }) {
    return (
        <span
            className={cn(
                'inline-flex w-fit rounded-full px-2.5 py-0.5 text-sm font-semibold whitespace-nowrap tabular-nums',
                stale
                    ? 'bg-brand-crimson-strong text-white'
                    : 'ring-1 ring-border ring-inset',
            )}
        >
            {daysText(days)}
            {stale && <span className="sr-only">, overdue</span>}
        </span>
    );
}

function Writer({ row }: { row: Row }) {
    return (
        <span className="grid gap-1">
            <span className="font-semibold">{row.writer}</span>
            <span className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                {row.grade ?? 'No grade'}
                {row.first && (
                    <span className="rounded-full bg-brand-paper px-2 py-0.5 text-xs font-semibold text-foreground ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10">
                        First post
                    </span>
                )}
            </span>
        </span>
    );
}

/** What happened, for the three answered tabs. */
function Decision({ row, show }: { row: Row; show: Tab }) {
    return (
        <span className="grid gap-0.5 text-sm">
            <span className="font-semibold whitespace-nowrap">
                {row.decided ?? 'Not recorded'}
            </span>
            {row.decided_days !== null && (
                <span className="text-muted-foreground">
                    {agoText(row.decided_days)}
                    {row.decider && show !== 'published'
                        ? `, ${row.decider}`
                        : ''}
                </span>
            )}
        </span>
    );
}

function Note({ row, show }: { row: Row; show: Tab }) {
    if (show === 'published') {
        return row.public_url ? (
            <a
                href={row.public_url}
                className="relative z-10 inline-flex items-center gap-1 text-sm font-semibold underline underline-offset-4"
            >
                Read it on the site
                <ExternalLink className="size-3.5" aria-hidden />
            </a>
        ) : (
            <span className="text-sm text-muted-foreground">
                Not live on the site
            </span>
        );
    }

    return row.note ? (
        <span className="line-clamp-2 text-sm whitespace-pre-line">
            {row.note}
        </span>
    ) : (
        <span className="text-sm text-muted-foreground">No note</span>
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

export default function MemberPostsIndex({
    posts,
    show,
    search: initialSearch,
    stale_after: staleAfter,
    counts,
}: {
    posts: {
        data: Row[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    show: Tab;
    search: string;
    stale_after: number;
    counts: Record<Tab, number>;
}) {
    const tab = TABS.find((item) => item.value === show) ?? TABS[0];
    const waiting = show === 'waiting';
    const rows = posts.data;
    const [search, setSearch] = useState(initialSearch);
    const typed = useRef(false);

    const tabUrl = (value: Tab, term: string) =>
        index.url({
            query: {
                ...(value !== 'waiting' ? { show: value } : {}),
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

    const stale = (row: Row) =>
        waiting && row.days !== null && row.days > staleAfter;

    const empty = initialSearch
        ? `No posts in “${tab.label}” match “${initialSearch}”.`
        : tab.empty;

    return (
        <>
            <Head title="Member posts" />
            <div className="@container w-full px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Member posts"
                    description={
                        waiting
                            ? 'Posts members sent for the Knowledge Base, oldest first. Read each one, then publish it, ask for changes or decline it. The member is emailed every time.'
                            : 'Posts the editors have answered, newest first.'
                    }
                />

                <div className="rounded-card border border-border bg-background">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border p-4 md:px-6">
                        <nav
                            aria-label="Member posts"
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
                                                            'waiting' &&
                                                        counts.waiting > 0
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
                            className="relative w-full @4xl:w-72"
                        >
                            <Search
                                aria-hidden
                                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <label htmlFor="search" className="sr-only">
                                Search by title or writer
                            </label>
                            <Input
                                id="search"
                                type="search"
                                placeholder="Title or writer"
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
                            Posts waiting more than {staleAfter} days are
                            marked. Reading time is at about 200 words a minute.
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
                                        <Th className="pl-6">Post</Th>
                                        <Th>Writer</Th>
                                        {waiting ? (
                                            <>
                                                <Th>Length</Th>
                                                <Th className="pr-6">
                                                    Waiting
                                                </Th>
                                            </>
                                        ) : (
                                            <>
                                                <Th>{tab.when}</Th>
                                                <Th className="pr-6">
                                                    {show === 'published'
                                                        ? 'On the site'
                                                        : show === 'changes'
                                                          ? 'The editors asked'
                                                          : 'Reason'}
                                                </Th>
                                            </>
                                        )}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {rows.map((row) => (
                                        <tr
                                            key={row.id}
                                            className="relative align-top hover:bg-muted/60"
                                        >
                                            <td className="py-4 pr-4 pl-6">
                                                <Link
                                                    href={row.url}
                                                    className="font-semibold text-balance after:absolute after:inset-0 focus-visible:underline focus-visible:outline-none"
                                                >
                                                    {row.title}
                                                </Link>
                                                {row.sent && (
                                                    <span className="mt-0.5 block text-sm text-muted-foreground">
                                                        Sent {row.sent}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-4 pr-4">
                                                <Writer row={row} />
                                            </td>
                                            {waiting ? (
                                                <>
                                                    <td className="py-4 pr-4 text-sm whitespace-nowrap">
                                                        <span className="block font-semibold tabular-nums">
                                                            {row.words.toLocaleString()}{' '}
                                                            words
                                                        </span>
                                                        <span className="text-muted-foreground">
                                                            about {row.minutes}{' '}
                                                            min
                                                        </span>
                                                    </td>
                                                    <td className="py-4 pr-6">
                                                        {row.days !== null && (
                                                            <WaitingChip
                                                                days={row.days}
                                                                stale={stale(
                                                                    row,
                                                                )}
                                                            />
                                                        )}
                                                    </td>
                                                </>
                                            ) : (
                                                <>
                                                    <td className="py-4 pr-4">
                                                        <Decision
                                                            row={row}
                                                            show={show}
                                                        />
                                                    </td>
                                                    <td className="max-w-md py-4 pr-6">
                                                        <Note
                                                            row={row}
                                                            show={show}
                                                        />
                                                    </td>
                                                </>
                                            )}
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
                                            <Link
                                                href={row.url}
                                                className="min-w-0 font-semibold after:absolute after:inset-0 focus-visible:underline focus-visible:outline-none"
                                            >
                                                {row.title}
                                            </Link>
                                            {waiting && row.days !== null ? (
                                                <WaitingChip
                                                    days={row.days}
                                                    stale={stale(row)}
                                                />
                                            ) : (
                                                <ChevronRight
                                                    className="mt-1 size-4 shrink-0 text-muted-foreground"
                                                    aria-hidden
                                                />
                                            )}
                                        </div>
                                        <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
                                            <span>
                                                {row.writer}
                                                {row.grade && `, ${row.grade}`}
                                            </span>
                                            {row.first && (
                                                <span className="rounded-full bg-brand-paper px-2 py-0.5 text-xs font-semibold text-foreground ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10">
                                                    First post
                                                </span>
                                            )}
                                        </p>
                                        {waiting ? (
                                            <p className="text-sm text-muted-foreground">
                                                {row.words.toLocaleString()}{' '}
                                                words, about {row.minutes} min.
                                                {row.sent &&
                                                    ` Sent ${row.sent}.`}
                                            </p>
                                        ) : (
                                            <>
                                                <p className="text-sm text-muted-foreground">
                                                    {tab.when} {row.decided}
                                                    {row.decider &&
                                                    show !== 'published'
                                                        ? ` by ${row.decider}`
                                                        : ''}
                                                    .
                                                </p>
                                                <Note row={row} show={show} />
                                            </>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}

                    {(posts.prev_page_url || posts.next_page_url) && (
                        <div className="flex justify-between gap-3 border-t border-border p-4 md:px-6">
                            {posts.prev_page_url ? (
                                <Button asChild variant="outline">
                                    <Link href={posts.prev_page_url}>
                                        Previous
                                    </Link>
                                </Button>
                            ) : (
                                <span />
                            )}
                            {posts.next_page_url && (
                                <Button asChild variant="outline">
                                    <Link href={posts.next_page_url}>Next</Link>
                                </Button>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

MemberPostsIndex.layout = {
    breadcrumbs: [{ title: 'Member posts', href: index() }],
};
