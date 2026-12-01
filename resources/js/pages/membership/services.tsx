import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import {
    ChoiceTiles,
    Field,
    fieldClass,
    naira,
} from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { accept, index, store, withdraw } from '@/routes/membership/services';

type ServiceOption = { value: string; label: string; description: string };

type Status =
    | 'sent'
    | 'quoted'
    | 'accepted'
    | 'in_progress'
    | 'completed'
    | 'declined'
    | 'withdrawn';

type RequestRow = {
    id: number;
    reference: string;
    service: string;
    details: string;
    needed_by: string | null;
    sent: string;
    status: Status;
    status_label: string;
    quote_amount: number | null;
    quote_note: string | null;
    completion_note: string | null;
    decline_reason: string | null;
    to_pay: number | null;
    quoted: string | null;
    accepted: string | null;
    paid: string | null;
    done: string | null;
};

const CHIP: Record<Status, string> = {
    quoted: 'bg-brand-crimson-strong text-white',
    accepted: 'bg-brand-crimson-strong text-white',
    sent: 'bg-brand-paper ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10',
    in_progress:
        'bg-brand-paper ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10',
    completed:
        'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy',
    declined: 'ring-1 ring-border ring-inset',
    withdrawn: 'ring-1 ring-border ring-inset',
};

/** How far along each status is: steps before this index are done. */
const REACHED: Record<Status, number> = {
    sent: 1,
    quoted: 2,
    accepted: 2,
    in_progress: 3,
    completed: 4,
    declined: 0,
    withdrawn: 0,
};

function Tracker({ item }: { item: RequestRow }) {
    const reached = REACHED[item.status];
    const steps = [
        { label: 'Asked', date: item.sent.replace(/ \d{4}$/, '') },
        { label: 'Quoted', date: item.quoted },
        {
            label: reached > 2 ? 'Paid' : 'Pay',
            date: item.paid ?? (reached > 2 ? item.accepted : null),
        },
        { label: 'Done', date: item.done?.replace(/ \d{4}$/, '') ?? null },
    ];

    return (
        <ol
            aria-label="Progress"
            className="grid grid-cols-4 gap-1 text-xs @lg:text-sm"
        >
            {steps.map((step, position) => {
                const done = position < reached;
                const current = position === reached;

                return (
                    <li key={step.label} className="grid content-start gap-1.5">
                        <span
                            aria-hidden
                            className={cn(
                                'h-1.5 rounded-full',
                                done
                                    ? 'bg-brand-navy dark:bg-brand-on-dark'
                                    : current
                                      ? 'bg-brand-crimson-strong'
                                      : 'bg-muted',
                            )}
                        />
                        <span
                            className={cn(
                                'font-semibold',
                                !done && !current && 'text-muted-foreground',
                            )}
                        >
                            {step.label}
                            <span className="sr-only">
                                {done ? ', done' : current ? ', next step' : ''}
                            </span>
                        </span>
                        {done && step.date && (
                            <span className="text-muted-foreground">
                                {step.date}
                            </span>
                        )}
                    </li>
                );
            })}
        </ol>
    );
}

function Group({
    title,
    count,
    children,
}: {
    title: string;
    count: number;
    children: ReactNode;
}) {
    return (
        <section className="grid gap-3">
            <h2 className="flex items-center gap-3 font-display text-lg font-bold after:h-px after:flex-1 after:bg-border">
                {title}
                <span className="rounded-full bg-muted px-2 text-sm tabular-nums">
                    {count}
                </span>
            </h2>
            <ul className="grid gap-4">{children}</ul>
        </section>
    );
}

function RequestCard({
    item,
    accountUrl,
}: {
    item: RequestRow;
    accountUrl: string;
}) {
    const { confirm, dialog } = useConfirm();
    const closed = ['completed', 'declined', 'withdrawn'].includes(item.status);

    const onAccept = async () => {
        if (
            await confirm({
                title: `Accept ${naira(item.quote_amount ?? 0)}?`,
                description:
                    'The fee goes on your fees and payments page, to pay online or by bank transfer. We start once it is paid.',
                confirmLabel: 'Accept the quote',
            })
        ) {
            router.post(accept.url(item.id));
        }
    };

    const onWithdraw = async () => {
        if (
            await confirm({
                title:
                    item.status === 'quoted'
                        ? 'Decline the quote?'
                        : 'Withdraw this request?',
                description: 'The request is closed and nothing is owed.',
                confirmLabel:
                    item.status === 'quoted' ? 'Decline quote' : 'Withdraw',
                tone: 'danger',
            })
        ) {
            router.post(withdraw.url(item.id), {}, { preserveScroll: true });
        }
    };

    return (
        <li className="@container grid gap-4 rounded-card border border-border bg-background p-5 md:p-6">
            <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                <div className="min-w-0">
                    <h3 className="font-display text-lg font-bold">
                        {item.service}
                    </h3>
                    <p className="text-sm text-muted-foreground">
                        {item.reference}, sent {item.sent}
                        {item.needed_by && `. Needed by ${item.needed_by}`}
                        {closed && item.done && `. Closed ${item.done}`}
                    </p>
                </div>
                <span
                    className={cn(
                        'shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold',
                        CHIP[item.status],
                    )}
                >
                    {item.status_label}
                </span>
            </div>

            {!['declined', 'withdrawn'].includes(item.status) && (
                <Tracker item={item} />
            )}

            <p className="line-clamp-4 text-sm whitespace-pre-line text-muted-foreground">
                {item.details}
            </p>

            {item.status === 'quoted' && item.quote_amount !== null && (
                <div className="grid gap-3 rounded-control bg-brand-paper p-4 ring-1 ring-brand-line dark:bg-white/10 dark:ring-white/10">
                    <p>
                        <span className="text-sm text-muted-foreground">
                            Our quote, at the member rate
                        </span>
                        <span className="block font-display text-heading02 font-black">
                            {naira(item.quote_amount)}
                        </span>
                    </p>
                    {item.quote_note && (
                        <p className="text-sm whitespace-pre-line">
                            {item.quote_note}
                        </p>
                    )}
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" onClick={onAccept}>
                            Accept the quote
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onWithdraw}
                        >
                            Decline
                        </Button>
                    </div>
                </div>
            )}

            {item.status === 'accepted' && item.to_pay !== null && (
                <div className="flex flex-wrap items-center gap-x-5 gap-y-3 rounded-control bg-brand-paper p-4 ring-1 ring-brand-line dark:bg-white/10 dark:ring-white/10">
                    <p className="min-w-0 flex-1 basis-48">
                        <span className="block font-display text-heading03 font-black">
                            {naira(item.to_pay)} to pay
                        </span>
                        <span className="text-sm text-muted-foreground">
                            Online or by bank transfer. We start once it is
                            paid.
                        </span>
                    </p>
                    <Button asChild>
                        <a href={accountUrl}>Pay now</a>
                    </Button>
                </div>
            )}

            {item.status === 'sent' && (
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm">
                        We are pricing it. The Registrar will email you a quote.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={onWithdraw}
                    >
                        Withdraw
                    </Button>
                </div>
            )}
            {item.status === 'in_progress' && (
                <p className="text-sm">
                    Paid, thank you. We are working on it and will email you
                    when it is done.
                </p>
            )}
            {item.completion_note && (
                <p className="rounded-control bg-muted/60 p-3 text-sm whitespace-pre-line">
                    <span className="block text-xs font-semibold text-muted-foreground">
                        What we did
                    </span>
                    {item.completion_note}
                </p>
            )}
            {item.decline_reason && (
                <p className="text-sm whitespace-pre-line">
                    <span className="font-semibold">Why we declined: </span>
                    {item.decline_reason}
                </p>
            )}
            {dialog}
        </li>
    );
}

function AskForm({
    services,
    today,
}: {
    services: ServiceOption[];
    today: string;
}) {
    const form = useForm({ service: '', details: '', needed_by: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
            onError: () =>
                requestAnimationFrame(() =>
                    document
                        .querySelector<HTMLElement>(
                            '#ask [aria-invalid="true"], #ask input[type="radio"]',
                        )
                        ?.focus(),
                ),
        });
    };

    return (
        <section
            id="ask"
            aria-labelledby="ask-title"
            className="scroll-mt-6 rounded-card border border-border bg-background p-6"
        >
            <h2 id="ask-title" className="font-display text-lg font-bold">
                Ask for a service
            </h2>
            <p className="mt-1 mb-5 text-sm text-muted-foreground">
                The Registrar sends you a quote at the member rate. Nothing is
                owed unless you accept it.
            </p>
            <form onSubmit={submit} noValidate className="grid gap-6">
                <ChoiceTiles
                    name="service"
                    legend="Which service"
                    options={services}
                    value={form.data.service}
                    onChange={(value) => form.setData('service', value)}
                    error={form.errors.service}
                    describe={(option) =>
                        services.find((s) => s.value === option.value)
                            ?.description
                    }
                />
                <Field
                    id="details"
                    label="What you need"
                    hint="What it is for, how much there is, any examples. The more we know, the sooner we can price it."
                    error={form.errors.details}
                >
                    <textarea
                        id="details"
                        rows={6}
                        maxLength={4000}
                        value={form.data.details}
                        aria-invalid={form.errors.details ? true : undefined}
                        onChange={(e) =>
                            form.setData('details', e.target.value)
                        }
                        className={fieldClass}
                    />
                </Field>
                <Field
                    id="needed_by"
                    label="Needed by"
                    error={form.errors.needed_by}
                    optional
                >
                    <Input
                        id="needed_by"
                        type="date"
                        min={today}
                        className="max-w-56"
                        value={form.data.needed_by}
                        aria-invalid={form.errors.needed_by ? true : undefined}
                        onChange={(e) =>
                            form.setData('needed_by', e.target.value)
                        }
                    />
                </Field>
                <Button type="submit" size="lg" disabled={form.processing}>
                    {form.processing && <Spinner />}
                    Ask for a quote
                </Button>
            </form>
        </section>
    );
}

export default function Services({
    services,
    today,
    requests,
    account_url: accountUrl,
}: {
    services: ServiceOption[];
    today: string;
    requests: RequestRow[];
    account_url: string;
}) {
    const needsYou = requests.filter((item) =>
        ['quoted', 'accepted'].includes(item.status),
    );
    const withUs = requests.filter((item) =>
        ['sent', 'in_progress'].includes(item.status),
    );
    const past = requests.filter((item) =>
        ['completed', 'declined', 'withdrawn'].includes(item.status),
    );
    const card = (item: RequestRow) => (
        <RequestCard key={item.id} item={item} accountUrl={accountUrl} />
    );

    return (
        <>
            <Head title="Services" />
            <div className="@container w-full max-w-6xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Services at member rates"
                    description="Tell us what you need. The Registrar sends you a quote at the member rate; if you accept, you pay it like any other fee and we get to work."
                />

                {requests.length > 0 && (
                    <Button
                        asChild
                        variant="outline"
                        className="-mt-2 mb-8 @4xl:hidden"
                    >
                        <a href="#ask">Ask for a service</a>
                    </Button>
                )}

                <div className="grid items-start gap-8 @4xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="grid min-w-0 gap-10">
                        {requests.length === 0 && (
                            <section className="grid gap-4 rounded-card border border-dashed border-border p-6">
                                <h2 className="font-semibold">How it works</h2>
                                <ol className="grid gap-3 text-sm @2xl:grid-cols-4">
                                    {[
                                        [
                                            'Ask',
                                            'Choose a service and say what you need.',
                                        ],
                                        [
                                            'Quote',
                                            'The Registrar emails you a price at the member rate.',
                                        ],
                                        [
                                            'Pay',
                                            'Accept it and pay online or by bank transfer.',
                                        ],
                                        [
                                            'Done',
                                            'We do the work and email you when it is ready.',
                                        ],
                                    ].map(([title, text], position) => (
                                        <li key={title} className="grid gap-1">
                                            <span className="font-semibold">
                                                <span className="sr-only">
                                                    Step {position + 1}:{' '}
                                                </span>
                                                {title}
                                            </span>
                                            <span className="text-muted-foreground">
                                                {text}
                                            </span>
                                        </li>
                                    ))}
                                </ol>
                            </section>
                        )}

                        {needsYou.length > 0 && (
                            <Group title="Needs you" count={needsYou.length}>
                                {needsYou.map(card)}
                            </Group>
                        )}
                        {withUs.length > 0 && (
                            <Group title="With us" count={withUs.length}>
                                {withUs.map(card)}
                            </Group>
                        )}
                        {past.length > 0 && (
                            <details className="group">
                                <summary className="w-fit cursor-pointer font-semibold">
                                    Past requests ({past.length})
                                </summary>
                                <ul className="mt-4 grid gap-4">
                                    {past.map(card)}
                                </ul>
                            </details>
                        )}
                    </div>

                    <AskForm services={services} today={today} />
                </div>
            </div>
        </>
    );
}

Services.layout = {
    breadcrumbs: [{ title: 'Services', href: index() }],
};
