import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import Heading from '@/components/heading';
import { naira } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { index } from '@/routes/admin/service-requests';

type Row = {
    id: number;
    reference: string;
    service: string;
    member: string;
    number: string | null;
    sent: string;
    needed_by: string | null;
    status_label: string;
    quote: number | null;
    url: string;
};

type Tab = 'to_quote' | 'quoted' | 'to_pay' | 'in_progress' | 'closed';

const TABS: { value: Tab; label: string; empty: string }[] = [
    {
        value: 'to_quote',
        label: 'To quote',
        empty: 'No requests are waiting for a quote.',
    },
    {
        value: 'quoted',
        label: 'Quoted',
        empty: 'No quotes are waiting for an answer.',
    },
    {
        value: 'to_pay',
        label: 'To pay',
        empty: 'Nothing is waiting to be paid.',
    },
    {
        value: 'in_progress',
        label: 'In progress',
        empty: 'Nothing is in progress.',
    },
    { value: 'closed', label: 'Closed', empty: 'Nothing closed yet.' },
];

export default function ServiceRequestsIndex({
    items,
    show,
    counts,
}: {
    items: {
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
            <Head title="Service requests" />
            <div className="@container w-full px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Service requests"
                    description="Members asking for digitisation, rebranding, digital marketing or consulting at member rates. Send each a quote; once they accept and pay, the request is in progress until you mark it completed."
                />

                <div className="rounded-card border border-border bg-background">
                    <nav
                        aria-label="Service requests"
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
                                            'flex h-6 min-w-6 items-center justify-center rounded-full px-1.5 text-xs',
                                            current
                                                ? 'bg-white/20'
                                                : item.value === 'to_quote' &&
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

                    {items.data.length === 0 ? (
                        <p className="p-10 text-center text-muted-foreground">
                            {tab.empty}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {items.data.map((row) => (
                                <li key={row.id}>
                                    <Link
                                        href={row.url}
                                        className="flex items-center gap-4 px-4 py-4 hover:bg-muted/60 focus-visible:bg-muted/60 focus-visible:outline-none md:px-6"
                                    >
                                        <span className="grid min-w-0 flex-1 gap-0.5">
                                            <span className="font-semibold">
                                                {row.service}{' '}
                                                <span className="font-normal text-muted-foreground">
                                                    {row.reference}
                                                </span>
                                            </span>
                                            <span className="text-sm text-muted-foreground">
                                                {row.member}
                                                {row.number &&
                                                    ` (${row.number})`}
                                                . Sent {row.sent}
                                                {row.needed_by &&
                                                    `, needed by ${row.needed_by}`}
                                                .
                                                {row.quote !== null &&
                                                    ` Quote ${naira(row.quote)}.`}
                                            </span>
                                            {show === 'closed' && (
                                                <span className="text-sm">
                                                    {row.status_label}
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
