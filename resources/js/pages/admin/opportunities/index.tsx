import { Head, Link, router } from '@inertiajs/react';
import { ExternalLink, Plus, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { create, index } from '@/routes/admin/opportunities';

type Row = {
    id: number;
    title: string;
    kind: string;
    organisation: string;
    location: string | null;
    closes: string;
    days: number;
    members_only: boolean;
    status: 'suggested' | 'draft' | 'published' | 'declined';
    suggested_by: string | null;
    sent: string;
    sent_days: number;
    decline_reason: string | null;
    edit_url: string;
    public_url: string | null;
};

type Tab = 'open' | 'suggested' | 'drafts' | 'closed' | 'declined';

const TABS: { value: Tab; label: string; empty: string }[] = [
    { value: 'open', label: 'Open', empty: 'Nothing is open on the board.' },
    {
        value: 'suggested',
        label: 'Suggested',
        empty: 'No suggestions from members are waiting.',
    },
    { value: 'drafts', label: 'Drafts', empty: 'No drafts.' },
    { value: 'closed', label: 'Closed', empty: 'Nothing has closed yet.' },
    {
        value: 'declined',
        label: 'Declined',
        empty: 'No suggestions have been declined.',
    },
];

/** A draft or suggestion this close to its deadline gets a warning. */
const WARN_DAYS = 14;

const closesIn = (days: number) =>
    days < 0
        ? `Closed ${-days} ${days === -1 ? 'day' : 'days'} ago`
        : days === 0
          ? 'Closes today'
          : days === 1
            ? 'Closes tomorrow'
            : `In ${days} days`;

const ago = (days: number) =>
    days === 0 ? 'today' : days === 1 ? 'yesterday' : `${days} days ago`;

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

function OpportunityCell({ row }: { row: Row }) {
    return (
        <span className="grid gap-1">
            <span className="font-semibold">{row.title}</span>
            <span className="text-sm text-muted-foreground">
                {[row.organisation, row.location].filter(Boolean).join(', ')}
            </span>
            <span className="flex flex-wrap gap-1.5">
                <Flag tone="quiet">{row.kind}</Flag>
                {row.members_only && <Flag tone="quiet">Members only</Flag>}
            </span>
        </span>
    );
}

function Closes({ row }: { row: Row }) {
    const pending = row.status === 'suggested' || row.status === 'draft';
    const urgent = row.days >= 0 && row.days <= 7;

    return (
        <span className="grid gap-1">
            <span className="font-semibold tabular-nums">{row.closes}</span>
            <span
                className={cn(
                    'text-sm',
                    urgent && row.status !== 'declined'
                        ? 'font-semibold text-brand-crimson-strong'
                        : 'text-muted-foreground',
                )}
            >
                {closesIn(row.days)}
            </span>
            {pending && row.days >= 0 && row.days <= WARN_DAYS && (
                <Flag>
                    {row.status === 'suggested'
                        ? 'Decide soon'
                        : 'Not published yet'}
                </Flag>
            )}
        </span>
    );
}

function From({ row }: { row: Row }) {
    if (row.status === 'declined') {
        return (
            <span className="grid gap-0.5 text-sm">
                {row.suggested_by && (
                    <span className="font-semibold">{row.suggested_by}</span>
                )}
                {row.decline_reason && (
                    <span className="text-muted-foreground">
                        Declined: {row.decline_reason}
                    </span>
                )}
            </span>
        );
    }
    if (!row.suggested_by) {
        return <span className="text-sm text-muted-foreground">Staff</span>;
    }

    return (
        <span className="grid gap-0.5 text-sm">
            <span className="font-semibold">{row.suggested_by}</span>
            <span className="text-muted-foreground">
                Sent {ago(row.sent_days)}
            </span>
        </span>
    );
}

function Actions({ row }: { row: Row }) {
    return (
        <span className="flex flex-wrap gap-2 @4xl:flex-nowrap">
            <Button
                asChild
                size="sm"
                variant={row.status === 'suggested' ? 'default' : 'outline'}
            >
                <Link href={row.edit_url}>
                    {row.status === 'suggested' ? 'Review' : 'Edit'}
                </Link>
            </Button>
            {row.public_url && (
                <Button asChild size="sm" variant="ghost">
                    {/* The public board is not part of the staff app, so a plain link. */}
                    <a
                        href={row.public_url}
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        View
                        <ExternalLink />
                        <span className="sr-only">
                            {' '}
                            {row.title} on the board (opens in a new tab)
                        </span>
                    </a>
                </Button>
            )}
        </span>
    );
}

export default function OpportunitiesIndex({
    items,
    show,
    search: initialSearch,
    counts,
}: {
    items: {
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
                ...(next.show !== 'open' ? { show: next.show } : {}),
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

    const rows = items.data;
    const suggestions = show === 'suggested' || show === 'declined';
    const empty = initialSearch
        ? `Nothing under ${tab.label} matches “${initialSearch}”.`
        : tab.empty;

    return (
        <>
            <Head title="Opportunities" />
            <div className="@container w-full px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <div className="flex flex-wrap items-start justify-between gap-x-4">
                    <div className="min-w-0 flex-1 basis-72">
                        <Heading
                            title="Opportunities"
                            description="The public board, soonest deadline first. Members' suggestions wait under Suggested."
                        />
                    </div>
                    <Button asChild className="mb-8">
                        <Link href={create()}>
                            <Plus />
                            New opportunity
                        </Link>
                    </Button>
                </div>

                <div className="rounded-card border border-border bg-background">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border p-4 md:px-6">
                        <nav
                            aria-label="Opportunities"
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
                                                    : item.value ===
                                                            'suggested' &&
                                                        counts.suggested > 0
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
                            className="relative w-full @3xl:w-72"
                        >
                            <Search
                                aria-hidden
                                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <label htmlFor="search" className="sr-only">
                                Search by title or organisation
                            </label>
                            <Input
                                id="search"
                                type="search"
                                placeholder="Title or organisation"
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
                                            Opportunity
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 font-semibold"
                                        >
                                            Closes
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 font-semibold"
                                        >
                                            {suggestions
                                                ? 'Suggested by'
                                                : 'From'}
                                        </th>
                                        <th
                                            scope="col"
                                            className="py-3 pr-6 pl-4"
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
                                                <OpportunityCell row={row} />
                                            </td>
                                            <td className="w-44 px-4 py-4">
                                                <Closes row={row} />
                                            </td>
                                            <td className="w-56 px-4 py-4">
                                                <From row={row} />
                                            </td>
                                            <td className="py-4 pr-6 pl-4">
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
                                        <OpportunityCell row={row} />
                                        <div className="flex flex-wrap gap-x-8 gap-y-3">
                                            <Closes row={row} />
                                            <From row={row} />
                                        </div>
                                        <Actions row={row} />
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

OpportunitiesIndex.layout = {
    breadcrumbs: [{ title: 'Opportunities', href: index() }],
};
