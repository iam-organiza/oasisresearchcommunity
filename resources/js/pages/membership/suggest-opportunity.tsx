import { Head, useForm } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import Heading from '@/components/heading';
import {
    Field,
    fieldClass,
    selectClass,
} from '@/components/membership/form-bits';
import type { Option } from '@/components/membership/form-bits';
import { emptyOpportunity } from '@/components/opportunities/opportunity-fields';
import type { OpportunityValues } from '@/components/opportunities/opportunity-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { suggest } from '@/routes/membership/opportunities';
import { store } from '@/routes/membership/opportunities/suggest';

type Suggestion = {
    id: number;
    title: string;
    sent: string;
    days: number;
    status: 'suggested' | 'draft' | 'published' | 'declined';
    status_label: string;
    reason: string | null;
    url: string | null;
};

type Open = { key: string; title: string; url: string };

type Values = OpportunityValues & { suggestion_note: string };

/** The same comparison the server makes: no scheme, "www." or trailing slash, any case. */
const linkKey = (url: string) =>
    url
        .trim()
        .toLowerCase()
        .replace(/^https?:\/\/(www\.)?/, '')
        .replace(/#.*$/, '')
        .replace(/\/+$/, '');

function Step({
    number,
    title,
    hint,
    children,
}: {
    number: number;
    title: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <section className="grid gap-4">
            <div>
                <h2 className="flex items-center gap-3 font-display text-lg font-bold">
                    <span
                        aria-hidden
                        className="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-paper text-base text-brand-navy ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:text-white dark:ring-white/10"
                    >
                        {number}
                    </span>
                    <span className="sr-only">Step {number}: </span>
                    {title}
                </h2>
                {hint && (
                    <p className="mt-1 text-sm text-muted-foreground @2xl:pl-12">
                        {hint}
                    </p>
                )}
            </div>
            <div className="grid min-w-0 gap-5 @2xl:pl-12">{children}</div>
        </section>
    );
}

function Tracker({
    suggestions,
    boardUrl,
}: {
    suggestions: Suggestion[];
    boardUrl: string;
}) {
    const chip = (item: Suggestion) => {
        if (item.status === 'published') {
            return {
                text: item.status_label,
                tone: 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy',
            };
        }
        if (item.status === 'declined') {
            return {
                text: 'Declined',
                tone: 'ring-1 ring-border ring-inset',
            };
        }

        return {
            text:
                item.status === 'draft'
                    ? 'Being prepared'
                    : item.days === 0
                      ? 'Sent today'
                      : `Waiting ${item.days} ${item.days === 1 ? 'day' : 'days'}`,
            tone: 'bg-brand-paper ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10',
        };
    };

    return (
        <section className="grid gap-3 rounded-card border border-border bg-background p-6">
            <h2 className="font-semibold">Your suggestions</h2>
            {suggestions.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    None yet. We email you when the editors decide on each one.
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {suggestions.map((item) => {
                        const state = chip(item);

                        return (
                            <li key={item.id} className="grid gap-1 py-3">
                                <p className="font-semibold">
                                    {item.url ? (
                                        <a
                                            href={item.url}
                                            className="underline underline-offset-4"
                                        >
                                            {item.title}
                                        </a>
                                    ) : (
                                        item.title
                                    )}
                                </p>
                                <p className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                    <span
                                        className={cn(
                                            'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                            state.tone,
                                        )}
                                    >
                                        {state.text}
                                    </span>
                                    Sent {item.sent}
                                </p>
                                {item.reason && (
                                    <p className="text-sm">
                                        <span className="font-semibold">
                                            Why not:
                                        </span>{' '}
                                        {item.reason}
                                    </p>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
            <a
                href={boardUrl}
                className="inline-flex w-fit items-center gap-1 text-sm font-semibold underline underline-offset-4"
            >
                See the opportunities board
                <ArrowUpRight className="size-3.5" aria-hidden />
            </a>
        </section>
    );
}

export default function SuggestOpportunity({
    kinds,
    today,
    board_url: boardUrl,
    open,
    suggestions,
}: {
    kinds: Option[];
    today: string;
    board_url: string;
    open: Open[];
    suggestions: Suggestion[];
}) {
    const form = useForm<Values>({ ...emptyOpportunity, suggestion_note: '' });
    const { data, setData, errors, processing } = form;
    const typedKey = linkKey(data.apply_url);
    const already =
        typedKey.length > 4
            ? open.find((item) => item.key === typedKey)
            : undefined;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
            onError: () =>
                requestAnimationFrame(() =>
                    document
                        .querySelector<HTMLElement>('[aria-invalid="true"]')
                        ?.focus(),
                ),
        });
    };

    const text = (
        key: keyof Values,
        props: { maxLength: number; placeholder?: string } = {
            maxLength: 160,
        },
    ) => (
        <Input
            id={key}
            value={data[key]}
            maxLength={props.maxLength}
            placeholder={props.placeholder}
            aria-invalid={errors[key] ? true : undefined}
            onChange={(e) => setData(key, e.target.value)}
        />
    );

    return (
        <>
            <Head title="Suggest an opportunity" />
            <div className="@container w-full max-w-6xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Suggest an opportunity"
                    description="Seen a scholarship, grant, job or consultancy other researchers should know about? Send it to the editors."
                />

                <div className="grid items-start gap-8 @5xl:grid-cols-[minmax(0,1fr)_21rem]">
                    <form
                        onSubmit={submit}
                        noValidate
                        className="@container grid min-w-0 gap-10 rounded-card border border-border bg-background p-6 md:p-8"
                    >
                        <Step
                            number={1}
                            title="The link to the call"
                            hint="The official page where people read about it and apply."
                        >
                            <Field
                                id="apply_url"
                                label="Link"
                                error={errors.apply_url}
                            >
                                <Input
                                    id="apply_url"
                                    type="url"
                                    inputMode="url"
                                    placeholder="https://"
                                    maxLength={500}
                                    value={data.apply_url}
                                    aria-invalid={
                                        errors.apply_url ? true : undefined
                                    }
                                    aria-describedby={
                                        already ? 'already-on-board' : undefined
                                    }
                                    onChange={(e) =>
                                        setData('apply_url', e.target.value)
                                    }
                                />
                            </Field>
                            {already && (
                                <p
                                    id="already-on-board"
                                    role="status"
                                    className="-mt-2 rounded-control bg-brand-paper p-3 text-sm ring-1 ring-brand-line dark:bg-white/10 dark:ring-white/10"
                                >
                                    <span className="font-semibold">
                                        Already on the board:
                                    </span>{' '}
                                    <a
                                        href={already.url}
                                        className="underline underline-offset-4"
                                    >
                                        {already.title}
                                    </a>
                                    . No need to send it again.
                                </p>
                            )}
                            <Field
                                id="apply_note"
                                label="No link? Say how to apply"
                                hint="For example: email a CV and cover letter to the address in the call."
                                error={errors.apply_note}
                                optional
                            >
                                {text('apply_note', { maxLength: 300 })}
                            </Field>
                        </Step>

                        <Step number={2} title="The essentials">
                            <Field
                                id="title"
                                label="Title"
                                error={errors.title}
                            >
                                {text('title')}
                            </Field>
                            <div className="grid gap-5 @lg:grid-cols-2">
                                <Field
                                    id="kind"
                                    label="Kind"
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
                                    id="closes_on"
                                    label="Closing date"
                                    error={errors.closes_on}
                                >
                                    <Input
                                        id="closes_on"
                                        type="date"
                                        min={today}
                                        value={data.closes_on}
                                        aria-invalid={
                                            errors.closes_on ? true : undefined
                                        }
                                        onChange={(e) =>
                                            setData('closes_on', e.target.value)
                                        }
                                    />
                                </Field>
                            </div>
                            <Field
                                id="organisation"
                                label="Who offers it"
                                hint="The university, funder or employer."
                                error={errors.organisation}
                            >
                                {text('organisation')}
                            </Field>
                            <Field
                                id="summary"
                                label="In a sentence"
                                hint="What it is and who it is for. It shows on the board."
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
                        </Step>

                        <Step
                            number={3}
                            title="Anything else"
                            hint="All optional. The editors can fill in the rest."
                        >
                            <Field
                                id="location"
                                label="Where"
                                hint="A city, a country, or Remote."
                                error={errors.location}
                                optional
                            >
                                {text('location', { maxLength: 120 })}
                            </Field>
                            <Field
                                id="description"
                                label="Details"
                                hint="Who can apply, what it covers, how much."
                                error={errors.description}
                                optional
                            >
                                <textarea
                                    id="description"
                                    rows={4}
                                    maxLength={6000}
                                    value={data.description}
                                    onChange={(e) =>
                                        setData('description', e.target.value)
                                    }
                                    className={fieldClass}
                                />
                            </Field>
                            <Field
                                id="suggestion_note"
                                label="A note for the editors"
                                hint="Why it is worth sharing, or where you heard of it. Only the editors see it."
                                error={errors.suggestion_note}
                                optional
                            >
                                <textarea
                                    id="suggestion_note"
                                    rows={3}
                                    maxLength={1000}
                                    value={data.suggestion_note}
                                    onChange={(e) =>
                                        setData(
                                            'suggestion_note',
                                            e.target.value,
                                        )
                                    }
                                    className={fieldClass}
                                />
                            </Field>
                        </Step>

                        <div className="flex flex-wrap items-center gap-x-5 gap-y-3 border-t border-border pt-6">
                            <Button
                                type="submit"
                                size="lg"
                                disabled={processing}
                            >
                                {processing && <Spinner />}
                                Send to the editors
                            </Button>
                            <p className="max-w-md text-sm text-muted-foreground">
                                The editors check it and email you when it goes
                                on the board, or if it does not.
                            </p>
                        </div>
                    </form>

                    <aside className="@5xl:sticky @5xl:top-6">
                        <Tracker
                            suggestions={suggestions}
                            boardUrl={boardUrl}
                        />
                    </aside>
                </div>
            </div>
        </>
    );
}

SuggestOpportunity.layout = {
    breadcrumbs: [{ title: 'Suggest an opportunity', href: suggest() }],
};
