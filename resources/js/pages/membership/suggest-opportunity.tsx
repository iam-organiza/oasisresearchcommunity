import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import type { Option } from '@/components/membership/form-bits';
import {
    emptyOpportunity,
    OpportunityFields,
} from '@/components/opportunities/opportunity-fields';
import type { OpportunityValues } from '@/components/opportunities/opportunity-fields';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { suggest } from '@/routes/membership/opportunities';
import { store } from '@/routes/membership/opportunities/suggest';

type Suggestion = {
    id: number;
    title: string;
    sent: string;
    status: 'suggested' | 'draft' | 'published' | 'declined';
    status_label: string;
    reason: string | null;
    url: string | null;
};

export default function SuggestOpportunity({
    kinds,
    today,
    board_url,
    suggestions,
}: {
    kinds: Option[];
    today: string;
    board_url: string;
    suggestions: Suggestion[];
}) {
    const form = useForm<OpportunityValues>({ ...emptyOpportunity });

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

    return (
        <>
            <Head title="Suggest an opportunity" />
            <div className="@container w-full max-w-6xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Suggest an opportunity"
                    description="Seen a scholarship, grant, job or consultancy other researchers should know about? Send it to the editors. They check it and put it on the board."
                />

                <div className="grid items-start gap-8 @5xl:grid-cols-[minmax(0,1fr)_20rem]">
                    <form
                        onSubmit={submit}
                        noValidate
                        className="@container grid min-w-0 gap-6 rounded-card border border-border bg-background p-6 md:p-8"
                    >
                        <OpportunityFields
                            data={form.data}
                            errors={form.errors}
                            onChange={(key, value) => form.setData(key, value)}
                            kinds={kinds}
                            today={today}
                        />
                        <div>
                            <Button
                                type="submit"
                                size="lg"
                                disabled={form.processing}
                            >
                                {form.processing && <Spinner />}
                                Send to the editors
                            </Button>
                        </div>
                    </form>

                    <aside className="grid gap-4">
                        <section className="rounded-card border border-border bg-background p-6">
                            <h2 className="font-semibold">Your suggestions</h2>
                            {suggestions.length === 0 ? (
                                <p className="mt-2 text-sm text-muted-foreground">
                                    None yet. We email you when the editors
                                    decide on each one.
                                </p>
                            ) : (
                                <ul className="mt-3 divide-y divide-border">
                                    {suggestions.map((item) => (
                                        <li key={item.id} className="py-3">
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
                                            <p className="text-sm text-muted-foreground">
                                                Sent {item.sent}
                                            </p>
                                            <p
                                                className={cn(
                                                    'mt-1 w-fit rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                                    item.status === 'published'
                                                        ? 'bg-emerald-100 text-emerald-950 dark:bg-emerald-400/20 dark:text-emerald-100'
                                                        : item.status ===
                                                            'declined'
                                                          ? 'bg-muted text-foreground'
                                                          : 'bg-amber-100 text-amber-950 dark:bg-amber-400/20 dark:text-amber-100',
                                                )}
                                            >
                                                {item.status === 'draft'
                                                    ? 'Being prepared'
                                                    : item.status_label}
                                            </p>
                                            {item.reason && (
                                                <p className="mt-1 text-sm">
                                                    {item.reason}
                                                </p>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                        <a
                            href={board_url}
                            className="w-fit text-sm font-semibold underline underline-offset-4"
                        >
                            See the opportunities board
                        </a>
                    </aside>
                </div>
            </div>
        </>
    );
}

SuggestOpportunity.layout = {
    breadcrumbs: [{ title: 'Suggest an opportunity', href: suggest() }],
};
