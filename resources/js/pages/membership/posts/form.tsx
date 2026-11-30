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
import { Notice } from '@/components/notice';
import RichTextEditor from '@/components/rich-text-editor';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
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
}: {
    post: PostData | null;
    categories: Option[];
    upload_url: string;
    min_words: number;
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

    return (
        <>
            <Head title={post ? post.title : 'Write a post'} />
            <div className="@container w-full max-w-4xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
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

                {post?.note && (
                    <div className="mb-6">
                        <Notice tone="info">
                            <span className="font-semibold">
                                The editors asked for changes:{' '}
                            </span>
                            <span className="whitespace-pre-line">
                                {post.note}
                            </span>
                        </Notice>
                    </div>
                )}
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

                <form onSubmit={onSubmit} noValidate className="grid gap-6">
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
                            />
                        </Field>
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
                                <option value="">Let the editors choose</option>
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
                            hint="One or two sentences shown in lists. If you leave it empty, the opening of your post is used."
                            error={form.errors.excerpt}
                            optional
                        >
                            <textarea
                                id="excerpt"
                                rows={2}
                                maxLength={300}
                                value={form.data.excerpt}
                                onChange={(e) =>
                                    form.setData('excerpt', e.target.value)
                                }
                                className={fieldClass}
                            />
                        </Field>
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
                            <p className="text-sm text-muted-foreground">
                                {words.toLocaleString()}{' '}
                                {words === 1 ? 'word' : 'words'}
                                {words < min_words &&
                                    `. At least ${min_words} before you send it.`}
                            </p>
                            <FieldError message={form.errors.content} />
                        </div>
                    </fieldset>
                    <FieldError
                        message={(form.errors as Record<string, string>).submit}
                    />

                    {editable && (
                        <div className="flex flex-wrap items-center gap-3">
                            <Button
                                type="button"
                                size="lg"
                                disabled={form.processing}
                                onClick={onSend}
                            >
                                {form.processing && <Spinner />}
                                Send to the editors
                            </Button>
                            <Button
                                type="submit"
                                size="lg"
                                variant="outline"
                                disabled={form.processing}
                            >
                                Save draft
                            </Button>
                            {post && post.status === 'draft' && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={onDelete}
                                    className="ml-auto"
                                >
                                    Delete
                                </Button>
                            )}
                        </div>
                    )}
                </form>
            </div>
            {dialog}
        </>
    );
}

MemberPostForm.layout = {
    breadcrumbs: [{ title: 'My posts', href: index() }],
};
