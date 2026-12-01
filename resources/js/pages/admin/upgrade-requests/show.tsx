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
import { cn } from '@/lib/utils';
import { decide, index } from '@/routes/admin/upgrade-requests';

type Checklist = { heading: string | null; lines: string[] }[];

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
    joined: string;
    days: number;
    skips: boolean;
    stale_after: number;
    criteria: Checklist;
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

type Earlier = {
    id: number;
    requested: string;
    status: string;
    status_label: string;
    approved: string | null;
    sent: string;
    note: string | null;
    url: string;
};

type GradeOption = {
    value: string;
    label: string;
    price: { amount: number; rule: string };
};

const number = (value: number) =>
    Number.isInteger(value) ? String(value) : value.toFixed(1);

const hours = (value: number) =>
    `${number(value)} ${value === 1 ? 'hour' : 'hours'}`;

const plural = (count: number, one: string, many = `${one}s`) =>
    `${count} ${count === 1 ? one : many}`;

function Section({
    title,
    children,
}: {
    title: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="grid gap-3">
            <h2 className="flex items-center gap-4 font-display text-lg font-bold after:h-px after:flex-1 after:bg-border">
                {title}
            </h2>
            {children}
        </section>
    );
}

/** The facts the Registrar weighs first, in one strip. */
function Facts({
    request,
    profile,
    cpd,
}: {
    request: Request;
    profile: Profile | null;
    cpd: Cpd;
}) {
    const pending = request.status === 'pending';
    const cpdTotal = cpd.years.reduce((sum, year) => sum + year.total, 0);
    const facts: { label: string; value: string; alert?: boolean }[] = [
        ...(pending
            ? [
                  {
                      label: 'Waiting',
                      value:
                          request.days === 0
                              ? 'Since today'
                              : plural(request.days, 'day'),
                      alert: request.days > request.stale_after,
                  },
              ]
            : []),
        {
            label: `On ${request.grade_then}`,
            value:
                request.years_on_grade === 0
                    ? 'Under a year'
                    : plural(request.years_on_grade, 'year'),
        },
        {
            label: 'Publications',
            value: String(profile?.publications.length ?? 0),
        },
        { label: 'CPD recorded', value: hours(cpdTotal) },
        { label: 'Files sent', value: String(request.documents.length) },
    ];

    return (
        <dl
            className={cn(
                'mb-8 grid grid-cols-2 gap-px overflow-hidden rounded-card border border-border bg-border',
                facts.length === 5
                    ? '@2xl:grid-cols-3 @4xl:grid-cols-5 [&>div:last-child]:col-span-2 @4xl:[&>div:last-child]:col-span-1'
                    : '@2xl:grid-cols-4',
            )}
        >
            {facts.map((fact) => (
                <div
                    key={fact.label}
                    className={cn(
                        'grid gap-0.5 p-4',
                        fact.alert
                            ? 'bg-brand-crimson-strong text-white'
                            : 'bg-background',
                    )}
                >
                    <dt
                        className={cn(
                            'text-sm',
                            fact.alert
                                ? 'text-white/90'
                                : 'text-muted-foreground',
                        )}
                    >
                        {fact.label}
                    </dt>
                    <dd className="font-display text-xl font-bold tabular-nums">
                        {fact.value}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

function Criteria({ request }: { request: Request }) {
    return (
        <section className="grid gap-3 rounded-card border border-brand-line bg-brand-paper p-6 dark:border-white/10 dark:bg-brand-night-raised">
            <h2 className="font-display text-lg font-bold">
                What {request.requested_label} asks for
            </h2>
            <div className="grid gap-3">
                {request.criteria.map((group, i) => (
                    <div key={group.heading ?? i} className="grid gap-1">
                        {group.heading && (
                            <p className="text-sm font-semibold">
                                {group.heading}
                            </p>
                        )}
                        <ul className="grid list-disc gap-1 pl-5">
                            {group.lines.map((line) => (
                                <li key={line} className="max-w-prose">
                                    {line}
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </div>
        </section>
    );
}

function Outbound({ href, children }: { href: string; children: ReactNode }) {
    return (
        <a
            href={href}
            target="_blank"
            rel="noopener noreferrer"
            className="underline underline-offset-4"
        >
            {children}
            <ExternalLink
                className="ml-1 inline size-3.5 align-[-0.125em]"
                aria-hidden
            />
            <span className="sr-only"> (opens in a new tab)</span>
        </a>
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
    const asked = options.find((option) => option.value === request.requested);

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
                describe={(option) =>
                    option.value === 'approve'
                        ? asked
                            ? `Offer ${asked.label} at ${naira(asked.price.amount)}${options.length > 1 ? ', or another grade above theirs' : ''}.`
                            : 'Offer the upgrade at the usual price.'
                        : 'Email them your reason. They stay on their grade.'
                }
            />
            {data.decision === 'approve' && options.length > 1 && (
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
            {data.decision !== '' && (
                <div>
                    <Button
                        type="submit"
                        size="lg"
                        disabled={processing}
                        variant={
                            data.decision === 'decline'
                                ? 'destructive'
                                : 'default'
                        }
                    >
                        {processing && <Spinner />}
                        {data.decision === 'decline'
                            ? 'Decline request'
                            : `Approve at ${chosen ? naira(chosen.price.amount) : 'the usual price'}`}
                    </Button>
                </div>
            )}
            {dialog}
        </form>
    );
}

function Decided({ request }: { request: Request }) {
    return (
        <div className="grid gap-2 rounded-card border border-border bg-background p-6 text-sm">
            <p className="font-display text-lg font-bold">
                {request.status === 'approved'
                    ? `Approved as ${request.approved}`
                    : request.status_label}
            </p>
            {request.decided && (
                <p className="text-muted-foreground">
                    {request.decided}
                    {request.decider && ` by ${request.decider}`}
                </p>
            )}
            {request.charge && (
                <p>
                    Upgrade fee {naira(request.charge.amount)}:{' '}
                    <span className="font-semibold">
                        {request.charge.status}
                    </span>
                </p>
            )}
            {request.note && (
                <p className="border-t border-border pt-2">{request.note}</p>
            )}
        </div>
    );
}

export default function UpgradeRequestShow({
    request,
    profile,
    cpd,
    earlier,
    options,
}: {
    request: Request;
    profile: Profile | null;
    cpd: Cpd;
    earlier: Earlier[];
    options: GradeOption[];
}) {
    const work = profile
        ? [profile.position, profile.department, profile.institution]
              .filter(Boolean)
              .join(', ')
        : '';
    const pending = request.status === 'pending';
    const hasProfile =
        profile !== null &&
        (work !== '' ||
            profile.areas.length > 0 ||
            profile.publications.length > 0 ||
            profile.orcid !== null);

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
                {request.skips && (
                    <p className="-mt-4 mb-6 w-fit rounded-full bg-brand-paper px-3 py-1 text-sm font-semibold ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10">
                        Skips a grade
                    </p>
                )}

                <Facts request={request} profile={profile} cpd={cpd} />

                <div className="grid items-start gap-10 @4xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="grid min-w-0 gap-10">
                        <Criteria request={request} />

                        <Section title="Their reasons">
                            <p className="max-w-prose whitespace-pre-line">
                                {request.reason}
                            </p>
                        </Section>

                        <Section title="Files they sent">
                            {request.documents.length === 0 ? (
                                <p className="text-muted-foreground">
                                    No files sent.
                                </p>
                            ) : (
                                <ul className="flex flex-wrap gap-2">
                                    {request.documents.map((document) => (
                                        <li key={document.url}>
                                            {/* A file download, so a plain link. */}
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

                        <Section title="Research profile">
                            {!hasProfile || !profile ? (
                                <p className="text-muted-foreground">
                                    Nothing on their research profile yet.
                                </p>
                            ) : (
                                <div className="grid gap-4">
                                    {work && <p className="text-lg">{work}</p>}
                                    {profile.areas.length > 0 && (
                                        <ul
                                            aria-label="Research areas"
                                            className="flex flex-wrap gap-1.5"
                                        >
                                            {profile.areas.map((area) => (
                                                <li
                                                    key={area}
                                                    className="rounded-full bg-brand-paper px-2.5 py-0.5 text-sm ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10"
                                                >
                                                    {area}
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {profile.orcid && (
                                        <p className="text-sm font-semibold">
                                            <Outbound
                                                href={`https://orcid.org/${profile.orcid}`}
                                            >
                                                ORCID {profile.orcid}
                                            </Outbound>
                                        </p>
                                    )}
                                    {profile.publications.length > 0 && (
                                        <div className="grid gap-3">
                                            <h3 className="font-semibold">
                                                Publications (
                                                {profile.publications.length})
                                            </h3>
                                            <ol className="grid gap-3">
                                                {profile.publications.map(
                                                    (publication, i) => (
                                                        <li
                                                            key={i}
                                                            className="grid gap-x-4 gap-y-0.5 @md:grid-cols-[3rem_minmax(0,1fr)]"
                                                        >
                                                            <span className="font-display font-bold text-muted-foreground tabular-nums @md:row-span-2">
                                                                {
                                                                    publication.year
                                                                }
                                                            </span>
                                                            <span className="font-semibold">
                                                                {publication.link ? (
                                                                    <Outbound
                                                                        href={
                                                                            publication.link
                                                                        }
                                                                    >
                                                                        {
                                                                            publication.title
                                                                        }
                                                                    </Outbound>
                                                                ) : (
                                                                    publication.title
                                                                )}
                                                            </span>
                                                            <span className="text-sm text-muted-foreground">
                                                                {
                                                                    publication.venue
                                                                }
                                                            </span>
                                                        </li>
                                                    ),
                                                )}
                                            </ol>
                                        </div>
                                    )}
                                </div>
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
                    </div>

                    <aside className="grid gap-6 @4xl:sticky @4xl:top-6">
                        <dl className="grid gap-3 rounded-card border border-border bg-background p-6 text-sm">
                            <div>
                                <dt className="text-muted-foreground">
                                    Grade now
                                </dt>
                                <dd className="font-semibold">
                                    {request.grade_now}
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
                                <dt className="text-muted-foreground">
                                    Joined
                                </dt>
                                <dd>{request.joined}</dd>
                            </div>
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
                            <Decided request={request} />
                        )}

                        <section className="grid gap-3 rounded-card border border-border bg-background p-6 text-sm">
                            <h2 className="font-semibold">
                                Their other requests
                            </h2>
                            {earlier.length === 0 ? (
                                <p className="text-muted-foreground">
                                    None. This is their first.
                                </p>
                            ) : (
                                <ul className="grid gap-3">
                                    {earlier.map((item) => (
                                        <li
                                            key={item.id}
                                            className="grid gap-0.5"
                                        >
                                            <Link
                                                href={item.url}
                                                className="font-semibold underline underline-offset-4"
                                            >
                                                {item.requested}, {item.sent}
                                            </Link>
                                            <span className="text-muted-foreground">
                                                {item.status === 'approved' &&
                                                item.approved &&
                                                item.approved !== item.requested
                                                    ? `Approved as ${item.approved}`
                                                    : item.status_label}
                                                {item.note && `: ${item.note}`}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </aside>
                </div>
            </div>
        </>
    );
}

UpgradeRequestShow.layout = {
    breadcrumbs: [{ title: 'Upgrade requests', href: index() }],
};
