import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, ExternalLink } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import {
    Checkbox,
    Field,
    FieldError,
    fieldClass,
} from '@/components/membership/form-bits';
import type { Option } from '@/components/membership/form-bits';
import {
    emptyOpportunity,
    OpportunityFields,
} from '@/components/opportunities/opportunity-fields';
import type { OpportunityValues } from '@/components/opportunities/opportunity-fields';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import {
    decline,
    destroy,
    index,
    publish,
    store,
    unpublish,
    update,
} from '@/routes/admin/opportunities';

type Status = 'suggested' | 'draft' | 'published' | 'declined';

type OpportunityData = OpportunityValues & {
    id: number;
    members_only: boolean;
    status: Status;
    closed: boolean;
    suggested_by: string | null;
    suggested_on: string | null;
    decline_reason: string | null;
    suggestion_note: string | null;
    public_url: string | null;
};

function Card({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="@container rounded-card border border-border bg-background p-6 md:p-8">
            <h2 className="mb-6 text-heading03 font-semibold">{title}</h2>
            <div className="grid gap-6">{children}</div>
        </section>
    );
}

/** Suggested / draft / published / declined, and what can happen next. */
function StatusPanel({
    item,
    dirty,
}: {
    item: OpportunityData;
    dirty: boolean;
}) {
    const { confirm, dialog } = useConfirm();
    const [declining, setDeclining] = useState(false);
    const declineForm = useForm({ decline_reason: '' });
    const [publishError, setPublishError] = useState<string | undefined>();

    const onPublish = async () => {
        if (
            !(await confirm({
                title: `Publish ${item.title}?`,
                description:
                    item.status === 'suggested'
                        ? 'It goes on the Opportunities page now, as it was last saved, and we email the member who suggested it.'
                        : 'It goes on the Opportunities page now, as it was last saved.',
                confirmLabel: 'Publish',
            }))
        ) {
            return;
        }
        router.post(
            publish.url(item.id),
            {},
            {
                preserveScroll: true,
                onError: (errors) => setPublishError(errors.status),
            },
        );
    };

    const onUnpublish = async () => {
        if (
            await confirm({
                title: 'Take it down?',
                description:
                    'It leaves the Opportunities page and becomes a draft again. You can publish it again later.',
                confirmLabel: 'Take down',
            })
        ) {
            router.post(unpublish.url(item.id), {}, { preserveScroll: true });
        }
    };

    const onDelete = async () => {
        if (
            await confirm({
                title: 'Delete it?',
                description: 'This cannot be undone.',
                confirmLabel: 'Delete',
                tone: 'danger',
            })
        ) {
            router.delete(destroy.url(item.id));
        }
    };

    const onDecline = (event: FormEvent) => {
        event.preventDefault();
        declineForm.post(decline.url(item.id), { preserveScroll: true });
    };

    const label = {
        suggested: 'Suggested by a member',
        draft: 'Draft',
        published: item.closed ? 'Published, now closed' : 'Published',
        declined: 'Declined',
    }[item.status];

    return (
        <section className="grid gap-4 rounded-card border border-border bg-background p-6">
            <div>
                <p className="text-sm text-muted-foreground">Status</p>
                <p className="text-heading03 font-semibold">{label}</p>
                {item.suggested_by && (
                    <p className="mt-1 text-sm text-muted-foreground">
                        Suggested by{' '}
                        <span className="font-semibold text-foreground">
                            {item.suggested_by}
                        </span>{' '}
                        on {item.suggested_on}.
                        {item.status === 'suggested' &&
                            ' Check the details and the link, then publish or decline it.'}
                    </p>
                )}
                {item.suggestion_note && (
                    <blockquote className="mt-3 border-l-2 border-brand-line pl-3 text-sm whitespace-pre-line">
                        <span className="block text-xs font-semibold text-muted-foreground">
                            Their note
                        </span>
                        {item.suggestion_note}
                    </blockquote>
                )}
                {item.status === 'declined' && item.decline_reason && (
                    <p className="mt-1 text-sm text-muted-foreground">
                        Reason sent: {item.decline_reason}
                    </p>
                )}
            </div>

            {item.public_url && (
                <a
                    href={item.public_url}
                    target="_blank"
                    rel="noopener"
                    className="inline-flex w-fit items-center gap-1 text-sm font-semibold underline underline-offset-4"
                >
                    See it on the board
                    <ExternalLink className="size-3.5" aria-hidden />
                    <span className="sr-only"> (opens in a new tab)</span>
                </a>
            )}

            {(item.status === 'draft' || item.status === 'suggested') && (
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
                </div>
            )}

            {item.status === 'published' && (
                <Button type="button" variant="outline" onClick={onUnpublish}>
                    Take it down
                </Button>
            )}

            {item.status === 'suggested' &&
                (declining ? (
                    <form
                        onSubmit={onDecline}
                        noValidate
                        className="grid gap-3"
                    >
                        <Field
                            id="decline_reason"
                            label="Why not"
                            hint="We email this to the member."
                            error={declineForm.errors.decline_reason}
                        >
                            <textarea
                                id="decline_reason"
                                rows={3}
                                maxLength={500}
                                value={declineForm.data.decline_reason}
                                aria-invalid={
                                    declineForm.errors.decline_reason
                                        ? true
                                        : undefined
                                }
                                onChange={(e) =>
                                    declineForm.setData(
                                        'decline_reason',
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
                                disabled={declineForm.processing}
                            >
                                Decline
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setDeclining(false)}
                            >
                                Back
                            </Button>
                        </div>
                    </form>
                ) : (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setDeclining(true)}
                    >
                        Decline it
                    </Button>
                ))}

            {(item.status === 'draft' || item.status === 'declined') && (
                <Button type="button" variant="outline" onClick={onDelete}>
                    Delete
                </Button>
            )}
            {dialog}
        </section>
    );
}

const kindLabels: Record<string, string> = {
    scholarship: 'Scholarship',
    grant: 'Grant',
    job: 'Job',
    consultancy: 'Consultancy',
    other: 'Other opportunity',
};

/** A date input value ("2026-12-07") as a local Date, or null. */
const parseDay = (value: string): Date | null => {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);

    return match
        ? new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]))
        : null;
};

const daysUntil = (day: Date) => {
    const today = new Date();
    today.setHours(0, 0, 0, 0);

    return Math.round((day.getTime() - today.getTime()) / 86400000);
};

/** How the row will look on the public board, as it is typed. */
function BoardPreview({
    data,
    kinds,
}: {
    data: OpportunityValues & { members_only: boolean };
    kinds: Option[];
}) {
    const day = parseDay(data.closes_on);
    const days = day ? daysUntil(day) : null;
    const kind =
        kinds.find((option) => option.value === data.kind)?.label ??
        kindLabels[data.kind] ??
        '';

    return (
        <section
            aria-label="Preview on the board"
            className="overflow-hidden rounded-card border border-border bg-background"
        >
            <h2
                aria-hidden
                className="border-b border-border px-5 py-3 text-sm font-semibold text-muted-foreground"
            >
                On the board
            </h2>
            <div className="grid grid-cols-[4.5rem_minmax(0,1fr)] gap-4 p-5">
                <p>
                    <span className="block font-display text-lg leading-tight font-black tabular-nums">
                        {day
                            ? day.toLocaleDateString('en-GB', {
                                  day: 'numeric',
                                  month: 'short',
                              })
                            : '–'}
                    </span>
                    <span
                        className={cn(
                            'block text-xs font-semibold',
                            days !== null && days >= 0 && days <= 7
                                ? 'text-brand-crimson-strong'
                                : 'text-muted-foreground',
                        )}
                    >
                        {days === null
                            ? 'No date yet'
                            : days < 0
                              ? 'Already closed'
                              : days === 0
                                ? 'Closes today'
                                : days === 1
                                  ? 'Closes tomorrow'
                                  : `In ${days} days`}
                    </span>
                </p>
                <div className="grid min-w-0 gap-1">
                    <p className="flex flex-wrap items-center gap-1.5 text-xs font-semibold text-muted-foreground">
                        {kind}
                        {data.members_only && (
                            <span className="rounded-full bg-brand-navy px-2 py-0.5 text-white dark:bg-brand-on-dark dark:text-brand-navy">
                                Members only
                            </span>
                        )}
                    </p>
                    <p className="font-display leading-snug font-bold text-balance">
                        {data.title.trim() || 'Untitled opportunity'}
                    </p>
                    <p className="text-sm font-semibold">
                        {data.organisation.trim() || 'Who offers it'}
                        {data.location.trim() && (
                            <span className="font-normal text-muted-foreground">
                                , {data.location.trim()}
                            </span>
                        )}
                    </p>
                    <p className="line-clamp-3 text-sm text-muted-foreground">
                        {data.members_only
                            ? 'The details and how to apply are for current members.'
                            : data.summary.trim() || 'The summary shows here.'}
                    </p>
                </div>
            </div>
        </section>
    );
}

type Check = { label: string; done: boolean; required: boolean; hint?: string };

function Checklist({
    checks,
    saved,
    testUrl,
    onTest,
}: {
    checks: Check[];
    saved: boolean;
    testUrl: string | null;
    onTest: () => void;
}) {
    return (
        <section className="grid gap-3 rounded-card border border-border bg-background p-5">
            <div className="flex items-baseline justify-between gap-3">
                <h2 className="font-semibold">Ready to publish</h2>
                <p className="text-sm text-muted-foreground tabular-nums">
                    {checks.filter((check) => check.done).length} of{' '}
                    {checks.length}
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
            {testUrl && (
                <Button asChild variant="outline" size="sm" className="w-fit">
                    <a
                        href={testUrl}
                        target="_blank"
                        rel="noopener noreferrer nofollow"
                        onClick={onTest}
                    >
                        Test the link
                        <ExternalLink />
                        <span className="sr-only"> (opens in a new tab)</span>
                    </a>
                </Button>
            )}
            {!saved && (
                <p className="border-t border-border pt-3 text-sm text-muted-foreground">
                    Ticks follow what is typed; publishing uses what is saved.
                </p>
            )}
        </section>
    );
}

export default function OpportunityForm({
    opportunity,
    kinds,
}: {
    opportunity: OpportunityData | null;
    kinds: Option[];
}) {
    const form = useForm<OpportunityValues & { members_only: boolean }>({
        ...emptyOpportunity,
        ...(opportunity
            ? {
                  title: opportunity.title,
                  kind: opportunity.kind,
                  organisation: opportunity.organisation,
                  location: opportunity.location,
                  summary: opportunity.summary,
                  description: opportunity.description,
                  apply_url: opportunity.apply_url,
                  apply_note: opportunity.apply_note,
                  closes_on: opportunity.closes_on,
              }
            : {}),
        members_only: opportunity?.members_only ?? false,
    });
    const locked = opportunity?.status === 'declined';
    const pageTitle = opportunity ? opportunity.title : 'New opportunity';
    const [linkTested, setLinkTested] = useState(false);
    const pending =
        !opportunity ||
        opportunity.status === 'draft' ||
        opportunity.status === 'suggested';
    const closesDay = parseDay(form.data.closes_on);
    const validLink = /^https:\/\/\S+\.\S+/.test(form.data.apply_url.trim());
    const checks: Check[] = [
        {
            label: 'Title, who offers it and a summary',
            done:
                form.data.title.trim() !== '' &&
                form.data.organisation.trim() !== '' &&
                form.data.summary.trim() !== '',
            required: true,
        },
        {
            label: 'A closing date in the future',
            done: closesDay !== null && daysUntil(closesDay) >= 0,
            required: true,
        },
        {
            label: 'A link or how to apply',
            done: validLink || form.data.apply_note.trim() !== '',
            required: true,
        },
        ...(form.data.apply_url.trim() !== ''
            ? [
                  {
                      label: 'Opened the link and checked it',
                      done: linkTested,
                      required: false,
                      hint:
                          opportunity?.status === 'suggested'
                              ? "Members' links can be out of date or go to the wrong page."
                              : 'Make sure it goes to the right page.',
                  },
              ]
            : []),
        {
            label: 'Details',
            done: form.data.description.trim() !== '',
            required: false,
            hint: 'Who can apply, what it covers.',
        },
    ];

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onError: () =>
                requestAnimationFrame(() =>
                    document
                        .querySelector<HTMLElement>('[aria-invalid="true"]')
                        ?.focus(),
                ),
        };
        if (opportunity) {
            form.put(update.url(opportunity.id), options);
        } else {
            form.post(store.url(), options);
        }
    };

    return (
        <>
            <Head title={pageTitle} />
            <div className="@container w-full max-w-6xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Link
                    href={index()}
                    className="mb-6 inline-flex items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" aria-hidden />
                    Opportunities
                </Link>
                <Heading
                    title={pageTitle}
                    description={
                        !opportunity
                            ? 'Saved as a draft first. Nobody outside the staff sees it until you publish it.'
                            : {
                                  suggested:
                                      'A member suggested this. Check it, save any changes, then publish or decline it.',
                                  draft: 'A draft: only staff see it until you publish it.',
                                  published:
                                      'On the board. Changes show there as soon as they are saved.',
                                  declined: 'Declined. It cannot be changed.',
                              }[opportunity.status]
                    }
                />

                <div className="grid items-start gap-8 @5xl:grid-cols-[minmax(0,1fr)_21rem]">
                    <form
                        onSubmit={submit}
                        noValidate
                        className="grid min-w-0 gap-8"
                    >
                        <fieldset disabled={locked} className="grid gap-8">
                            <Card title="The opportunity">
                                <OpportunityFields
                                    data={form.data}
                                    errors={form.errors}
                                    onChange={(key, value) =>
                                        form.setData(key, value)
                                    }
                                    kinds={kinds}
                                />
                            </Card>
                            <Card title="Who sees it">
                                <Checkbox
                                    id="members_only"
                                    checked={form.data.members_only}
                                    onChange={(checked) =>
                                        form.setData('members_only', checked)
                                    }
                                >
                                    <span className="block font-semibold">
                                        For members only
                                    </span>
                                    Everyone sees the title, who offers it and
                                    the closing date. Only signed-in current
                                    members see the details and how to apply.
                                </Checkbox>
                            </Card>
                        </fieldset>

                        {!locked && (
                            <div className="sticky bottom-0 z-10 -mx-1 flex flex-wrap items-center justify-between gap-3 rounded-card border border-border bg-background/95 px-5 py-3 shadow-sm backdrop-blur">
                                <p className="text-sm" role="status">
                                    {form.processing
                                        ? 'Saving…'
                                        : form.isDirty
                                          ? opportunity?.status === 'published'
                                              ? 'You have unsaved changes. Saving puts them on the board.'
                                              : 'You have unsaved changes.'
                                          : opportunity
                                            ? 'All changes saved.'
                                            : 'Saved as a draft first; nobody outside the staff sees it.'}
                                </p>
                                <Button
                                    type="submit"
                                    disabled={
                                        form.processing ||
                                        (opportunity !== null && !form.isDirty)
                                    }
                                    variant={
                                        form.isDirty || !opportunity
                                            ? 'default'
                                            : 'outline'
                                    }
                                >
                                    {form.processing && <Spinner />}
                                    {opportunity
                                        ? 'Save changes'
                                        : 'Save as draft'}
                                </Button>
                            </div>
                        )}
                    </form>

                    <aside className="-order-1 grid gap-4 @5xl:sticky @5xl:top-6 @5xl:order-none @5xl:max-h-[calc(100dvh-3rem)] @5xl:overflow-y-auto">
                        {opportunity && (
                            <StatusPanel
                                item={opportunity}
                                dirty={form.isDirty}
                            />
                        )}
                        <div className="hidden @5xl:block">
                            <BoardPreview data={form.data} kinds={kinds} />
                        </div>
                        <details className="rounded-card border border-border bg-background @5xl:hidden">
                            <summary className="cursor-pointer px-5 py-3 text-sm font-semibold">
                                Preview on the board
                            </summary>
                            <div className="px-3 pb-3">
                                <BoardPreview data={form.data} kinds={kinds} />
                            </div>
                        </details>
                        {pending && !locked && (
                            <Checklist
                                checks={checks}
                                saved={!form.isDirty}
                                testUrl={
                                    validLink
                                        ? form.data.apply_url.trim()
                                        : null
                                }
                                onTest={() => setLinkTested(true)}
                            />
                        )}
                    </aside>
                </div>
            </div>
        </>
    );
}

OpportunityForm.layout = {
    breadcrumbs: [{ title: 'Opportunities', href: index() }],
};
