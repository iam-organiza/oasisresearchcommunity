import { Head, Link } from '@inertiajs/react';
import { ChevronRight, Plus } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { create, index } from '@/routes/admin/opportunities';

type Row = {
    id: number;
    title: string;
    kind: string;
    organisation: string;
    closes: string;
    members_only: boolean;
    suggested_by: string | null;
    edit_url: string;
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

export default function OpportunitiesIndex({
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
            <Head title="Opportunities" />
            <div className="@container w-full px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Opportunities"
                        description="Scholarships, grants, jobs and consultancies on the public board. Members' suggestions wait under Suggested until you publish or decline them."
                    />
                    <Button asChild>
                        <Link href={create()}>
                            <Plus />
                            New opportunity
                        </Link>
                    </Button>
                </div>

                <div className="rounded-card border border-border bg-background">
                    <nav
                        aria-label="Opportunities"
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
                                                : item.value === 'suggested' &&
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

                    {items.data.length === 0 ? (
                        <p className="p-10 text-center text-muted-foreground">
                            {tab.empty}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {items.data.map((row) => (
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
                                                {row.kind} from{' '}
                                                {row.organisation}. Closes{' '}
                                                {row.closes}.
                                                {row.members_only &&
                                                    ' Members only.'}
                                            </span>
                                            {row.suggested_by && (
                                                <span className="text-sm">
                                                    Suggested by{' '}
                                                    {row.suggested_by}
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

OpportunitiesIndex.layout = {
    breadcrumbs: [{ title: 'Opportunities', href: index() }],
};
