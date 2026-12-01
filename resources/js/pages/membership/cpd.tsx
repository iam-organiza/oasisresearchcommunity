import { Head, useForm, router } from '@inertiajs/react';
import { Award, Pencil, Plus, Printer, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import { Field, fieldClass } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { cpd } from '@/routes/membership';
import { destroy, store, update } from '@/routes/membership/cpd';

type Item = {
    id: number | null;
    source: 'verified' | 'self';
    title: string;
    provider: string;
    on: string;
    date: string;
    year: number;
    hours: number;
    note: string | null;
    certificate_url: string | null;
};

type Year = { year: number; verified: number; self: number; total: number };

const hours = (value: number) =>
    `${Number.isInteger(value) ? value : value.toFixed(1)} ${value === 1 ? 'hour' : 'hours'}`;

function EntryDialog({
    item,
    today,
    open,
    onClose,
}: {
    item: Item | null;
    today: string;
    open: boolean;
    onClose: () => void;
}) {
    const form = useForm({
        title: item?.title ?? '',
        provider: item?.provider ?? '',
        activity_on: item?.date ?? '',
        hours: item ? String(item.hours) : '',
        note: item?.note ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => onClose() };
        if (item?.id) {
            form.put(update.url(item.id), options);
        } else {
            form.post(store.url(), options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>
                            {item ? 'Change this activity' : 'Add an activity'}
                        </DialogTitle>
                        <DialogDescription>
                            A course, conference or workshop outside OASIS. It
                            shows as self-recorded.
                        </DialogDescription>
                    </DialogHeader>

                    <Field
                        id="title"
                        label="What it was"
                        error={form.errors.title}
                    >
                        <input
                            id="title"
                            className={fieldClass}
                            value={form.data.title}
                            maxLength={200}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                            aria-invalid={!!form.errors.title}
                            autoFocus
                        />
                    </Field>
                    <Field
                        id="provider"
                        label="Run by"
                        optional
                        error={form.errors.provider}
                    >
                        <input
                            id="provider"
                            className={fieldClass}
                            value={form.data.provider}
                            maxLength={150}
                            onChange={(e) =>
                                form.setData('provider', e.target.value)
                            }
                        />
                    </Field>
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field
                            id="activity_on"
                            label="Date"
                            error={form.errors.activity_on}
                        >
                            <input
                                id="activity_on"
                                type="date"
                                max={today}
                                className={fieldClass}
                                value={form.data.activity_on}
                                onChange={(e) =>
                                    form.setData('activity_on', e.target.value)
                                }
                                aria-invalid={!!form.errors.activity_on}
                            />
                        </Field>
                        <Field
                            id="hours"
                            label="Hours"
                            hint="Whole or half hours."
                            error={form.errors.hours}
                        >
                            <input
                                id="hours"
                                inputMode="decimal"
                                className={fieldClass}
                                value={form.data.hours}
                                onChange={(e) =>
                                    form.setData(
                                        'hours',
                                        e.target.value.replace(/[^0-9.]/g, ''),
                                    )
                                }
                                aria-invalid={!!form.errors.hours}
                            />
                        </Field>
                    </div>
                    <Field
                        id="note"
                        label="Note"
                        optional
                        error={form.errors.note}
                    >
                        <textarea
                            id="note"
                            rows={3}
                            maxLength={1000}
                            className={fieldClass}
                            value={form.data.note}
                            onChange={(e) =>
                                form.setData('note', e.target.value)
                            }
                        />
                    </Field>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {item ? 'Save' : 'Add to my record'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Hours per year as bars, verified first, against the busiest year. */
function YearChart({ years, thisYear }: { years: Year[]; thisYear: number }) {
    const shown = years.slice(0, 5);
    const most = Math.max(...shown.map((year) => year.total), 1);

    return (
        <div className="grid gap-2">
            <ul className="grid gap-2">
                {shown.map((year) => (
                    <li
                        key={year.year}
                        className="grid grid-cols-[3rem_minmax(0,1fr)_5.5rem] items-center gap-3 text-sm"
                    >
                        <span
                            className={cn(
                                'tabular-nums',
                                year.year === thisYear
                                    ? 'font-semibold text-white'
                                    : 'text-brand-on-dark',
                            )}
                        >
                            {year.year}
                        </span>
                        <span
                            aria-hidden
                            className="flex h-3 overflow-hidden rounded-full bg-white/10"
                        >
                            <span
                                className="bg-white"
                                style={{
                                    width: `${(year.verified / most) * 100}%`,
                                }}
                            />
                            <span
                                className="bg-white/45"
                                style={{
                                    width: `${(year.self / most) * 100}%`,
                                }}
                            />
                        </span>
                        <span className="text-right font-semibold tabular-nums">
                            {hours(year.total)}
                            <span className="sr-only">
                                , {hours(year.verified)} verified
                            </span>
                        </span>
                    </li>
                ))}
            </ul>
            <p
                aria-hidden
                className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-brand-on-dark"
            >
                <span className="inline-flex items-center gap-1.5">
                    <span className="size-2.5 rounded-full bg-white" />
                    Verified
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <span className="size-2.5 rounded-full bg-white/45" />
                    Self-recorded
                </span>
            </p>
        </div>
    );
}

function ItemRow({
    item,
    onEdit,
    onRemove,
}: {
    item: Item;
    onEdit: () => void;
    onRemove: () => void;
}) {
    return (
        <li className="grid gap-x-5 gap-y-2 p-4 md:px-6 @2xl:grid-cols-[4.5rem_minmax(0,1fr)_auto]">
            <p className="text-sm font-semibold text-muted-foreground tabular-nums">
                {item.on.split(' ').slice(0, 2).join(' ')}
            </p>
            <div className="grid min-w-0 gap-1">
                <p className="font-semibold">{item.title}</p>
                {item.provider && (
                    <p className="text-sm text-muted-foreground">
                        {item.provider}
                    </p>
                )}
                {item.note && (
                    <p className="text-sm whitespace-pre-line">{item.note}</p>
                )}
                {item.certificate_url && (
                    <a
                        href={item.certificate_url}
                        className="inline-flex w-fit items-center gap-1.5 text-sm font-semibold underline underline-offset-4"
                    >
                        <Award className="size-4" aria-hidden />
                        Attendance certificate
                    </a>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-3 @2xl:justify-end">
                <span
                    className={cn(
                        'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                        item.source === 'verified'
                            ? 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy'
                            : 'ring-1 ring-border ring-inset',
                    )}
                >
                    {item.source === 'verified' ? 'Verified' : 'Self-recorded'}
                </span>
                <span className="w-20 text-right font-semibold tabular-nums">
                    {hours(item.hours)}
                </span>
                {item.source === 'self' ? (
                    <span className="flex">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={`Change ${item.title}`}
                            onClick={onEdit}
                        >
                            <Pencil />
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={`Remove ${item.title}`}
                            onClick={onRemove}
                        >
                            <Trash2 />
                        </Button>
                    </span>
                ) : (
                    <span
                        className="hidden w-[4.5rem] @2xl:block"
                        aria-hidden
                    />
                )}
            </div>
        </li>
    );
}

export default function MyCpd({
    items,
    years,
    today,
    statement_url: statementUrl,
    events_url: eventsUrl,
}: {
    items: Item[];
    years: Year[];
    today: string;
    statement_url: string;
    events_url: string;
}) {
    const { confirm, dialog } = useConfirm();
    const [editing, setEditing] = useState<{ item: Item | null } | null>(null);
    const currentYear = Number(today.slice(0, 4));
    const thisYear = years.find((year) => year.year === currentYear);
    const byYear = years.map((year) => ({
        ...year,
        items: items.filter((item) => item.year === year.year),
    }));

    const onRemove = async (item: Item) => {
        if (
            item.id &&
            (await confirm({
                title: `Remove ${item.title}?`,
                description: 'It comes off your CPD record.',
                confirmLabel: 'Remove',
                tone: 'danger',
            }))
        ) {
            router.delete(destroy.url(item.id), { preserveScroll: true });
        }
    };

    return (
        <>
            <Head title="My CPD" />
            <div className="@container w-full max-w-6xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <div className="flex flex-wrap items-start justify-between gap-x-4">
                    <div className="min-w-0 flex-1 basis-72">
                        <Heading
                            title="My CPD"
                            description="Your continuing professional development. OASIS events you attend are added for you and verified; add anything else yourself."
                        />
                    </div>
                    <div className="mb-8 flex flex-wrap gap-2">
                        {items.length > 0 && (
                            <Button asChild variant="outline">
                                {/* A print page outside the app, so a plain link. */}
                                <a href={statementUrl}>
                                    <Printer />
                                    CPD statement
                                </a>
                            </Button>
                        )}
                        <Button
                            type="button"
                            onClick={() => setEditing({ item: null })}
                        >
                            <Plus />
                            Add an activity
                        </Button>
                    </div>
                </div>

                <div className="mb-10 grid gap-4 @4xl:grid-cols-[minmax(0,1fr)_18rem]">
                    <section
                        aria-label="Hours"
                        className="grid gap-6 rounded-card bg-brand-navy p-6 text-white md:p-8 @2xl:grid-cols-[auto_minmax(0,1fr)] @2xl:items-center @2xl:gap-10 dark:bg-brand-night-raised"
                    >
                        <div>
                            <p className="font-semibold text-brand-on-dark">
                                This year
                            </p>
                            <p className="mt-1 font-display text-heading01 font-black whitespace-nowrap">
                                {hours(thisYear?.total ?? 0)}
                            </p>
                            <p className="mt-2 text-sm text-brand-on-dark">
                                {hours(thisYear?.verified ?? 0)} verified,{' '}
                                {hours(thisYear?.self ?? 0)} self-recorded
                            </p>
                        </div>
                        {years.length > 0 && (
                            <YearChart years={years} thisYear={currentYear} />
                        )}
                    </section>
                    <aside className="grid content-start gap-3 rounded-card border border-border bg-background p-6">
                        <h2 className="font-semibold">Verified hours</h2>
                        <p className="text-sm text-muted-foreground">
                            OASIS workshops, webinars and the conference add
                            verified hours here once you attend, with a
                            certificate.
                        </p>
                        <Button asChild variant="outline" className="w-fit">
                            <a href={eventsUrl}>See upcoming events</a>
                        </Button>
                    </aside>
                </div>

                {items.length === 0 ? (
                    <div className="rounded-card border border-dashed border-border p-8 text-center">
                        <p className="font-semibold">
                            Nothing on your record yet.
                        </p>
                        <p className="mt-1 text-muted-foreground">
                            OASIS events you attend appear here on their own.
                            Add courses and conferences elsewhere with Add an
                            activity.
                        </p>
                    </div>
                ) : (
                    <div className="grid gap-8">
                        {byYear.map((year) => (
                            <section
                                key={year.year}
                                aria-labelledby={`year-${year.year}`}
                                className="grid gap-3"
                            >
                                <div className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                                    <h2
                                        id={`year-${year.year}`}
                                        className="font-display text-heading03 font-bold tabular-nums"
                                    >
                                        {year.year}
                                    </h2>
                                    <p className="text-sm text-muted-foreground">
                                        <span className="font-semibold text-foreground">
                                            {hours(year.total)}
                                        </span>
                                        {year.verified > 0 &&
                                            `, ${hours(year.verified)} verified`}
                                        {year.items.length > 0 && (
                                            <>
                                                {'. '}
                                                <a
                                                    href={`${statementUrl}?year=${year.year}`}
                                                    className="font-semibold text-foreground underline underline-offset-4"
                                                >
                                                    Statement for {year.year}
                                                </a>
                                            </>
                                        )}
                                    </p>
                                </div>
                                <ul className="divide-y divide-border rounded-card border border-border bg-background">
                                    {year.items.map((item) => (
                                        <ItemRow
                                            key={`${item.source}-${item.id ?? item.title}-${item.date}`}
                                            item={item}
                                            onEdit={() => setEditing({ item })}
                                            onRemove={() => onRemove(item)}
                                        />
                                    ))}
                                </ul>
                            </section>
                        ))}
                    </div>
                )}
            </div>

            {editing && (
                <EntryDialog
                    key={editing.item?.id ?? 'new'}
                    item={editing.item}
                    today={today}
                    open
                    onClose={() => setEditing(null)}
                />
            )}
            {dialog}
        </>
    );
}

MyCpd.layout = {
    breadcrumbs: [{ title: 'My CPD', href: cpd() }],
};
