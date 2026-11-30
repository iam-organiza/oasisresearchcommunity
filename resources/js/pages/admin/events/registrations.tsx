import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import {
    index,
    registrations as registrationsRoute,
} from '@/routes/admin/events';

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
};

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
        edit_url: string;
    };
    show: Tab;
    counts: Record<Tab, number>;
    labels: Record<Tab, string>;
    registrations: Row[];
}) {
    const tabs: Tab[] = ['confirmed', 'awaiting_payment', 'withdrawn'];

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
                                            {row.price},{' '}
                                            {row.rate.toLowerCase()} price
                                            {row.paid && `, ${row.paid} paid`}
                                        </span>
                                        <span className="text-muted-foreground">
                                            Registered {row.registered}
                                            {row.confirmed &&
                                                `, confirmed ${row.confirmed}`}
                                        </span>
                                    </span>
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={row.account_url}>
                                            Account
                                        </Link>
                                    </Button>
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
