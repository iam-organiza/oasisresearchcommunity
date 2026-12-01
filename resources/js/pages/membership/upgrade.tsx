import { Head, Link, router, useForm } from '@inertiajs/react';
import { Check, FileText, Paperclip, X } from 'lucide-react';
import { useRef } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import {
    ChoiceTiles,
    Field,
    FieldError,
    fieldClass,
    naira,
} from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { account, cpd, profile, upgrade } from '@/routes/membership';
import { destroy, store } from '@/routes/membership/upgrade';

type Checklist = { heading: string | null; lines: string[] }[];

type GradeOption = {
    value: string;
    label: string;
    checklist: Checklist;
    price: { amount: number; rule: string };
};

type RequestItem = {
    id: number;
    status: 'pending' | 'approved' | 'declined' | 'withdrawn';
    status_label: string;
    requested: string;
    fee: number | null;
    approved: string | null;
    reason: string;
    note: string | null;
    sent: string;
    decided: string | null;
    documents: { name: string; url: string }[];
};

type MemberRecord = {
    publications: number;
    cpd_hours: number;
    cpd_hours_this_year: number;
};

type FeeRule = { label: string; rule: string; current: boolean };

const REASON_MIN = 30;
const REASON_MAX = 2000;

const hours = (value: number) =>
    `${value.toLocaleString('en-NG', { maximumFractionDigits: 1 })} ${value === 1 ? 'hour' : 'hours'}`;

const yearsText = (years: number) =>
    years === 0 ? 'Under a year' : `${years} ${years === 1 ? 'year' : 'years'}`;

/** The four grades, lowest first, with the member's own marked. */
function Ladder({
    ladder,
    current,
}: {
    ladder: { value: string; label: string }[];
    current: string;
}) {
    const at = ladder.findIndex((step) => step.value === current);

    return (
        <ol
            aria-label="The grades, lowest first"
            className="mb-8 grid grid-cols-4 gap-1.5"
        >
            {ladder.map((step, i) => {
                const mine = i === at;
                const below = i < at;

                return (
                    <li
                        key={step.value}
                        aria-current={mine ? 'step' : undefined}
                        className="grid gap-2"
                    >
                        <span
                            aria-hidden
                            className={cn(
                                'h-1.5 rounded-full',
                                i <= at
                                    ? 'bg-brand-navy dark:bg-brand-on-dark'
                                    : 'bg-border',
                            )}
                        />
                        <span
                            className={cn(
                                'text-sm leading-snug',
                                mine
                                    ? 'font-semibold'
                                    : below
                                      ? 'text-muted-foreground'
                                      : '',
                            )}
                        >
                            {step.label}
                            {mine && (
                                <span className="block text-xs font-normal text-muted-foreground">
                                    Your grade
                                </span>
                            )}
                        </span>
                    </li>
                );
            })}
        </ol>
    );
}

function ChecklistText({ checklist }: { checklist: Checklist }) {
    return (
        <span className="grid gap-2">
            {checklist.map((group, i) => (
                <span key={group.heading ?? i} className="grid gap-1">
                    {group.heading && (
                        <span className="font-semibold text-foreground">
                            {group.heading}
                        </span>
                    )}
                    <ul className="grid list-disc gap-1 pl-4">
                        {group.lines.map((line) => (
                            <li key={line}>{line}</li>
                        ))}
                    </ul>
                </span>
            ))}
        </span>
    );
}

function Step({
    number,
    title,
    children,
}: {
    number: number;
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="grid gap-4">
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
            <div className="grid min-w-0 gap-4 @2xl:pl-12">{children}</div>
        </section>
    );
}

function Documents({ documents }: { documents: RequestItem['documents'] }) {
    if (documents.length === 0) {
        return null;
    }

    return (
        <ul className="flex flex-wrap gap-2">
            {documents.map((document) => (
                <li key={document.url}>
                    {/* A file download, so a plain link. */}
                    <a
                        href={document.url}
                        className="inline-flex max-w-64 items-center gap-1.5 rounded-control border border-current/25 px-2.5 py-1 text-sm hover:bg-current/10"
                    >
                        <FileText className="size-4 shrink-0" aria-hidden />
                        <span className="truncate">{document.name}</span>
                    </a>
                </li>
            ))}
        </ul>
    );
}

/** The request waiting for the Registrar: where it stands, what was sent, and a way to take it back. */
function Waiting({ item }: { item: RequestItem }) {
    const { confirm, dialog } = useConfirm();
    const withdraw = async () => {
        if (
            await confirm({
                title: 'Withdraw your request?',
                description:
                    'The Registrar will not look at it, and the files you sent are deleted. You can ask again later.',
                confirmLabel: 'Withdraw request',
                tone: 'danger',
            })
        ) {
            router.delete(destroy.url(item.id), { preserveScroll: true });
        }
    };
    const track = [
        { label: 'Sent', detail: item.sent },
        { label: 'The Registrar decides', detail: 'We email you' },
        {
            label: 'You pay the upgrade fee',
            detail:
                item.fee !== null
                    ? `${naira(item.fee)} if approved today`
                    : 'On fees and payments',
        },
        { label: `You are a ${item.requested}`, detail: 'Once it is paid' },
    ];

    return (
        <section
            aria-labelledby="waiting-heading"
            className="grid gap-8 rounded-card bg-brand-navy p-6 text-white md:p-8 dark:bg-brand-night-raised"
        >
            <div>
                <h2
                    id="waiting-heading"
                    className="text-heading02 font-bold text-balance"
                >
                    Your request to move up to {item.requested} is with the
                    Registrar
                </h2>
                <p className="mt-3 max-w-prose text-brand-on-dark">
                    We&rsquo;ll email you when they decide. If they approve it,
                    the upgrade fee appears on your fees and payments page, and
                    you move up once it is paid.
                </p>
            </div>

            <ol className="grid gap-4 @2xl:grid-cols-4 @2xl:gap-3">
                {track.map((step, i) => (
                    <li
                        key={step.label}
                        aria-current={i === 1 ? 'step' : undefined}
                        className="flex gap-3 @2xl:grid @2xl:content-start @2xl:gap-2"
                    >
                        <span
                            aria-hidden
                            className={cn(
                                'flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                                i === 0
                                    ? 'bg-white text-brand-navy'
                                    : i === 1
                                      ? 'bg-brand-crimson-strong text-white ring-4 ring-white/15'
                                      : 'ring-1 ring-white/40 ring-inset',
                            )}
                        >
                            {i === 0 ? <Check className="size-4" /> : i + 1}
                        </span>
                        <span className="grid gap-0.5">
                            <span className="font-semibold">{step.label}</span>
                            <span className="text-sm text-brand-on-dark">
                                {step.detail}
                            </span>
                        </span>
                    </li>
                ))}
            </ol>

            <div className="grid gap-3 rounded-card bg-white/10 p-5">
                <p className="text-sm font-semibold text-brand-on-dark">
                    What you sent
                </p>
                <p className="max-w-prose whitespace-pre-line">{item.reason}</p>
                <Documents documents={item.documents} />
            </div>

            <div>
                <Button
                    type="button"
                    variant="outline"
                    onClick={withdraw}
                    className="border-white/40 bg-transparent text-white hover:bg-white/10 hover:text-white"
                >
                    Withdraw request
                </Button>
            </div>
            {dialog}
        </section>
    );
}

function AskForm({
    grades,
    limits,
}: {
    grades: GradeOption[];
    limits: { documents: number; megabytes: number };
}) {
    const input = useRef<HTMLInputElement>(null);
    const form = useForm<{ grade: string; reason: string; files: File[] }>({
        grade: grades.length === 1 ? grades[0].value : '',
        reason: '',
        files: [],
    });
    const { data, setData, errors, processing } = form;
    const fileErrors = Object.entries(errors)
        .filter(([key]) => key.startsWith('files'))
        .map(([, message]) => message);
    const chosen = grades.find((grade) => grade.value === data.grade);
    const length = data.reason.trim().length;

    const addFiles = (list: FileList | null) => {
        if (list) {
            setData(
                'files',
                [...data.files, ...Array.from(list)].slice(0, limits.documents),
            );
        }
        if (input.current) {
            input.current.value = '';
        }
    };
    const send = (event: FormEvent) => {
        event.preventDefault();
        form.post(store.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset(),
            onError: (found) => {
                const first = Object.keys(found)[0] ?? '';
                const target = first.startsWith('files')
                    ? 'files-button'
                    : first === 'grade'
                      ? 'grade-step'
                      : first;
                document
                    .getElementById(target)
                    ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            },
        });
    };

    return (
        <form
            onSubmit={send}
            noValidate
            className="grid gap-10 rounded-card border border-border bg-background p-6 md:p-8"
        >
            <Step number={1} title="Choose a grade">
                <div id="grade-step">
                    <ChoiceTiles
                        name="grade"
                        legend="The grades above yours"
                        options={grades}
                        value={data.grade}
                        onChange={(value) => setData('grade', value)}
                        error={errors.grade}
                        describe={(option) => {
                            const grade = grades.find(
                                (g) => g.value === option.value,
                            );

                            return grade ? (
                                <span className="grid gap-3">
                                    <span>
                                        <span className="font-display text-lg font-bold text-foreground">
                                            {naira(grade.price.amount)}
                                        </span>{' '}
                                        to move up today. {grade.price.rule}.
                                    </span>
                                    <ChecklistText
                                        checklist={grade.checklist}
                                    />
                                </span>
                            ) : null;
                        }}
                    />
                </div>
            </Step>

            <Step number={2} title="Say why you now meet it">
                <Field
                    id="reason"
                    label={
                        chosen
                            ? `Why you now meet ${chosen.label}`
                            : 'Why you now meet that grade'
                    }
                    hint="What has changed since you joined: a degree, new publications, research you have led, supervising, reviewing for journals."
                    error={errors.reason}
                >
                    <textarea
                        id="reason"
                        rows={6}
                        value={data.reason}
                        maxLength={REASON_MAX}
                        onChange={(e) => setData('reason', e.target.value)}
                        aria-invalid={!!errors.reason}
                        aria-describedby="reason-count"
                        className={fieldClass}
                    />
                </Field>
                <p
                    id="reason-count"
                    className={cn(
                        '-mt-2 text-sm tabular-nums',
                        length > 0 && length < REASON_MIN
                            ? 'text-foreground'
                            : 'text-muted-foreground',
                    )}
                >
                    {length < REASON_MIN
                        ? `At least ${REASON_MIN} characters (${length} so far).`
                        : `${length.toLocaleString('en-NG')} of ${REASON_MAX.toLocaleString('en-NG')} characters.`}
                </p>
            </Step>

            <Step number={3} title="Add evidence (optional)">
                <p className="-mt-2 text-sm text-muted-foreground">
                    Certificates, letters or papers: PDF, JPG or PNG, up to{' '}
                    {limits.documents} files of {limits.megabytes} MB each. Only
                    the Registrar sees them.
                </p>
                {data.files.length > 0 && (
                    <ul className="grid gap-2">
                        {data.files.map((file, index) => (
                            <li
                                key={`${file.name}-${index}`}
                                className="flex items-center gap-3 rounded-control border border-border px-3 py-2 text-sm"
                            >
                                <FileText
                                    className="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden
                                />
                                <span className="min-w-0 flex-1 truncate">
                                    {file.name}
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        setData(
                                            'files',
                                            data.files.filter(
                                                (_, i) => i !== index,
                                            ),
                                        )
                                    }
                                >
                                    <X />
                                    <span className="sr-only">
                                        Remove {file.name}
                                    </span>
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
                <input
                    ref={input}
                    id="files"
                    type="file"
                    multiple
                    accept="application/pdf,image/jpeg,image/png,.pdf,.jpg,.jpeg,.png"
                    className="sr-only"
                    tabIndex={-1}
                    aria-hidden
                    onChange={(e) => addFiles(e.target.files)}
                />
                {data.files.length < limits.documents && (
                    <div>
                        <Button
                            id="files-button"
                            type="button"
                            variant="outline"
                            onClick={() => input.current?.click()}
                        >
                            <Paperclip />
                            Add a file
                        </Button>
                    </div>
                )}
                {fileErrors.map((message) => (
                    <FieldError key={message} message={message} />
                ))}
            </Step>

            <div className="flex flex-wrap items-center gap-4 border-t border-border pt-6">
                <Button type="submit" size="lg" disabled={processing}>
                    {processing && <Spinner />}
                    Send to the Registrar
                </Button>
                <p className="text-sm text-muted-foreground">
                    {chosen
                        ? `If approved: ${naira(chosen.price.amount)} to move up to ${chosen.label}. You pay nothing now.`
                        : 'You pay nothing now. If approved, the fee goes on your fees and payments page.'}
                </p>
            </div>
        </form>
    );
}

/** What the Registrar sees beside a request, so members can fill gaps before sending. */
function RecordPanel({
    grade,
    years,
    record,
    feeRules,
    sent,
}: {
    sent: boolean;
    grade: string;
    years: number;
    record: MemberRecord;
    feeRules: FeeRule[];
}) {
    const rows = [
        {
            label: `On ${grade}`,
            value: yearsText(years),
            link: null,
        },
        {
            label: 'Publications on your profile',
            value: String(record.publications),
            link: {
                href: profile.url(),
                text:
                    record.publications === 0
                        ? 'Add your publications'
                        : 'Add more',
            },
        },
        {
            label: 'CPD recorded',
            value:
                record.cpd_hours === 0
                    ? 'None yet'
                    : `${hours(record.cpd_hours)}, ${hours(record.cpd_hours_this_year)} this year`,
            link: { href: cpd.url(), text: 'Record CPD' },
        },
    ];

    return (
        <aside className="grid gap-6 @4xl:sticky @4xl:top-6">
            <section className="grid gap-4 rounded-card border border-border bg-background p-6">
                <div>
                    <h2 className="font-display text-lg font-bold">
                        What the Registrar sees
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {sent
                            ? 'The Registrar sees these beside your request, as they are when they look. You can still add to them.'
                            : 'Your research profile and CPD go with your request. Fill any gaps before you send it.'}
                    </p>
                </div>
                <dl className="grid gap-4">
                    {rows.map((row) => (
                        <div
                            key={row.label}
                            className="grid gap-0.5 border-t border-border pt-3"
                        >
                            <dt className="text-sm text-muted-foreground">
                                {row.label}
                            </dt>
                            <dd className="font-semibold">{row.value}</dd>
                            {row.link && (
                                <dd>
                                    <Link
                                        href={row.link.href}
                                        className="text-sm font-semibold underline underline-offset-4"
                                    >
                                        {row.link.text}
                                    </Link>
                                </dd>
                            )}
                        </div>
                    ))}
                </dl>
            </section>

            <section className="grid gap-3 rounded-card border border-border bg-background p-6">
                <h2 className="font-semibold">How the upgrade fee is set</h2>
                <p className="text-sm text-muted-foreground">
                    By how long you have held your grade. No yearly subscription
                    is due in the year you upgrade.
                </p>
                <dl className="grid gap-1.5 text-sm">
                    {feeRules.map((rule) => (
                        <div
                            key={rule.label}
                            className={cn(
                                'grid gap-0.5 rounded-control px-3 py-2',
                                rule.current
                                    ? 'bg-brand-paper ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10'
                                    : '',
                            )}
                        >
                            <dt className="font-semibold">
                                {rule.label}
                                {rule.current && (
                                    <span className="font-normal text-muted-foreground">
                                        {' '}
                                        (you)
                                    </span>
                                )}
                            </dt>
                            <dd className="text-muted-foreground">
                                {rule.rule}
                            </dd>
                        </div>
                    ))}
                </dl>
            </section>
        </aside>
    );
}

function EarlierRequest({ item }: { item: RequestItem }) {
    return (
        <li className="grid gap-2 rounded-card border border-border p-5">
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <p className="font-semibold">{item.requested}</p>
                <span
                    className={cn(
                        'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                        item.status === 'approved'
                            ? 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy'
                            : 'ring-1 ring-border ring-inset',
                    )}
                >
                    {item.status === 'approved' &&
                    item.approved &&
                    item.approved !== item.requested
                        ? `Approved as ${item.approved}`
                        : item.status_label}
                </span>
                <span className="text-sm text-muted-foreground">
                    Sent {item.sent}
                    {item.decided &&
                        (item.status === 'withdrawn'
                            ? `, withdrawn ${item.decided}`
                            : `, answered ${item.decided}`)}
                </span>
            </div>
            {item.note && (
                <p className="text-sm">
                    <span className="font-semibold">
                        {item.status === 'declined'
                            ? 'The reason: '
                            : 'From the Registrar: '}
                    </span>
                    {item.note}
                </p>
            )}
            <details className="group text-sm">
                <summary className="w-fit cursor-pointer font-semibold underline underline-offset-4">
                    What you sent
                </summary>
                <div className="mt-2 grid gap-2">
                    <p className="max-w-prose whitespace-pre-line text-muted-foreground">
                        {item.reason}
                    </p>
                    <Documents documents={item.documents} />
                </div>
            </details>
        </li>
    );
}

export default function UpgradePage({
    grade,
    grade_key: gradeKey,
    years_on_grade: years,
    ladder,
    record,
    fee_rules: feeRules,
    blocked,
    grades,
    requests,
    limits,
}: {
    grade: string;
    grade_key: string;
    years_on_grade: number;
    ladder: { value: string; label: string }[];
    record: MemberRecord;
    fee_rules: FeeRule[];
    blocked: string | null;
    grades: GradeOption[];
    requests: RequestItem[];
    limits: { documents: number; megabytes: number };
}) {
    const waiting = requests.find((item) => item.status === 'pending');
    const earlier = requests.filter((item) => item.status !== 'pending');

    return (
        <>
            <Head title="Move up a grade" />
            <div className="@container w-full max-w-7xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Move up a grade"
                    description="Ask the Registrar to move you to a higher grade. If they approve, you pay the upgrade fee and move up straight away."
                />

                <Ladder ladder={ladder} current={gradeKey} />

                <div className="grid items-start gap-10 @4xl:grid-cols-[minmax(0,1fr)_20rem] @6xl:grid-cols-[minmax(0,1fr)_23rem]">
                    <div className="grid min-w-0 gap-10">
                        {waiting ? (
                            <Waiting item={waiting} />
                        ) : blocked ? (
                            <p className="rounded-card border border-border bg-muted p-5">
                                {blocked}{' '}
                                {blocked.includes('fees and payments') && (
                                    <Link
                                        href={account()}
                                        className="font-semibold underline underline-offset-4"
                                    >
                                        Go to fees and payments
                                    </Link>
                                )}
                            </p>
                        ) : (
                            <AskForm grades={grades} limits={limits} />
                        )}

                        {earlier.length > 0 && (
                            <section className="grid gap-4">
                                <h2 className="flex items-center gap-4 font-display text-lg font-bold after:h-px after:flex-1 after:bg-border">
                                    Earlier requests
                                </h2>
                                <ul className="grid gap-4">
                                    {earlier.map((item) => (
                                        <EarlierRequest
                                            key={item.id}
                                            item={item}
                                        />
                                    ))}
                                </ul>
                            </section>
                        )}
                    </div>

                    <RecordPanel
                        grade={grade}
                        years={years}
                        record={record}
                        feeRules={feeRules}
                        sent={waiting !== undefined}
                    />
                </div>
            </div>
        </>
    );
}

UpgradePage.layout = {
    breadcrumbs: [{ title: 'Move up a grade', href: upgrade() }],
};
