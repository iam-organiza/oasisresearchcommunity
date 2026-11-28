import { Head, Link, router } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import { Fragment } from 'react';
import type { ReactNode } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import { SectionThumb } from '@/components/section-thumb';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { edit, history, restoreOriginal } from '@/routes/admin/website';
import { restore } from '@/routes/admin/website/history';

type Change =
    | { field: string; kind: 'text'; before: string; after: string }
    | {
          field: string;
          kind: 'list';
          added: string[];
          removed: string[];
          changed: { label: string; before: string; after: string }[];
      }
    | { field: string; kind: 'note'; text: string };

type Entry = {
    id: number;
    section: string;
    section_key: string;
    page: string;
    action: 'saved' | 'restored';
    by: string;
    day: string;
    time: string | null;
    when: string | null;
    changes: Change[];
    is_current: boolean;
};

type SectionSummary = { key: string; label: string; is_original: boolean };
type Area = { key: string; label: string };

type Paginated<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

/**
 * The words of `after` against `before`: kept, added or removed, worked out
 * with a longest-common-subsequence over words (texts here are a few hundred
 * words at most).
 */
function wordDiff(
    before: string,
    after: string,
): { word: string; kind: 'same' | 'added' | 'removed' }[] {
    const a = before.split(/(\s+)/).filter((w) => w !== '');
    const b = after.split(/(\s+)/).filter((w) => w !== '');
    const table = Array.from({ length: a.length + 1 }, () =>
        Array.from({ length: b.length + 1 }, () => 0),
    );

    for (let i = a.length - 1; i >= 0; i--) {
        for (let j = b.length - 1; j >= 0; j--) {
            table[i][j] =
                a[i] === b[j]
                    ? table[i + 1][j + 1] + 1
                    : Math.max(table[i + 1][j], table[i][j + 1]);
        }
    }

    const out: { word: string; kind: 'same' | 'added' | 'removed' }[] = [];
    let i = 0;
    let j = 0;

    while (i < a.length && j < b.length) {
        if (a[i] === b[j]) {
            out.push({ word: a[i], kind: 'same' });
            i++;
            j++;
        } else if (table[i + 1][j] >= table[i][j + 1]) {
            out.push({ word: a[i++], kind: 'removed' });
        } else {
            out.push({ word: b[j++], kind: 'added' });
        }
    }

    a.slice(i).forEach((word) => out.push({ word, kind: 'removed' }));
    b.slice(j).forEach((word) => out.push({ word, kind: 'added' }));

    return out;
}

const added =
    'rounded-sm bg-brand-navy/10 px-0.5 font-semibold text-foreground no-underline dark:bg-brand-on-dark/20';
const removed =
    'rounded-sm bg-brand-crimson/10 px-0.5 text-brand-crimson-strong line-through dark:text-brand-crimson';

/**
 * A text change shown in place: the sentence once, with the words taken out
 * struck and the words put in marked. Long unchanged stretches fold to "…".
 */
function TextChange({ before, after }: { before: string; after: string }) {
    if (before === '') {
        return <ins className={added}>{after}</ins>;
    }

    if (after === '') {
        return <del className={removed}>{before}</del>;
    }

    const parts = wordDiff(before, after);
    const words = parts.filter((part) => part.word.trim() !== '');
    const kept = words.filter((part) => part.kind === 'same').length;

    // Mostly rewritten: the old sentence struck through above the new one reads better than a patchwork.
    if (kept < words.length * 0.4) {
        return (
            <span className="grid justify-items-start gap-1 leading-relaxed break-words">
                <del className={removed}>{before}</del>
                <ins className={added}>{after}</ins>
            </span>
        );
    }

    // Runs of changed words become one mark each: a space between two added (or two removed) words joins them.
    const runs: { kind: 'same' | 'added' | 'removed'; text: string }[] = [];
    parts.forEach((part, index) => {
        const last = runs[runs.length - 1];
        const isSpace = part.word.trim() === '';
        const next = parts
            .slice(index + 1)
            .find((later) => later.word.trim() !== '');
        const kind =
            isSpace && last && last.kind !== 'same' && next?.kind === last.kind
                ? last.kind
                : part.kind;

        if (last && last.kind === kind) {
            last.text += part.word;
        } else {
            runs.push({ kind, text: part.word });
        }
    });

    // Long unchanged stretches fold to "…", keeping a few words of context either side.
    const shown: ReactNode[] = runs.map((run, index) => {
        if (run.kind === 'added') {
            return (
                <ins key={index} className={added}>
                    {run.text}
                </ins>
            );
        }

        if (run.kind === 'removed') {
            return (
                <del key={index} className={removed}>
                    {run.text}
                </del>
            );
        }

        const tokens = run.text.split(/(\s+)/);
        const keep = 12;

        if (tokens.length <= keep * 2 + 4) {
            return <Fragment key={index}>{run.text}</Fragment>;
        }

        const head = index === 0 ? '' : tokens.slice(0, keep).join('');
        const tail =
            index === runs.length - 1 ? '' : tokens.slice(-keep).join('');

        return (
            <Fragment key={index}>
                {head}
                <span className="text-muted-foreground">{' … '}</span>
                {tail}
            </Fragment>
        );
    });

    return <span className="leading-relaxed break-words">{shown}</span>;
}

function ChangeLine({ change }: { change: Change }) {
    return (
        <div className="grid gap-x-4 gap-y-0.5 text-sm sm:grid-cols-[11rem_minmax(0,1fr)]">
            <dt className="font-semibold">{change.field}</dt>
            <dd className="min-w-0">
                {change.kind === 'text' && (
                    <TextChange before={change.before} after={change.after} />
                )}
                {change.kind === 'note' && (
                    <p className="text-muted-foreground">{change.text}</p>
                )}
                {change.kind === 'list' && (
                    <ul className="grid gap-1">
                        {change.added.map((item) => (
                            <li key={`+${item}`} className="flex gap-2">
                                <span
                                    aria-hidden
                                    className="font-bold text-brand-navy dark:text-brand-on-dark"
                                >
                                    +
                                </span>
                                <span className="sr-only">Added: </span>
                                <ins className={added}>{item}</ins>
                            </li>
                        ))}
                        {change.removed.map((item) => (
                            <li key={`-${item}`} className="flex gap-2">
                                <span
                                    aria-hidden
                                    className="font-bold text-brand-crimson-strong dark:text-brand-crimson"
                                >
                                    −
                                </span>
                                <span className="sr-only">Removed: </span>
                                <del className={removed}>{item}</del>
                            </li>
                        ))}
                        {change.changed.map((item) => (
                            <li key={`~${item.label}`} className="flex gap-2">
                                <span
                                    aria-hidden
                                    className="font-bold text-muted-foreground"
                                >
                                    ~
                                </span>
                                <span className="min-w-0">
                                    <span className="font-semibold">
                                        {item.label}:
                                    </span>{' '}
                                    <TextChange
                                        before={item.before}
                                        after={item.after}
                                    />
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </dd>
        </div>
    );
}

/**
 * Website → Change history: every change to the public site's sections on a
 * timeline by day, showing just what differs, with a way to put any version,
 * or a section's original text, back.
 */
export default function WebsiteHistory({
    entries,
    areas,
    area,
    sections,
}: {
    entries: Paginated<Entry>;
    areas: Area[];
    area: string | null;
    sections: SectionSummary[];
}) {
    const { confirm, dialog } = useConfirm();

    const putBack = async (entry: Entry) => {
        const yes = await confirm({
            title: `Put back ${entry.section} from ${entry.when}?`,
            description:
                'The site shows that version straight away. What is there now stays in this history, so this can be undone the same way.',
            confirmLabel: 'Put this version back',
        });

        if (yes) {
            router.post(restore.url(entry.id), {}, { preserveScroll: true });
        }
    };

    const putBackOriginal = async (section: SectionSummary) => {
        const yes = await confirm({
            title: `Put back the original ${section.label}?`,
            description:
                'The site goes back to the text it had before anyone edited it here. What is there now stays in this history.',
            confirmLabel: 'Put the original back',
        });

        if (yes) {
            router.post(
                restoreOriginal.url(section.key),
                {},
                { preserveScroll: true },
            );
        }
    };

    const changed = sections.filter((section) => !section.is_original);

    return (
        <>
            <Head title="Change history" />
            {dialog}
            <div className="px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Change history"
                    description="Every change made to the public site here, newest first, showing just what changed. Any version can be put back."
                />

                {/* Narrow the timeline to one area of the site. */}
                {areas.length > 1 && (
                    <nav
                        aria-label="Show changes to"
                        className="mb-4 flex flex-wrap gap-2"
                    >
                        {[{ key: null, label: 'All' }, ...areas].map((item) => {
                            const isCurrent = item.key === area;

                            return (
                                <Link
                                    key={item.label}
                                    href={history.url({
                                        query: item.key
                                            ? { area: item.key }
                                            : {},
                                    })}
                                    preserveScroll
                                    aria-current={
                                        isCurrent ? 'page' : undefined
                                    }
                                    className={cn(
                                        'flex h-9 items-center rounded-full px-4 text-sm font-semibold transition-colors',
                                        'focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none',
                                        isCurrent
                                            ? 'bg-primary text-primary-foreground'
                                            : 'text-muted-foreground ring-1 ring-border ring-inset hover:bg-accent hover:text-foreground',
                                    )}
                                >
                                    {item.label}
                                </Link>
                            );
                        })}
                    </nav>
                )}

                {/* The way back to each changed section's text from before it was first edited here. */}
                {changed.length > 0 && (
                    <div className="mb-6 flex flex-wrap items-center gap-2 rounded-control bg-muted/50 px-4 py-3 text-sm">
                        <span className="mr-1 font-semibold">
                            Back to the original text:
                        </span>
                        {changed.map((section) => (
                            <Button
                                key={section.key}
                                size="sm"
                                variant="outline"
                                className="bg-background"
                                onClick={() => putBackOriginal(section)}
                            >
                                <RotateCcw />
                                {section.label}
                            </Button>
                        ))}
                    </div>
                )}

                {entries.data.length === 0 ? (
                    <p className="rounded-card border border-border bg-background p-10 text-center text-muted-foreground">
                        Nothing has been changed here yet. Saves made on the
                        Website pages appear on this timeline.
                    </p>
                ) : (
                    <div className="rounded-card border border-border bg-background p-4 md:p-6">
                        {entries.data.map((entry, index) => {
                            const newDay =
                                index === 0 ||
                                entries.data[index - 1].day !== entry.day;

                            return (
                                <Fragment key={entry.id}>
                                    {newDay && (
                                        <h2
                                            className={cn(
                                                'mb-3 text-sm font-semibold text-muted-foreground',
                                                index > 0 && 'mt-6',
                                            )}
                                        >
                                            {entry.day}
                                        </h2>
                                    )}
                                    {/* One entry on the timeline: the line runs down the left through the drawings. */}
                                    <article className="relative flex gap-4 pb-6 last:pb-0 md:gap-5">
                                        <span
                                            aria-hidden
                                            className="absolute top-12 bottom-0 left-7 w-px bg-border"
                                        />
                                        <SectionThumb
                                            sectionKey={entry.section_key}
                                            className={cn(
                                                'h-10 w-14 shrink-0',
                                                entry.is_current &&
                                                    'ring-2 ring-brand-navy dark:ring-brand-on-dark',
                                            )}
                                        />
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                                                <p className="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                                    <Link
                                                        href={edit(entry.page)}
                                                        className="font-semibold underline decoration-border underline-offset-4 hover:decoration-current"
                                                    >
                                                        {entry.section}
                                                    </Link>
                                                    <span className="text-sm text-muted-foreground">
                                                        {entry.action ===
                                                        'restored'
                                                            ? 'put back'
                                                            : 'saved'}{' '}
                                                        by {entry.by},{' '}
                                                        {entry.time}
                                                    </span>
                                                    {entry.is_current && (
                                                        <span className="rounded-full bg-brand-navy px-2 py-0.5 text-xs font-semibold text-white dark:bg-brand-on-dark dark:text-brand-navy">
                                                            Live
                                                        </span>
                                                    )}
                                                </p>
                                                {!entry.is_current && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            putBack(entry)
                                                        }
                                                    >
                                                        <RotateCcw />
                                                        Put this version back
                                                    </Button>
                                                )}
                                            </div>
                                            {entry.changes.length === 0 ? (
                                                <p className="mt-2 text-sm text-muted-foreground">
                                                    Saved with no changes.
                                                </p>
                                            ) : (
                                                <dl className="mt-3 grid gap-2.5">
                                                    {entry.changes.map(
                                                        (change) => (
                                                            <ChangeLine
                                                                key={
                                                                    change.field
                                                                }
                                                                change={change}
                                                            />
                                                        ),
                                                    )}
                                                </dl>
                                            )}
                                        </div>
                                    </article>
                                </Fragment>
                            );
                        })}
                    </div>
                )}

                {(entries.prev_page_url || entries.next_page_url) && (
                    <div className="mt-4 flex gap-2">
                        {entries.prev_page_url && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={entries.prev_page_url}>Newer</Link>
                            </Button>
                        )}
                        {entries.next_page_url && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={entries.next_page_url}>Older</Link>
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

WebsiteHistory.layout = {
    breadcrumbs: [{ title: 'Change history', href: history() }],
};
