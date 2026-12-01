import { Head, Link, router } from '@inertiajs/react';
import { EyeOff, Search, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import {
    initials,
    rememberDirectory,
    workLine,
} from '@/components/membership/directory';
import type { DirectoryCard } from '@/components/membership/directory';
import { selectClass } from '@/components/membership/form-bits';
import type { Option } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { profile } from '@/routes/membership';
import { index } from '@/routes/members';

type Filters = { search: string; grade: string; chapter: string; area: string };
type Area = { label: string; count: number };

const AREAS_SHOWN = 8;

/** The directory address with these filters, leaving out the empty ones. */
const directoryUrl = (filters: Filters) =>
    index.url({
        query: Object.fromEntries(
            Object.entries(filters).filter(([, value]) => value !== ''),
        ),
    });

const areaUrl = (filters: Filters, area: string) =>
    directoryUrl({ ...filters, area });

const chipClass = [
    'inline-flex items-center rounded-full text-xs font-medium',
    'focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none',
].join(' ');

function GradeBadge({ member }: { member: DirectoryCard }) {
    return (
        <span
            className={cn(
                'rounded-full px-2 py-0.5 text-xs font-semibold',
                member.grade_key === 'fellow'
                    ? 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy'
                    : 'ring-1 ring-border ring-inset',
            )}
        >
            {member.grade}
        </span>
    );
}

function MemberCard({
    member,
    isMe,
    filters,
}: {
    member: DirectoryCard;
    isMe: boolean;
    filters: Filters;
}) {
    const work = workLine(member);
    const shown = member.areas.slice(0, 4);
    const active = filters.area.toLowerCase();

    return (
        <li
            className={cn(
                'relative grid content-start gap-3 rounded-card border bg-background p-5',
                'focus-within:ring-3 focus-within:ring-ring/40 hover:border-brand-navy/30 dark:hover:border-white/30',
                isMe
                    ? 'border-brand-navy/40 dark:border-white/30'
                    : 'border-border',
            )}
        >
            <div className="flex items-start gap-3">
                <span
                    aria-hidden
                    className={cn(
                        'flex size-11 shrink-0 items-center justify-center rounded-full font-display text-sm font-bold',
                        member.grade_key === 'fellow'
                            ? 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy'
                            : 'bg-brand-paper text-brand-navy ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:text-white dark:ring-white/10',
                    )}
                >
                    {initials(member.name)}
                </span>
                <div className="min-w-0 flex-1">
                    <h2 className="font-display text-lg leading-snug font-bold text-balance">
                        {/* The whole card opens the entry; the link carries the name for screen readers. */}
                        <Link
                            href={member.url}
                            className="outline-none after:absolute after:inset-0 after:rounded-card"
                        >
                            {member.name}
                        </Link>
                    </h2>
                    <p className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
                        <GradeBadge member={member} />
                        {member.chapter && (
                            <span>{member.chapter} chapter</span>
                        )}
                        {isMe && (
                            <span className="rounded-full bg-brand-crimson-strong px-2 py-0.5 text-xs font-semibold text-white">
                                You
                            </span>
                        )}
                    </p>
                </div>
            </div>
            {work && <p className="text-sm">{work}</p>}
            {!member.shows_details && (
                <p className="text-sm text-muted-foreground">
                    Shares their name, grade and chapter only.
                </p>
            )}
            {shown.length > 0 && (
                <ul
                    aria-label="Research areas"
                    className="relative z-10 flex flex-wrap gap-1.5"
                >
                    {shown.map((area) => {
                        const current = area.toLowerCase() === active;

                        return (
                            <li key={area}>
                                <Link
                                    href={areaUrl(filters, current ? '' : area)}
                                    preserveScroll
                                    aria-pressed={current}
                                    title={
                                        current
                                            ? `Stop filtering by ${area}`
                                            : `Members working on ${area}`
                                    }
                                    className={cn(
                                        chipClass,
                                        'px-2.5 py-0.5',
                                        current
                                            ? 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy'
                                            : 'bg-brand-paper ring-1 ring-brand-line ring-inset hover:bg-brand-line/60 dark:bg-white/10 dark:ring-white/10 dark:hover:bg-white/20',
                                    )}
                                >
                                    {area}
                                </Link>
                            </li>
                        );
                    })}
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

function PopularAreas({ areas, filters }: { areas: Area[]; filters: Filters }) {
    const [all, setAll] = useState(false);
    const active = filters.area.toLowerCase();
    const shown = all ? areas : areas.slice(0, AREAS_SHOWN);

    if (areas.length === 0) {
        return null;
    }

    return (
        // One line that scrolls sideways on narrow screens, so the list stays near the top.
        <div
            className={cn(
                '-mx-4 mb-5 flex items-center gap-2 px-4 pb-1',
                all
                    ? 'flex-wrap'
                    : '[scrollbar-width:none] overflow-x-auto @3xl:mx-0 @3xl:flex-wrap @3xl:overflow-visible @3xl:px-0',
            )}
        >
            <h2 className="mr-1 shrink-0 text-sm font-semibold">
                Popular areas
            </h2>
            <ul className="contents">
                {shown.map((area) => {
                    const current = area.label.toLowerCase() === active;

                    return (
                        <li key={area.label}>
                            <Link
                                href={areaUrl(
                                    filters,
                                    current ? '' : area.label,
                                )}
                                preserveScroll
                                aria-pressed={current}
                                className={cn(
                                    chipClass,
                                    'h-8 shrink-0 gap-1.5 pr-1 pl-3 text-sm whitespace-nowrap',
                                    current
                                        ? 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy'
                                        : 'bg-background ring-1 ring-border ring-inset hover:bg-muted',
                                )}
                            >
                                {area.label}
                                <span
                                    className={cn(
                                        'flex h-6 min-w-6 items-center justify-center rounded-full px-1.5 text-xs',
                                        current ? 'bg-white/20' : 'bg-muted',
                                    )}
                                >
                                    <span className="sr-only">
                                        {area.count === 1
                                            ? '1 member'
                                            : `${area.count} members`}
                                    </span>
                                    <span aria-hidden>{area.count}</span>
                                </span>
                            </Link>
                        </li>
                    );
                })}
            </ul>
            {areas.length > AREAS_SHOWN && (
                <button
                    type="button"
                    onClick={() => setAll(!all)}
                    aria-expanded={all}
                    className="shrink-0 text-sm font-semibold whitespace-nowrap underline underline-offset-4"
                >
                    {all ? 'Fewer' : `${areas.length - AREAS_SHOWN} more`}
                </button>
            )}
        </div>
    );
}

export default function DirectoryIndex({
    members,
    filters,
    grades,
    chapters,
    areas,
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
    areas: Area[];
    me: { ref: string; listed: boolean; url: string };
}) {
    const [search, setSearch] = useState(filters.search);
    const typed = useRef(false);
    const visit = (changes: Partial<Filters>) =>
        router.get(
            directoryUrl({ ...filters, ...changes }),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );

    useEffect(() => {
        rememberDirectory(directoryUrl(filters));
    }, [filters]);

    // Search as you type, once the typing pauses.
    useEffect(() => {
        if (!typed.current || search.trim() === filters.search) {
            return;
        }

        const timer = window.setTimeout(
            () => visit({ search: search.trim() }),
            350,
        );

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const onSearch = (event: FormEvent) => {
        event.preventDefault();
        visit({ search: search.trim() });
    };

    const label = (options: Option[], value: string) =>
        options.find((option) => option.value === value)?.label ?? value;
    const chips: { key: keyof Filters; text: string }[] = [];

    if (filters.search) {
        chips.push({ key: 'search', text: `“${filters.search}”` });
    }

    if (filters.grade) {
        chips.push({ key: 'grade', text: label(grades, filters.grade) });
    }

    if (filters.chapter) {
        chips.push({
            key: 'chapter',
            text: `${label(chapters, filters.chapter)} chapter`,
        });
    }

    if (filters.area) {
        chips.push({ key: 'area', text: filters.area });
    }

    const filtered = chips.length > 0;

    const clear = (key: keyof Filters | 'all') => {
        if (key === 'search' || key === 'all') {
            typed.current = false;
            setSearch('');
        }

        visit(
            key === 'all'
                ? { search: '', grade: '', chapter: '', area: '' }
                : { [key]: '' },
        );
    };

    return (
        <>
            <Head title="Member directory" />
            <div className="@container w-full max-w-7xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Member directory"
                    description="Find members by name, institution or research area. Only signed-in current members can open it, and only members who chose to be listed are in it."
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

                <div className="mb-5 grid gap-2 @3xl:grid-cols-[minmax(0,1fr)_minmax(0,26rem)]">
                    <form onSubmit={onSearch} role="search">
                        <div className="relative">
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
                                onChange={(e) => {
                                    typed.current = true;
                                    setSearch(e.target.value);
                                }}
                                className="pl-9"
                            />
                        </div>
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

                <PopularAreas areas={areas} filters={filters} />

                {filtered && (
                    <div className="mb-4 flex flex-wrap items-center gap-2">
                        <h2 className="mr-1 text-sm font-semibold">Showing</h2>
                        {chips.map((chip) => (
                            <button
                                key={chip.key}
                                type="button"
                                onClick={() => clear(chip.key)}
                                className={cn(
                                    chipClass,
                                    'h-8 gap-1 bg-muted pr-2 pl-3 text-sm hover:bg-muted/70',
                                )}
                            >
                                {chip.text}
                                <X className="size-3.5" aria-hidden />
                                <span className="sr-only">, remove</span>
                            </button>
                        ))}
                        <button
                            type="button"
                            onClick={() => clear('all')}
                            className="ml-1 text-sm font-semibold underline underline-offset-4"
                        >
                            Clear all
                        </button>
                    </div>
                )}

                <p className="mb-4 text-sm text-muted-foreground" role="status">
                    {members.total === 1
                        ? `1 member${filtered ? ' matches' : ''}`
                        : `${members.total} members${filtered ? ' match' : ''}`}
                    , A to Z by surname.
                    {me.listed && (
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
                                ? 'Remove a filter above, or try another name, institution or area.'
                                : 'Members appear here once they choose to be listed on their research profile.'}
                        </p>
                        {filtered && (
                            <Button
                                type="button"
                                variant="outline"
                                className="mt-4"
                                onClick={() => clear('all')}
                            >
                                Show every member
                            </Button>
                        )}
                    </div>
                ) : (
                    <ul className="grid gap-4 @2xl:grid-cols-2 @5xl:grid-cols-3">
                        {members.data.map((member) => (
                            <MemberCard
                                key={member.ref}
                                member={member}
                                isMe={member.ref === me.ref}
                                filters={filters}
                            />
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
