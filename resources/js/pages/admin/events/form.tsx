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

/** The draft / published / cancelled panel beside the form. */
function StatusPanel({ event }: { event: EventData }) {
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
        <aside className="-order-1 grid gap-4 rounded-card border border-border bg-background p-6 @5xl:sticky @5xl:top-6 @5xl:order-none">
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
                    <Button type="button" onClick={onPublish}>
                        Publish
                    </Button>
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
        </aside>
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
                        event
                            ? 'Changes show on the public page as soon as they are saved.'
                            : 'Saved as a draft first. Nobody outside the staff sees it until you publish it.'
                    }
                />

                <div
                    className={cn(
                        'grid items-start gap-8',
                        event
                            ? '@5xl:grid-cols-[minmax(0,1fr)_20rem]'
                            : 'max-w-4xl',
                    )}
                >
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
                                                setData(
                                                    'starts_at',
                                                    e.target.value,
                                                )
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
                                <ChoiceTiles
                                    name="format"
                                    legend="How people attend"
                                    options={formats}
                                    value={data.format}
                                    onChange={(value) =>
                                        setData('format', value)
                                    }
                                    error={errors.format}
                                    columns="two"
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
                            <div>
                                <Button
                                    type="submit"
                                    size="lg"
                                    disabled={processing}
                                >
                                    {processing && <Spinner />}
                                    {event ? 'Save changes' : 'Save as draft'}
                                </Button>
                            </div>
                        )}
                    </form>

                    {event && <StatusPanel event={event} />}
                </div>
            </div>
        </>
    );
}

EventForm.layout = {
    breadcrumbs: [{ title: 'Events', href: index() }],
};
