import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { index } from '@/routes/admin/member-posts';

type Row = {
    id: number;
    title: string;
    writer: string;
    grade: string | null;
    words: number;
    sent: string | null;
    url: string;
};

type Tab = 'waiting' | 'changes' | 'published' | 'declined';

const TABS: { value: Tab; label: string; empty: string }[] = [
    {
        value: 'waiting',
        label: 'To review',
        empty: 'No member posts are waiting for you.',
    },
    {
        value: 'changes',
        label: 'Changes asked for',
        empty: 'No posts are back with their writers.',
    },
    {
        value: 'published',
        label: 'Published',
        empty: 'No member posts published yet.',
    },
    { value: 'declined', label: 'Declined', empty: 'None declined.' },
];

export default function MemberPostsIndex({
    posts,
    show,
    counts,
}: {
    posts: {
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
            <Head title="Member posts" />
            <div className="@container w-full px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Member posts"
                    description="Posts members wrote for the Knowledge Base. Read each one, then publish it, ask for changes or decline it. The member is emailed every time."
                />

                <div className="rounded-card border border-border bg-background">
                    <nav
                        aria-label="Member posts"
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
                                                : item.value === 'waiting' &&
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

                    {posts.data.length === 0 ? (
                        <p className="p-10 text-center text-muted-foreground">
                            {tab.empty}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {posts.data.map((row) => (
                                <li key={row.id}>
                                    <Link
                                        href={row.url}
                                        className="flex items-center gap-4 px-4 py-4 hover:bg-muted/60 focus-visible:bg-muted/60 focus-visible:outline-none md:px-6"
                                    >
                                        <span className="grid min-w-0 flex-1 gap-0.5">
                                            <span className="font-semibold">
                                                {row.title}
                                            </span>
                                            <span className="text-sm text-muted-foreground">
                                                By {row.writer}
                                                {row.grade && ` (${row.grade})`}
                                                . {row.words.toLocaleString()}{' '}
                                                words
                                                {row.sent &&
                                                    `. Sent ${row.sent}`}
                                                .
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
