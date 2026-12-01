import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, ExternalLink } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import {
    ChoiceTiles,
    Field,
    FieldError,
    fieldClass,
    naira,
    selectClass,
} from '@/components/membership/form-bits';
import type { Option } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import {
    cancel,
    destroy,
    index,
    publish,
    store,
    update,
} from '@/routes/admin/events';

type EventData = {
    id: number;
    title: string;
    kind: string;
    format: string;
    access: string;
    summary: string;
    description: string;
    starts_at: string;
    ends_at: string;
    venue: string;
    state_id: string;
    online_link: string;
    member_price: string;
    public_price: string;
    capacity: string;
    cpd_hours: string;
    status: 'draft' | 'published' | 'cancelled';
    over: boolean;
    cancel_reason: string | null;
    cancelled_on: string | null;
    public_url: string | null;
    placed: number;
    awaiting: number;
    registrations_url: string;
};

type Values = Omit<
    EventData,
    | 'id'
    | 'status'
    | 'over'
    | 'cancel_reason'
    | 'cancelled_on'
    | 'public_url'
    | 'placed'
    | 'awaiting'
    | 'registrations_url'
>;

const ACCESS: Option[] = [
    { value: 'members', label: 'Members only' },
    { value: 'open', label: 'Open to everyone' },
];

function Card({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="@container rounded-card border border-border bg-background p-6 md:p-8">
            <h2 className="mb-6 text-heading03 font-semibold">{title}</h2>
            <div className="grid gap-6">{children}</div>
        </section>
    );
}

const digits = (value: string) => value.replace(/\D/g, '');

/** A datetime-local value ("2026-12-07T10:00") as a Date on the same wall clock. */
const parseLocal = (value: string): Date | null => {
    const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/.exec(value);

    return match
        ? new Date(
              Number(match[1]),
              Number(match[2]) - 1,
              Number(match[3]),
              Number(match[4]),
              Number(match[5]),
          )
        : null;
};

const toLocalValue = (date: Date) => {
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
};

const timeText = (date: Date) =>
    date
        .toLocaleTimeString('en-GB', {
            hour: 'numeric',
            minute: '2-digit',
            hour12: true,
        })
        .replace(':00', '')
        .replace(' ', '');

const dayText = (date: Date) =>
    date.toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });

/** "6 hours, same day" or "3 days", for the line under the dates. */
const lengthText = (start: Date | null, end: Date | null) => {
    if (!start || !end) {
        return null;
    }
    if (end <= start) {
        return 'Ends before it starts.';
    }

    const minutes = Math.round((end.getTime() - start.getTime()) / 60000);
    const sameDay = start.toDateString() === end.toDateString();
    if (sameDay) {
        const hours = Math.floor(minutes / 60);
        const rest = minutes % 60;
        const parts = [
            hours > 0 ? `${hours} ${hours === 1 ? 'hour' : 'hours'}` : '',
            rest > 0 ? `${rest} minutes` : '',
        ].filter(Boolean);

        return `${parts.join(' ')}, same day.`;
    }

    const days =
        Math.round(
            (new Date(
                end.getFullYear(),
                end.getMonth(),
                end.getDate(),
            ).getTime() -
                new Date(
                    start.getFullYear(),
                    start.getMonth(),
                    start.getDate(),
                ).getTime()) /
                86400000,
        ) + 1;

    return `Runs over ${days} days.`;
};

/** How the event will look on the public Events page, as it is typed. */
function Preview({
    data,
    kinds,
    states,
}: {
    data: Values;
    kinds: Option[];
    states: Option[];
}) {
    const start = parseLocal(data.starts_at);
    const end = parseLocal(data.ends_at);
    const label = (options: Option[], value: string) =>
        options.find((option) => option.value === value)?.label ?? '';
    const state = label(states, data.state_id);
    const place =
        data.format === 'online'
            ? 'Online'
            : [data.venue.trim(), state].filter(Boolean).join(', ') ||
              'Venue to come';
    const member = Number(data.member_price || 0);
    const publicPrice = Number(data.public_price || 0);
    const price =
        member === 0 && (data.access === 'members' || publicPrice === 0)
            ? 'Free'
            : data.access === 'members'
              ? `${member === 0 ? 'Free' : naira(member)} for members`
              : `${member === 0 ? 'Free' : naira(member)} for members, ${publicPrice === 0 ? 'free' : naira(publicPrice)} for everyone else`;
    const cpd = Number(data.cpd_hours || 0);

    return (
        <section
            aria-label="Preview on the public page"
            className="overflow-hidden rounded-card border border-border bg-background"
        >
            <h2
                aria-hidden
                className="border-b border-border px-5 py-3 text-sm font-semibold text-muted-foreground"
            >
                On the public page
            </h2>
            <div className="grid grid-cols-[minmax(0,1fr)_4.5rem]">
                <div className="grid gap-2 p-5">
                    <p className="text-xs font-semibold text-muted-foreground">
                        {label(kinds, data.kind)}
                        {data.access === 'members' && ', members only'}
                    </p>
                    <p className="font-display text-lg leading-snug font-bold text-balance">
                        {data.title.trim() || 'Untitled event'}
                    </p>
                    <dl className="grid gap-1 text-sm">
                        <div>
                            <dt className="sr-only">When</dt>
                            <dd>
                                {start
                                    ? `${dayText(start)}, ${timeText(start)}${end && end > start ? ` to ${start.toDateString() === end.toDateString() ? timeText(end) : `${dayText(end)}, ${timeText(end)}`}` : ''}`
                                    : 'Date to come'}
                            </dd>
                        </div>
                        <div>
                            <dt className="sr-only">Where</dt>
                            <dd>
                                {data.format === 'hybrid'
                                    ? `${place}, and online`
                                    : place}
                            </dd>
                        </div>
                        <div>
                            <dt className="sr-only">Price</dt>
                            <dd className="font-semibold">{price}</dd>
                        </div>
                        <div>
                            <dt className="sr-only">CPD and places</dt>
                            <dd className="text-muted-foreground">
                                {[
                                    cpd > 0
                                        ? `${cpd} CPD ${cpd === 1 ? 'hour' : 'hours'}`
                                        : '',
                                    data.capacity
                                        ? `${Number(data.capacity).toLocaleString('en-NG')} places`
                                        : 'No limit on places',
                                ]
                                    .filter(Boolean)
                                    .join('. ')}
                            </dd>
                        </div>
                    </dl>
                </div>
                <div
                    aria-hidden
                    className="flex flex-col items-center justify-center gap-0.5 border-l-2 border-dashed border-white/30 bg-brand-navy text-white"
                >
                    <span className="text-xs font-semibold">
                        {start
                            ? start.toLocaleDateString('en-GB', {
                                  month: 'short',
                              })
                            : '---'}
                    </span>
                    <span className="font-display text-3xl leading-none font-black tabular-nums">
                        {start ? start.getDate() : '?'}
                    </span>
                </div>
            </div>
        </section>
    );
}

type Check = { label: string; done: boolean; required: boolean; hint?: string };

/** What a draft needs before it goes out; the recommended ones do not block publishing. */
function Checklist({ checks, saved }: { checks: Check[]; saved: boolean }) {
    const done = checks.filter((check) => check.done).length;

    return (
        <section className="grid gap-3 rounded-card border border-border bg-background p-5">
            <div className="flex items-baseline justify-between gap-3">
                <h2 className="font-semibold">Ready to publish</h2>
                <p className="text-sm text-muted-foreground tabular-nums">
                    {done} of {checks.length}
                </p>
            </div>
            <ul className="grid gap-2 text-sm">
                {checks.map((check) => (
                    <li key={check.label} className="flex gap-2.5">
                        <span
                            aria-hidden
                            className={cn(
                                'mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full text-[0.625rem] font-bold',
                                check.done
                                    ? 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy'
                                    : check.required
                                      ? 'ring-2 ring-brand-crimson-strong ring-inset'
                                      : 'ring-1 ring-border ring-inset',
                            )}
                        >
                            {check.done ? '\u2713' : ''}
                        </span>
                        <span className="grid">
                            <span
                                className={
                                    check.done
                                        ? 'text-muted-foreground'
                                        : 'font-semibold'
                                }
                            >
                                {check.label}
                                <span className="sr-only">
                                    {check.done
                                        ? ', done'
                                        : check.required
                                          ? ', needed'
                                          : ', recommended'}
                                </span>
                            </span>
                            {!check.done && check.hint && (
                                <span className="text-muted-foreground">
                                    {check.hint}
                                </span>
                            )}
                        </span>
                    </li>
                ))}
            </ul>
            {!saved && (
                <p className="border-t border-border pt-3 text-sm text-muted-foreground">
                    Ticks follow what is typed; publishing uses what is saved.
                </p>
            )}
        </section>
    );
}

function FormatChoice({
    formats,
    value,
    onChange,
    error,
}: {
    formats: Option[];
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    return (
        <fieldset className="grid gap-2">
            <legend className="mb-2 font-semibold">How people attend</legend>
            <div role="radiogroup" className="grid gap-2 @md:grid-cols-3">
                {formats.map((format) => {
                    const chosen = value === format.value;

                    return (
                        <label
                            key={format.value}
                            className={cn(
                                'flex min-h-11 cursor-pointer items-center justify-center rounded-control px-3 text-center text-sm font-semibold ring-1 transition-colors ring-inset',
                                'has-[:focus-visible]:ring-3 has-[:focus-visible]:ring-ring/50',
                                chosen
                                    ? 'bg-brand-navy text-white ring-brand-navy dark:bg-brand-on-dark dark:text-brand-navy'
                                    : 'ring-border hover:bg-muted',
                            )}
                        >
                            <input
                                type="radio"
                                name="format"
                                value={format.value}
                                checked={chosen}
                                onChange={() => onChange(format.value)}
                                className="sr-only"
                            />
                            {format.label}
                        </label>
                    );
                })}
            </div>
            <FieldError message={error} />
        </fieldset>
    );
}

/** The draft / published / cancelled panel beside the form. */
function StatusPanel({ event, dirty }: { event: EventData; dirty: boolean }) {
    const { confirm, dialog } = useConfirm();
    const [cancelling, setCancelling] = useState(false);
    const cancelForm = useForm({ cancel_reason: '' });
    const [publishError, setPublishError] = useState<string | undefined>();

    const onPublish = async () => {
        if (
            !(await confirm({
                title: `Publish ${event.title}?`,
                description:
                    'It goes on the public Events page straight away. You can still change it afterwards.',
                confirmLabel: 'Publish',
            }))
        ) {
            return;
        }
        router.post(
            publish.url(event.id),
            {},
            {
                preserveScroll: true,
                onError: (errors) => setPublishError(errors.status),
            },
        );
    };

    const onDelete = async () => {
        if (
            await confirm({
                title: 'Delete this draft?',
                description:
                    'It has never been published. This cannot be undone.',
                confirmLabel: 'Delete draft',
                tone: 'danger',
            })
        ) {
            router.delete(destroy.url(event.id));
        }
    };

    const onCancel = async (submitEvent: FormEvent) => {
        submitEvent.preventDefault();
        if (
            await confirm({
                title: `Cancel ${event.title}?`,
                description:
                    event.placed > 0
                        ? `The public page says it is cancelled, with your reason. The ${event.placed} ${event.placed === 1 ? 'person' : 'people'} with a place get an email; you refund anyone who paid. This cannot be undone.`
                        : 'The public page says it is cancelled, with your reason. This cannot be undone.',
                confirmLabel: 'Cancel event',
                cancelLabel: 'Keep it',
                tone: 'danger',
            })
        ) {
            cancelForm.post(cancel.url(event.id), { preserveScroll: true });
        }
    };

    const label =
        event.status === 'draft'
            ? 'Draft'
            : event.status === 'cancelled'
              ? 'Cancelled'
              : event.over
                ? 'Published, has taken place'
                : 'Published';

    return (
        <section className="grid gap-4 rounded-card border border-border bg-background p-6">
            <div>
                <p className="text-sm text-muted-foreground">Status</p>
                <p className="text-heading03 font-semibold">{label}</p>
                {event.status === 'draft' && (
                    <p className="mt-1 text-sm text-muted-foreground">
                        Only staff can see a draft.
                    </p>
                )}
                {event.status === 'cancelled' && (
                    <p className="mt-1 text-sm text-muted-foreground">
                        Cancelled {event.cancelled_on}: {event.cancel_reason}
                    </p>
                )}
            </div>

            {event.status !== 'draft' && (
                <div>
                    <p className="text-sm text-muted-foreground">
                        Registrations
                    </p>
                    <p className="font-semibold">
                        {event.placed} confirmed
                        {event.capacity !== '' && ` of ${event.capacity}`}
                        {event.awaiting > 0 &&
                            `, ${event.awaiting} waiting to pay`}
                    </p>
                    <Link
                        href={event.registrations_url}
                        className="mt-1 inline-flex w-fit text-sm font-semibold underline underline-offset-4"
                    >
                        See who registered
                    </Link>
                </div>
            )}

            {event.public_url && (
                <a
                    href={event.public_url}
                    target="_blank"
                    rel="noopener"
                    className="inline-flex w-fit items-center gap-1 text-sm font-semibold underline underline-offset-4"
                >
                    See the public page
                    <ExternalLink className="size-3.5" aria-hidden />
                    <span className="sr-only"> (opens in a new tab)</span>
                </a>
            )}

            {event.status === 'draft' && (
                <div className="grid gap-2">
                    <Button type="button" onClick={onPublish} disabled={dirty}>
                        Publish
                    </Button>
                    {dirty && (
                        <p className="text-sm text-muted-foreground">
                            Save your changes first, then publish.
                        </p>
                    )}
                    <FieldError message={publishError} />
                    <Button type="button" variant="outline" onClick={onDelete}>
                        Delete draft
                    </Button>
                </div>
            )}

            {event.status === 'published' &&
                !event.over &&
                (cancelling ? (
                    <form onSubmit={onCancel} noValidate className="grid gap-3">
                        <Field
                            id="cancel_reason"
                            label="Why it is cancelled"
                            hint="Shown on the public page."
                            error={cancelForm.errors.cancel_reason}
                        >
                            <textarea
                                id="cancel_reason"
                                rows={3}
                                maxLength={500}
                                value={cancelForm.data.cancel_reason}
                                onChange={(e) =>
                                    cancelForm.setData(
                                        'cancel_reason',
                                        e.target.value,
                                    )
                                }
                                className={fieldClass}
                            />
                        </Field>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={cancelForm.processing}
                            >
                                Cancel event
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setCancelling(false)}
                            >
                                Keep it
                            </Button>
                        </div>
                    </form>
                ) : (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setCancelling(true)}
                    >
                        Cancel this event
                    </Button>
                ))}
            {dialog}
        </section>
    );
}

export default function EventForm({
    event,
    kinds,
    formats,
    states,
}: {
    event: EventData | null;
    kinds: Option[];
    formats: Option[];
    states: Option[];
}) {
    const form = useForm<Values>({
        title: event?.title ?? '',
        kind: event?.kind ?? 'workshop',
        format: event?.format ?? 'in_person',
        access: event?.access ?? 'open',
        summary: event?.summary ?? '',
        description: event?.description ?? '',
        starts_at: event?.starts_at ?? '',
        ends_at: event?.ends_at ?? '',
        venue: event?.venue ?? '',
        state_id: event?.state_id ?? '',
        online_link: event?.online_link ?? '',
        member_price: event?.member_price ?? '0',
        public_price: event?.public_price ?? '0',
        capacity: event?.capacity ?? '',
        cpd_hours: event?.cpd_hours ?? '0',
    });
    const { data, setData, errors, processing } = form;
    const locked = event?.status === 'cancelled';
    const pageTitle = event ? event.title : 'New event';
    const hasVenue = data.format !== 'online';
    const isOnline = data.format !== 'in_person';
    const start = parseLocal(data.starts_at);
    const length = lengthText(start, parseLocal(data.ends_at));

    // Moving the start keeps the length the same, so the end follows it.
    const moveStart = (value: string) => {
        const before = parseLocal(data.starts_at);
        const end = parseLocal(data.ends_at);
        const after = parseLocal(value);
        if (before && end && after && end > before) {
            form.setData({
                ...data,
                starts_at: value,
                ends_at: toLocalValue(
                    new Date(
                        after.getTime() + (end.getTime() - before.getTime()),
                    ),
                ),
            });
        } else {
            setData('starts_at', value);
        }
    };

    const checks: Check[] = [
        {
            label: 'Title and summary',
            done: data.title.trim() !== '' && data.summary.trim() !== '',
            required: true,
        },
        {
            label: 'Dates in the future',
            done:
                start !== null &&
                start > new Date() &&
                length !== null &&
                !length.startsWith('Ends before'),
            required: true,
        },
        ...(hasVenue
            ? [
                  {
                      label: 'Venue',
                      done: data.venue.trim() !== '',
                      required: true,
                  },
              ]
            : []),
        ...(isOnline
            ? [
                  {
                      label: 'Online link',
                      done: data.online_link.trim() !== '',
                      required: false,
                      hint: 'People with a place get it on My events. Add it before the day.',
                  },
              ]
            : []),
        {
            label: 'About this event',
            done: data.description.trim() !== '',
            required: false,
            hint: 'What it covers and who it is for.',
        },
        {
            label: 'CPD hours',
            done: Number(data.cpd_hours || 0) > 0,
            required: false,
            hint: 'Attendees get none if this stays at 0.',
        },
    ];

    const submit = (submitEvent: FormEvent) => {
        submitEvent.preventDefault();
        const options = {
            preserveScroll: true,
            onError: () =>
                requestAnimationFrame(() =>
                    document
                        .querySelector<HTMLElement>('[aria-invalid="true"]')
                        ?.focus(),
                ),
        };
        if (event) {
            form.put(update.url(event.id), options);
        } else {
            form.post(store.url(), options);
        }
    };

    const money = (
        id: 'member_price' | 'public_price',
        label: string,
        hint: string,
    ) => (
        <Field id={id} label={label} hint={hint} error={errors[id]}>
            <Input
                id={id}
                inputMode="numeric"
                value={data[id]}
                disabled={locked}
                aria-invalid={errors[id] ? true : undefined}
                onChange={(e) => setData(id, digits(e.target.value))}
            />
        </Field>
    );

    return (
        <>
            <Head title={pageTitle} />
            <div className="@container w-full max-w-6xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Link
                    href={index()}
                    className="mb-6 inline-flex items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" aria-hidden />
                    Events
                </Link>
                <Heading
                    title={pageTitle}
                    description={
                        !event
                            ? 'Saved as a draft first. Nobody outside the staff sees it until you publish it.'
                            : event.status === 'draft'
                              ? 'A draft: only staff see it until you publish it.'
                              : event.status === 'cancelled'
                                ? 'Cancelled events cannot be changed.'
                                : 'Changes show on the public page as soon as they are saved.'
                    }
                />

                <div className="grid items-start gap-8 @5xl:grid-cols-[minmax(0,1fr)_21rem]">
                    <form
                        onSubmit={submit}
                        noValidate
                        className="grid min-w-0 gap-8"
                    >
                        <fieldset disabled={locked} className="grid gap-8">
                            <Card title="What it is">
                                <Field
                                    id="title"
                                    label="Title"
                                    error={errors.title}
                                >
                                    <Input
                                        id="title"
                                        maxLength={160}
                                        value={data.title}
                                        aria-invalid={
                                            errors.title ? true : undefined
                                        }
                                        onChange={(e) =>
                                            setData('title', e.target.value)
                                        }
                                    />
                                </Field>
                                <Field
                                    id="kind"
                                    label="Kind of event"
                                    hint="The three induction events are the ones new members choose from."
                                    error={errors.kind}
                                >
                                    <select
                                        id="kind"
                                        value={data.kind}
                                        onChange={(e) =>
                                            setData('kind', e.target.value)
                                        }
                                        className={selectClass}
                                    >
                                        {kinds.map((kind) => (
                                            <option
                                                key={kind.value}
                                                value={kind.value}
                                            >
                                                {kind.label}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field
                                    id="summary"
                                    label="Summary"
                                    hint="One or two sentences for the Events list."
                                    error={errors.summary}
                                >
                                    <textarea
                                        id="summary"
                                        rows={2}
                                        maxLength={300}
                                        value={data.summary}
                                        aria-invalid={
                                            errors.summary ? true : undefined
                                        }
                                        onChange={(e) =>
                                            setData('summary', e.target.value)
                                        }
                                        className={fieldClass}
                                    />
                                </Field>
                                <Field
                                    id="description"
                                    label="About this event"
                                    hint="What it covers, who it is for, what to bring. Leave a blank line between paragraphs."
                                    error={errors.description}
                                    optional
                                >
                                    <textarea
                                        id="description"
                                        rows={8}
                                        maxLength={6000}
                                        value={data.description}
                                        onChange={(e) =>
                                            setData(
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                        className={fieldClass}
                                    />
                                </Field>
                            </Card>

                            <Card title="When and where">
                                <div className="grid gap-6 @lg:grid-cols-2">
                                    <Field
                                        id="starts_at"
                                        label="Starts"
                                        hint="Lagos time."
                                        error={errors.starts_at}
                                    >
                                        <Input
                                            id="starts_at"
                                            type="datetime-local"
                                            value={data.starts_at}
                                            aria-invalid={
                                                errors.starts_at
                                                    ? true
                                                    : undefined
                                            }
                                            onChange={(e) =>
                                                moveStart(e.target.value)
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="ends_at"
                                        label="Ends"
                                        error={errors.ends_at}
                                    >
                                        <Input
                                            id="ends_at"
                                            type="datetime-local"
                                            value={data.ends_at}
                                            min={data.starts_at || undefined}
                                            aria-invalid={
                                                errors.ends_at
                                                    ? true
                                                    : undefined
                                            }
                                            onChange={(e) =>
                                                setData(
                                                    'ends_at',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                </div>
                                {length && (
                                    <p
                                        className={cn(
                                            '-mt-3 text-sm',
                                            length.startsWith('Ends before')
                                                ? 'font-semibold text-destructive-foreground'
                                                : 'text-muted-foreground',
                                        )}
                                        aria-live="polite"
                                    >
                                        {length}
                                    </p>
                                )}
                                <FormatChoice
                                    formats={formats}
                                    value={data.format}
                                    onChange={(value) =>
                                        setData('format', value)
                                    }
                                    error={errors.format}
                                />
                                {hasVenue && (
                                    <Field
                                        id="venue"
                                        label="Venue"
                                        hint="The place and address, as people should find it."
                                        error={errors.venue}
                                    >
                                        <Input
                                            id="venue"
                                            maxLength={200}
                                            value={data.venue}
                                            aria-invalid={
                                                errors.venue ? true : undefined
                                            }
                                            onChange={(e) =>
                                                setData('venue', e.target.value)
                                            }
                                        />
                                    </Field>
                                )}
                                <Field
                                    id="state_id"
                                    label="Chapter"
                                    hint="For a chapter's own event; it will show on that chapter's page. Leave empty for a national event."
                                    error={errors.state_id}
                                    optional
                                >
                                    <select
                                        id="state_id"
                                        value={data.state_id}
                                        onChange={(e) =>
                                            setData('state_id', e.target.value)
                                        }
                                        className={selectClass}
                                    >
                                        <option value="">National</option>
                                        {states.map((state) => (
                                            <option
                                                key={state.value}
                                                value={state.value}
                                            >
                                                {state.label}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                {isOnline && (
                                    <Field
                                        id="online_link"
                                        label="Online link"
                                        hint="Never shown on the public page; only people who register get it. You can add it later."
                                        error={errors.online_link}
                                        optional
                                    >
                                        <Input
                                            id="online_link"
                                            type="url"
                                            maxLength={500}
                                            placeholder="https://"
                                            value={data.online_link}
                                            aria-invalid={
                                                errors.online_link
                                                    ? true
                                                    : undefined
                                            }
                                            onChange={(e) =>
                                                setData(
                                                    'online_link',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                )}
                            </Card>

                            <Card title="Who can come and what it costs">
                                <ChoiceTiles
                                    name="access"
                                    legend="Who can register"
                                    options={ACCESS}
                                    value={data.access}
                                    onChange={(value) =>
                                        setData('access', value)
                                    }
                                    error={errors.access}
                                    columns="two"
                                    describe={(option) =>
                                        option.value === 'members'
                                            ? 'Current members, at the member price.'
                                            : 'Members pay the member price; everyone else the public price.'
                                    }
                                />
                                <div className="grid gap-6 @lg:grid-cols-2">
                                    {money(
                                        'member_price',
                                        'Member price, in naira',
                                        data.member_price === '0' ||
                                            data.member_price === ''
                                            ? 'Free for members.'
                                            : `${naira(Number(data.member_price))}.`,
                                    )}
                                    {data.access === 'open' &&
                                        money(
                                            'public_price',
                                            'Public price, in naira',
                                            data.public_price === '0' ||
                                                data.public_price === ''
                                                ? 'Free for everyone.'
                                                : `${naira(Number(data.public_price))}. Not lower than the member price.`,
                                        )}
                                </div>
                                <div className="grid gap-6 @lg:grid-cols-2">
                                    <Field
                                        id="capacity"
                                        label="Places"
                                        hint="Leave empty for no limit."
                                        error={errors.capacity}
                                        optional
                                    >
                                        <Input
                                            id="capacity"
                                            inputMode="numeric"
                                            value={data.capacity}
                                            aria-invalid={
                                                errors.capacity
                                                    ? true
                                                    : undefined
                                            }
                                            onChange={(e) =>
                                                setData(
                                                    'capacity',
                                                    digits(e.target.value),
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="cpd_hours"
                                        label="CPD hours"
                                        hint="Added to the CPD record of everyone who attends. Whole or half hours."
                                        error={errors.cpd_hours}
                                    >
                                        <Input
                                            id="cpd_hours"
                                            inputMode="decimal"
                                            value={data.cpd_hours}
                                            aria-invalid={
                                                errors.cpd_hours
                                                    ? true
                                                    : undefined
                                            }
                                            onChange={(e) =>
                                                setData(
                                                    'cpd_hours',
                                                    e.target.value.replace(
                                                        /[^\d.]/g,
                                                        '',
                                                    ),
                                                )
                                            }
                                        />
                                    </Field>
                                </div>
                            </Card>
                        </fieldset>

                        {!locked && (
                            <div className="sticky bottom-0 z-10 -mx-1 flex flex-wrap items-center justify-between gap-3 rounded-card border border-border bg-background/95 px-5 py-3 shadow-sm backdrop-blur">
                                <p className="text-sm" role="status">
                                    {processing
                                        ? 'Saving…'
                                        : form.isDirty
                                          ? event?.status === 'published'
                                              ? 'You have unsaved changes. Saving puts them on the public page.'
                                              : 'You have unsaved changes.'
                                          : event
                                            ? 'All changes saved.'
                                            : 'Saved as a draft first; nobody outside the staff sees it.'}
                                </p>
                                <Button
                                    type="submit"
                                    disabled={
                                        processing ||
                                        (event !== null && !form.isDirty)
                                    }
                                    variant={
                                        form.isDirty || !event
                                            ? 'default'
                                            : 'outline'
                                    }
                                >
                                    {processing && <Spinner />}
                                    {event ? 'Save changes' : 'Save as draft'}
                                </Button>
                            </div>
                        )}
                    </form>

                    <aside className="-order-1 grid gap-4 @5xl:sticky @5xl:top-6 @5xl:order-none @5xl:max-h-[calc(100dvh-3rem)] @5xl:overflow-y-auto">
                        {event && (
                            <StatusPanel event={event} dirty={form.isDirty} />
                        )}
                        <div className="hidden @5xl:block">
                            <Preview
                                data={data}
                                kinds={kinds}
                                states={states}
                            />
                        </div>
                        {/* Narrow screens: folded, so the form comes first. */}
                        <details className="group rounded-card border border-border bg-background @5xl:hidden">
                            <summary className="cursor-pointer px-5 py-3 text-sm font-semibold">
                                Preview on the public page
                            </summary>
                            <div className="px-3 pb-3">
                                <Preview
                                    data={data}
                                    kinds={kinds}
                                    states={states}
                                />
                            </div>
                        </details>
                        {(!event || event.status === 'draft') && (
                            <Checklist checks={checks} saved={!form.isDirty} />
                        )}
                    </aside>
                </div>
            </div>
        </>
    );
}

EventForm.layout = {
    breadcrumbs: [{ title: 'Events', href: index() }],
};
