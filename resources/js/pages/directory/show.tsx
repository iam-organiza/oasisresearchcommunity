import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download, ExternalLink } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { profile } from '@/routes/membership';
import { index } from '@/routes/members';
import { workLine } from '@/components/membership/directory';
import type { DirectoryCard } from '@/components/membership/directory';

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
    cv: string | null;
    is_me: boolean;
};

/** A link off the site: new tab, no referrer, and said so for screen readers. */
function Outbound({ href, children }: { href: string; children: ReactNode }) {
    return (
        <a
            href={href}
            target="_blank"
            rel="noopener noreferrer nofollow"
            className="inline-flex items-center gap-1 font-semibold underline underline-offset-4"
        >
            {children}
            <ExternalLink className="size-3.5" aria-hidden />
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

export default function DirectoryShow({ member }: { member: Entry }) {
    const work = workLine(member);

    return (
        <>
            <Head title={member.name} />
            <div className="@container w-full max-w-4xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Link
                    href={index()}
                    className="mb-6 inline-flex items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" aria-hidden />
                    Member directory
                </Link>

                {member.is_me && (
                    <p className="mb-6 rounded-card border border-border bg-muted p-4 text-sm">
                        This is how other members see you.{' '}
                        <Link
                            href={profile()}
                            className="font-semibold underline underline-offset-4"
                        >
                            Edit your research profile
                        </Link>
                    </p>
                )}

                <header className="relative overflow-clip rounded-card border border-brand-line bg-brand-paper p-6 md:p-8 dark:border-white/10 dark:bg-brand-night-raised">
                    <span
                        aria-hidden
                        className="absolute inset-y-0 left-0 w-1.5 bg-brand-crimson-strong dark:bg-brand-crimson"
                    />
                    <h1 className="font-display text-heading02 leading-tight font-bold text-balance">
                        {member.name}
                    </h1>
                    <p className="mt-1 text-muted-foreground">
                        {member.grade}
                        {member.chapter && `, ${member.chapter} chapter`}
                    </p>
                    {work && <p className="mt-4">{work}</p>}
                    {member.cv && (
                        <div className="mt-6">
                            <Button asChild>
                                {/* A file download, so a plain link. */}
                                <a href={member.cv}>
                                    <Download />
                                    Download CV
                                </a>
                            </Button>
                        </div>
                    )}
                </header>

                {!member.shows_details ? (
                    <p className="mt-8 text-muted-foreground">
                        {member.is_me
                            ? 'You share only your name, grade and chapter.'
                            : 'This member shares only their name, grade and chapter.'}
                    </p>
                ) : (
                    <div className="mt-10 grid gap-10">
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
                                        <li
                                            key={area}
                                            className="rounded-full bg-brand-paper px-3 py-1 text-sm font-medium ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10"
                                        >
                                            {area}
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                        )}

                        {(member.orcid || member.links.length > 0) && (
                            <Section title="Elsewhere">
                                <ul className="grid gap-2 @md:grid-cols-2">
                                    {member.orcid && (
                                        <li>
                                            <Outbound
                                                href={`https://orcid.org/${member.orcid}`}
                                            >
                                                ORCID {member.orcid}
                                            </Outbound>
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
                            </Section>
                        )}

                        {member.publications.length > 0 && (
                            <Section
                                title={`Publications (${member.publications.length})`}
                            >
                                <ol className="grid gap-4">
                                    {member.publications.map(
                                        (publication, i) => (
                                            <li
                                                key={i}
                                                className="grid gap-0.5"
                                            >
                                                <p className="font-semibold">
                                                    {publication.link ? (
                                                        <Outbound
                                                            href={
                                                                publication.link
                                                            }
                                                        >
                                                            {publication.title}
                                                        </Outbound>
                                                    ) : (
                                                        publication.title
                                                    )}
                                                </p>
                                                <p className="text-sm text-muted-foreground">
                                                    {publication.venue},{' '}
                                                    {publication.year}
                                                </p>
                                            </li>
                                        ),
                                    )}
                                </ol>
                            </Section>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

DirectoryShow.layout = {
    breadcrumbs: [{ title: 'Member directory', href: index() }],
};
