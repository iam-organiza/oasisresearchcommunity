import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field, fieldClass, naira } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import {
    complete,
    decline,
    index,
    quote,
} from '@/routes/admin/service-requests';

type Item = {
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
    quoted_on: string | null;
    paid: number | null;
    balance: number | null;
    completion_note: string | null;
    decline_reason: string | null;
    member: {
        name: string;
        email: string;
        grade: string | null;
        number: string | null;
        chapter: string | null;
        account_url: string;
    };
};

function QuoteForm({ item }: { item: Item }) {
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

export default function ServiceRequestShow({ item }: { item: Item }) {
    const [declining, setDeclining] = useState(false);
    const canDecline = ['sent', 'quoted', 'accepted'].includes(item.status);
    const member = item.member;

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
                <Heading
                    title={`${item.service}, ${item.reference}`}
                    description={`${item.status_label}. Sent ${item.sent}${item.needed_by ? `; needed by ${item.needed_by}` : ''}.`}
                />

                <div className="grid items-start gap-8 @4xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="grid min-w-0 gap-6">
                        <section className="rounded-card border border-border bg-background p-6 md:p-8">
                            <h2 className="mb-3 font-semibold">
                                What they need
                            </h2>
                            <p className="max-w-prose whitespace-pre-line">
                                {item.details}
                            </p>
                        </section>

                        {item.quote_amount !== null && (
                            <section className="rounded-card border border-border bg-background p-6 md:p-8">
                                <h2 className="font-semibold">
                                    Quote sent {item.quoted_on}
                                </h2>
                                <p className="mt-1 font-display text-heading02 font-black">
                                    {naira(item.quote_amount)}
                                </p>
                                {item.quote_note && (
                                    <p className="mt-2 max-w-prose text-sm whitespace-pre-line">
                                        {item.quote_note}
                                    </p>
                                )}
                                {item.paid !== null && (
                                    <p className="mt-3 text-sm text-muted-foreground">
                                        {naira(item.paid)} paid
                                        {item.balance
                                            ? `, ${naira(item.balance)} still to pay`
                                            : ''}
                                        .
                                    </p>
                                )}
                            </section>
                        )}

                        {(item.completion_note || item.decline_reason) && (
                            <section className="rounded-card border border-border bg-background p-6 md:p-8">
                                <h2 className="mb-2 font-semibold">
                                    {item.completion_note
                                        ? 'Note sent on completion'
                                        : 'Reason sent'}
                                </h2>
                                <p className="max-w-prose text-sm whitespace-pre-line">
                                    {item.completion_note ??
                                        item.decline_reason}
                                </p>
                            </section>
                        )}
                    </div>

                    <div className="-order-1 grid gap-4 @4xl:sticky @4xl:top-6 @4xl:order-none">
                        <section className="grid gap-1 rounded-card border border-border bg-background p-6">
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
                                className="mt-1 w-fit text-sm font-semibold underline underline-offset-4"
                            >
                                Their account
                            </Link>
                        </section>

                        {(item.status === 'sent' || item.status === 'quoted') &&
                            !declining && (
                                <section className="rounded-card border border-border bg-background p-6">
                                    <h2 className="mb-4 font-semibold">
                                        {item.status === 'quoted'
                                            ? 'Change the quote'
                                            : 'Send a quote'}
                                    </h2>
                                    <QuoteForm item={item} />
                                </section>
                            )}

                        {item.status === 'accepted' && (
                            <section className="rounded-card border border-border bg-background p-6 text-sm">
                                Accepted. The fee is on their account; record a
                                bank transfer there. The request moves to In
                                progress once it is paid.
                            </section>
                        )}

                        {item.status === 'in_progress' && (
                            <section className="rounded-card border border-border bg-background p-6">
                                <h2 className="mb-4 font-semibold">
                                    Mark it completed
                                </h2>
                                <NoteForm
                                    id="completion_note"
                                    field="completion_note"
                                    label="What was delivered"
                                    hint="And where to find it. We email this to the member."
                                    button="Mark completed"
                                    url={complete.url(item.id)}
                                />
                            </section>
                        )}

                        {canDecline &&
                            (declining ? (
                                <section className="rounded-card border border-border bg-background p-6">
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
                                </section>
                            ) : (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setDeclining(true)}
                                >
                                    Decline the request
                                </Button>
                            ))}
                    </div>
                </div>
            </div>
        </>
    );
}

ServiceRequestShow.layout = {
    breadcrumbs: [{ title: 'Service requests', href: index() }],
};
