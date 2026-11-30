import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';
import {
    attendance,
    index,
    registrations as registrationsRoute,
} from '@/routes/admin/events';
import { everyone } from '@/routes/admin/events/attendance';

type Tab = 'confirmed' | 'awaiting_payment' | 'withdrawn';

type Row = {
    id: number;
    name: string;
    email: string;
    number: string | null;
    rate: string;
    price: string;
    paid: string | null;
    registered: string;
    confirmed: string | null;
    account_url: string;
    attended: boolean;
};

/** The "Attended" tick on a confirmed place (phase 3, P3-3). */
function AttendedTick({ eventId, row }: { eventId: number; row: Row }) {
    const [saving, setSaving] = useState(false);
    const id = `attended-${row.id}`;

    return (
        <label
            htmlFor={id}
            className="flex min-h-9 cursor-pointer items-center gap-2 rounded-control px-3 text-sm font-semibold ring-1 ring-border ring-inset has-[[data-state=checked]]:bg-emerald-50 has-[[data-state=checked]]:ring-emerald-600/40 dark:has-[[data-state=checked]]:bg-emerald-400/10"
        >
            <Checkbox
                id={id}
                checked={row.attended}
                disabled={saving}
                onCheckedChange={(checked) =>
                    router.post(
                        attendance.url({
                            event: eventId,
                            registration: row.id,
                        }),
                        { attended: checked === true },
                        {
                            preserveScroll: true,
                            onStart: () => setSaving(true),
                            onFinish: () => setSaving(false),
                        },
                    )
                }
            />
            Attended
        </label>
    );
}

const EMPTY: Record<Tab, string> = {
    confirmed: 'Nobody has a confirmed place yet.',
    awaiting_payment: 'Nobody is waiting to pay.',
    withdrawn: 'Nobody has withdrawn.',
};

export default function EventRegistrations({
    event,
    show,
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
    };
    show: Tab;
    counts: Record<Tab, number>;
    labels: Record<Tab, string>;
    registrations: Row[];
}) {
    const tabs: Tab[] = ['confirmed', 'awaiting_payment', 'withdrawn'];
    const { errors } = usePage().props as { errors: Record<string, string> };
    const marking = event.can_mark && show === 'confirmed';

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
                <Heading
                    title="Registrations"
                    description={`${event.title}. ${event.when}.`}
                />

                <p className="mb-6 font-semibold">
                    {counts.confirmed}{' '}
                    {counts.confirmed === 1 ? 'place' : 'places'} confirmed
                    {event.capacity !== null &&
                        ` of ${event.capacity}, ${event.places_left} left`}
                    . A paid place is confirmed once its fee is settled; record
                    bank transfers on the person's account.
                </p>

                {event.can_mark ? (
                    <div className="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-card border border-border bg-muted/40 p-4 md:px-6">
                        <p>
                            <span className="font-semibold">
                                {event.attended} of {counts.confirmed} marked as
                                attended.
                            </span>{' '}
                            Attending gives them a certificate
                            {event.cpd
                                ? ` and ${event.cpd} on their CPD record`
                                : ''}
                            .
                        </p>
                        {event.attended < counts.confirmed && (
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
                ) : (
                    event.status === 'published' && (
                        <p className="mb-6 text-sm text-muted-foreground">
                            You can mark who attended once the event starts.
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
                    <nav
                        aria-label="Registrations"
                        className="flex flex-wrap gap-2 border-b border-border p-4 md:px-6"
                    >
                        {tabs.map((tab) => {
                            const current = show === tab;

                            return (
                                <Link
                                    key={tab}
                                    href={registrationsRoute.url(event.id, {
                                        query: { show: tab },
                                    })}
                                    aria-current={current ? 'page' : undefined}
                                    className={cn(
                                        'flex h-9 items-center gap-2 rounded-full pr-1.5 pl-4 text-sm font-semibold transition-colors',
                                        'focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none',
                                        current
                                            ? 'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy'
                                            : 'ring-1 ring-border ring-inset hover:bg-muted',
                                    )}
                                >
                                    {labels[tab]}
                                    <span
                                        className={cn(
                                            'flex h-6 min-w-6 items-center justify-center rounded-full px-1.5 text-xs',
                                            current
                                                ? 'bg-white/20'
                                                : 'bg-muted',
                                        )}
                                    >
                                        {counts[tab]}
                                    </span>
                                </Link>
                            );
                        })}
                    </nav>

                    {registrations.length === 0 ? (
                        <p className="p-10 text-center text-muted-foreground">
                            {EMPTY[show]}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {registrations.map((row) => (
                                <li
                                    key={row.id}
                                    className="flex flex-wrap items-center gap-x-6 gap-y-2 px-4 py-4 md:px-6"
                                >
                                    <span className="grid min-w-0 flex-1 basis-64 gap-0.5">
                                        <span className="font-semibold">
                                            {row.name}
                                            {row.number && (
                                                <span className="font-normal text-muted-foreground">
                                                    {' '}
                                                    ({row.number})
                                                </span>
                                            )}
                                        </span>
                                        <span className="text-sm break-all text-muted-foreground">
                                            {row.email}
                                        </span>
                                    </span>
                                    <span className="grid gap-0.5 text-sm">
                                        <span>
                                            {row.price === 'Free'
                                                ? 'Free'
                                                : `${row.price}, ${row.rate.toLowerCase()} price`}
                                            {row.paid && `, ${row.paid} paid`}
                                        </span>
                                        <span className="text-muted-foreground">
                                            Registered {row.registered}
                                            {row.confirmed &&
                                                `, confirmed ${row.confirmed}`}
                                        </span>
                                    </span>
                                    <span className="flex items-center gap-2">
                                        {marking && (
                                            <AttendedTick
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
