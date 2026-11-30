import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ExternalLink } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import {
    Field,
    FieldError,
    fieldClass,
    selectClass,
} from '@/components/membership/form-bits';
import type { Option } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { decide, index, publish } from '@/routes/admin/member-posts';

type Post = {
    id: number;
    title: string;
    excerpt: string | null;
    html: string;
    words: number;
    status: string;
    status_label: string;
    note: string | null;
    sent: string | null;
    post_category_id: string;
    writer: {
        name: string;
        grade: string | null;
        number: string | null;
        chapter: string | null;
        account_url: string;
    };
    edit_post_url: string | null;
    public_url: string | null;
};

/** Publish, ask for changes or decline: one choice at a time. */
function Decision({ post, categories }: { post: Post; categories: Option[] }) {
    const { confirm, dialog } = useConfirm();
    const [mode, setMode] = useState<'publish' | 'changes' | 'decline'>(
        'publish',
    );
    const publishForm = useForm({ post_category_id: post.post_category_id });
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
            publishForm.post(publish.url(post.id));
        }
    };

    const onDecide = (event: FormEvent) => {
        event.preventDefault();
        decideForm.transform((data) => ({ ...data, decision: mode }));
        decideForm.post(decide.url(post.id), { preserveScroll: true });
    };

    const choices: { value: typeof mode; label: string }[] = [
        { value: 'publish', label: 'Publish' },
        { value: 'changes', label: 'Ask for changes' },
        { value: 'decline', label: 'Decline' },
    ];

    return (
        <section className="grid gap-4 rounded-card border border-border bg-background p-6">
            <h2 className="font-semibold">Your decision</h2>
            <div
                role="radiogroup"
                aria-label="Decision"
                className="grid grid-cols-3 gap-1 rounded-control bg-muted p-1"
            >
                {choices.map((choice) => (
                    <button
                        key={choice.value}
                        type="button"
                        role="radio"
                        aria-checked={mode === choice.value}
                        onClick={() => setMode(choice.value)}
                        className={
                            mode === choice.value
                                ? 'rounded-md bg-background px-2 py-1.5 text-sm font-semibold shadow-sm'
                                : 'rounded-md px-2 py-1.5 text-sm text-muted-foreground hover:text-foreground'
                        }
                    >
                        {choice.label}
                    </button>
                ))}
            </div>

            {mode === 'publish' ? (
                <form onSubmit={onPublish} className="grid gap-4">
                    <Field
                        id="post_category_id"
                        label="Topic"
                        error={publishForm.errors.post_category_id}
                        optional
                    >
                        <select
                            id="post_category_id"
                            value={publishForm.data.post_category_id}
                            onChange={(e) =>
                                publishForm.setData(
                                    'post_category_id',
                                    e.target.value,
                                )
                            }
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
            ) : (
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

export default function MemberPostShow({
    post,
    categories,
}: {
    post: Post;
    categories: Option[];
}) {
    const writer = post.writer;

    return (
        <>
            <Head title={`Member post: ${post.title}`} />
            <div className="@container w-full max-w-6xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Link
                    href={index()}
                    className="mb-6 inline-flex items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" aria-hidden />
                    Member posts
                </Link>
                <Heading
                    title={post.title}
                    description={`${post.status_label}. ${post.words.toLocaleString()} words${post.sent ? `, sent ${post.sent}` : ''}.`}
                />

                <div className="grid items-start gap-8 @4xl:grid-cols-[minmax(0,1fr)_20rem]">
                    <article className="min-w-0 rounded-card border border-border bg-background p-6 md:p-10">
                        <p className="text-sm text-muted-foreground">
                            As readers will see it
                        </p>
                        <h2 className="mt-2 font-display text-heading02 font-black text-balance">
                            {post.title}
                        </h2>
                        {post.excerpt && (
                            <p className="mt-3 text-muted-foreground">
                                {post.excerpt}
                            </p>
                        )}
                        <div
                            className="article-body mt-8"
                            // Cleaned on the server before it reaches the page.
                            dangerouslySetInnerHTML={{ __html: post.html }}
                        />
                    </article>

                    <div className="-order-1 grid gap-4 @4xl:sticky @4xl:top-6 @4xl:order-none">
                        <section className="grid gap-1 rounded-card border border-border bg-background p-6">
                            <p className="text-sm text-muted-foreground">
                                Written by
                            </p>
                            <p className="font-semibold">{writer.name}</p>
                            <p className="text-sm text-muted-foreground">
                                {[writer.grade, writer.number, writer.chapter]
                                    .filter(Boolean)
                                    .join(', ')}
                            </p>
                            <Link
                                href={writer.account_url}
                                className="mt-1 w-fit text-sm font-semibold underline underline-offset-4"
                            >
                                Their account
                            </Link>
                        </section>

                        {post.status === 'submitted' && (
                            <Decision post={post} categories={categories} />
                        )}

                        {post.note && post.status !== 'submitted' && (
                            <section className="rounded-card border border-border bg-background p-6">
                                <p className="text-sm text-muted-foreground">
                                    Note sent to the member
                                </p>
                                <p className="mt-1 text-sm whitespace-pre-line">
                                    {post.note}
                                </p>
                            </section>
                        )}

                        {(post.edit_post_url || post.public_url) && (
                            <section className="grid gap-2 rounded-card border border-border bg-background p-6">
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
                    </div>
                </div>
            </div>
        </>
    );
}

MemberPostShow.layout = {
    breadcrumbs: [{ title: 'Member posts', href: index() }],
};
