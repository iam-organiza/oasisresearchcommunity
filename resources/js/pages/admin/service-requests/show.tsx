import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { Field, fieldClass, naira } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import {
    complete,
    decline,
    index,
    quote,
} from '@/routes/admin/service-requests';

type Status =
    | 'sent'
    | 'quoted'
    | 'accepted'
    | 'in_progress'
    | 'completed'
    | 'declined'
    | 'withdrawn';

type Step = {
    label: string;
    date: string | null;
    detail: string | null;
    done: boolean;
};

type Item = {
    id: number;
    reference: string;
    service: string;
    details: string;
    needed_by: string | null;
    due_in: number | null;
    days: number | null;
    sent: string;
    status: Status;
    status_label: string;
    quote_amount: number | null;
    quote_note: string | null;
    quoted_on: string | null;
    paid: number | null;
    balance: number | null;
    completion_note: string | null;
    decline_reason: string | null;
    timeline: Step[];
    member: {
        name: string;
        email: string;
        grade: string | null;
        number: string | null;
        chapter: string | null;
        account_url: string;
    };
};

type Other = {
    id: number;
    reference: string;
    service: string;
    status: Status;
    status_label: string;
    quote: number | null;
    sent: string;
    url: string;
};

type RecentQuote = {
    id: number;
    reference: string;
    summary: string;
    quote: number;
    quoted_on: string | null;
    status_label: string;
    url: string;
};

const plural = (count: number, one: string) =>
    `${count} ${count === 1 ? one : `${one}s`}`;

function Chip({
    tone,
    children,
}: {
    tone: 'alert' | 'quiet' | 'solid';
    children: ReactNode;
}) {
    return (
        <span
            className={cn(
                'inline-flex w-fit rounded-full px-2.5 py-0.5 text-sm font-semibold whitespace-nowrap',
                tone === 'alert' && 'bg-brand-crimson-strong text-white',
                tone === 'quiet' && 'ring-1 ring-border ring-inset',
                tone === 'solid' &&
                    'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy',
            )}
        >
            {children}
        </span>
    );
}

function Card({
    title,
    children,
    className,
}: {
    title?: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'rounded-card border border-border bg-background p-6',
                className,
            )}
        >
            {title && <h2 className="mb-4 font-semibold">{title}</h2>}
            {children}
        </section>
    );
}

function Timeline({ steps }: { steps: Step[] }) {
    const lastDone = steps.map((step) => step.done).lastIndexOf(true);

    return (
        <ol className="grid">
            {steps.map((step, position) => (
                <li
                    key={`${step.label}-${position}`}
                    className="relative grid grid-cols-[1.25rem_minmax(0,1fr)] gap-x-3 pb-5 last:pb-0"
                >
                    {position < steps.length - 1 && (
                        <span
                            aria-hidden
                            className={cn(
                                'absolute top-5 bottom-0 left-[0.5625rem] w-0.5',
                                position < lastDone
                                    ? 'bg-brand-navy dark:bg-brand-on-dark'
                                    : 'bg-border',
                            )}
                        />
                    )}
                    <span
                        aria-hidden
                        className={cn(
                            'relative mt-1 size-3 justify-self-center rounded-full',
                            step.done
                                ? 'bg-brand-navy dark:bg-brand-on-dark'
                                : position === lastDone + 1
                                  ? 'bg-background ring-2 ring-brand-crimson-strong'
                                  : 'bg-background ring-2 ring-border',
                        )}
                    />
                    <div className="grid gap-0.5">
                        <p
                            className={cn(
                                'font-semibold',
                                !step.done && 'text-muted-foreground',
                            )}
                        >
                            {step.label}
                            <span className="sr-only">
                                {step.done
                                    ? ', done'
                                    : position === lastDone + 1
                                      ? ', next'
                                      : ', to come'}
                            </span>
                        </p>
                        {step.date && (
                            <p className="text-sm text-muted-foreground">
                                {step.date}
                            </p>
                        )}
                        {step.detail && (
                            <p className="mt-1 max-w-prose text-sm whitespace-pre-line">
                                {step.detail}
                            </p>
                        )}
                    </div>
                </li>
            ))}
        </ol>
    );
}

function QuoteForm({ item, recent }: { item: Item; recent: RecentQuote[] }) {
    const form = useForm({
        quote_amount:
            item.quote_amount !== null ? String(item.quote_amount) : '',
        quote_note: item.quote_note ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(quote.url(item.id), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <Field
                id="quote_amount"
                label="Price, in naira"
                hint={
                    form.data.quote_amount
                        ? `${naira(Number(form.data.quote_amount))}, at the member rate.`
                        : 'At the member rate.'
                }
                error={form.errors.quote_amount}
            >
                <Input
                    id="quote_amount"
                    inputMode="numeric"
                    value={form.data.quote_amount}
                    aria-invalid={form.errors.quote_amount ? true : undefined}
                    onChange={(e) =>
                        form.setData(
                            'quote_amount',
                            e.target.value.replace(/\D/g, ''),
                        )
                    }
                />
            </Field>
            {recent.length > 0 && (
                <details className="rounded-control bg-muted/50 px-3 py-2 text-sm">
                    <summary className="cursor-pointer font-semibold">
                        Recent {item.service} quotes ({recent.length})
                    </summary>
                    <ul className="mt-2 grid gap-2">
                        {recent.map((other) => (
                            <li key={other.id} className="grid gap-0.5">
                                <span className="flex flex-wrap items-baseline justify-between gap-x-3">
                                    <Link
                                        href={other.url}
                                        className="font-semibold underline-offset-4 hover:underline"
                                    >
                                        {naira(other.quote)}
                                    </Link>
                                    <span className="text-muted-foreground">
                                        {other.reference}, {other.quoted_on}
                                    </span>
                                </span>
                                <span className="text-muted-foreground">
                                    {other.summary} {other.status_label}.
                                </span>
                            </li>
                        ))}
                    </ul>
                </details>
            )}
            <Field
                id="quote_note"
                label="What it covers"
                hint="What you will do, what the member provides, and how long it takes. We email this with the price."
                error={form.errors.quote_note}
            >
                <textarea
                    id="quote_note"
                    rows={5}
                    maxLength={3000}
                    value={form.data.quote_note}
                    aria-invalid={form.errors.quote_note ? true : undefined}
                    onChange={(e) => form.setData('quote_note', e.target.value)}
                    className={fieldClass}
                />
            </Field>
            <Button type="submit" disabled={form.processing}>
                {form.processing && <Spinner />}
                {item.status === 'quoted'
                    ? 'Send the new quote'
                    : 'Send the quote'}
            </Button>
        </form>
    );
}

function NoteForm({
    id,
    field,
    label,
    hint,
    button,
    url,
    destructive = false,
    onCancel,
}: {
    id: string;
    field: 'decline_reason' | 'completion_note';
    label: string;
    hint: string;
    button: string;
    url: string;
    destructive?: boolean;
    onCancel?: () => void;
}) {
    const form = useForm<Record<string, string>>({ [field]: '' });

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.post(url, { preserveScroll: true });
            }}
            noValidate
            className="grid gap-3"
        >
            <Field id={id} label={label} hint={hint} error={form.errors[field]}>
                <textarea
                    id={id}
                    rows={4}
                    maxLength={3000}
                    value={form.data[field]}
                    aria-invalid={form.errors[field] ? true : undefined}
                    onChange={(e) => form.setData(field, e.target.value)}
                    className={fieldClass}
                />
            </Field>
            <div className="flex flex-wrap gap-2">
                <Button
                    type="submit"
                    variant={destructive ? 'destructive' : 'default'}
                    disabled={form.processing}
                >
                    {form.processing && <Spinner />}
                    {button}
                </Button>
                {onCancel && (
                    <Button type="button" variant="outline" onClick={onCancel}>
                        Back
                    </Button>
                )}
            </div>
        </form>
    );
}

/** The one thing to do next, with Decline underneath while it is allowed. */
function NextStep({ item, recent }: { item: Item; recent: RecentQuote[] }) {
    const [declining, setDeclining] = useState(false);
    const canDecline = ['sent', 'quoted', 'accepted'].includes(item.status);

    if (declining) {
        return (
            <Card title="Decline the request">
                <NoteForm
                    id="decline_reason"
                    field="decline_reason"
                    label="Why you cannot take it on"
                    hint="We email this to the member. An unpaid fee comes off their account."
                    button="Decline the request"
                    url={decline.url(item.id)}
                    destructive
                    onCancel={() => setDeclining(false)}
                />
            </Card>
        );
    }

    const declineLink = canDecline && (
        <button
            type="button"
            onClick={() => setDeclining(true)}
            className="mt-4 w-fit text-sm font-semibold text-muted-foreground underline underline-offset-4 hover:text-foreground"
        >
            Decline the request
        </button>
    );

    if (item.status === 'sent' || item.status === 'quoted') {
        return (
            <Card
                title={
                    item.status === 'quoted'
                        ? 'Change the quote'
                        : 'Send a quote'
                }
                className="grid"
            >
                {item.status === 'quoted' && (
                    <p className="-mt-2 mb-4 text-sm text-muted-foreground">
                        The member has not answered yet. A new quote replaces
                        the one they have.
                    </p>
                )}
                <QuoteForm item={item} recent={recent} />
                {declineLink}
            </Card>
        );
    }

    if (item.status === 'accepted') {
        return (
            <Card title="Waiting for payment" className="grid">
                <p className="font-display text-heading03 font-black">
                    {naira(item.balance ?? 0)} to pay
                </p>
                <p className="mt-1 text-sm text-muted-foreground">
                    They can pay online. A bank transfer is recorded on their
                    account; the request moves to In progress once it is paid.
                </p>
                <Button asChild variant="outline" className="mt-4">
                    <Link href={item.member.account_url}>Record a payment</Link>
                </Button>
                {declineLink}
            </Card>
        );
    }

    if (item.status === 'in_progress') {
        return (
            <Card title="Mark it completed">
                <NoteForm
                    id="completion_note"
                    field="completion_note"
                    label="What was delivered"
                    hint="And where to find it. We email this to the member."
                    button="Mark completed"
                    url={complete.url(item.id)}
                />
            </Card>
        );
    }

    return null;
}

export default function ServiceRequestShow({
    item,
    stale_after: staleAfter,
    due_soon: dueSoon,
    others,
    recent_quotes: recentQuotes,
}: {
    item: Item;
    stale_after: number;
    due_soon: number;
    others: Other[];
    recent_quotes: RecentQuote[];
}) {
    const member = item.member;
    const open = ['sent', 'quoted', 'accepted', 'in_progress'].includes(
        item.status,
    );
    const waitingStep = item.status !== 'in_progress';
    const stale =
        open && waitingStep && item.days !== null && item.days > staleAfter;
    const due = item.due_in;

    return (
        <>
            <Head title={`${item.reference}: ${item.service}`} />
            <div className="@container w-full max-w-6xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Link
                    href={index()}
                    className="mb-6 inline-flex items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" aria-hidden />
                    Service requests
                </Link>

                <div className="mb-8 grid gap-3">
                    <h1 className="font-display text-heading02 font-black text-balance">
                        {item.service},{' '}
                        <span className="whitespace-nowrap">
                            {item.reference}
                        </span>
                    </h1>
                    <div className="flex flex-wrap items-center gap-2">
                        <Chip
                            tone={
                                item.status === 'completed' ? 'solid' : 'quiet'
                            }
                        >
                            {item.status_label}
                        </Chip>
                        {open && item.days !== null && (
                            <Chip tone={stale ? 'alert' : 'quiet'}>
                                {item.days === 0
                                    ? `${waitingStep ? 'Waiting' : 'Working'} since today`
                                    : `${waitingStep ? 'Waiting' : 'Working for'} ${plural(item.days, 'day')}`}
                                {stale && (
                                    <span className="sr-only">, overdue</span>
                                )}
                            </Chip>
                        )}
                        {due !== null && due <= dueSoon && (
                            <Chip tone="alert">
                                {due < 0
                                    ? `${plural(-due, 'day')} late`
                                    : due === 0
                                      ? 'Due today'
                                      : `Due in ${plural(due, 'day')}`}
                            </Chip>
                        )}
                        {item.needed_by && (
                            <span className="text-sm text-muted-foreground">
                                Needed by {item.needed_by}
                            </span>
                        )}
                    </div>
                </div>

                {/* Phones: the request, then the next step, then the history. */}
                <div className="grid items-start gap-6 @4xl:grid-cols-[minmax(0,1fr)_22rem] @4xl:grid-rows-[auto_auto_1fr] @4xl:gap-x-8">
                    <Card
                        title="What they need"
                        className="min-w-0 md:p-8 @4xl:col-start-1"
                    >
                        <p className="max-w-prose whitespace-pre-line">
                            {item.details}
                        </p>
                    </Card>
                    <div className="grid min-w-0 gap-4 @4xl:col-start-2 @4xl:row-span-3 @4xl:row-start-1">
                        <NextStep item={item} recent={recentQuotes} />

                        <Card>
                            <p className="text-sm text-muted-foreground">
                                From
                            </p>
                            <p className="font-semibold">{member.name}</p>
                            <p className="text-sm break-all text-muted-foreground">
                                {member.email}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {[member.grade, member.number, member.chapter]
                                    .filter(Boolean)
                                    .join(', ')}
                            </p>
                            <Link
                                href={member.account_url}
                                className="mt-1 inline-block text-sm font-semibold underline underline-offset-4"
                            >
                                Their account
                            </Link>

                            <div className="mt-4 grid gap-2 border-t border-border pt-4">
                                <h3 className="text-sm text-muted-foreground">
                                    Their other requests
                                </h3>
                                {others.length === 0 ? (
                                    <p className="text-sm">
                                        This is their first.
                                    </p>
                                ) : (
                                    <ul className="grid gap-2 text-sm">
                                        {others.map((other) => (
                                            <li
                                                key={other.id}
                                                className="grid gap-0.5"
                                            >
                                                <Link
                                                    href={other.url}
                                                    className="font-semibold underline-offset-4 hover:underline"
                                                >
                                                    {other.service}{' '}
                                                    <span className="font-normal whitespace-nowrap text-muted-foreground">
                                                        {other.reference}
                                                    </span>
                                                </Link>
                                                <span className="text-muted-foreground">
                                                    {other.status_label}
                                                    {other.quote !== null &&
                                                        `, ${naira(other.quote)}`}
                                                    . Sent {other.sent}.
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </Card>
                    </div>
                    <Card
                        title="So far"
                        className="min-w-0 md:p-8 @4xl:col-start-1"
                    >
                        <Timeline steps={item.timeline} />
                        {item.paid !== null &&
                            item.balance !== null &&
                            item.balance > 0 &&
                            item.paid > 0 && (
                                <p className="mt-4 text-sm text-muted-foreground">
                                    {naira(item.paid)} paid,{' '}
                                    {naira(item.balance)} still to pay.
                                </p>
                            )}
                    </Card>
                </div>
            </div>
        </>
    );
}

ServiceRequestShow.layout = {
    breadcrumbs: [{ title: 'Service requests', href: index() }],
};
