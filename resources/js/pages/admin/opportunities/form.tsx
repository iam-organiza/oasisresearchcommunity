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
function StatusPanel({ item }: { item: OpportunityData }) {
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
        <aside className="-order-1 grid gap-4 rounded-card border border-border bg-background p-6 @5xl:sticky @5xl:top-6 @5xl:order-none">
            <div>
                <p className="text-sm text-muted-foreground">Status</p>
                <p className="text-heading03 font-semibold">{label}</p>
                {item.suggested_by && (
                    <p className="mt-1 text-sm text-muted-foreground">
                        Suggested by {item.suggested_by} on {item.suggested_on}.
                        {item.status === 'suggested' &&
                            ' Check the details and the link, then publish or decline it.'}
                    </p>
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
                    <Button type="button" onClick={onPublish}>
                        Publish
                    </Button>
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
        </aside>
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
                        opportunity
                            ? 'Changes to a published opportunity show on the board as soon as they are saved.'
                            : 'Saved as a draft first. Nobody outside the staff sees it until you publish it.'
                    }
                />

                <div
                    className={cn(
                        'grid items-start gap-8',
                        opportunity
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
                            <div>
                                <Button
                                    type="submit"
                                    size="lg"
                                    disabled={form.processing}
                                >
                                    {form.processing && <Spinner />}
                                    {opportunity
                                        ? 'Save changes'
                                        : 'Save as draft'}
                                </Button>
                            </div>
                        )}
                    </form>

                    {opportunity && <StatusPanel item={opportunity} />}
                </div>
            </div>
        </>
    );
}

OpportunityForm.layout = {
    breadcrumbs: [{ title: 'Opportunities', href: index() }],
};
