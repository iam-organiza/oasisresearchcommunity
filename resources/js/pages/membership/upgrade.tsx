import { Head, Link, router, useForm } from '@inertiajs/react';
import { FileText, Paperclip, X } from 'lucide-react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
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
import { account, upgrade } from '@/routes/membership';
import { destroy, store } from '@/routes/membership/upgrade';

type GradeOption = {
    value: string;
    label: string;
    criteria: string[];
    price: { amount: number; rule: string };
};

type RequestItem = {
    id: number;
    status: 'pending' | 'approved' | 'declined' | 'withdrawn';
    status_label: string;
    requested: string;
    approved: string | null;
    reason: string;
    note: string | null;
    sent: string;
    decided: string | null;
    documents: { name: string; url: string }[];
};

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
                        className="inline-flex max-w-64 items-center gap-1.5 rounded-control border border-border px-2.5 py-1 text-sm hover:bg-muted"
                    >
                        <FileText className="size-4 shrink-0" aria-hidden />
                        <span className="truncate">{document.name}</span>
                    </a>
                </li>
            ))}
        </ul>
    );
}

/** The request waiting for the Registrar, with a way to take it back. */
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

    return (
        <section
            aria-labelledby="waiting-heading"
            className="rounded-card bg-brand-navy p-6 text-white md:p-8 dark:bg-brand-night-raised"
        >
            <p className="text-sm font-semibold text-brand-on-dark">
                Sent {item.sent}
            </p>
            <h2
                id="waiting-heading"
                className="mt-2 text-heading02 font-bold text-balance"
            >
                Your request to move up to {item.requested} is with the
                Registrar
            </h2>
            <p className="mt-3 max-w-prose text-brand-on-dark">
                We&rsquo;ll email you when they decide. If they approve it, the
                upgrade fee appears on your fees and payments page, and you move
                up once it is paid.
            </p>
            <div className="mt-8">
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
        });
    };

    return (
        <form
            onSubmit={send}
            noValidate
            className="grid gap-8 rounded-card border border-border bg-background p-6 md:p-8"
        >
            <ChoiceTiles
                name="grade"
                legend="The grade you are asking for"
                options={grades}
                value={data.grade}
                onChange={(value) => setData('grade', value)}
                error={errors.grade}
                describe={(option) => {
                    const grade = grades.find((g) => g.value === option.value);

                    return grade ? (
                        <span className="grid gap-2">
                            <ul className="grid list-disc gap-1 pl-4">
                                {grade.criteria.map((line) => (
                                    <li key={line}>{line}</li>
                                ))}
                            </ul>
                            <span className="font-semibold text-foreground">
                                Upgrade fee today: {naira(grade.price.amount)}
                            </span>
                            <span>{grade.price.rule}.</span>
                        </span>
                    ) : null;
                }}
            />

            <Field
                id="reason"
                label="Why you now meet that grade"
                hint="What has changed since you joined: a degree, new publications, research you have led, supervising, reviewing for journals."
                error={errors.reason}
            >
                <textarea
                    id="reason"
                    rows={6}
                    value={data.reason}
                    maxLength={2000}
                    onChange={(e) => setData('reason', e.target.value)}
                    aria-invalid={!!errors.reason}
                    className={fieldClass}
                />
            </Field>

            <div className="grid gap-3">
                <div>
                    <p className="font-semibold">
                        Evidence{' '}
                        <span className="font-normal text-muted-foreground">
                            (optional)
                        </span>
                    </p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Certificates, letters or papers: PDF, JPG or PNG, up to{' '}
                        {limits.documents} files of {limits.megabytes} MB each.
                        Only the Registrar sees them. Publications on your
                        research profile are shown to them too.
                    </p>
                </div>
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
            </div>

            <div className="flex flex-wrap items-center gap-4 border-t border-border pt-6">
                <Button type="submit" size="lg" disabled={processing}>
                    {processing && <Spinner />}
                    Send to the Registrar
                </Button>
                {chosen && (
                    <p className="text-sm text-muted-foreground">
                        If approved: {naira(chosen.price.amount)} to move up to{' '}
                        {chosen.label}.
                    </p>
                )}
            </div>
        </form>
    );
}

export default function UpgradePage({
    grade,
    years_on_grade: years,
    blocked,
    grades,
    requests,
    limits,
}: {
    grade: string;
    years_on_grade: number;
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

                <div className="grid items-start gap-10 @4xl:grid-cols-[minmax(0,1fr)_20rem] @6xl:grid-cols-[minmax(0,1fr)_23rem]">
                    <div className="grid gap-10">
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
                                        <li
                                            key={item.id}
                                            className="grid gap-2 rounded-card border border-border p-5"
                                        >
                                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                                <p className="font-semibold">
                                                    {item.requested}
                                                </p>
                                                <span
                                                    className={cn(
                                                        'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                                        item.status ===
                                                            'approved'
                                                            ? 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy'
                                                            : 'ring-1 ring-border ring-inset',
                                                    )}
                                                >
                                                    {item.status ===
                                                        'approved' &&
                                                    item.approved &&
                                                    item.approved !==
                                                        item.requested
                                                        ? `Approved as ${item.approved}`
                                                        : item.status_label}
                                                </span>
                                                <span className="text-sm text-muted-foreground">
                                                    Sent {item.sent}
                                                    {item.decided &&
                                                        `, answered ${item.decided}`}
                                                </span>
                                            </div>
                                            {item.note && (
                                                <p className="text-sm">
                                                    <span className="font-semibold">
                                                        {item.status ===
                                                        'declined'
                                                            ? 'The reason: '
                                                            : 'From the Registrar: '}
                                                    </span>
                                                    {item.note}
                                                </p>
                                            )}
                                            <Documents
                                                documents={item.documents}
                                            />
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                    </div>

                    <aside className="grid gap-4 rounded-card border border-border bg-background p-6 @4xl:sticky @4xl:top-6">
                        <div>
                            <p className="text-sm text-muted-foreground">
                                Your grade now
                            </p>
                            <p className="font-display text-xl font-bold">
                                {grade}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {years === 0
                                    ? 'Under a year on this grade'
                                    : `${years} ${years === 1 ? 'year' : 'years'} on this grade`}
                            </p>
                        </div>
                        <div className="grid gap-2 border-t border-border pt-4 text-sm">
                            <p className="font-semibold">
                                How the upgrade fee is worked out
                            </p>
                            <p className="text-muted-foreground">
                                It depends on how long you have held your grade:
                                under a year, the difference in induction fees
                                plus a small admin fee; after that, the new
                                grade&rsquo;s induction fee with a discount that
                                shrinks each year.
                            </p>
                            <p className="text-muted-foreground">
                                There is no yearly subscription in the year you
                                upgrade.
                            </p>
                        </div>
                    </aside>
                </div>
            </div>
        </>
    );
}

UpgradePage.layout = {
    breadcrumbs: [{ title: 'Move up a grade', href: upgrade() }],
};
