import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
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
import RichTextEditor from '@/components/rich-text-editor';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import {
    destroy,
    index,
    store,
    takeBack,
    update,
} from '@/routes/membership/posts';

type PostData = {
    id: number;
    title: string;
    excerpt: string;
    content: string;
    post_category_id: string;
    status: string;
    status_label: string;
    note: string | null;
    editable: boolean;
    words: number;
};

const countWords = (html: string) =>
    html
        .replace(/<[^>]*>/g, ' ')
        .split(/\s+/)
        .filter(Boolean).length;

export default function MemberPostForm({
    post,
    categories,
    upload_url,
    min_words,
    byline,
}: {
    post: PostData | null;
    categories: Option[];
    upload_url: string;
    min_words: number;
    byline: { name: string; grade: string | null };
}) {
    const { confirm, dialog } = useConfirm();
    const form = useForm({
        title: post?.title ?? '',
        excerpt: post?.excerpt ?? '',
        content: post?.content ?? '',
        post_category_id: post?.post_category_id ?? '',
        send: false,
    });
    const editable = post ? post.editable : true;
    const words = countWords(form.data.content);
    const enough = words >= min_words;
    const share = Math.min(100, (words / min_words) * 100);
    const status = form.processing
        ? 'Saving…'
        : form.isDirty
          ? 'You have unsaved changes.'
          : post
            ? 'All changes saved.'
            : 'Not saved yet.';

    const save = (send: boolean) => {
        form.transform((data) => ({ ...data, send }));
        const options = {
            preserveScroll: true,
            onError: () =>
                requestAnimationFrame(() =>
                    document
                        .querySelector<HTMLElement>('[aria-invalid="true"]')
                        ?.focus(),
                ),
        };
        if (post) {
            form.put(update.url(post.id), options);
        } else {
            form.post(store.url(), options);
        }
    };

    const onSubmit = (event: FormEvent) => {
        event.preventDefault();
        save(false);
    };

    const onSend = async () => {
        if (
            await confirm({
                title: 'Send it to the editors?',
                description:
                    'You cannot change it while they read it, unless you take it back. We email you when they decide.',
                confirmLabel: 'Send',
            })
        ) {
            save(true);
        }
    };

    const onDelete = async () => {
        if (
            post &&
            (await confirm({
                title: 'Delete this post?',
                description: 'This cannot be undone.',
                confirmLabel: 'Delete',
                tone: 'danger',
            }))
        ) {
            router.delete(destroy.url(post.id));
        }
    };

    const actions = (
        <div className="grid gap-2">
            <Button
                type="button"
                disabled={form.processing || !enough}
                onClick={onSend}
            >
                {form.processing && <Spinner />}
                Send to the editors
            </Button>
            <Button
                type="submit"
                form="post-form"
                variant="outline"
                disabled={form.processing || (post !== null && !form.isDirty)}
            >
                Save draft
            </Button>
        </div>
    );

    return (
        <>
            <Head title={post ? post.title : 'Write a post'} />
            <div className="@container w-full max-w-7xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Link
                    href={index()}
                    className="mb-6 inline-flex items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" aria-hidden />
                    My posts
                </Link>
                <Heading
                    title={post ? post.title : 'Write a post'}
                    description={
                        post
                            ? `${post.status_label}.`
                            : 'Only you can see it until you send it to the editors.'
                    }
                />

                {post?.status === 'submitted' && (
                    <div className="mb-6 flex flex-wrap items-center gap-3 rounded-card border border-border bg-muted/40 p-4">
                        <p className="min-w-0 flex-1">
                            The editors are reading it. To change something,
                            take it back first.
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    takeBack.url(post.id),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Take it back
                        </Button>
                    </div>
                )}

                <div className="grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
                    <form
                        id="post-form"
                        onSubmit={onSubmit}
                        noValidate
                        className="grid min-w-0 gap-6"
                    >
                        <fieldset
                            disabled={!editable}
                            className="grid gap-6 rounded-card border border-border bg-background p-6 md:p-8"
                        >
                            <Field
                                id="title"
                                label="Title"
                                error={form.errors.title}
                            >
                                <Input
                                    id="title"
                                    maxLength={200}
                                    value={form.data.title}
                                    aria-invalid={
                                        form.errors.title ? true : undefined
                                    }
                                    onChange={(e) =>
                                        form.setData('title', e.target.value)
                                    }
                                    className="h-12 font-display text-lg font-bold"
                                />
                            </Field>
                            <div className="grid gap-6 @2xl:grid-cols-[16rem_minmax(0,1fr)]">
                                <Field
                                    id="post_category_id"
                                    label="Topic"
                                    hint="The editors may change it."
                                    error={form.errors.post_category_id}
                                    optional
                                >
                                    <select
                                        id="post_category_id"
                                        value={form.data.post_category_id}
                                        onChange={(e) =>
                                            form.setData(
                                                'post_category_id',
                                                e.target.value,
                                            )
                                        }
                                        className={selectClass}
                                    >
                                        <option value="">
                                            Let the editors choose
                                        </option>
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
                                <Field
                                    id="excerpt"
                                    label="Summary"
                                    hint="One or two sentences shown in lists. Leave it empty to use your opening."
                                    error={form.errors.excerpt}
                                    optional
                                >
                                    <textarea
                                        id="excerpt"
                                        rows={2}
                                        maxLength={300}
                                        value={form.data.excerpt}
                                        onChange={(e) =>
                                            form.setData(
                                                'excerpt',
                                                e.target.value,
                                            )
                                        }
                                        className={fieldClass}
                                    />
                                </Field>
                            </div>
                            <div className="grid gap-2">
                                <p id="content-label" className="font-semibold">
                                    Your post
                                </p>
                                <div
                                    aria-invalid={
                                        form.errors.content ? true : undefined
                                    }
                                    tabIndex={-1}
                                >
                                    <RichTextEditor
                                        id="content"
                                        value={form.data.content}
                                        onChange={(html) =>
                                            form.setData('content', html)
                                        }
                                        uploadUrl={upload_url}
                                        allowHtml={false}
                                        labelledBy="content-label"
                                    />
                                </div>
                                <FieldError message={form.errors.content} />
                            </div>
                        </fieldset>
                        <FieldError
                            message={
                                (form.errors as Record<string, string>).submit
                            }
                        />
                    </form>

                    <aside className="-order-1 grid gap-4 xl:sticky xl:top-6 xl:order-none">
                        {post?.note && (
                            <section className="rounded-card border-2 border-brand-crimson-strong bg-background p-5">
                                <h2 className="text-sm font-semibold">
                                    The editors asked
                                </h2>
                                <p className="mt-1 text-sm whitespace-pre-line">
                                    {post.note}
                                </p>
                            </section>
                        )}

                        {editable && (
                            <section className="hidden gap-4 rounded-card border border-border bg-background p-5 xl:grid">
                                <div className="grid gap-2">
                                    <p className="flex items-baseline justify-between gap-3">
                                        <span className="font-display text-heading03 font-bold tabular-nums">
                                            {words.toLocaleString()}{' '}
                                            {words === 1 ? 'word' : 'words'}
                                        </span>
                                        <span
                                            className={cn(
                                                'text-sm',
                                                enough
                                                    ? 'text-muted-foreground'
                                                    : 'font-semibold',
                                            )}
                                        >
                                            {enough
                                                ? 'Long enough to send'
                                                : `${min_words - words} more to send`}
                                        </span>
                                    </p>
                                    <div
                                        role="progressbar"
                                        aria-label={`Words towards the ${min_words} needed`}
                                        aria-valuemin={0}
                                        aria-valuemax={min_words}
                                        aria-valuenow={Math.min(
                                            words,
                                            min_words,
                                        )}
                                        className="h-2 overflow-hidden rounded-full bg-muted"
                                    >
                                        <div
                                            className="h-full bg-brand-navy transition-[width] dark:bg-brand-on-dark"
                                            style={{ width: `${share}%` }}
                                        />
                                    </div>
                                </div>
                                {actions}
                                <p
                                    className="text-sm text-muted-foreground"
                                    role="status"
                                >
                                    {status}
                                </p>
                                {post && post.status === 'draft' && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={onDelete}
                                        className="w-fit"
                                    >
                                        Delete this draft
                                    </Button>
                                )}
                            </section>
                        )}

                        <section className="hidden rounded-card border border-border bg-background p-5 xl:block">
                            <h2 className="text-sm font-semibold text-muted-foreground">
                                When it is published
                            </h2>
                            <p className="mt-2 font-display text-lg leading-snug font-bold text-balance">
                                {form.data.title.trim() || 'Your title'}
                            </p>
                            <p className="mt-1 text-sm">
                                By{' '}
                                <span className="font-semibold">
                                    {byline.name}
                                </span>
                                {byline.grade && `, ${byline.grade}`}
                            </p>
                            {form.data.excerpt.trim() && (
                                <p className="mt-2 text-sm text-muted-foreground">
                                    {form.data.excerpt.trim()}
                                </p>
                            )}
                        </section>
                    </aside>
                </div>
            </div>

            {editable && (
                <>
                    {/* Narrow screens: the word count and the actions stay in reach. */}
                    <div className="h-24 xl:hidden" aria-hidden />
                    <div className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-background/95 px-4 py-3 backdrop-blur xl:hidden">
                        <div className="flex items-center gap-3">
                            <p className="min-w-0 flex-1 text-sm">
                                <span className="block font-semibold tabular-nums">
                                    {words.toLocaleString()}{' '}
                                    {words === 1 ? 'word' : 'words'}
                                    {!enough && ` of ${min_words}`}
                                </span>
                                <span className="block truncate text-muted-foreground">
                                    {status}
                                </span>
                            </p>
                            <Button
                                type="submit"
                                form="post-form"
                                size="sm"
                                variant="outline"
                                disabled={
                                    form.processing ||
                                    (post !== null && !form.isDirty)
                                }
                            >
                                Save
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                disabled={form.processing || !enough}
                                onClick={onSend}
                            >
                                Send
                            </Button>
                        </div>
                    </div>
                </>
            )}
            {dialog}
        </>
    );
}

MemberPostForm.layout = {
    breadcrumbs: [{ title: 'My posts', href: index() }],
};
