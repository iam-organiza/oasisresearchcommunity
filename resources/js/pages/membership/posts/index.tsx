import { Head, Link } from '@inertiajs/react';
import { ExternalLink, PenLine } from 'lucide-react';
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
};

const TONE: Record<Row['status'], string> = {
    draft: 'bg-muted text-foreground',
    submitted: 'bg-sky-100 text-sky-950 dark:bg-sky-400/20 dark:text-sky-100',
    changes_requested:
        'bg-amber-100 text-amber-950 dark:bg-amber-400/20 dark:text-amber-100',
    declined: 'bg-muted text-muted-foreground',
    published:
        'bg-emerald-100 text-emerald-950 dark:bg-emerald-400/20 dark:text-emerald-100',
};

export default function MyPosts({
    posts,
    kb_url,
}: {
    posts: Row[];
    kb_url: string;
}) {
    return (
        <>
            <Head title="My posts" />
            <div className="@container w-full max-w-5xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="My posts"
                    description="Write for the Knowledge Base. The editors read each post you send, then publish it with your name and grade, ask for changes, or decline it."
                />

                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-heading03 font-semibold">Your posts</h2>
                    <Button asChild>
                        <Link href={create()}>
                            <PenLine />
                            Write a post
                        </Link>
                    </Button>
                </div>

                {posts.length === 0 ? (
                    <div className="rounded-card border border-dashed border-border p-8 text-center">
                        <p className="font-semibold">
                            You have not written a post yet.
                        </p>
                        <p className="mt-1 text-muted-foreground">
                            Share what you know about a method, a field or your
                            research.{' '}
                            <a
                                href={kb_url}
                                className="font-semibold underline underline-offset-4"
                            >
                                See the Knowledge Base
                            </a>{' '}
                            for the kind of thing readers like.
                        </p>
                    </div>
                ) : (
                    <ul className="divide-y divide-border rounded-card border border-border bg-background">
                        {posts.map((post) => (
                            <li
                                key={post.id}
                                className="grid gap-2 p-4 md:px-6"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                                    <p className="min-w-0 font-semibold">
                                        {post.edit_url ? (
                                            <Link
                                                href={post.edit_url}
                                                className="underline-offset-4 hover:underline"
                                            >
                                                {post.title}
                                            </Link>
                                        ) : (
                                            post.title
                                        )}
                                    </p>
                                    <span
                                        className={cn(
                                            'rounded-full px-3 py-1 text-xs font-semibold',
                                            TONE[post.status],
                                        )}
                                    >
                                        {post.status_label}
                                    </span>
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    Last changed {post.updated}
                                </p>
                                {post.note && (
                                    <p className="rounded-lg bg-muted/60 p-3 text-sm whitespace-pre-line">
                                        <span className="font-semibold">
                                            The editors:{' '}
                                        </span>
                                        {post.note}
                                    </p>
                                )}
                                {post.public_url && (
                                    <a
                                        href={post.public_url}
                                        className="inline-flex w-fit items-center gap-1 text-sm font-semibold underline underline-offset-4"
                                    >
                                        Read it on the site
                                        <ExternalLink
                                            className="size-3.5"
                                            aria-hidden
                                        />
                                    </a>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

MyPosts.layout = {
    breadcrumbs: [{ title: 'My posts', href: index() }],
};
