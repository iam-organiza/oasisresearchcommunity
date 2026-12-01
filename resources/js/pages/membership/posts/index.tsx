import { Head, Link } from '@inertiajs/react';
import { ExternalLink, PenLine } from 'lucide-react';
import type { ReactNode } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { create, index } from '@/routes/membership/posts';

type Row = {
    id: number;
    title: string;
    status:
        | 'draft'
        | 'submitted'
        | 'changes_requested'
        | 'declined'
        | 'published';
    status_label: string;
    updated: string;
    note: string | null;
    edit_url: string | null;
    public_url: string | null;
    words: number;
    waiting_days: number | null;
    published_on: string | null;
    comments: number | null;
};

const plural = (count: number, one: string, many = `${one}s`) =>
    `${count.toLocaleString('en-NG')} ${count === 1 ? one : many}`;

function Chip({
    tone,
    children,
}: {
    tone: 'solid' | 'alert' | 'quiet';
    children: ReactNode;
}) {
    return (
        <span
            className={cn(
                'inline-flex w-fit shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold',
                tone === 'solid' &&
                    'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy',
                tone === 'alert' && 'bg-brand-crimson-strong text-white',
                tone === 'quiet' &&
                    'bg-brand-paper ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10',
            )}
        >
            {children}
        </span>
    );
}

function Stage({
    title,
    count,
    children,
}: {
    title: string;
    count: number;
    children: ReactNode;
}) {
    return (
        <section className="grid gap-3">
            <h2 className="flex items-center gap-3 font-display text-lg font-bold after:h-px after:flex-1 after:bg-border">
                {title}
                <span className="rounded-full bg-muted px-2 text-sm tabular-nums">
                    {count}
                </span>
            </h2>
            <ul className="divide-y divide-border rounded-card border border-border bg-background">
                {children}
            </ul>
        </section>
    );
}

function PostRow({ post, minWords }: { post: Row; minWords: number }) {
    const short = post.words < minWords;

    return (
        <li className="grid gap-3 p-4 md:px-6">
            <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                <div className="grid min-w-0 gap-1">
                    <p className="font-semibold text-balance">{post.title}</p>
                    <p className="text-sm text-muted-foreground">
                        {post.status === 'submitted' &&
                            post.waiting_days !== null &&
                            (post.waiting_days === 0
                                ? 'Sent today'
                                : `Sent ${plural(post.waiting_days, 'day')} ago`)}
                        {post.status === 'published' &&
                            `Published ${post.published_on ?? ''}${post.comments !== null ? `. ${plural(post.comments, 'comment')}` : ''}`}
                        {(post.status === 'draft' ||
                            post.status === 'changes_requested' ||
                            post.status === 'declined') &&
                            `Last changed ${post.updated}`}
                    </p>
                </div>
                {post.status === 'changes_requested' && (
                    <Chip tone="alert">Changes asked for</Chip>
                )}
                {post.status === 'draft' && (
                    <Chip tone={short ? 'quiet' : 'solid'}>
                        {short
                            ? `${post.words} of ${minWords} words`
                            : `${plural(post.words, 'word')}, ready to send`}
                    </Chip>
                )}
                {post.status === 'submitted' && (
                    <Chip tone="quiet">With the editors</Chip>
                )}
                {post.status === 'published' && (
                    <Chip tone="solid">Published</Chip>
                )}
            </div>

            {post.note && (
                <blockquote className="rounded-control bg-brand-paper p-3 text-sm whitespace-pre-line ring-1 ring-brand-line dark:bg-white/10 dark:ring-white/10">
                    <span className="block text-xs font-semibold text-muted-foreground">
                        {post.status === 'declined'
                            ? 'Why the editors declined it'
                            : 'The editors asked'}
                    </span>
                    {post.note}
                </blockquote>
            )}

            <div className="flex flex-wrap gap-2">
                {post.edit_url && post.status === 'changes_requested' && (
                    <Button asChild size="sm">
                        <Link href={post.edit_url}>Revise and send again</Link>
                    </Button>
                )}
                {post.edit_url && post.status === 'draft' && (
                    <Button
                        asChild
                        size="sm"
                        variant={short ? 'outline' : 'default'}
                    >
                        <Link href={post.edit_url}>
                            {short ? 'Continue writing' : 'Open and send'}
                        </Link>
                    </Button>
                )}
                {post.edit_url && post.status === 'submitted' && (
                    <Button asChild size="sm" variant="outline">
                        <Link href={post.edit_url}>Open it</Link>
                    </Button>
                )}
                {post.public_url && (
                    <Button asChild size="sm" variant="outline">
                        <a href={post.public_url}>
                            Read it on the site
                            <ExternalLink />
                        </a>
                    </Button>
                )}
            </div>
        </li>
    );
}

export default function MyPosts({
    posts,
    kb_url: kbUrl,
    min_words: minWords,
    max_waiting: maxWaiting,
}: {
    posts: Row[];
    kb_url: string;
    min_words: number;
    max_waiting: number;
}) {
    const needsYou = [
        ...posts.filter((post) => post.status === 'changes_requested'),
        ...posts.filter((post) => post.status === 'draft'),
    ];
    const withEditors = posts.filter((post) => post.status === 'submitted');
    const published = posts.filter((post) => post.status === 'published');
    const declined = posts.filter((post) => post.status === 'declined');

    return (
        <>
            <Head title="My posts" />
            <div className="@container w-full max-w-6xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <div className="flex flex-wrap items-start justify-between gap-x-4">
                    <div className="min-w-0 flex-1 basis-72">
                        <Heading
                            title="My posts"
                            description="Write for the Knowledge Base. The editors read each post you send, then publish it with your name and grade, ask for changes, or decline it."
                        />
                    </div>
                    <Button asChild className="mb-8">
                        <Link href={create()}>
                            <PenLine />
                            Write a post
                        </Link>
                    </Button>
                </div>

                <div className="grid items-start gap-8 @4xl:grid-cols-[minmax(0,1fr)_19rem]">
                    <div className="grid min-w-0 gap-8">
                        {posts.length === 0 ? (
                            <div className="rounded-card border border-dashed border-border p-8 text-center">
                                <p className="font-semibold">
                                    You have not written a post yet.
                                </p>
                                <p className="mt-1 text-muted-foreground">
                                    Share what you know about a method, a field
                                    or your research.
                                </p>
                                <Button asChild className="mt-4">
                                    <Link href={create()}>
                                        <PenLine />
                                        Write your first post
                                    </Link>
                                </Button>
                            </div>
                        ) : (
                            <>
                                {needsYou.length > 0 && (
                                    <Stage
                                        title="Needs you"
                                        count={needsYou.length}
                                    >
                                        {needsYou.map((post) => (
                                            <PostRow
                                                key={post.id}
                                                post={post}
                                                minWords={minWords}
                                            />
                                        ))}
                                    </Stage>
                                )}
                                {withEditors.length > 0 && (
                                    <Stage
                                        title="With the editors"
                                        count={withEditors.length}
                                    >
                                        {withEditors.map((post) => (
                                            <PostRow
                                                key={post.id}
                                                post={post}
                                                minWords={minWords}
                                            />
                                        ))}
                                    </Stage>
                                )}
                                {published.length > 0 && (
                                    <Stage
                                        title="Published"
                                        count={published.length}
                                    >
                                        {published.map((post) => (
                                            <PostRow
                                                key={post.id}
                                                post={post}
                                                minWords={minWords}
                                            />
                                        ))}
                                    </Stage>
                                )}
                                {declined.length > 0 && (
                                    <details className="group">
                                        <summary className="w-fit cursor-pointer font-semibold">
                                            Declined ({declined.length})
                                        </summary>
                                        <ul className="mt-3 divide-y divide-border rounded-card border border-border bg-background">
                                            {declined.map((post) => (
                                                <PostRow
                                                    key={post.id}
                                                    post={post}
                                                    minWords={minWords}
                                                />
                                            ))}
                                        </ul>
                                    </details>
                                )}
                            </>
                        )}
                    </div>

                    <aside className="grid gap-4 rounded-card border border-border bg-background p-6 @4xl:sticky @4xl:top-6">
                        <h2 className="font-semibold">How it works</h2>
                        <ul className="grid gap-3 text-sm">
                            <li>
                                <span className="font-semibold">Write</span>{' '}
                                <span className="text-muted-foreground">
                                    about a method, a field or your research.
                                    Only you see it until you send it.
                                </span>
                            </li>
                            <li>
                                <span className="font-semibold">
                                    At least {minWords} words
                                </span>{' '}
                                <span className="text-muted-foreground">
                                    before you can send it to the editors.
                                </span>
                            </li>
                            <li>
                                <span className="font-semibold">
                                    Up to {maxWaiting} at a time
                                </span>{' '}
                                <span className="text-muted-foreground">
                                    with the editors. You can take one back to
                                    change it while it waits.
                                </span>
                            </li>
                            <li>
                                <span className="font-semibold">Published</span>{' '}
                                <span className="text-muted-foreground">
                                    posts carry your name and grade. The editors
                                    may change the title.
                                </span>
                            </li>
                        </ul>
                        <a
                            href={kbUrl}
                            className="inline-flex w-fit items-center gap-1 text-sm font-semibold underline underline-offset-4"
                        >
                            Read the Knowledge Base
                            <ExternalLink className="size-3.5" aria-hidden />
                        </a>
                    </aside>
                </div>
            </div>
        </>
    );
}

MyPosts.layout = {
    breadcrumbs: [{ title: 'My posts', href: index() }],
};
