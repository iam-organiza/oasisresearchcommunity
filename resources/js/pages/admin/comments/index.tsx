import { Head, Link, router } from '@inertiajs/react';
import { Check, CheckCheck, ExternalLink, Trash2, X } from 'lucide-react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { destroy, index, update } from '@/routes/admin/comments';

type CommentRow = {
    id: number;
    author_name: string;
    author_email: string;
    content: string;
    status: string;
    is_reply: boolean;
    post_id: number;
    parent_id: number | null;
    parent: { author_name: string; excerpt: string; status: string } | null;
    approved_replies: number;
    date: string | null;
    post_title: string;
    post_slug: string;
};

type Paginated<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

const TABS = [
    { value: 'pending', label: 'Waiting' },
    { value: 'approved', label: 'Approved' },
    { value: 'rejected', label: 'Rejected' },
];

const initials = (name: string): string =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join('');

const EMPTY: Record<string, string> = {
    pending: 'No comments are waiting for a decision.',
    approved: 'No comments have been approved yet.',
    rejected: 'No comments have been rejected.',
};

const STATUS_WORD: Record<string, string> = {
    pending: 'waiting',
    approved: 'approved',
    rejected: 'rejected',
};

type Thread = {
    postId: number;
    title: string;
    slug: string;
    // Comments in this list, each with its replies that are also in this list.
    roots: { comment: CommentRow; replies: CommentRow[] }[];
    total: number;
};

/**
 * The page's comments grouped by post, in the order they arrive, with a
 * reply placed under the comment it answers when both are in the list. A
 * reply whose comment is not here stands on its own and quotes it.
 */
function threadsOf(rows: CommentRow[]): Thread[] {
    const byPost = new Map<number, Thread>();
    const inList = new Set(rows.map((row) => row.id));

    for (const row of rows) {
        const thread = byPost.get(row.post_id) ?? {
            postId: row.post_id,
            title: row.post_title,
            slug: row.post_slug,
            roots: [],
            total: 0,
        };
        byPost.set(row.post_id, thread);
        thread.total += 1;

        if (row.parent_id === null || !inList.has(row.parent_id)) {
            thread.roots.push({ comment: row, replies: [] });
        }
    }

    for (const row of rows) {
        if (row.parent_id !== null && inList.has(row.parent_id)) {
            byPost
                .get(row.post_id)
                ?.roots.find((root) => root.comment.id === row.parent_id)
                ?.replies.push(row);
        }
    }

    // Oldest first inside a thread reads as a conversation.
    for (const thread of byPost.values()) {
        for (const root of thread.roots) {
            root.replies.reverse();
        }
    }

    return [...byPost.values()];
}

export default function CommentsIndex({
    comments,
    status,
    counts,
}: {
    comments: Paginated<CommentRow>;
    status: string;
    counts: Record<string, number>;
}) {
    const { confirm, dialog } = useConfirm();
    const threads = threadsOf(comments.data);

    const setStatus = async (comment: CommentRow, next: string) => {
        // Taking down a comment takes its approved replies down with it: say so first.
        if (next !== 'approved' && comment.approved_replies > 0) {
            const replies =
                comment.approved_replies === 1
                    ? 'Its approved reply comes off the site too and goes'
                    : `Its ${comment.approved_replies} approved replies come off the site too and go`;
            const yes = await confirm({
                title: `Reject the comment by ${comment.author_name}?`,
                description: `${replies} back to Waiting. Undo puts them all back.`,
                confirmLabel: 'Reject comment',
                cancelLabel: 'Keep it up',
                tone: 'danger',
            });

            if (!yes) {
                return;
            }
        }

        router.patch(
            update.url(comment.id),
            { status: next },
            { preserveScroll: true },
        );
    };

    // A reply shows only under an approved comment, so the two go up together.
    const approveBoth = async (reply: CommentRow) => {
        if (reply.parent?.status === 'rejected') {
            const yes = await confirm({
                title: `Put the comment by ${reply.parent.author_name} back up?`,
                description:
                    'It was rejected. The reply shows only under it, so approving the reply approves that comment too. Undo takes both down again.',
                confirmLabel: 'Approve both',
                cancelLabel: 'Leave them',
            });

            if (!yes) {
                return;
            }
        }

        router.patch(
            update.url(reply.id),
            { status: 'approved', with_parent: true },
            { preserveScroll: true },
        );
    };

    const remove = async (comment: CommentRow) => {
        const yes = await confirm({
            title: `Delete the comment by ${comment.author_name}?`,
            description:
                'Replies to it are deleted too. This cannot be undone. To keep it off the site without deleting it, reject it instead.',
            confirmLabel: 'Delete comment',
            cancelLabel: 'Keep it',
            tone: 'danger',
        });
        if (yes) {
            router.delete(destroy.url(comment.id), { preserveScroll: true });
        }
    };

    const actions = (comment: CommentRow, parentInList: boolean) => {
        const parentDown =
            comment.parent !== null && comment.parent.status !== 'approved';

        return (
            <div className="mt-3 flex flex-wrap items-center gap-2">
                {comment.status !== 'approved' &&
                    (parentDown ? (
                        <Button
                            size="sm"
                            onClick={() => approveBoth(comment)}
                            title={`Also approves the comment by ${comment.parent?.author_name}${parentInList ? ' above' : ''}`}
                        >
                            <CheckCheck />
                            Approve both
                        </Button>
                    ) : (
                        <Button
                            size="sm"
                            onClick={() => setStatus(comment, 'approved')}
                        >
                            <Check />
                            Approve
                        </Button>
                    ))}
                {comment.status !== 'rejected' && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => setStatus(comment, 'rejected')}
                    >
                        <X />
                        Reject
                    </Button>
                )}
                <Button
                    size="sm"
                    variant="ghost"
                    className="ml-auto text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                    onClick={() => remove(comment)}
                >
                    <Trash2 />
                    Delete
                </Button>
            </div>
        );
    };

    const entry = (
        comment: CommentRow,
        { nested, parentInList }: { nested: boolean; parentInList: boolean },
    ) => (
        <article className="flex gap-3 md:gap-4">
            <span
                aria-hidden
                className={cn(
                    'flex shrink-0 items-center justify-center rounded-full bg-brand-navy font-semibold text-white dark:bg-brand-night-raised',
                    nested ? 'size-8 text-xs' : 'size-10 text-sm',
                )}
            >
                {initials(comment.author_name)}
            </span>
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-baseline gap-x-3">
                    <span className="font-semibold">{comment.author_name}</span>
                    {comment.date && (
                        <span className="text-sm whitespace-nowrap text-muted-foreground">
                            {comment.date}
                        </span>
                    )}
                </p>
                <p className="text-sm break-all text-muted-foreground">
                    {comment.author_email}
                </p>

                {/* A reply whose comment is not in this list quotes it, so it can be judged in context. */}
                {comment.parent && !parentInList && (
                    <blockquote className="mt-3 max-w-prose border-l-2 border-border pl-3 text-sm text-muted-foreground">
                        <p>
                            Replying to{' '}
                            <span className="font-semibold text-foreground">
                                {comment.parent.author_name}
                            </span>
                            {comment.parent.status !== 'approved' &&
                                ` (${STATUS_WORD[comment.parent.status]})`}
                            :
                        </p>
                        <p className="mt-0.5 whitespace-pre-line">
                            {comment.parent.excerpt}
                        </p>
                    </blockquote>
                )}

                <p
                    className={cn(
                        'mt-2 max-w-prose leading-relaxed text-pretty whitespace-pre-line',
                        nested ? 'text-base' : 'text-base md:text-lg',
                    )}
                >
                    {comment.content}
                </p>
                {comment.approved_replies > 0 && (
                    <p className="mt-2 text-sm text-muted-foreground">
                        {comment.approved_replies === 1
                            ? '1 approved reply on the post'
                            : `${comment.approved_replies} approved replies on the post`}
                    </p>
                )}
                {actions(comment, parentInList)}
            </div>
        </article>
    );

    return (
        <>
            <Head title="Comments" />
            {dialog}
            <div className="px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Comments"
                    description="Readers’ comments appear on a post only after they are approved."
                />

                <nav
                    aria-label="Comment status"
                    className="mb-6 flex flex-wrap gap-2"
                >
                    {TABS.map((tab) => {
                        const current = tab.value === status;
                        const count = counts[tab.value] ?? 0;
                        // A waiting queue with comments in it is the one thing that needs attention.
                        const needsAttention =
                            tab.value === 'pending' && count > 0;

                        return (
                            <Link
                                key={tab.value}
                                href={index.url({
                                    query: { status: tab.value },
                                })}
                                aria-current={current ? 'page' : undefined}
                                className={cn(
                                    'flex h-9 items-center gap-2 rounded-full pr-1.5 pl-4 text-sm font-semibold transition-colors',
                                    'focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none',
                                    current
                                        ? 'bg-primary text-primary-foreground'
                                        : 'bg-background text-muted-foreground ring-1 ring-border ring-inset hover:bg-accent hover:text-foreground',
                                )}
                            >
                                {tab.label}
                                <span
                                    className={cn(
                                        'flex h-6 min-w-6 items-center justify-center rounded-full px-1.5 text-xs tabular-nums',
                                        needsAttention
                                            ? 'bg-brand-crimson text-white'
                                            : current
                                              ? 'bg-primary-foreground/15'
                                              : 'bg-muted',
                                    )}
                                >
                                    {count}
                                </span>
                            </Link>
                        );
                    })}
                </nav>

                {status === 'rejected' && (
                    <p className="mb-6 text-sm text-muted-foreground">
                        Rejected comments, with the email addresses on them, are
                        deleted 90 days after they were rejected.
                    </p>
                )}

                {threads.length === 0 ? (
                    <p className="rounded-card border border-border bg-background p-10 text-center text-muted-foreground">
                        {EMPTY[status]}
                    </p>
                ) : (
                    <div className="grid gap-8">
                        {threads.map((thread) => (
                            <section
                                key={thread.postId}
                                aria-labelledby={`post-${thread.postId}`}
                            >
                                <header className="mb-3 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                                    <h2
                                        id={`post-${thread.postId}`}
                                        className="min-w-0 text-lg font-semibold"
                                    >
                                        <a
                                            href={`/knowledge-base/${thread.slug}`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="underline decoration-transparent underline-offset-4 transition-colors hover:decoration-current"
                                        >
                                            {thread.title}
                                            <ExternalLink
                                                aria-label="(opens the post in a new tab)"
                                                className="ml-1.5 inline size-4 align-[-0.125em] text-muted-foreground"
                                            />
                                        </a>
                                    </h2>
                                    <p className="text-sm text-muted-foreground tabular-nums">
                                        {thread.total} {STATUS_WORD[status]}
                                    </p>
                                </header>

                                <ul className="divide-y divide-border rounded-card border border-border bg-background">
                                    {thread.roots.map(
                                        ({ comment, replies }) => (
                                            <li
                                                key={comment.id}
                                                className="p-4 md:px-6 md:py-5"
                                            >
                                                {entry(comment, {
                                                    nested: false,
                                                    parentInList: false,
                                                })}
                                                {replies.length > 0 && (
                                                    <ul className="mt-5 ml-5 grid gap-5 border-l-2 border-border pl-4 md:ml-14 md:pl-6">
                                                        {replies.map(
                                                            (reply) => (
                                                                <li
                                                                    key={
                                                                        reply.id
                                                                    }
                                                                >
                                                                    {entry(
                                                                        reply,
                                                                        {
                                                                            nested: true,
                                                                            parentInList: true,
                                                                        },
                                                                    )}
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                )}
                                            </li>
                                        ),
                                    )}
                                </ul>
                            </section>
                        ))}
                    </div>
                )}

                {(comments.prev_page_url || comments.next_page_url) && (
                    <div className="mt-6 flex gap-2">
                        {comments.prev_page_url && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={comments.prev_page_url}>
                                    Previous
                                </Link>
                            </Button>
                        )}
                        {comments.next_page_url && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={comments.next_page_url}>Next</Link>
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

CommentsIndex.layout = {
    breadcrumbs: [{ title: 'Comments', href: index() }],
};
