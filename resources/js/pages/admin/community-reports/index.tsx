import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import { initials } from '@/components/membership/directory';
import { FieldError, fieldClass } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { hide, index, keep, restore } from '@/routes/admin/community-reports';

type Report = {
    id: number;
    by: string;
    reason: string;
    note: string | null;
    when: string;
};

type Item = {
    key: string;
    kind: 'post' | 'comment';
    id: number;
    body: string;
    writer: {
        name: string;
        grade: string | null;
        /** Posts and comments they have on the feed, this one included. */
        written: number;
        hidden_before: number;
    };
    written: string;
    on_post: { writer: string | null; body: string } | null;
    hidden: boolean;
    hidden_reason: string | null;
    waiting_days: number;
    outcome: 'hidden' | 'kept' | null;
    decided: string | null;
    decider: string | null;
    reports: Report[];
};

type Starter = { reason: string; text: string };

const TABS = [
    { value: 'open', label: 'To decide' },
    { value: 'decided', label: 'Decided' },
] as const;

const REASON_MAX = 500;

function plural(count: number, one: string, many: string) {
    return `${count} ${count === 1 ? one : many}`;
}

function waitingLabel(days: number) {
    if (days === 0) {
        return 'Reported today';
    }

    return days === 1 ? 'Waiting 1 day' : `Waiting ${days} days`;
}

function HideForm({
    item,
    starters,
    onCancel,
}: {
    item: Item;
    starters: Starter[];
    onCancel: () => void;
}) {
    const form = useForm({ kind: item.kind, id: item.id, reason: '' });
    const fieldId = `hide-${item.key}`;
    const length = form.data.reason.trim().length;
    // Offer the wording for the reasons members gave first.
    const given = new Set(item.reports.map((report) => report.reason));
    const ordered = [
        ...starters.filter((starter) => given.has(starter.reason)),
        ...starters.filter((starter) => !given.has(starter.reason)),
    ];

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(hide.url(), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-3">
            <div className="grid gap-1">
                <label htmlFor={fieldId} className="font-semibold">
                    Why is it hidden?
                </label>
                <p className="text-sm text-muted-foreground">
                    The writer gets this in an email, with what they wrote.
                    Start from a wording or write your own.
                </p>
            </div>
            <div className="flex flex-wrap gap-2">
                {ordered.map((starter) => (
                    <button
                        key={starter.reason}
                        type="button"
                        onClick={() => form.setData('reason', starter.text)}
                        className="min-h-8 rounded-full px-3 text-sm font-medium ring-1 ring-border ring-inset hover:bg-muted focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none"
                    >
                        {starter.reason}
                    </button>
                ))}
            </div>
            <textarea
                id={fieldId}
                rows={3}
                maxLength={REASON_MAX}
                value={form.data.reason}
                onChange={(event) => form.setData('reason', event.target.value)}
                aria-invalid={Boolean(form.errors.reason)}
                aria-describedby={`${fieldId}-count`}
                className={fieldClass}
            />
            <div className="flex flex-wrap items-start justify-between gap-2">
                <FieldError message={form.errors.reason} />
                <p
                    id={`${fieldId}-count`}
                    className="ml-auto text-sm text-muted-foreground tabular-nums"
                >
                    {length < 5
                        ? 'At least 5 characters'
                        : `${form.data.reason.length} of ${REASON_MAX}`}
                </p>
            </div>
            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={form.processing || length < 5}>
                    Hide and email the writer
                </Button>
                <Button type="button" variant="secondary" onClick={onCancel}>
                    Cancel
                </Button>
            </div>
        </form>
    );
}

function WriterCard({ writer }: { writer: Item['writer'] }) {
    return (
        <div className="flex items-center gap-3">
            <span
                aria-hidden
                className="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-navy text-sm font-semibold text-white dark:bg-brand-on-dark dark:text-brand-navy"
            >
                {initials(writer.name)}
            </span>
            <p className="grid min-w-0 text-sm leading-snug">
                <span className="font-semibold">
                    {writer.name}
                    {writer.grade && (
                        <span className="font-normal text-muted-foreground">
                            , {writer.grade}
                        </span>
                    )}
                </span>
                <span className="text-muted-foreground">
                    {plural(
                        writer.written,
                        'post or comment',
                        'posts and comments',
                    )}{' '}
                    on the feed ·{' '}
                    <span
                        className={cn(
                            writer.hidden_before > 0 &&
                                'font-medium text-brand-crimson-strong dark:text-brand-crimson',
                        )}
                    >
                        {writer.hidden_before === 0
                            ? 'nothing hidden before'
                            : `${plural(writer.hidden_before, 'item', 'items')} hidden before`}
                    </span>
                </span>
            </p>
        </div>
    );
}

function CaseRow({
    item,
    decided,
    staleAfter,
    starters,
}: {
    item: Item;
    decided: boolean;
    staleAfter: number;
    starters: Starter[];
}) {
    const [hiding, setHiding] = useState(false);
    const { confirm, dialog } = useConfirm();
    const what = item.kind;
    const stale = item.waiting_days > staleAfter;

    const onKeep = async () => {
        if (
            await confirm({
                title: `Keep this ${what} up?`,
                description: `The ${item.reports.length === 1 ? 'report is' : `${item.reports.length} reports are`} closed. No one is emailed.`,
                confirmLabel: 'Keep it',
            })
        ) {
            router.post(
                keep.url(),
                { kind: item.kind, id: item.id },
                { preserveScroll: true },
            );
        }
    };

    const onRestore = async () => {
        if (
            await confirm({
                title: `Show this ${what} again?`,
                description:
                    'It goes back on the feed. The writer is not emailed.',
                confirmLabel: 'Show it again',
            })
        ) {
            router.post(
                restore.url(),
                { kind: item.kind, id: item.id },
                { preserveScroll: true },
            );
        }
    };

    return (
        <article
            aria-label={`Reported ${what} by ${item.writer.name}`}
            className={cn(
                'overflow-hidden rounded-card border bg-background',
                stale && !decided
                    ? 'border-brand-crimson-strong/40 dark:border-brand-crimson/50'
                    : 'border-border',
            )}
        >
            <header className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-border bg-muted/50 px-5 py-3">
                <p className="text-sm">
                    <span className="font-semibold">
                        {what === 'post' ? 'Post' : 'Comment'}
                    </span>
                    <span className="text-muted-foreground">
                        {' '}
                        written {item.written}
                    </span>
                </p>
                {decided ? (
                    <p className="flex flex-wrap items-center gap-2 text-sm">
                        <span
                            className={cn(
                                'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                item.hidden
                                    ? 'bg-brand-crimson-strong text-white'
                                    : 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy',
                            )}
                        >
                            {item.hidden ? 'Hidden' : 'Kept up'}
                        </span>
                        <span className="text-muted-foreground">
                            {item.decider
                                ? `by ${item.decider}, ${item.decided}`
                                : item.decided}
                        </span>
                    </p>
                ) : (
                    <span
                        className={cn(
                            'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                            stale
                                ? 'bg-brand-crimson-strong text-white'
                                : 'ring-1 ring-border ring-inset',
                        )}
                    >
                        {waitingLabel(item.waiting_days)}
                    </span>
                )}
            </header>

            <div className="grid gap-6 p-5 xl:grid-cols-[minmax(0,1fr)_minmax(18rem,24rem)]">
                <div className="grid content-start gap-4">
                    {item.on_post && (
                        <p className="border-l-2 border-border pl-3 text-sm text-muted-foreground">
                            A reply to {item.on_post.writer ?? 'a member'}: “
                            {item.on_post.body}”
                        </p>
                    )}
                    <blockquote
                        className={cn(
                            'rounded-control bg-muted p-4 [overflow-wrap:anywhere] whitespace-pre-line',
                            item.hidden && 'text-muted-foreground',
                        )}
                    >
                        {item.body}
                    </blockquote>
                    <WriterCard writer={item.writer} />
                </div>

                <div className="grid content-start gap-5 xl:border-l xl:border-border xl:pl-6">
                    <div className="grid gap-3">
                        <h3 className="font-semibold">
                            {plural(item.reports.length, 'report', 'reports')}
                        </h3>
                        <ul className="grid gap-3">
                            {item.reports.map((report) => (
                                <li
                                    key={report.id}
                                    className="grid gap-0.5 text-sm"
                                >
                                    <span className="font-semibold">
                                        {report.reason}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {report.by}, {report.when}
                                    </span>
                                    {report.note && (
                                        <span className="mt-1 border-l-2 border-border pl-2.5">
                                            “{report.note}”
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </div>

                    {item.hidden && item.hidden_reason && (
                        <div className="grid gap-1 rounded-control border border-brand-crimson-strong/30 bg-brand-crimson-strong/5 p-3 text-sm dark:border-brand-crimson/40 dark:bg-brand-crimson/10">
                            <span className="font-semibold">
                                Reason sent to the writer
                            </span>
                            <span>{item.hidden_reason}</span>
                        </div>
                    )}

                    {!decided && hiding && (
                        <HideForm
                            item={item}
                            starters={starters}
                            onCancel={() => setHiding(false)}
                        />
                    )}
                    {!decided && !hiding && (
                        <div className="flex flex-wrap gap-2">
                            <Button onClick={() => setHiding(true)}>
                                Hide it
                            </Button>
                            <Button variant="outline" onClick={onKeep}>
                                Keep it up
                            </Button>
                        </div>
                    )}
                    {decided && item.hidden && (
                        <div>
                            <Button variant="outline" onClick={onRestore}>
                                Show it again
                            </Button>
                        </div>
                    )}
                </div>
            </div>
            {dialog}
        </article>
    );
}

export default function CommunityReports({
    items,
    show,
    open,
    staleAfter,
    starters,
}: {
    items: Item[];
    show: 'open' | 'decided';
    open: number;
    staleAfter: number;
    starters: Starter[];
}) {
    const { currentUrl } = useCurrentUrl();
    setLayoutProps({
        breadcrumbs: [{ title: 'Community reports', href: currentUrl }],
    });

    return (
        <>
            <Head title="Community reports" />
            <div className="w-full max-w-7xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Community reports"
                    description="Posts and comments members reported on the community feed, longest waiting first. They stay up until you decide."
                />

                <nav
                    aria-label="Community reports"
                    className="mb-6 flex flex-wrap gap-2"
                >
                    {TABS.map((tab) => {
                        const current = show === tab.value;

                        return (
                            <Link
                                key={tab.value}
                                href={index.url({
                                    query:
                                        tab.value === 'open'
                                            ? {}
                                            : { show: 'decided' },
                                })}
                                aria-current={current ? 'page' : undefined}
                                className={cn(
                                    'flex h-9 items-center gap-2 rounded-full px-4 text-sm font-semibold transition-colors',
                                    'focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none',
                                    current
                                        ? 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy'
                                        : 'ring-1 ring-border ring-inset hover:bg-muted',
                                )}
                            >
                                {tab.label}
                                {tab.value === 'open' && (
                                    <span
                                        className={cn(
                                            'flex h-6 min-w-6 items-center justify-center rounded-full px-1.5 text-xs tabular-nums',
                                            current
                                                ? 'bg-white/20'
                                                : open > 0
                                                  ? 'bg-brand-crimson-strong text-white'
                                                  : 'bg-muted',
                                        )}
                                    >
                                        {open}
                                    </span>
                                )}
                            </Link>
                        );
                    })}
                </nav>

                {items.length === 0 ? (
                    <div className="rounded-card border border-dashed border-border p-10 text-center text-muted-foreground">
                        {show === 'open'
                            ? 'Nothing to decide. Reported posts and comments appear here, and you get an email for each.'
                            : 'Nothing decided in the last 90 days.'}
                    </div>
                ) : (
                    <div className="grid gap-4">
                        {items.map((item) => (
                            <CaseRow
                                key={item.key}
                                item={item}
                                decided={show === 'decided'}
                                staleAfter={staleAfter}
                                starters={starters}
                            />
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}
