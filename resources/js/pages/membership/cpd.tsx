import { Head, useForm, router } from '@inertiajs/react';
import { Award, Pencil, Plus, Trash2 } from 'lucide-react';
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

export default function MyCpd({
    items,
    years,
    today,
}: {
    items: Item[];
    years: Year[];
    today: string;
}) {
    const { confirm, dialog } = useConfirm();
    const [editing, setEditing] = useState<{ item: Item | null } | null>(null);
    const thisYear = years.find(
        (year) => year.year === Number(today.slice(0, 4)),
    );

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
            <div className="@container w-full max-w-5xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="My CPD"
                    description="Your continuing professional development. OASIS events you attend are added for you and verified; add anything else yourself."
                />

                <section
                    aria-label="Hours"
                    className="mb-10 grid gap-6 rounded-card bg-brand-navy p-6 text-white md:p-8 @2xl:grid-cols-[minmax(0,1fr)_auto] @2xl:items-end dark:bg-brand-night-raised"
                >
                    <div>
                        <p className="font-semibold text-brand-on-dark">
                            This year
                        </p>
                        <p className="mt-1 font-display text-heading01 font-black">
                            {hours(thisYear?.total ?? 0)}
                        </p>
                        <p className="mt-2 text-sm text-brand-on-dark">
                            {hours(thisYear?.verified ?? 0)} verified,{' '}
                            {hours(thisYear?.self ?? 0)} self-recorded
                        </p>
                    </div>
                    {years.filter((year) => year.year !== thisYear?.year)
                        .length > 0 && (
                        <dl className="flex flex-wrap gap-x-8 gap-y-4 @2xl:justify-end @2xl:text-right">
                            {years
                                .filter((year) => year.year !== thisYear?.year)
                                .slice(0, 3)
                                .map((year) => (
                                    <div key={year.year}>
                                        <dt className="text-sm text-brand-on-dark">
                                            {year.year}
                                        </dt>
                                        <dd className="text-heading03 font-semibold">
                                            {hours(year.total)}
                                        </dd>
                                    </div>
                                ))}
                        </dl>
                    )}
                </section>

                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-heading03 font-semibold">Activities</h2>
                    <Button
                        type="button"
                        onClick={() => setEditing({ item: null })}
                    >
                        <Plus />
                        Add an activity
                    </Button>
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
                    <ul className="divide-y divide-border rounded-card border border-border bg-background">
                        {items.map((item) => (
                            <li
                                key={`${item.source}-${item.id ?? item.title}-${item.date}`}
                                className="flex flex-wrap items-start gap-x-6 gap-y-3 p-4 md:px-6"
                            >
                                <div className="grid min-w-0 flex-1 basis-72 gap-1">
                                    <p className="font-semibold">
                                        {item.title}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {[item.provider, item.on]
                                            .filter(Boolean)
                                            .join(', ')}
                                    </p>
                                    {item.note && (
                                        <p className="text-sm whitespace-pre-line">
                                            {item.note}
                                        </p>
                                    )}
                                    {item.certificate_url && (
                                        <a
                                            href={item.certificate_url}
                                            className="inline-flex w-fit items-center gap-1.5 text-sm font-semibold underline underline-offset-4"
                                        >
                                            <Award
                                                className="size-4"
                                                aria-hidden
                                            />
                                            Attendance certificate
                                        </a>
                                    )}
                                </div>
                                <div className="flex items-center gap-3">
                                    <span
                                        className={cn(
                                            'rounded-full px-3 py-1 text-xs font-semibold',
                                            item.source === 'verified'
                                                ? 'bg-emerald-100 text-emerald-950 dark:bg-emerald-400/20 dark:text-emerald-100'
                                                : 'bg-muted text-foreground',
                                        )}
                                    >
                                        {item.source === 'verified'
                                            ? 'Verified'
                                            : 'Self-recorded'}
                                    </span>
                                    <span className="w-20 text-right font-semibold">
                                        {hours(item.hours)}
                                    </span>
                                    {item.source === 'self' && (
                                        <span className="flex">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Change ${item.title}`}
                                                onClick={() =>
                                                    setEditing({ item })
                                                }
                                            >
                                                <Pencil />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Remove ${item.title}`}
                                                onClick={() => onRemove(item)}
                                            >
                                                <Trash2 />
                                            </Button>
                                        </span>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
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
