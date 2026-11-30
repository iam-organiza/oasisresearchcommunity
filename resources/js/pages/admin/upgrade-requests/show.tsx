import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ExternalLink, FileText } from 'lucide-react';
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
import { Spinner } from '@/components/ui/spinner';
import { decide, index } from '@/routes/admin/upgrade-requests';

type Request = {
    id: number;
    status: string;
    status_label: string;
    name: string;
    number: string | null;
    chapter: string | null;
    grade_now: string;
    grade_then: string;
    years_on_grade: number;
    requested: string;
    requested_label: string;
    reason: string;
    sent: string;
    decided: string | null;
    decider: string | null;
    approved: string | null;
    note: string | null;
    charge: { amount: number; status: string } | null;
    documents: { name: string; url: string }[];
    account_url: string;
};

type Profile = {
    position: string | null;
    institution: string | null;
    department: string | null;
    areas: string[];
    orcid: string | null;
    publications: {
        title: string;
        venue: string;
        year: number;
        link: string | null;
    }[];
};

type Cpd = {
    years: { year: number; verified: number; self: number; total: number }[];
    items: {
        source: 'verified' | 'self';
        title: string;
        provider: string;
        on: string;
        hours: number;
    }[];
    more: number;
};

const hours = (value: number) =>
    `${Number.isInteger(value) ? value : value.toFixed(1)} ${value === 1 ? 'hour' : 'hours'}`;

type GradeOption = {
    value: string;
    label: string;
    price: { amount: number; rule: string };
};

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="grid gap-3">
            <h2 className="flex items-center gap-4 font-display text-lg font-bold after:h-px after:flex-1 after:bg-border">
                {title}
            </h2>
            {children}
        </section>
    );
}

function Decision({
    request,
    options,
}: {
    request: Request;
    options: GradeOption[];
}) {
    const { confirm, dialog } = useConfirm();
    const form = useForm<{
        decision: '' | 'approve' | 'decline';
        grade: string;
        note: string;
    }>({ decision: '', grade: request.requested, note: '' });
    const { data, setData, errors, processing } = form;
    const chosen = options.find((option) => option.value === data.grade);

    const send = async (event: FormEvent) => {
        event.preventDefault();
        const approving = data.decision === 'approve';
        if (
            data.decision !== '' &&
            !(await confirm(
                approving
                    ? {
                          title: `Approve ${request.name} as ${chosen?.label ?? 'this grade'}?`,
                          description: `They are offered the upgrade at ${chosen ? naira(chosen.price.amount) : 'the usual price'} and emailed. They move up once it is paid.`,
                          confirmLabel: 'Approve and offer',
                      }
                    : {
                          title: `Decline ${request.name}'s request?`,
                          description:
                              'They are emailed your reason and stay on their grade. They can ask again later.',
                          confirmLabel: 'Decline request',
                          tone: 'danger',
                      },
            ))
        ) {
            return;
        }
        form.post(decide.url(request.id), { preserveScroll: true });
    };

    return (
        <form
            onSubmit={send}
            noValidate
            className="grid gap-6 rounded-card border border-border bg-background p-6"
        >
            <h2 className="font-display text-lg font-bold">Your decision</h2>
            <ChoiceTiles
                name="decision"
                legend="Approve or decline"
                options={[
                    { value: 'approve', label: 'Approve' },
                    { value: 'decline', label: 'Decline' },
                ]}
                value={data.decision}
                onChange={(value) =>
                    setData('decision', value as 'approve' | 'decline')
                }
                error={errors.decision}
                columns="two"
            />
            {data.decision === 'approve' && (
                <ChoiceTiles
                    name="grade"
                    legend="Approve as"
                    options={options}
                    value={data.grade}
                    onChange={(value) => setData('grade', value)}
                    error={errors.grade}
                    describe={(option) => {
                        const grade = options.find(
                            (o) => o.value === option.value,
                        );

                        return grade ? (
                            <>
                                {naira(grade.price.amount)}. {grade.price.rule}.
                                {grade.value === request.requested &&
                                    ' The grade they asked for.'}
                            </>
                        ) : null;
                    }}
                />
            )}
            {data.decision !== '' && (
                <Field
                    id="note"
                    label={
                        data.decision === 'decline'
                            ? 'The reason (they see it)'
                            : 'A note for them'
                    }
                    hint={
                        data.decision === 'decline'
                            ? 'Say what they would need to show to be approved.'
                            : undefined
                    }
                    error={(errors as Record<string, string>).note}
                    optional={data.decision === 'approve'}
                >
                    <textarea
                        id="note"
                        rows={4}
                        maxLength={2000}
                        value={data.note}
                        onChange={(e) => setData('note', e.target.value)}
                        className={fieldClass}
                    />
                </Field>
            )}
            <div>
                <Button
                    type="submit"
                    size="lg"
                    disabled={processing || data.decision === ''}
                    variant={
                        data.decision === 'decline' ? 'destructive' : 'default'
                    }
                >
                    {processing && <Spinner />}
                    {data.decision === 'decline'
                        ? 'Decline request'
                        : 'Approve and offer'}
                </Button>
            </div>
            {dialog}
        </form>
    );
}

export default function UpgradeRequestShow({
    request,
    profile,
    cpd,
    options,
}: {
    request: Request;
    profile: Profile | null;
    cpd: Cpd;
    options: GradeOption[];
}) {
    const work = profile
        ? [profile.position, profile.department, profile.institution]
              .filter(Boolean)
              .join(', ')
        : '';
    const pending = request.status === 'pending';

    return (
        <>
            <Head title={`Upgrade request: ${request.name}`} />
            <div className="@container w-full max-w-6xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Link
                    href={index()}
                    className="mb-6 inline-flex items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" aria-hidden />
                    Upgrade requests
                </Link>
                <Heading
                    title={`${request.name}: ${request.grade_then} to ${request.requested_label}`}
                    description={`Sent ${request.sent}. ${request.status_label}${request.decided ? ` on ${request.decided}${request.decider ? ` by ${request.decider}` : ''}` : ''}.`}
                />

                <div className="grid items-start gap-10 @4xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="grid gap-10">
                        <Section title="Their reasons">
                            <p className="max-w-prose whitespace-pre-line">
                                {request.reason}
                            </p>
                        </Section>

                        <Section title="Evidence">
                            {request.documents.length === 0 ? (
                                <p className="text-muted-foreground">
                                    No files sent.
                                </p>
                            ) : (
                                <ul className="flex flex-wrap gap-2">
                                    {request.documents.map((document) => (
                                        <li key={document.url}>
                                            <a
                                                href={document.url}
                                                className="inline-flex max-w-72 items-center gap-1.5 rounded-control border border-border px-3 py-1.5 text-sm hover:bg-muted"
                                            >
                                                <FileText
                                                    className="size-4 shrink-0"
                                                    aria-hidden
                                                />
                                                <span className="truncate">
                                                    {document.name}
                                                </span>
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Section>

                        <Section title="CPD record">
                            {cpd.items.length === 0 ? (
                                <p className="text-muted-foreground">
                                    Nothing on their CPD record yet.
                                </p>
                            ) : (
                                <div className="grid gap-4">
                                    <ul className="flex flex-wrap gap-x-8 gap-y-3">
                                        {cpd.years.slice(0, 4).map((year) => (
                                            <li key={year.year}>
                                                <p className="text-sm text-muted-foreground">
                                                    {year.year}
                                                </p>
                                                <p className="font-semibold">
                                                    {hours(year.total)}
                                                </p>
                                                <p className="text-sm text-muted-foreground">
                                                    {hours(year.verified)}{' '}
                                                    verified
                                                </p>
                                            </li>
                                        ))}
                                    </ul>
                                    <ul className="divide-y divide-border rounded-card border border-border">
                                        {cpd.items.map((item, i) => (
                                            <li
                                                key={i}
                                                className="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-4 px-4 py-3"
                                            >
                                                <span className="min-w-0">
                                                    <span className="font-semibold">
                                                        {item.title}
                                                    </span>
                                                    <span className="block text-sm text-muted-foreground">
                                                        {[
                                                            item.provider,
                                                            item.on,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(', ')}
                                                        {'. '}
                                                        {item.source ===
                                                        'verified'
                                                            ? 'Verified (OASIS event attended)'
                                                            : 'Self-recorded'}
                                                    </span>
                                                </span>
                                                <span className="font-semibold">
                                                    {hours(item.hours)}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                    {cpd.more > 0 && (
                                        <p className="text-sm text-muted-foreground">
                                            And {cpd.more} older{' '}
                                            {cpd.more === 1
                                                ? 'activity'
                                                : 'activities'}
                                            .
                                        </p>
                                    )}
                                </div>
                            )}
                        </Section>

                        <Section title="Research profile">
                            {!profile ||
                            (!work &&
                                profile.areas.length === 0 &&
                                profile.publications.length === 0) ? (
                                <p className="text-muted-foreground">
                                    Nothing on their research profile yet.
                                </p>
                            ) : (
                                <div className="grid gap-4">
                                    {work && <p>{work}</p>}
                                    {profile.areas.length > 0 && (
                                        <p className="text-sm text-muted-foreground">
                                            Research areas:{' '}
                                            {profile.areas.join(', ')}
                                        </p>
                                    )}
                                    {profile.orcid && (
                                        <a
                                            href={`https://orcid.org/${profile.orcid}`}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="inline-flex w-fit items-center gap-1 text-sm font-semibold underline underline-offset-4"
                                        >
                                            ORCID {profile.orcid}
                                            <ExternalLink
                                                className="size-3.5"
                                                aria-hidden
                                            />
                                        </a>
                                    )}
                                    {profile.publications.length > 0 && (
                                        <ol className="grid gap-3">
                                            {profile.publications.map(
                                                (publication, i) => (
                                                    <li key={i}>
                                                        <p className="font-semibold">
                                                            {publication.link ? (
                                                                <a
                                                                    href={
                                                                        publication.link
                                                                    }
                                                                    target="_blank"
                                                                    rel="noopener noreferrer"
                                                                    className="underline underline-offset-4"
                                                                >
                                                                    {
                                                                        publication.title
                                                                    }
                                                                </a>
                                                            ) : (
                                                                publication.title
                                                            )}
                                                        </p>
                                                        <p className="text-sm text-muted-foreground">
                                                            {publication.venue},{' '}
                                                            {publication.year}
                                                        </p>
                                                    </li>
                                                ),
                                            )}
                                        </ol>
                                    )}
                                </div>
                            )}
                        </Section>
                    </div>

                    <aside className="grid gap-6 @4xl:sticky @4xl:top-6">
                        <dl className="grid gap-3 rounded-card border border-border bg-background p-6 text-sm">
                            <div>
                                <dt className="text-muted-foreground">
                                    Grade now
                                </dt>
                                <dd className="font-semibold">
                                    {request.grade_now},{' '}
                                    {request.years_on_grade === 0
                                        ? 'under a year'
                                        : `${request.years_on_grade} ${request.years_on_grade === 1 ? 'year' : 'years'}`}
                                </dd>
                            </div>
                            {request.number && (
                                <div>
                                    <dt className="text-muted-foreground">
                                        Number
                                    </dt>
                                    <dd>{request.number}</dd>
                                </div>
                            )}
                            {request.chapter && (
                                <div>
                                    <dt className="text-muted-foreground">
                                        Chapter
                                    </dt>
                                    <dd>{request.chapter}</dd>
                                </div>
                            )}
                            <div>
                                <Link
                                    href={request.account_url}
                                    className="font-semibold underline underline-offset-4"
                                >
                                    Their account
                                </Link>
                            </div>
                        </dl>

                        {pending ? (
                            <Decision request={request} options={options} />
                        ) : (
                            <div className="grid gap-2 rounded-card border border-border bg-background p-6 text-sm">
                                <p className="font-semibold">
                                    {request.status === 'approved'
                                        ? `Approved as ${request.approved}`
                                        : request.status_label}
                                </p>
                                {request.charge && (
                                    <p>
                                        Upgrade fee{' '}
                                        {naira(request.charge.amount)}:{' '}
                                        {request.charge.status}
                                    </p>
                                )}
                                {request.note && (
                                    <p className="text-muted-foreground">
                                        {request.note}
                                    </p>
                                )}
                            </div>
                        )}
                    </aside>
                </div>
            </div>
        </>
    );
}

UpgradeRequestShow.layout = {
    breadcrumbs: [{ title: 'Upgrade requests', href: index() }],
};
