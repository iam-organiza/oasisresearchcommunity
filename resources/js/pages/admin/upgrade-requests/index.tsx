import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { index } from '@/routes/admin/upgrade-requests';

type Row = {
    id: number;
    name: string;
    from: string;
    to: string;
    status: string;
    status_label: string;
    sent: string;
    decided: string | null;
    url: string;
};

const TABS = [
    { value: 'waiting', label: 'Waiting' },
    { value: 'done', label: 'Dealt with' },
] as const;

export default function UpgradeRequestsIndex({
    requests,
    show,
    counts,
}: {
    requests: {
        data: Row[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    show: 'waiting' | 'done';
    counts: Record<'waiting' | 'done', number>;
}) {
    return (
        <>
            <Head title="Upgrade requests" />
            <div className="@container w-full px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Upgrade requests"
                    description="Members asking to move up a grade. Approving offers the upgrade at the usual price; declining needs a reason, which they see."
                />

                <div className="rounded-card border border-border bg-background">
                    <nav
                        aria-label="Requests"
                        className="flex flex-wrap gap-2 border-b border-border p-4 md:px-6"
                    >
                        {TABS.map((tab) => {
                            const current = show === tab.value;

                            return (
                                <Link
                                    key={tab.value}
                                    href={index.url({
                                        query: { show: tab.value },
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
                                    {tab.label}
                                    <span
                                        className={cn(
                                            'flex h-6 min-w-6 items-center justify-center rounded-full px-1.5 text-xs tabular-nums',
                                            current
                                                ? 'bg-white/20'
                                                : 'bg-muted',
                                        )}
                                    >
                                        {counts[tab.value]}
                                    </span>
                                </Link>
                            );
                        })}
                    </nav>

                    {requests.data.length === 0 ? (
                        <p className="p-10 text-center text-muted-foreground">
                            {show === 'waiting'
                                ? 'No requests are waiting.'
                                : 'No requests have been dealt with yet.'}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {requests.data.map((row) => (
                                <li key={row.id}>
                                    <Link
                                        href={row.url}
                                        className="flex items-center gap-4 px-4 py-4 hover:bg-muted/60 focus-visible:bg-muted/60 focus-visible:outline-none md:px-6"
                                    >
                                        <span className="grid min-w-0 flex-1 gap-0.5">
                                            <span className="font-semibold">
                                                {row.name}
                                            </span>
                                            <span className="text-sm text-muted-foreground">
                                                {row.from} to {row.to}, sent{' '}
                                                {row.sent}
                                                {row.decided &&
                                                    `. ${row.status_label} ${row.decided}`}
                                            </span>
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
