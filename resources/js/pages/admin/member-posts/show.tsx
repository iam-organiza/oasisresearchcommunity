import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ExternalLink } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import {
    Field,
    FieldError,
    fieldClass,
    selectClass,
} from '@/components/membership/form-bits';
import type { Option } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { decide, index, publish } from '@/routes/admin/member-posts';

type Status =
    | 'draft'
    | 'submitted'
    | 'changes_requested'
    | 'declined'
    | 'published';

type Post = {
    id: number;
    title: string;
    excerpt: string | null;
    html: string;
    words: number;
    minutes: number;
    status: Status;
    status_label: string;
    note: string | null;
    sent: string | null;
    days: number | null;
    stale_after: number;
    post_category_id: string;
    writer: {
        name: string;
        grade: string | null;
        number: string | null;
        chapter: string | null;
        member_since: string | null;
        account_url: string;
    };
    edit_post_url: string | null;
    public_url: string | null;
};

type Earlier = {
    id: number;
    title: string;
    status: Status;
    status_label: string;
    date: string | null;
    note: string | null;
    url: string;
};

type Mode = 'publish' | 'changes' | 'decline';

const CHOICES: { value: Mode; label: string; hint: string }[] = [
    {
        value: 'publish',
        label: 'Publish',
        hint: 'It goes into the Knowledge Base now, with their name and grade.',
    },
    {
        value: 'changes',
        label: 'Ask for changes',
        hint: 'They revise it and send it again.',
    },
    {
        value: 'decline',
        label: 'Decline',
        hint: 'It stops here. We email them your reason.',
    },
];

const daysText = (days: number) =>
    days === 0
        ? 'Sent today'
        : `Waiting ${days} ${days === 1 ? 'day' : 'days'}`;

function statusTone(status: Status) {
    if (status === 'published') {
        return 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy';
    }
    if (status === 'changes_requested') {
        return 'bg-brand-crimson-strong text-white';
    }

    return 'bg-brand-paper ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10';
}

/** Publish, ask for changes or decline: nothing is chosen until the editor picks. */
function Decision({
    post,
    categories,
    categoryId,
    onCategory,
}: {
    post: Post;
    categories: Option[];
    categoryId: string;
    onCategory: (value: string) => void;
}) {
    const { confirm, dialog } = useConfirm();
    const [mode, setMode] = useState<Mode | null>(null);
    const publishForm = useForm({ post_category_id: categoryId });
    const decideForm = useForm({ decision: 'changes', note: '' });

    const onPublish = async (event: FormEvent) => {
        event.preventDefault();
        if (
            await confirm({
                title: 'Publish this post?',
                description:
                    'It goes into the Knowledge Base now, with the member as the writer and their grade on the byline. You can add a featured image and tags afterwards.',
                confirmLabel: 'Publish',
            })
        ) {
            publishForm.transform(() => ({ post_category_id: categoryId }));
            publishForm.post(publish.url(post.id));
        }
    };

    const onDecide = (event: FormEvent) => {
        event.preventDefault();
        decideForm.transform((data) => ({ ...data, decision: mode }));
        decideForm.post(decide.url(post.id), { preserveScroll: true });
    };

    return (
        <section
            id="decision"
            aria-labelledby="decision-title"
            className="grid scroll-mt-6 gap-4 rounded-card border border-border bg-background p-5"
        >
            <h2 id="decision-title" className="font-semibold">
                Your decision
            </h2>
            <fieldset className="grid gap-2">
                <legend className="sr-only">Choose what happens to it</legend>
                {CHOICES.map((choice) => (
                    <label
                        key={choice.value}
                        className={cn(
                            'flex cursor-pointer gap-3 rounded-control p-3 ring-1 ring-border transition-colors ring-inset hover:bg-muted/60',
                            'has-focus-visible:ring-3 has-focus-visible:ring-ring/50',
                            mode === choice.value &&
                                'bg-muted/60 ring-2 ring-brand-navy dark:ring-brand-on-dark',
                        )}
                    >
                        <input
                            type="radio"
                            name="decision"
                            value={choice.value}
                            checked={mode === choice.value}
                            onChange={() => setMode(choice.value)}
                            className="mt-1 size-4 shrink-0 accent-brand-navy"
                        />
                        <span className="grid gap-0.5">
                            <span className="font-semibold">
                                {choice.label}
                            </span>
                            <span className="text-sm text-muted-foreground">
                                {choice.hint}
                            </span>
                        </span>
                    </label>
                ))}
            </fieldset>

            {mode === 'publish' && (
                <form onSubmit={onPublish} className="grid gap-4">
                    <Field
                        id="post_category_id"
                        label="Topic"
                        hint="The preview shows it."
                        error={publishForm.errors.post_category_id}
                        optional
                    >
                        <select
                            id="post_category_id"
                            value={categoryId}
                            onChange={(e) => onCategory(e.target.value)}
                            className={selectClass}
                        >
                            <option value="">No topic</option>
                            {categories.map((category) => (
                                <option
                                    key={category.value}
                                    value={category.value}
                                >
                                    {category.label}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <FieldError
                        message={
                            (publishForm.errors as Record<string, string>)
                                .decision
                        }
                    />
                    <Button type="submit" disabled={publishForm.processing}>
                        {publishForm.processing && <Spinner />}
                        Publish now
                    </Button>
                </form>
            )}

            {(mode === 'changes' || mode === 'decline') && (
                <form onSubmit={onDecide} noValidate className="grid gap-4">
                    <Field
                        id="note"
                        label={
                            mode === 'changes' ? 'What to change' : 'Why not'
                        }
                        hint="We email this to the member."
                        error={decideForm.errors.note}
                    >
                        <textarea
                            id="note"
                            rows={5}
                            maxLength={3000}
                            value={decideForm.data.note}
                            aria-invalid={
                                decideForm.errors.note ? true : undefined
                            }
                            onChange={(e) =>
                                decideForm.setData('note', e.target.value)
                            }
                            className={fieldClass}
                        />
                    </Field>
                    <FieldError
                        message={
                            (decideForm.errors as Record<string, string>)
                                .decision
                        }
                    />
                    <Button
                        type="submit"
                        variant={mode === 'decline' ? 'destructive' : 'default'}
                        disabled={decideForm.processing}
                    >
                        {decideForm.processing && <Spinner />}
                        {mode === 'changes'
                            ? 'Send back for changes'
                            : 'Decline the post'}
                    </Button>
                </form>
            )}
            {dialog}
        </section>
    );
}

function WriterCard({
    post,
    earlier,
    publishedCount,
}: {
    post: Post;
    earlier: Earlier[];
    publishedCount: number;
}) {
    const writer = post.writer;
    const facts = [writer.grade, writer.number, writer.chapter].filter(Boolean);

    return (
        <section className="grid gap-4 rounded-card border border-border bg-background p-5">
            <div className="grid gap-1">
                <h2 className="text-sm text-muted-foreground">Written by</h2>
                <p className="font-semibold">{writer.name}</p>
                {facts.length > 0 && (
                    <p className="text-sm text-muted-foreground">
                        {facts.join(', ')}
                    </p>
                )}
                <p className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                    {writer.member_since &&
                        `Member since ${writer.member_since}.`}
                    {publishedCount === 0 ? (
                        <span className="rounded-full bg-brand-paper px-2 py-0.5 text-xs font-semibold text-foreground ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10">
                            First post
                        </span>
                    ) : (
                        `${publishedCount} published.`
                    )}
                </p>
                <Link
                    href={writer.account_url}
                    className="mt-1 w-fit text-sm font-semibold underline underline-offset-4"
                >
                    Their account
                </Link>
            </div>

            {earlier.length > 0 && (
                <div className="grid gap-2 border-t border-border pt-4">
                    <h3 className="text-sm text-muted-foreground">
                        Their other posts
                    </h3>
                    <ul className="grid gap-3">
                        {earlier.map((item) => (
                            <li key={item.id} className="grid gap-1 text-sm">
                                <Link
                                    href={item.url}
                                    className="font-semibold underline-offset-4 hover:underline"
                                >
                                    {item.title}
                                </Link>
                                <span className="flex flex-wrap items-center gap-2 text-muted-foreground">
                                    <span
                                        className={cn(
                                            'rounded-full px-2 py-0.5 text-xs font-semibold',
                                            statusTone(item.status),
                                        )}
                                    >
                                        {item.status_label}
                                    </span>
                                    {item.date}
                                </span>
                                {item.note && (
                                    <span className="line-clamp-3 border-l-2 border-brand-line pl-2 whitespace-pre-line text-muted-foreground">
                                        {item.note}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}

export default function MemberPostShow({
    post,
    categories,
    earlier,
    published_count: publishedCount,
}: {
    post: Post;
    categories: Option[];
    earlier: Earlier[];
    published_count: number;
}) {
    const [categoryId, setCategoryId] = useState(post.post_category_id);
    const topic = categories.find((item) => item.value === categoryId)?.label;
    const waiting = post.status === 'submitted';
    const stale = waiting && post.days !== null && post.days > post.stale_after;

    return (
        <>
            <Head title={`Member post: ${post.title}`} />
            <div className="w-full max-w-7xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                    <Link
                        href={index()}
                        className="inline-flex items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" aria-hidden />
                        Member posts
                    </Link>
                    <p className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                        <span
                            className={cn(
                                'rounded-full px-2.5 py-0.5 text-sm font-semibold',
                                waiting && post.days !== null
                                    ? stale
                                        ? 'bg-brand-crimson-strong text-white'
                                        : 'text-foreground ring-1 ring-border ring-inset'
                                    : statusTone(post.status),
                            )}
                        >
                            {waiting && post.days !== null
                                ? daysText(post.days)
                                : post.status_label}
                        </span>
                        {post.sent && `Sent ${post.sent}`}
                    </p>
                </div>

                <div className="grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_21rem]">
                    <article className="min-w-0 rounded-card border border-border bg-background px-5 py-8 md:px-10 md:py-12">
                        <div className="mx-auto max-w-3xl">
                            <p className="text-sm text-muted-foreground">
                                As readers will see it
                            </p>
                            {topic && (
                                <p className="mt-6 font-semibold text-brand-crimson-strong capitalize">
                                    {topic}
                                </p>
                            )}
                            <h1
                                className={cn(
                                    'font-display text-heading02 font-black text-balance',
                                    topic ? 'mt-2' : 'mt-6',
                                )}
                            >
                                {post.title}
                            </h1>
                            <p className="mt-4 text-muted-foreground">
                                By{' '}
                                <span className="font-semibold text-foreground">
                                    {post.writer.name}
                                </span>
                                {post.writer.grade && (
                                    <span className="ml-1.5 inline-block rounded-full bg-brand-navy px-2 py-0.5 align-middle text-xs font-semibold text-white dark:bg-brand-on-dark dark:text-brand-navy">
                                        {post.writer.grade}
                                    </span>
                                )}
                                , {post.minutes} min read
                            </p>
                            {post.excerpt && (
                                <p className="mt-6 border-l-2 border-brand-line pl-4 text-muted-foreground">
                                    <span className="sr-only">Summary: </span>
                                    {post.excerpt}
                                </p>
                            )}
                            <div
                                className="article-body mt-8 border-t border-border pt-8"
                                // Cleaned on the server before it reaches the page.
                                dangerouslySetInnerHTML={{ __html: post.html }}
                            />
                            <p className="mt-10 text-sm text-muted-foreground">
                                {post.words.toLocaleString()} words.
                            </p>
                        </div>
                    </article>

                    <div className="grid gap-4 xl:sticky xl:top-6 xl:max-h-[calc(100svh-3rem)] xl:overflow-y-auto">
                        {waiting && (
                            <Decision
                                post={post}
                                categories={categories}
                                categoryId={categoryId}
                                onCategory={setCategoryId}
                            />
                        )}

                        {post.note && !waiting && (
                            <section className="rounded-card border border-border bg-background p-5">
                                <h2 className="text-sm text-muted-foreground">
                                    Note sent to the member
                                </h2>
                                <p className="mt-1 text-sm whitespace-pre-line">
                                    {post.note}
                                </p>
                            </section>
                        )}

                        {(post.edit_post_url || post.public_url) && (
                            <section className="grid gap-2 rounded-card border border-border bg-background p-5">
                                {post.public_url && (
                                    <a
                                        href={post.public_url}
                                        target="_blank"
                                        rel="noopener"
                                        className="inline-flex w-fit items-center gap-1 text-sm font-semibold underline underline-offset-4"
                                    >
                                        Read it on the site
                                        <ExternalLink
                                            className="size-3.5"
                                            aria-hidden
                                        />
                                        <span className="sr-only">
                                            {' '}
                                            (opens in a new tab)
                                        </span>
                                    </a>
                                )}
                                {post.edit_post_url && (
                                    <Link
                                        href={post.edit_post_url}
                                        className="w-fit text-sm font-semibold underline underline-offset-4"
                                    >
                                        Edit the published post
                                    </Link>
                                )}
                            </section>
                        )}

                        <WriterCard
                            post={post}
                            earlier={earlier}
                            publishedCount={publishedCount}
                        />
                    </div>
                </div>
            </div>

            {waiting && (
                <>
                    {/* Narrow screens: the decision comes after the post, so keep a way to it in reach. */}
                    <div className="h-20 xl:hidden" aria-hidden />
                    <div className="fixed inset-x-0 bottom-0 z-30 flex items-center gap-3 border-t border-border bg-background/95 px-4 py-3 backdrop-blur xl:hidden">
                        <p className="min-w-0 flex-1 truncate text-sm">
                            <span className="font-semibold">
                                {post.writer.name}
                            </span>
                            {post.days !== null && (
                                <span className="block text-muted-foreground">
                                    {daysText(post.days)}
                                </span>
                            )}
                        </p>
                        <Button asChild size="sm">
                            <a href="#decision">Decide</a>
                        </Button>
                    </div>
                </>
            )}
        </>
    );
}

MemberPostShow.layout = {
    breadcrumbs: [{ title: 'Member posts', href: index() }],
};
