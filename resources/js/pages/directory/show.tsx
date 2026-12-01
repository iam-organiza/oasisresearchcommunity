import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download, ExternalLink, EyeOff } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import {
    initials,
    lastDirectory,
    workLine,
} from '@/components/membership/directory';
import type { DirectoryCard } from '@/components/membership/directory';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { profile } from '@/routes/membership';
import { index } from '@/routes/members';

type Entry = DirectoryCard & {
    bio: string | null;
    orcid: string | null;
    links: { label: string; url: string }[];
    publications: {
        title: string;
        venue: string;
        year: number;
        link: string | null;
    }[];
    cv: { url: string; type: string | null; size: number | null } | null;
    member_since: number;
    chapter_url: string | null;
    is_me: boolean;
    hidden: { details: boolean; cv: boolean; no_cv: boolean } | null;
};

const fellowFill =
    'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy';

const fileSize = (bytes: number) =>
    bytes >= 1024 * 1024
        ? `${(bytes / (1024 * 1024)).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;

/** A link off the site: new tab, no referrer, and said so for screen readers. */
function Outbound({ href, children }: { href: string; children: ReactNode }) {
    return (
        <a
            href={href}
            target="_blank"
            rel="noopener noreferrer nofollow"
            className="font-semibold underline underline-offset-4"
        >
            {children}
            <ExternalLink
                className="ml-1 inline size-3.5 align-[-0.125em]"
                aria-hidden
            />
            <span className="sr-only"> (opens in a new tab)</span>
        </a>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="grid gap-3">
            <h2 className="flex items-center gap-4 font-display text-lg font-bold after:h-px after:flex-1 after:bg-border">
                {title}
            </h2>
            {children}
        </section>
    );
}

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="min-w-0 font-semibold break-words">{children}</dd>
        </div>
    );
}

/** What other members don't see, said on the member's own entry. */
function OwnEntryNote({ member }: { member: Entry }) {
    const hidden = member.hidden;
    const notes: string[] = [];

    if (hidden?.details) {
        notes.push('Your work, areas, links, bio and publications are hidden.');
    } else if (hidden?.cv) {
        notes.push('Your CV is not shared.');
    } else if (hidden?.no_cv) {
        notes.push('You have not uploaded a CV.');
    }

    return (
        <p className="mb-6 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-card border border-border bg-muted p-4 text-sm">
            <EyeOff className="size-4 shrink-0" aria-hidden />
            <span>
                This is how other members see you.
                {notes.length > 0 && ` ${notes.join(' ')}`}
            </span>
            <Link
                href={profile()}
                className="font-semibold underline underline-offset-4"
            >
                Change this on your research profile
            </Link>
        </p>
    );
}

export default function DirectoryShow({ member }: { member: Entry }) {
    const work = workLine(member);
    const fellow = member.grade_key === 'fellow';
    // Back to the directory as they left it, when they came from it.
    const [back, setBack] = useState(index.url());

    useEffect(() => {
        const last = lastDirectory();

        if (last?.startsWith(`${index.url()}?`)) {
            setBack(last);
        }
    }, []);

    const hasLinks = Boolean(member.orcid) || member.links.length > 0;

    return (
        <>
            <Head title={member.name} />
            <div className="@container w-full max-w-6xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Link
                    href={back}
                    className="mb-6 inline-flex items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" aria-hidden />
                    Member directory
                </Link>

                {member.is_me && <OwnEntryNote member={member} />}

                <header className="relative flex flex-wrap items-start gap-x-6 gap-y-4 overflow-clip rounded-card border border-brand-line bg-brand-paper p-6 md:p-8 dark:border-white/10 dark:bg-brand-night-raised">
                    <span
                        aria-hidden
                        className="absolute inset-y-0 left-0 w-1.5 bg-brand-crimson-strong dark:bg-brand-crimson"
                    />
                    <span
                        aria-hidden
                        className={cn(
                            'flex size-16 shrink-0 items-center justify-center rounded-full font-display text-xl font-bold @2xl:size-20 @2xl:text-2xl',
                            fellow
                                ? fellowFill
                                : 'bg-background text-brand-navy ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:text-white dark:ring-white/10',
                        )}
                    >
                        {initials(member.name)}
                    </span>
                    <div className="min-w-0 flex-1 basis-64">
                        <h1 className="font-display text-heading02 leading-tight font-bold text-balance">
                            {member.name}
                        </h1>
                        <p className="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-muted-foreground">
                            <span
                                className={cn(
                                    'rounded-full px-2.5 py-0.5 text-sm font-semibold',
                                    fellow
                                        ? fellowFill
                                        : 'text-foreground ring-1 ring-border ring-inset',
                                )}
                            >
                                {member.grade}
                            </span>
                            {member.chapter && (
                                <span>{member.chapter} chapter</span>
                            )}
                        </p>
                        {work && (
                            <p className="mt-3 max-w-prose text-lg">{work}</p>
                        )}
                    </div>
                </header>

                <div className="mt-8 grid items-start gap-8 @4xl:grid-cols-[minmax(0,1fr)_18rem] @4xl:gap-12">
                    <aside className="grid gap-5 rounded-card border border-border bg-background p-6 @4xl:sticky @4xl:top-6 @4xl:order-last">
                        {member.cv && (
                            <div className="grid gap-1.5">
                                <Button asChild>
                                    {/* A file download, so a plain link. */}
                                    <a href={member.cv.url}>
                                        <Download />
                                        Download CV
                                    </a>
                                </Button>
                                {(member.cv.type || member.cv.size) && (
                                    <p className="text-center text-sm text-muted-foreground">
                                        {[
                                            member.cv.type,
                                            member.cv.size &&
                                                fileSize(member.cv.size),
                                        ]
                                            .filter(Boolean)
                                            .join(', ')}
                                    </p>
                                )}
                            </div>
                        )}
                        <dl className="grid grid-cols-3 gap-4 @4xl:grid-cols-1">
                            <Fact label="Grade">{member.grade}</Fact>
                            {member.chapter && (
                                <Fact label="Chapter">{member.chapter}</Fact>
                            )}
                            <Fact label="Joined">{member.member_since}</Fact>
                        </dl>
                        {member.chapter_url && (
                            <Link
                                href={member.chapter_url}
                                className="text-sm font-semibold underline underline-offset-4"
                            >
                                Other members in the {member.chapter} chapter
                            </Link>
                        )}
                        {member.shows_details && hasLinks && (
                            <div className="grid gap-2 border-t border-border pt-5">
                                <h2 className="text-sm text-muted-foreground">
                                    Elsewhere
                                </h2>
                                <ul className="grid gap-2">
                                    {member.orcid && (
                                        <li className="grid gap-0.5">
                                            <Outbound
                                                href={`https://orcid.org/${member.orcid}`}
                                            >
                                                ORCID
                                            </Outbound>
                                            <span className="text-sm text-muted-foreground tabular-nums">
                                                {member.orcid}
                                            </span>
                                        </li>
                                    )}
                                    {member.links.map((link) => (
                                        <li key={link.label}>
                                            <Outbound href={link.url}>
                                                {link.label}
                                            </Outbound>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </aside>

                    {!member.shows_details ? (
                        <div className="rounded-card border border-dashed border-border p-8 text-center">
                            <p className="font-semibold">
                                {member.is_me
                                    ? 'You share only your name, grade and chapter.'
                                    : 'This member shares only their name, grade and chapter.'}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {member.is_me
                                    ? 'Show your details on your research profile so members with the same interests can find you.'
                                    : 'Their work, research areas and publications are not shown.'}
                            </p>
                        </div>
                    ) : (
                        <div className="grid min-w-0 gap-10">
                            {member.bio && (
                                <Section title="About">
                                    <p className="max-w-prose whitespace-pre-line">
                                        {member.bio}
                                    </p>
                                </Section>
                            )}

                            {member.areas.length > 0 && (
                                <Section title="Research areas">
                                    <ul className="flex flex-wrap gap-2">
                                        {member.areas.map((area) => (
                                            <li key={area}>
                                                <Link
                                                    href={index.url({
                                                        query: { area },
                                                    })}
                                                    title={`Members working on ${area}`}
                                                    className="inline-flex rounded-full bg-brand-paper px-3 py-1 text-sm font-medium ring-1 ring-brand-line ring-inset hover:bg-brand-line/60 focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none dark:bg-white/10 dark:ring-white/10 dark:hover:bg-white/20"
                                                >
                                                    {area}
                                                </Link>
                                            </li>
                                        ))}
                                    </ul>
                                    <p className="text-sm text-muted-foreground">
                                        Choose an area to see every member
                                        working on it.
                                    </p>
                                </Section>
                            )}

                            {member.publications.length > 0 && (
                                <Section
                                    title={`Publications (${member.publications.length})`}
                                >
                                    <ol className="grid gap-5">
                                        {member.publications.map(
                                            (publication, i) => (
                                                <li
                                                    key={i}
                                                    className="grid gap-x-5 gap-y-0.5 @md:grid-cols-[3.5rem_minmax(0,1fr)]"
                                                >
                                                    <p className="font-display font-bold text-muted-foreground tabular-nums @md:row-span-2">
                                                        {publication.year}
                                                    </p>
                                                    <p className="font-semibold">
                                                        {publication.link ? (
                                                            <Outbound
                                                                href={
                                                                    publication.link
                                                                }
                                                            >
                                                                {
                                                                    publication.title
                                                                }
                                                            </Outbound>
                                                        ) : (
                                                            publication.title
                                                        )}
                                                    </p>
                                                    <p className="text-sm text-muted-foreground">
                                                        {publication.venue}
                                                    </p>
                                                </li>
                                            ),
                                        )}
                                    </ol>
                                </Section>
                            )}

                            {!member.bio &&
                                member.areas.length === 0 &&
                                member.publications.length === 0 && (
                                    <p className="text-muted-foreground">
                                        {member.is_me
                                            ? 'Add a bio, research areas or publications on your research profile.'
                                            : 'No bio, research areas or publications yet.'}
                                    </p>
                                )}
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

DirectoryShow.layout = {
    breadcrumbs: [{ title: 'Member directory', href: index() }],
};
