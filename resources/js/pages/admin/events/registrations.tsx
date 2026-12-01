import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    Download,
    ExternalLink,
    Printer,
    Search,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import Heading from '@/components/heading';
import { naira } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import {
    attendance,
    index,
    registrations as registrationsRoute,
} from '@/routes/admin/events';
import { everyone } from '@/routes/admin/events/attendance';

type Tab = 'confirmed' | 'awaiting_payment' | 'withdrawn';
type Show = 'all' | 'unmarked' | 'attended';

type Row = {
    id: number;
    name: string;
    sort_name: string;
    email: string;
    number: string | null;
    rate: string;
    price: string;
    paid: string | null;
    registered: string;
    confirmed: string | null;
    account_url: string;
    attended: boolean;
    member: boolean;
    days_owed: number | null;
    owed: number | null;
};

const EMPTY: Record<Tab, string> = {
    confirmed: 'Nobody has a confirmed place yet.',
    awaiting_payment: 'Nobody is waiting to pay.',
    withdrawn: 'Nobody has withdrawn.',
};

/** A large toggle for the door: tap to mark someone as attended, tap again to undo. */
function AttendedToggle({ eventId, row }: { eventId: number; row: Row }) {
    const [saving, setSaving] = useState(false);

    return (
        <button
            type="button"
            aria-pressed={row.attended}
            disabled={saving}
            onClick={() =>
                router.post(
                    attendance.url({ event: eventId, registration: row.id }),
                    { attended: !row.attended },
                    {
                        preserveScroll: true,
                        preserveState: true,
                        onStart: () => setSaving(true),
                        onFinish: () => setSaving(false),
                    },
                )
            }
            className={cn(
                'inline-flex min-h-11 min-w-40 items-center justify-center gap-2 rounded-control px-4 text-sm font-semibold transition-colors',
                'focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none disabled:opacity-60',
                row.attended
                    ? 'bg-brand-navy text-white hover:bg-brand-navy/90 dark:bg-brand-on-dark dark:text-brand-navy'
                    : 'ring-1 ring-border ring-inset hover:bg-muted',
            )}
        >
            {row.attended ? (
                <>
                    <Check className="size-4" aria-hidden />
                    Attended
                </>
            ) : (
                'Mark attended'
            )}
            <span className="sr-only">: {row.name}</span>
        </button>
    );
}

function TypeChip({ row }: { row: Row }) {
    return (
        <span
            className={cn(
                'inline-flex w-fit rounded-full px-2 py-0.5 text-xs font-semibold',
                row.member
                    ? 'bg-brand-paper ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10'
                    : 'ring-1 ring-border ring-inset',
            )}
        >
            {row.member ? 'Member' : 'Public'}
        </span>
    );
}

export default function EventRegistrations({
    event,
    show: tab,
    counts,
    labels,
    registrations,
}: {
    event: {
        id: number;
        title: string;
        when: string;
        capacity: number | null;
        places_left: number | null;
        status: string;
        can_mark: boolean;
        attended: number;
        cpd: string | null;
        edit_url: string;
        public_url: string;
        export_url: string;
        sheet_url: string;
    };
    show: Tab;
    counts: Record<Tab, number>;
    labels: Record<Tab, string>;
    registrations: Row[];
}) {
    const tabs: Tab[] = ['confirmed', 'awaiting_payment', 'withdrawn'];
    const { errors } = usePage().props as { errors: Record<string, string> };
    const marking = event.can_mark && tab === 'confirmed';
    const [search, setSearch] = useState('');
    const [show, setShow] = useState<Show>('all');

    const rows = useMemo(() => {
        const words = search.trim().toLowerCase().split(/\s+/).filter(Boolean);

        return registrations.filter((row) => {
            if (marking && show === 'attended' && !row.attended) {
                return false;
            }
            if (marking && show === 'unmarked' && row.attended) {
                return false;
            }
            const text =
                `${row.name} ${row.email} ${row.number ?? ''}`.toLowerCase();

            return words.every((word) => text.includes(word));
        });
    }, [registrations, marking, show, search]);
    const unmarked = counts.confirmed - event.attended;
    const owedTotal = registrations.reduce(
        (sum, row) => sum + (row.owed ?? 0),
        0,
    );
    const share =
        counts.confirmed > 0 ? (event.attended / counts.confirmed) * 100 : 0;

    return (
        <>
            <Head title={`Registrations: ${event.title}`} />
            <div className="@container w-full px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Button asChild variant="ghost" className="mb-4 -ml-3">
                    <Link href={event.edit_url}>
                        <ArrowLeft />
                        Back to the event
                    </Link>
                </Button>
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0 flex-1">
                        <Heading
                            title={event.title}
                            description={`Registrations. ${event.when}. ${counts.confirmed} confirmed${event.capacity !== null ? ` of ${event.capacity} places, ${event.places_left} left` : ''}.`}
                        />
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            {/* A print page outside the staff app, so a plain link. */}
                            <a href={event.sheet_url}>
                                <Printer />
                                Sign-in sheet
                            </a>
                        </Button>
                        <Button asChild variant="outline">
                            {/* A file download, so a plain link. */}
                            <a href={event.export_url}>
                                <Download />
                                Download CSV
                            </a>
                        </Button>
                        <Button asChild variant="ghost">
                            <a
                                href={event.public_url}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                Event page
                                <ExternalLink />
                                <span className="sr-only">
                                    {' '}
                                    (opens in a new tab)
                                </span>
                            </a>
                        </Button>
                    </div>
                </div>

                {event.can_mark ? (
                    <section
                        aria-label="Attendance"
                        className="mb-6 grid gap-3 rounded-card border border-border bg-background p-5 md:px-6"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p>
                                <span className="font-display text-heading03 font-bold tabular-nums">
                                    {event.attended} of {counts.confirmed}
                                </span>{' '}
                                <span className="font-semibold">attended</span>
                                <span className="text-muted-foreground">
                                    . Attending gives them a certificate
                                    {event.cpd
                                        ? ` and ${event.cpd} on their CPD record`
                                        : ''}
                                    .
                                </span>
                            </p>
                            {unmarked > 0 && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            everyone.url(event.id),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Mark everyone as attended
                                </Button>
                            )}
                        </div>
                        <div
                            role="progressbar"
                            aria-label="Marked as attended"
                            aria-valuemin={0}
                            aria-valuemax={counts.confirmed}
                            aria-valuenow={event.attended}
                            className="h-2 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                className="h-full bg-brand-navy transition-[width] dark:bg-brand-on-dark"
                                style={{ width: `${share}%` }}
                            />
                        </div>
                    </section>
                ) : (
                    event.status === 'published' && (
                        <p className="mb-6 text-sm text-muted-foreground">
                            You can mark who attended once the event starts. A
                            paid place is confirmed once its fee is settled;
                            record bank transfers on the person&rsquo;s account.
                        </p>
                    )
                )}
                {errors.attendance && (
                    <p
                        role="alert"
                        className="mb-6 font-semibold text-destructive"
                    >
                        {errors.attendance}
                    </p>
                )}

                <div className="rounded-card border border-border bg-background">
                    <div className="grid gap-3 border-b border-border p-4 md:px-6">
                        <nav
                            aria-label="Registrations"
                            className="flex flex-wrap gap-2"
                        >
                            {tabs.map((item) => {
                                const current = tab === item;

                                return (
                                    <Link
                                        key={item}
                                        href={registrationsRoute.url(event.id, {
                                            query: { show: item },
                                        })}
                                        aria-current={
                                            current ? 'page' : undefined
                                        }
                                        className={cn(
                                            'flex h-9 items-center gap-2 rounded-full pr-1.5 pl-4 text-sm font-semibold transition-colors',
                                            'focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none',
                                            current
                                                ? 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy'
                                                : 'ring-1 ring-border ring-inset hover:bg-muted',
                                        )}
                                    >
                                        {labels[item]}
                                        <span
                                            className={cn(
                                                'flex h-6 min-w-6 items-center justify-center rounded-full px-1.5 text-xs tabular-nums',
                                                current
                                                    ? 'bg-white/20'
                                                    : 'bg-muted',
                                            )}
                                        >
                                            {counts[item]}
                                        </span>
                                    </Link>
                                );
                            })}
                        </nav>
                        {registrations.length > 0 && (
                            <div className="flex flex-wrap items-center gap-3">
                                <div className="relative min-w-0 flex-1 basis-64">
                                    <Search
                                        aria-hidden
                                        className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                    />
                                    <label htmlFor="find" className="sr-only">
                                        Find by name, number or email
                                    </label>
                                    <Input
                                        id="find"
                                        type="search"
                                        placeholder="Find by name, number or email"
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                        className="pl-9"
                                    />
                                </div>
                                {marking && (
                                    <div
                                        role="group"
                                        aria-label="Show"
                                        className="flex flex-wrap gap-2"
                                    >
                                        {(
                                            [
                                                [
                                                    'all',
                                                    'All',
                                                    counts.confirmed,
                                                ],
                                                [
                                                    'unmarked',
                                                    'Not marked',
                                                    unmarked,
                                                ],
                                                [
                                                    'attended',
                                                    'Attended',
                                                    event.attended,
                                                ],
                                            ] as const
                                        ).map(([value, label, count]) => (
                                            <button
                                                key={value}
                                                type="button"
                                                aria-pressed={show === value}
                                                onClick={() => setShow(value)}
                                                className={cn(
                                                    'flex h-9 items-center gap-2 rounded-full pr-1.5 pl-3.5 text-sm font-semibold transition-colors',
                                                    'focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none',
                                                    show === value
                                                        ? 'bg-brand-paper ring-2 ring-brand-navy ring-inset dark:bg-white/10 dark:ring-white'
                                                        : 'ring-1 ring-border ring-inset hover:bg-muted',
                                                )}
                                            >
                                                {label}
                                                <span className="flex h-6 min-w-6 items-center justify-center rounded-full bg-muted px-1.5 text-xs tabular-nums">
                                                    {count}
                                                </span>
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}
                        {tab === 'awaiting_payment' && owedTotal > 0 && (
                            <p className="text-sm">
                                <span className="font-semibold">
                                    {naira(owedTotal)} still to collect
                                </span>{' '}
                                <span className="text-muted-foreground">
                                    from {counts.awaiting_payment}{' '}
                                    {counts.awaiting_payment === 1
                                        ? 'person'
                                        : 'people'}
                                    . Record bank transfers on each
                                    person&rsquo;s account.
                                </span>
                            </p>
                        )}
                    </div>

                    {registrations.length === 0 ? (
                        <p className="p-10 text-center text-muted-foreground">
                            {EMPTY[tab]}
                        </p>
                    ) : rows.length === 0 ? (
                        <p className="p-10 text-center text-muted-foreground">
                            {search
                                ? `Nobody matches “${search.trim()}”.`
                                : show === 'unmarked'
                                  ? 'Everyone is marked as attended.'
                                  : 'Nobody is marked as attended yet.'}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {rows.map((row) => (
                                <li
                                    key={row.id}
                                    className="flex flex-wrap items-center gap-x-6 gap-y-3 px-4 py-4 md:px-6"
                                >
                                    <span className="grid min-w-0 flex-1 basis-64 gap-1">
                                        <span className="flex flex-wrap items-center gap-2">
                                            <span className="font-semibold">
                                                {row.sort_name}
                                            </span>
                                            <TypeChip row={row} />
                                        </span>
                                        <span className="text-sm break-all text-muted-foreground">
                                            {[row.number, row.email]
                                                .filter(Boolean)
                                                .join(', ')}
                                        </span>
                                    </span>
                                    <span className="grid gap-0.5 text-sm @3xl:w-64">
                                        <span>
                                            {row.price}
                                            {row.paid && `, ${row.paid} paid`}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {tab === 'awaiting_payment' &&
                                            row.days_owed !== null ? (
                                                <span
                                                    className={cn(
                                                        row.days_owed > 7 &&
                                                            'font-semibold text-foreground',
                                                    )}
                                                >
                                                    {row.owed !== null &&
                                                        `${naira(row.owed)} owed for `}
                                                    {row.days_owed === 0
                                                        ? 'less than a day'
                                                        : `${row.days_owed} ${row.days_owed === 1 ? 'day' : 'days'}`}
                                                </span>
                                            ) : (
                                                <>
                                                    Registered {row.registered}
                                                    {row.confirmed &&
                                                        `, confirmed ${row.confirmed}`}
                                                </>
                                            )}
                                        </span>
                                    </span>
                                    <span className="flex flex-wrap items-center gap-2">
                                        {marking && (
                                            <AttendedToggle
                                                eventId={event.id}
                                                row={row}
                                            />
                                        )}
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                        >
                                            <Link href={row.account_url}>
                                                Account
                                            </Link>
                                        </Button>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </div>
        </>
    );
}

EventRegistrations.layout = {
    breadcrumbs: [{ title: 'Events', href: index() }],
};
