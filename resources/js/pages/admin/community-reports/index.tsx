import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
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
    writer: string;
    written: string;
    on_post: { writer: string | null; body: string } | null;
    hidden: boolean;
    hidden_reason: string | null;
    outcome: 'hidden' | 'kept' | null;
    decided: string | null;
    reports: Report[];
};

const TABS = [
    { value: 'open', label: 'To decide' },
    { value: 'decided', label: 'Decided' },
] as const;

function HideForm({ item, onCancel }: { item: Item; onCancel: () => void }) {
    const form = useForm({ kind: item.kind, id: item.id, reason: '' });
    const fieldId = `hide-${item.key}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(hide.url(), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-2">
            <label htmlFor={fieldId} className="font-semibold">
                Why is it hidden?
            </label>
            <p className="text-sm text-muted-foreground">
                The writer gets this in an email, with what they wrote.
            </p>
            <textarea
                id={fieldId}
                rows={3}
                maxLength={500}
                value={form.data.reason}
                onChange={(event) => form.setData('reason', event.target.value)}
                aria-invalid={Boolean(form.errors.reason)}
                className={fieldClass}
            />
            <FieldError message={form.errors.reason} />
            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={form.processing}>
                    Hide and email the writer
                </Button>
                <Button type="button" variant="secondary" onClick={onCancel}>
                    Cancel
                </Button>
            </div>
        </form>
    );
}

function ReportCard({ item, decided }: { item: Item; decided: boolean }) {
    const [hiding, setHiding] = useState(false);
    const { confirm, dialog } = useConfirm();
    const what = item.kind === 'post' ? 'post' : 'comment';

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
            aria-label={`Reported ${what} by ${item.writer}`}
            className="grid gap-4 rounded-card border border-border bg-background p-5"
        >
            <header className="flex flex-wrap items-baseline justify-between gap-2">
                <p>
                    <span className="font-semibold">{item.writer}</span>
                    <span className="text-muted-foreground">
                        {' '}
                        wrote this {what} · {item.written}
                    </span>
                </p>
                {decided && (
                    <span
                        className={cn(
                            'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                            item.hidden
                                ? 'bg-brand-crimson-strong text-white'
                                : 'ring-1 ring-border ring-inset',
                        )}
                    >
                        {item.hidden ? 'Hidden' : 'Kept'} · {item.decided}
                    </span>
                )}
            </header>

            {item.on_post && (
                <p className="border-l-2 border-border pl-3 text-sm text-muted-foreground">
                    On a post by {item.on_post.writer ?? 'a member'}: “
                    {item.on_post.body}”
                </p>
            )}

            <blockquote className="rounded-control bg-muted p-4 [overflow-wrap:anywhere] whitespace-pre-line">
                {item.body}
            </blockquote>

            <div className="grid gap-2">
                <h3 className="font-semibold">
                    {item.reports.length === 1
                        ? '1 report'
                        : `${item.reports.length} reports`}
                </h3>
                <ul className="grid gap-2 text-sm">
                    {item.reports.map((report) => (
                        <li key={report.id}>
                            <span className="font-medium">{report.reason}</span>
                            <span className="text-muted-foreground">
                                {' '}
                                · {report.by} · {report.when}
                            </span>
                            {report.note && (
                                <span className="block text-muted-foreground">
                                    “{report.note}”
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            </div>

            {item.hidden && item.hidden_reason && (
                <p className="text-sm">
                    <span className="font-semibold">Reason sent: </span>
                    {item.hidden_reason}
                </p>
            )}

            {!decided && hiding && (
                <HideForm item={item} onCancel={() => setHiding(false)} />
            )}
            {!decided && !hiding && (
                <div className="flex flex-wrap gap-2">
                    <Button onClick={() => setHiding(true)}>Hide it</Button>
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
            {dialog}
        </article>
    );
}

export default function CommunityReports({
    items,
    show,
    open,
}: {
    items: Item[];
    show: 'open' | 'decided';
    open: number;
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
                    description="Posts and comments members reported on the community feed. They stay up until you decide: hide one with a reason for the writer, or keep it up."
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
                    <div className="grid items-start gap-4 xl:grid-cols-2">
                        {items.map((item) => (
                            <ReportCard
                                key={item.key}
                                item={item}
                                decided={show === 'decided'}
                            />
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}
