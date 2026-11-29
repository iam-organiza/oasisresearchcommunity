import { Head, Link, router } from '@inertiajs/react';
import { EyeOff, Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { selectClass } from '@/components/membership/form-bits';
import type { Option } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { profile } from '@/routes/membership';
import { index } from '@/routes/members';
import { workLine } from '@/components/membership/directory';
import type { DirectoryCard } from '@/components/membership/directory';

type Filters = { search: string; grade: string; chapter: string };

function MemberCard({ member }: { member: DirectoryCard }) {
    const work = workLine(member);
    const shown = member.areas.slice(0, 4);

    return (
        <li
            className={cn(
                'relative grid content-start gap-3 rounded-card border border-border bg-background p-5',
                'focus-within:ring-3 focus-within:ring-ring/40 hover:border-brand-navy/30 dark:hover:border-white/30',
            )}
        >
            <div>
                <h2 className="font-display text-lg leading-snug font-bold text-balance">
                    {/* The whole card opens the entry; the link carries the name for screen readers. */}
                    <Link
                        href={member.url}
                        className="outline-none after:absolute after:inset-0 after:rounded-card"
                    >
                        {member.name}
                    </Link>
                </h2>
                <p className="mt-0.5 text-sm text-muted-foreground">
                    {member.grade}
                    {member.chapter && `, ${member.chapter} chapter`}
                </p>
            </div>
            {work && <p className="text-sm">{work}</p>}
            {shown.length > 0 && (
                <ul
                    aria-label="Research areas"
                    className="flex flex-wrap gap-1.5"
                >
                    {shown.map((area) => (
                        <li
                            key={area}
                            className="rounded-full bg-brand-paper px-2.5 py-0.5 text-xs font-medium ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10"
                        >
                            {area}
                        </li>
                    ))}
                    {member.areas.length > shown.length && (
                        <li className="px-1 py-0.5 text-xs text-muted-foreground">
                            +{member.areas.length - shown.length} more
                        </li>
                    )}
                </ul>
            )}
        </li>
    );
}

export default function DirectoryIndex({
    members,
    filters,
    grades,
    chapters,
    me,
}: {
    members: {
        data: DirectoryCard[];
        prev_page_url: string | null;
        next_page_url: string | null;
        total: number;
    };
    filters: Filters;
    grades: Option[];
    chapters: Option[];
    me: { listed: boolean; url: string };
}) {
    const [search, setSearch] = useState(filters.search);
    const visit = (changes: Partial<Filters>) =>
        router.get(
            index.url({ query: { ...filters, ...changes } }),
            {},
            { preserveScroll: true, preserveState: true },
        );
    const onSearch = (event: FormEvent) => {
        event.preventDefault();
        visit({ search });
    };
    const filtered = Boolean(
        filters.search || filters.grade || filters.chapter,
    );

    return (
        <>
            <Head title="Member directory" />
            <div className="@container w-full max-w-7xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Member directory"
                    description="Current members who chose to be listed. Only signed-in current members can open it."
                />

                {!me.listed && (
                    <p className="mb-6 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-card border border-border bg-muted p-4 text-sm">
                        <EyeOff className="size-4 shrink-0" aria-hidden />
                        <span>
                            You are not listed, so other members won&rsquo;t
                            find you here.
                        </span>
                        <Link
                            href={profile()}
                            className="font-semibold underline underline-offset-4"
                        >
                            Change this on your research profile
                        </Link>
                    </p>
                )}

                <div className="mb-6 grid gap-2 @3xl:grid-cols-[minmax(0,1fr)_minmax(0,26rem)]">
                    <form
                        onSubmit={onSearch}
                        className="flex gap-2"
                        role="search"
                    >
                        <div className="relative flex-1">
                            <Search
                                aria-hidden
                                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <label htmlFor="search" className="sr-only">
                                Search by name, institution or research area
                            </label>
                            <Input
                                id="search"
                                type="search"
                                placeholder="Search by name, institution or research area"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="pl-9"
                            />
                        </div>
                        <Button type="submit" variant="outline">
                            Search
                        </Button>
                    </form>
                    <div className="grid grid-cols-2 gap-2">
                        {[
                            {
                                id: 'grade' as const,
                                label: 'Grade',
                                all: 'All grades',
                                options: grades,
                            },
                            {
                                id: 'chapter' as const,
                                label: 'Chapter',
                                all: 'All chapters',
                                options: chapters,
                            },
                        ].map((filter) => (
                            <div key={filter.id} className="min-w-0">
                                <label
                                    htmlFor={`${filter.id}-filter`}
                                    className="sr-only"
                                >
                                    {filter.label}
                                </label>
                                <select
                                    id={`${filter.id}-filter`}
                                    value={filters[filter.id]}
                                    onChange={(e) =>
                                        visit({ [filter.id]: e.target.value })
                                    }
                                    className={selectClass}
                                >
                                    <option value="">{filter.all}</option>
                                    {filter.options.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        ))}
                    </div>
                </div>

                <p className="mb-4 text-sm text-muted-foreground" role="status">
                    {members.total === 1
                        ? '1 member'
                        : `${members.total} members`}
                    {filtered ? ' match. ' : '.'}
                    {filtered && (
                        <Link
                            href={index()}
                            className="font-semibold text-foreground underline underline-offset-4"
                        >
                            Clear the search
                        </Link>
                    )}
                    {!filtered && me.listed && (
                        <>
                            {' '}
                            <Link
                                href={me.url}
                                className="font-semibold text-foreground underline underline-offset-4"
                            >
                                See your own entry
                            </Link>
                        </>
                    )}
                </p>

                {members.data.length === 0 ? (
                    <div className="rounded-card border border-dashed border-border p-10 text-center">
                        <p className="font-semibold">
                            {filtered
                                ? 'No members match.'
                                : 'No one is listed yet.'}
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {filtered
                                ? 'Try another name, area or chapter.'
                                : 'Members appear here once they choose to be listed on their research profile.'}
                        </p>
                    </div>
                ) : (
                    <ul className="grid gap-4 @2xl:grid-cols-2 @5xl:grid-cols-3">
                        {members.data.map((member) => (
                            <MemberCard key={member.ref} member={member} />
                        ))}
                    </ul>
                )}

                {(members.prev_page_url || members.next_page_url) && (
                    <div className="mt-6 flex justify-between gap-3">
                        {members.prev_page_url ? (
                            <Button asChild variant="outline">
                                <Link href={members.prev_page_url}>
                                    Previous
                                </Link>
                            </Button>
                        ) : (
                            <span />
                        )}
                        {members.next_page_url && (
                            <Button asChild variant="outline">
                                <Link href={members.next_page_url}>Next</Link>
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

DirectoryIndex.layout = {
    breadcrumbs: [{ title: 'Member directory', href: index() }],
};
