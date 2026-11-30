import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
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

type RequestRow = {
    id: number;
    reference: string;
    service: string;
    details: string;
    needed_by: string | null;
    sent: string;
    status:
        | 'sent'
        | 'quoted'
        | 'accepted'
        | 'in_progress'
        | 'completed'
        | 'declined'
        | 'withdrawn';
    status_label: string;
    quote_amount: number | null;
    quote_note: string | null;
    completion_note: string | null;
    decline_reason: string | null;
    to_pay: number | null;
};

const TONE: Record<RequestRow['status'], string> = {
    sent: 'bg-sky-100 text-sky-950 dark:bg-sky-400/20 dark:text-sky-100',
    quoted: 'bg-amber-100 text-amber-950 dark:bg-amber-400/20 dark:text-amber-100',
    accepted:
        'bg-amber-100 text-amber-950 dark:bg-amber-400/20 dark:text-amber-100',
    in_progress: 'bg-sky-100 text-sky-950 dark:bg-sky-400/20 dark:text-sky-100',
    completed:
        'bg-emerald-100 text-emerald-950 dark:bg-emerald-400/20 dark:text-emerald-100',
    declined: 'bg-muted text-muted-foreground',
    withdrawn: 'bg-muted text-muted-foreground',
};

function RequestCard({
    item,
    accountUrl,
}: {
    item: RequestRow;
    accountUrl: string;
}) {
    const { confirm, dialog } = useConfirm();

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
        <li className="grid gap-3 rounded-card border border-border bg-background p-5 md:p-6">
            <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                <div className="min-w-0">
                    <p className="text-sm text-muted-foreground">
                        {item.reference}, sent {item.sent}
                        {item.needed_by && `. Needed by ${item.needed_by}`}
                    </p>
                    <h3 className="text-heading03 font-semibold">
                        {item.service}
                    </h3>
                </div>
                <span
                    className={cn(
                        'rounded-full px-3 py-1 text-xs font-semibold',
                        TONE[item.status],
                    )}
                >
                    {item.status_label}
                </span>
            </div>
            <p className="text-sm whitespace-pre-line text-muted-foreground">
                {item.details}
            </p>

            {item.status === 'quoted' && item.quote_amount !== null && (
                <div className="grid gap-3 rounded-lg bg-muted/60 p-4">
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

            {item.status === 'sent' && (
                <div>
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

            {item.status === 'accepted' && item.to_pay !== null && (
                <p className="text-sm">
                    {naira(item.to_pay)} to pay.{' '}
                    <a
                        href={accountUrl}
                        className="font-semibold underline underline-offset-4"
                    >
                        Pay on your fees and payments page
                    </a>
                    . We start once it is paid.
                </p>
            )}
            {item.status === 'in_progress' && (
                <p className="text-sm">
                    Paid, thank you. We are working on it and will email you
                    when it is done.
                </p>
            )}
            {item.completion_note && (
                <p className="rounded-lg bg-muted/60 p-3 text-sm whitespace-pre-line">
                    {item.completion_note}
                </p>
            )}
            {item.decline_reason && (
                <p className="text-sm whitespace-pre-line">
                    <span className="font-semibold">Why: </span>
                    {item.decline_reason}
                </p>
            )}
            {dialog}
        </li>
    );
}

export default function Services({
    services,
    today,
    requests,
    account_url,
}: {
    services: ServiceOption[];
    today: string;
    requests: RequestRow[];
    account_url: string;
}) {
    const form = useForm({ service: '', details: '', needed_by: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <>
            <Head title="Services" />
            <div className="@container w-full max-w-5xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Services at member rates"
                    description="Tell us what you need. The Registrar sends you a quote at the member rate; if you accept, you pay it like any other fee and we get to work."
                />

                {requests.length > 0 && (
                    <section className="mb-12">
                        <h2 className="mb-4 text-heading03 font-semibold">
                            Your requests
                        </h2>
                        <ul className="grid gap-4">
                            {requests.map((item) => (
                                <RequestCard
                                    key={item.id}
                                    item={item}
                                    accountUrl={account_url}
                                />
                            ))}
                        </ul>
                    </section>
                )}

                <section>
                    <h2 className="mb-4 text-heading03 font-semibold">
                        Ask for a service
                    </h2>
                    <form
                        onSubmit={submit}
                        noValidate
                        className="@container grid gap-6 rounded-card border border-border bg-background p-6 md:p-8"
                    >
                        <ChoiceTiles
                            name="service"
                            legend="Which service"
                            options={services}
                            value={form.data.service}
                            onChange={(value) => form.setData('service', value)}
                            error={form.errors.service}
                            columns="two"
                            describe={(option) =>
                                services.find((s) => s.value === option.value)
                                    ?.description
                            }
                        />
                        <Field
                            id="details"
                            label="What you need"
                            hint="The more we know, the sooner we can price it: what it is for, how much there is, any examples."
                            error={form.errors.details}
                        >
                            <textarea
                                id="details"
                                rows={6}
                                maxLength={4000}
                                value={form.data.details}
                                aria-invalid={
                                    form.errors.details ? true : undefined
                                }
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
                                aria-invalid={
                                    form.errors.needed_by ? true : undefined
                                }
                                onChange={(e) =>
                                    form.setData('needed_by', e.target.value)
                                }
                            />
                        </Field>
                        <div>
                            <Button
                                type="submit"
                                size="lg"
                                disabled={form.processing}
                            >
                                {form.processing && <Spinner />}
                                Ask for a quote
                            </Button>
                        </div>
                    </form>
                </section>
            </div>
        </>
    );
}

Services.layout = {
    breadcrumbs: [{ title: 'Services', href: index() }],
};
