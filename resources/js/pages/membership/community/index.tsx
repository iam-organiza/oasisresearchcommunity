import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import {
    BookOpen,
    Briefcase,
    CalendarDays,
    EyeOff,
    Flag,
    Heart,
    MessageCircle,
    Trash2,
    UserPlus,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import { initials } from '@/components/membership/directory';
import { FieldError, fieldClass } from '@/components/membership/form-bits';
import type { Option } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { community } from '@/routes/membership';
import { destroy as destroyComment } from '@/routes/membership/community/comments';
import {
    comment as commentOn,
    destroy as destroyPost,
    like,
    store as storePost,
} from '@/routes/membership/community/posts';
import { store as storeReport } from '@/routes/membership/community/reports';

type Author = {
    name: string;
    grade: string | null;
    profile_url: string | null;
};

type FeedComment = {
    id: number;
    author: Author;
    body: string;
    when: string;
    mine: boolean;
    reported: boolean;
    /** Set only on the viewer's own items the editors hid. */
    hidden_reason: string | null;
};

type PostItem = {
    kind: 'post';
    key: string;
    id: number;
    when: string;
    author: Author;
    body: string;
    mine: boolean;
    likes: number;
    liked: boolean;
    reported: boolean;
    hidden_reason: string | null;
    comments: FeedComment[];
};

type ActivityItem = {
    kind: 'article' | 'event' | 'opportunity' | 'member';
    key: string;
    when: string;
    label: string;
    title: string;
    text: string | null;
    meta: string | null;
    url: string;
};

type Item = PostItem | ActivityItem;

type Props = {
    items: Item[];
    shown: number;
    more: boolean;
    step: number;
    limits: { post: number; comment: number };
    reasons: Option[];
    me: { name: string; grade: string | null };
};

type ReportTarget = { post_id?: number; comment_id?: number; what: string };

const ACTIVITY_ICONS: Record<ActivityItem['kind'], LucideIcon> = {
    article: BookOpen,
    event: CalendarDays,
    opportunity: Briefcase,
    member: UserPlus,
};

/** Web addresses in a post become links; everything else stays plain text. */
function Linked({ text }: { text: string }) {
    const parts = text.split(/(https?:\/\/[^\s<]+)/g);

    return (
        <>
            {parts.map((part, index) => {
                if (index % 2 === 0) {
                    return part;
                }
                // A full stop or bracket after an address belongs to the sentence.
                const [, url, tail] = part.match(/^(.*?)([.,;:!?)\]]*)$/) ?? [
                    part,
                    part,
                    '',
                ];

                return (
                    <span key={index}>
                        <a
                            href={url}
                            target="_blank"
                            rel="noopener noreferrer nofollow ugc"
                            className="font-medium [overflow-wrap:anywhere] text-brand-navy underline underline-offset-2 dark:text-brand-on-dark"
                        >
                            {url.replace(/^https?:\/\//, '')}
                        </a>
                        {tail}
                    </span>
                );
            })}
        </>
    );
}

function Avatar({ name, small = false }: { name: string; small?: boolean }) {
    return (
        <span
            aria-hidden
            className={cn(
                'flex shrink-0 items-center justify-center rounded-full bg-brand-navy font-semibold text-white dark:bg-brand-on-dark dark:text-brand-navy',
                small ? 'size-8 text-xs' : 'size-10 text-sm',
            )}
        >
            {initials(name)}
        </span>
    );
}

function AuthorName({ author }: { author: Author }) {
    return author.profile_url ? (
        <Link
            href={author.profile_url}
            className="font-semibold hover:underline focus-visible:underline focus-visible:outline-none"
        >
            {author.name}
        </Link>
    ) : (
        <span className="font-semibold">{author.name}</span>
    );
}

function Byline({ author, when }: { author: Author; when: string }) {
    return (
        <p className="flex flex-wrap items-baseline gap-x-2 text-sm">
            <AuthorName author={author} />
            {author.grade && (
                <span className="text-muted-foreground">{author.grade}</span>
            )}
            <span className="text-muted-foreground">{when}</span>
        </p>
    );
}

const quietAction = [
    'inline-flex min-h-9 items-center gap-1.5 rounded-control px-2.5 text-sm font-medium text-muted-foreground',
    'hover:bg-muted hover:text-foreground focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none',
    'disabled:pointer-events-none disabled:opacity-60',
].join(' ');

/** On the writer's own hidden post or comment: why, and that only they see it. */
function HiddenNotice({
    reason,
    what,
    small = false,
}: {
    reason: string;
    what: 'post' | 'comment';
    small?: boolean;
}) {
    return (
        <div
            className={cn(
                'flex gap-2.5 rounded-control border border-brand-crimson-strong/30 bg-brand-crimson-strong/5 text-sm dark:border-brand-crimson/40 dark:bg-brand-crimson/10',
                small ? 'px-2.5 py-2' : 'px-3 py-2.5',
            )}
        >
            <EyeOff
                className="mt-0.5 size-4 shrink-0 text-brand-crimson-strong dark:text-brand-crimson"
                aria-hidden
            />
            <p>
                <span className="font-semibold">
                    The editors hid your {what}.
                </span>{' '}
                Only you can see it. Their reason: {reason}
            </p>
        </div>
    );
}

function Composer({ me, max }: { me: Props['me']; max: number }) {
    const form = useForm({ body: '' });
    const left = max - form.data.body.length;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(storePost.url(), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <form
            onSubmit={submit}
            className="grid gap-3 rounded-card border border-border bg-background p-4 md:p-5"
        >
            <div className="flex gap-3">
                <Avatar name={me.name} />
                <div className="grid min-w-0 flex-1 gap-2">
                    <label htmlFor="new-post" className="sr-only">
                        Write a post
                    </label>
                    <textarea
                        id="new-post"
                        rows={3}
                        maxLength={max}
                        value={form.data.body}
                        onChange={(event) =>
                            form.setData('body', event.target.value)
                        }
                        placeholder="Share an update, ask a question, or call for co-authors"
                        aria-invalid={Boolean(form.errors.body)}
                        aria-describedby="new-post-help"
                        className={cn(fieldClass, 'min-h-24 resize-y')}
                    />
                    <FieldError message={form.errors.body} />
                </div>
            </div>
            <div className="flex flex-wrap items-center justify-between gap-3 sm:pl-13">
                <p id="new-post-help" className="text-sm text-muted-foreground">
                    Members see your name and grade.{' '}
                    {left < 200 && (
                        <span
                            className={cn(
                                left < 0 && 'text-destructive-foreground',
                            )}
                        >
                            {left} characters left.
                        </span>
                    )}
                </p>
                <Button
                    type="submit"
                    disabled={
                        form.processing || form.data.body.trim().length < 2
                    }
                >
                    Post
                </Button>
            </div>
        </form>
    );
}

function Comments({
    post,
    max,
    onReport,
    onDelete,
}: {
    post: PostItem;
    max: number;
    onReport: (target: ReportTarget) => void;
    onDelete: (commentId: number) => void;
}) {
    const form = useForm({ body: '' });
    const inputId = `comment-${post.id}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(commentOn.url(post.id), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <div className="grid gap-3 border-t border-border pt-4">
            {post.comments.length > 0 && (
                <ul className="grid gap-3">
                    {post.comments.map((comment) => (
                        <li key={comment.id} className="flex gap-2.5">
                            <Avatar name={comment.author.name} small />
                            <div className="grid min-w-0 flex-1 gap-1 rounded-control bg-muted px-3 py-2">
                                <Byline
                                    author={comment.author}
                                    when={comment.when}
                                />
                                {comment.hidden_reason !== null && (
                                    <HiddenNotice
                                        reason={comment.hidden_reason}
                                        what="comment"
                                        small
                                    />
                                )}
                                <p className="text-sm [overflow-wrap:anywhere] whitespace-pre-line">
                                    <Linked text={comment.body} />
                                </p>
                                <div className="-ml-2.5 flex">
                                    {comment.mine ? (
                                        <button
                                            type="button"
                                            className={cn(
                                                quietAction,
                                                'min-h-8',
                                            )}
                                            onClick={() => onDelete(comment.id)}
                                        >
                                            Delete
                                        </button>
                                    ) : comment.reported ? (
                                        <span className="px-2.5 text-xs text-muted-foreground">
                                            You reported this
                                        </span>
                                    ) : (
                                        <button
                                            type="button"
                                            className={cn(
                                                quietAction,
                                                'min-h-8',
                                            )}
                                            onClick={() =>
                                                onReport({
                                                    comment_id: comment.id,
                                                    what: 'comment',
                                                })
                                            }
                                        >
                                            Report
                                        </button>
                                    )}
                                </div>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {post.hidden_reason === null && (
                <form onSubmit={submit} className="grid gap-1.5">
                    <label htmlFor={inputId} className="sr-only">
                        Write a comment
                    </label>
                    <div className="flex gap-2">
                        <input
                            id={inputId}
                            value={form.data.body}
                            maxLength={max}
                            onChange={(event) =>
                                form.setData('body', event.target.value)
                            }
                            placeholder="Write a comment"
                            aria-invalid={Boolean(form.errors.body)}
                            className={cn(fieldClass, 'h-10 min-w-0 flex-1')}
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={
                                form.processing || form.data.body.trim() === ''
                            }
                        >
                            Comment
                        </Button>
                    </div>
                    <FieldError message={form.errors.body} />
                </form>
            )}
        </div>
    );
}

function PostCard({
    post,
    maxComment,
    onReport,
    onDeletePost,
    onDeleteComment,
}: {
    post: PostItem;
    maxComment: number;
    onReport: (target: ReportTarget) => void;
    onDeletePost: (postId: number) => void;
    onDeleteComment: (commentId: number) => void;
}) {
    const hidden = post.hidden_reason !== null;
    const [open, setOpen] = useState(post.comments.length > 0);
    const [liking, setLiking] = useState(false);

    const toggleLike = () =>
        router.post(
            like.url(post.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setLiking(true),
                onFinish: () => setLiking(false),
            },
        );

    return (
        <article
            aria-label={`Post by ${post.author.name}`}
            className="grid gap-3 rounded-card border border-border bg-background p-4 md:p-5"
        >
            <header className="flex items-center gap-3">
                <Avatar name={post.author.name} />
                <Byline author={post.author} when={post.when} />
            </header>
            {post.hidden_reason !== null && (
                <HiddenNotice reason={post.hidden_reason} what="post" />
            )}
            <p className="[overflow-wrap:anywhere] whitespace-pre-line">
                <Linked text={post.body} />
            </p>
            <div className="-ml-2.5 flex flex-wrap items-center gap-1">
                {!hidden && (
                    <>
                        <button
                            type="button"
                            aria-pressed={post.liked}
                            disabled={liking}
                            onClick={toggleLike}
                            className={cn(
                                quietAction,
                                post.liked &&
                                    'text-brand-crimson-strong dark:text-brand-crimson',
                            )}
                        >
                            <Heart
                                className={cn(
                                    'size-4',
                                    post.liked && 'fill-current',
                                )}
                                aria-hidden
                            />
                            {post.liked ? 'Liked' : 'Like'}
                            {post.likes > 0 && (
                                <span className="tabular-nums">
                                    · {post.likes}
                                </span>
                            )}
                        </button>
                        <button
                            type="button"
                            aria-expanded={open}
                            onClick={() => setOpen((value) => !value)}
                            className={quietAction}
                        >
                            <MessageCircle className="size-4" aria-hidden />
                            Comment
                            {post.comments.length > 0 && (
                                <span className="tabular-nums">
                                    · {post.comments.length}
                                </span>
                            )}
                        </button>
                    </>
                )}
                <span className="ml-auto">
                    {post.mine ? (
                        <button
                            type="button"
                            className={quietAction}
                            onClick={() => onDeletePost(post.id)}
                        >
                            <Trash2 className="size-4" aria-hidden />
                            Delete
                        </button>
                    ) : post.reported ? (
                        <span className="px-2.5 text-sm text-muted-foreground">
                            You reported this
                        </span>
                    ) : (
                        <button
                            type="button"
                            className={quietAction}
                            onClick={() =>
                                onReport({ post_id: post.id, what: 'post' })
                            }
                        >
                            <Flag className="size-4" aria-hidden />
                            Report
                        </button>
                    )}
                </span>
            </div>
            {open && (
                <Comments
                    post={post}
                    max={maxComment}
                    onReport={onReport}
                    onDelete={onDeleteComment}
                />
            )}
        </article>
    );
}

function ActivityCard({ item }: { item: ActivityItem }) {
    const Icon = ACTIVITY_ICONS[item.kind];

    return (
        <article className="relative flex gap-3 rounded-card border border-dashed border-border px-4 py-3.5 md:px-5">
            <span
                aria-hidden
                className="mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-full bg-muted text-brand-navy dark:text-brand-on-dark"
            >
                <Icon className="size-5" />
            </span>
            <div className="grid min-w-0 gap-0.5">
                <p className="text-sm text-muted-foreground">
                    {item.label} · {item.when}
                </p>
                <h3 className="font-semibold">
                    <a
                        href={item.url}
                        className="outline-none after:absolute after:inset-0 after:rounded-card hover:underline focus-visible:underline"
                    >
                        {item.title}
                    </a>
                </h3>
                {item.text && (
                    <p className="line-clamp-2 text-sm text-muted-foreground">
                        {item.text}
                    </p>
                )}
                {item.meta && <p className="text-sm">{item.meta}</p>}
            </div>
        </article>
    );
}

function ReportDialog({
    target,
    reasons,
    onClose,
}: {
    target: ReportTarget | null;
    reasons: Option[];
    onClose: () => void;
}) {
    const form = useForm({ reason: '', note: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!target) {
            return;
        }
        form.transform((data) => ({
            ...data,
            post_id: target.post_id ?? null,
            comment_id: target.comment_id ?? null,
        }));
        form.post(storeReport.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onClose();
            },
        });
    };

    return (
        <Dialog
            open={target !== null}
            onOpenChange={(open) => {
                if (!open) {
                    form.reset();
                    form.clearErrors();
                    onClose();
                }
            }}
        >
            <DialogContent>
                <DialogTitle>Report this {target?.what}</DialogTitle>
                <DialogDescription>
                    The editors read every report. It stays up until they
                    decide; the writer is not told who reported it.
                </DialogDescription>
                <form onSubmit={submit} className="grid gap-4">
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 font-semibold">
                            What is wrong with it?
                        </legend>
                        {reasons.map((reason) => (
                            <label
                                key={reason.value}
                                className="flex min-h-10 items-center gap-3 rounded-control border border-border px-3 has-checked:border-brand-navy has-checked:bg-muted dark:has-checked:border-brand-on-dark"
                            >
                                <input
                                    type="radio"
                                    name="reason"
                                    value={reason.value}
                                    checked={form.data.reason === reason.value}
                                    onChange={() =>
                                        form.setData('reason', reason.value)
                                    }
                                    className="size-4 accent-brand-navy"
                                />
                                {reason.label}
                            </label>
                        ))}
                        <FieldError message={form.errors.reason} />
                    </fieldset>
                    <div className="grid gap-2">
                        <label htmlFor="report-note" className="font-semibold">
                            Anything the editors should know?{' '}
                            <span className="font-normal text-muted-foreground">
                                (optional)
                            </span>
                        </label>
                        <textarea
                            id="report-note"
                            rows={3}
                            maxLength={500}
                            value={form.data.note}
                            onChange={(event) =>
                                form.setData('note', event.target.value)
                            }
                            className={fieldClass}
                        />
                    </div>
                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={onClose}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Send report
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** The feed's rules: beside it on wide screens, after it on phones. */
function HowItWorks() {
    const points = [
        {
            title: 'Members only',
            text: 'Current members can read, post, like and comment. Your post shows your name and grade.',
        },
        {
            title: 'Text and links',
            text: 'Share updates, questions, calls for co-authors and links to your work. Keep it about research and OASIS.',
        },
        {
            title: 'Report what is wrong',
            text: 'Use Report on a post or comment. The editors read every report and may hide it, telling the writer why.',
        },
        {
            title: 'Yours to delete',
            text: 'You can delete your own posts and comments at any time.',
        },
    ];

    return (
        <aside
            aria-labelledby="how-it-works"
            className="rounded-card border border-border bg-background p-5 lg:sticky lg:top-6"
        >
            <h2 id="how-it-works" className="mb-3 font-semibold">
                How the feed works
            </h2>
            <dl className="grid gap-3 text-sm">
                {points.map((point) => (
                    <div key={point.title} className="grid gap-0.5">
                        <dt className="font-medium">{point.title}</dt>
                        <dd className="text-muted-foreground">{point.text}</dd>
                    </div>
                ))}
            </dl>
        </aside>
    );
}

function Empty({ children }: { children: ReactNode }) {
    return (
        <div className="rounded-card border border-dashed border-border p-10 text-center text-muted-foreground">
            {children}
        </div>
    );
}

export default function Community({
    items,
    shown,
    more,
    step,
    limits,
    reasons,
    me,
}: Props) {
    const { currentUrl } = useCurrentUrl();
    setLayoutProps({
        breadcrumbs: [{ title: 'Community feed', href: currentUrl }],
    });
    const { confirm, dialog } = useConfirm();
    const [reporting, setReporting] = useState<ReportTarget | null>(null);

    const deletePost = async (id: number) => {
        if (
            await confirm({
                title: 'Delete your post?',
                description:
                    'It goes from the feed for everyone, with its likes and comments. This cannot be undone.',
                confirmLabel: 'Delete post',
                tone: 'danger',
            })
        ) {
            router.delete(destroyPost.url(id), { preserveScroll: true });
        }
    };

    const deleteComment = async (id: number) => {
        if (
            await confirm({
                title: 'Delete your comment?',
                description: 'It goes from the post for everyone.',
                confirmLabel: 'Delete comment',
                tone: 'danger',
            })
        ) {
            router.delete(destroyComment.url(id), { preserveScroll: true });
        }
    };

    return (
        <>
            <Head title="Community feed" />
            <div className="w-full max-w-7xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Community feed"
                    description="Updates from OASIS members, and what is new across OASIS. Only current members can see it."
                />

                <div className="grid items-start gap-8 lg:grid-cols-[minmax(0,48rem)_minmax(16rem,20rem)]">
                    <div className="grid min-w-0 gap-4">
                        <Composer me={me} max={limits.post} />

                        {items.length === 0 ? (
                            <Empty>
                                Nothing here yet. Write the first post: say what
                                you are working on, or ask other members a
                                question.
                            </Empty>
                        ) : (
                            <ol className="grid gap-4" aria-label="Feed">
                                {items.map((item) => (
                                    <li key={item.key}>
                                        {item.kind === 'post' ? (
                                            <PostCard
                                                post={item}
                                                maxComment={limits.comment}
                                                onReport={setReporting}
                                                onDeletePost={deletePost}
                                                onDeleteComment={deleteComment}
                                            />
                                        ) : (
                                            <ActivityCard item={item} />
                                        )}
                                    </li>
                                ))}
                            </ol>
                        )}

                        {more && (
                            <div className="flex justify-center pt-2">
                                <Button variant="outline" asChild>
                                    <Link
                                        href={community.url({
                                            query: { shown: shown + step },
                                        })}
                                        preserveScroll
                                        preserveState
                                        replace
                                    >
                                        Show older
                                    </Link>
                                </Button>
                            </div>
                        )}
                    </div>
                    <HowItWorks />
                </div>
            </div>

            <ReportDialog
                target={reporting}
                reasons={reasons}
                onClose={() => setReporting(null)}
            />
            {dialog}
        </>
    );
}
