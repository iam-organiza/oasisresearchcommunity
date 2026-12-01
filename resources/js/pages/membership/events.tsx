import { Head, Link, router } from '@inertiajs/react';
import { Award, CalendarPlus, ExternalLink, MapPin, Video } from 'lucide-react';
import type { ReactNode } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { account, events as myEvents } from '@/routes/membership';
import { withdraw } from '@/routes/membership/events';

type Registration = {
    id: number;
    title: string;
    kind: string;
    when: string;
    place: string;
    day: string;
    month: string;
    date: string;
    days: number;
    price: string;
    rate: string;
    status: 'awaiting_payment' | 'confirmed';
    status_label: string;
    cancelled: boolean;
    cancel_reason: string | null;
    over: boolean;
    cpd: string | null;
    cpd_hours: number;
    online_link: string | null;
    has_online_part: boolean;
    url: string;
    attended: boolean;
    certificate_url: string | null;
    calendar_url: string | null;
    directions_url: string | null;
};

const soon = (days: number) =>
    days <= 0 ? 'Today' : days === 1 ? 'Tomorrow' : `In ${days} days`;

const hoursText = (hours: number) =>
    `${Number.isInteger(hours) ? hours : hours.toFixed(1)} CPD ${hours === 1 ? 'hour' : 'hours'}`;

function Chip({
    tone,
    children,
}: {
    tone: 'solid' | 'alert' | 'quiet';
    children: ReactNode;
}) {
    return (
        <span
            className={cn(
                'inline-flex w-fit items-center rounded-full px-2.5 py-0.5 text-xs font-semibold',
                tone === 'solid' &&
                    'bg-brand-navy text-white dark:bg-brand-on-dark dark:text-brand-navy',
                tone === 'alert' && 'bg-brand-crimson-strong text-white',
                tone === 'quiet' &&
                    'bg-brand-paper ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10',
            )}
        >
            {children}
        </span>
    );
}

/** Links off to the calendar file, directions and the online room. */
function EventLinks({
    registration,
    onDark = false,
}: {
    registration: Registration;
    onDark?: boolean;
}) {
    const linkClass = cn(
        'inline-flex items-center gap-1.5 text-sm font-semibold underline underline-offset-4',
        onDark && 'text-white',
    );

    return (
        <div className="flex flex-wrap gap-x-5 gap-y-2">
            {registration.calendar_url && (
                // A file download, so a plain link.
                <a href={registration.calendar_url} className={linkClass}>
                    <CalendarPlus className="size-4 shrink-0" aria-hidden />
                    Add to calendar
                </a>
            )}
            {registration.directions_url && (
                <a
                    href={registration.directions_url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className={linkClass}
                >
                    <MapPin className="size-4 shrink-0" aria-hidden />
                    Directions
                    <span className="sr-only">
                        {' '}
                        (opens Google Maps in a new tab)
                    </span>
                </a>
            )}
            <a href={registration.url} className={linkClass}>
                Event page
            </a>
        </div>
    );
}

function JoinOnline({ registration }: { registration: Registration }) {
    if (registration.online_link === null) {
        return null;
    }
    if (registration.online_link === '') {
        return (
            <p className="text-sm text-brand-on-dark">
                The online link is not ready yet. We will email it before the
                event.
            </p>
        );
    }

    return (
        <Button
            asChild
            className="w-fit bg-white text-brand-navy hover:bg-white/90"
        >
            <a
                href={registration.online_link}
                target="_blank"
                rel="noopener noreferrer"
            >
                <Video />
                Join online
                <ExternalLink />
                <span className="sr-only"> (opens in a new tab)</span>
            </a>
        </Button>
    );
}

/** The soonest confirmed event, with what you need on the day. */
function NextUp({ registration }: { registration: Registration }) {
    return (
        <section
            aria-labelledby="next-up"
            className="grid gap-6 rounded-card bg-brand-navy p-6 text-white md:p-8 @3xl:grid-cols-[auto_minmax(0,1fr)] @3xl:items-start @3xl:gap-8 dark:bg-brand-night-raised"
        >
            <div className="flex items-center gap-4 @3xl:block">
                <p
                    id="next-up"
                    className="text-sm font-semibold text-brand-on-dark @3xl:mb-3"
                >
                    Next up
                </p>
                <div
                    aria-hidden
                    className="flex w-20 flex-col overflow-hidden rounded-control text-center ring-1 ring-white/25"
                >
                    <span className="bg-brand-crimson-strong py-1 text-xs font-semibold">
                        {registration.month}
                    </span>
                    <span className="bg-white/10 py-2.5 font-display text-4xl leading-none font-black tabular-nums">
                        {registration.day}
                    </span>
                </div>
            </div>
            <div className="grid min-w-0 gap-4">
                <div>
                    <p className="flex flex-wrap items-center gap-2 text-sm font-semibold text-brand-on-dark">
                        <span className="rounded-full bg-white px-2.5 py-0.5 text-xs text-brand-navy">
                            {soon(registration.days)}
                        </span>
                        {registration.kind}
                    </p>
                    <h2 className="mt-2 font-display text-heading02 font-bold text-balance">
                        {registration.title}
                    </h2>
                    <p className="mt-2 text-brand-on-dark">
                        {registration.when}. {registration.place}.
                    </p>
                    <p className="mt-1 text-sm text-brand-on-dark">
                        Place confirmed. {registration.price}
                        {registration.cpd && `. ${registration.cpd}`}
                    </p>
                </div>
                <JoinOnline registration={registration} />
                <EventLinks registration={registration} onDark />
            </div>
        </section>
    );
}

/** Places still to pay for: the page's one job when there are any. */
function ToDo({ items }: { items: Registration[] }) {
    const { confirm, dialog } = useConfirm();

    const onWithdraw = async (registration: Registration) => {
        if (
            await confirm({
                title: `Withdraw from ${registration.title}?`,
                description:
                    'The fee comes off your account. You can register again while places are left.',
                confirmLabel: 'Withdraw',
                cancelLabel: 'Keep it',
                tone: 'danger',
            })
        ) {
            router.delete(withdraw.url(registration.id), {
                preserveScroll: true,
            });
        }
    };

    return (
        <section
            aria-labelledby="to-do"
            className="grid gap-3 rounded-card border-2 border-brand-crimson-strong bg-background p-5 md:p-6"
        >
            <h2 id="to-do" className="font-display text-lg font-bold">
                To do: pay to confirm{' '}
                {items.length === 1 ? 'your place' : 'your places'}
            </h2>
            <ul className="grid gap-4">
                {items.map((registration) => (
                    <li
                        key={registration.id}
                        className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t border-border pt-4 first:border-t-0 first:pt-0"
                    >
                        <div className="min-w-0">
                            <p className="font-semibold">
                                <a
                                    href={registration.url}
                                    className="underline-offset-4 hover:underline"
                                >
                                    {registration.title}
                                </a>
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {registration.price} (
                                {registration.rate.toLowerCase()}), before{' '}
                                {registration.date} (
                                {soon(registration.days).toLowerCase()}). Places
                                go to people who have paid.
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button asChild>
                                <Link href={account()}>
                                    Pay {registration.price}
                                </Link>
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => onWithdraw(registration)}
                            >
                                Withdraw
                            </Button>
                        </div>
                    </li>
                ))}
            </ul>
            <p className="text-sm text-muted-foreground">
                Paying by bank transfer? The Registrar records it, and your
                place is confirmed then.
            </p>
            {dialog}
        </section>
    );
}

function Row({ registration }: { registration: Registration }) {
    const awaiting = registration.status === 'awaiting_payment';

    if (registration.cancelled) {
        return (
            <li className="flex flex-wrap items-baseline gap-x-4 gap-y-1 px-5 py-3 text-sm text-muted-foreground">
                <span className="shrink-0 font-semibold whitespace-nowrap tabular-nums">
                    {registration.date}
                </span>
                <a
                    href={registration.url}
                    className="line-through hover:no-underline"
                >
                    {registration.title}
                </a>
                <Chip tone="alert">Cancelled</Chip>
                <span className="basis-full sm:basis-auto">
                    {registration.cancel_reason}
                    {registration.price !== 'Free' &&
                        registration.status === 'confirmed' &&
                        ' The Registrar will contact you about a refund.'}
                </span>
            </li>
        );
    }

    return (
        <li className="grid gap-x-5 gap-y-2 px-5 py-4 @2xl:grid-cols-[4rem_minmax(0,1fr)_auto]">
            <p className="flex items-baseline gap-2 @2xl:block">
                <span className="font-display text-heading03 leading-none font-black tabular-nums">
                    {registration.day}
                </span>
                <span className="text-xs font-semibold text-muted-foreground @2xl:block">
                    {registration.month}
                </span>
            </p>
            <div className="grid min-w-0 gap-1">
                <p className="text-sm text-muted-foreground">
                    {registration.kind}
                </p>
                <p className="font-semibold text-balance">
                    <a
                        href={registration.url}
                        className="underline-offset-4 hover:underline"
                    >
                        {registration.title}
                    </a>
                </p>
                <p className="text-sm text-muted-foreground">
                    {registration.when}. {registration.place}.{' '}
                    {registration.price}
                    {registration.cpd && `. ${registration.cpd}`}
                </p>
                {!registration.over && (
                    <EventLinks registration={registration} />
                )}
                {registration.over && registration.certificate_url && (
                    <a
                        href={registration.certificate_url}
                        className="inline-flex w-fit items-center gap-1.5 text-sm font-semibold underline underline-offset-4"
                    >
                        <Award className="size-4 shrink-0" aria-hidden />
                        Attendance certificate
                    </a>
                )}
                {registration.over &&
                    !registration.attended &&
                    registration.status === 'confirmed' && (
                        <p className="text-sm text-muted-foreground">
                            Attendance not marked yet. Your certificate and CPD
                            hours appear once the organisers mark it.
                        </p>
                    )}
            </div>
            <div className="flex flex-wrap items-start gap-2 @2xl:flex-col @2xl:items-end">
                {registration.over ? (
                    registration.attended ? (
                        <Chip tone="solid">Attended</Chip>
                    ) : awaiting ? (
                        <Chip tone="quiet">Not paid</Chip>
                    ) : (
                        <Chip tone="quiet">Not marked yet</Chip>
                    )
                ) : (
                    <>
                        <Chip tone={awaiting ? 'alert' : 'solid'}>
                            {awaiting ? 'Waiting for payment' : 'Confirmed'}
                        </Chip>
                        <span className="text-sm text-muted-foreground">
                            {soon(registration.days)}
                        </span>
                    </>
                )}
            </div>
        </li>
    );
}

export default function MyEvents({
    upcoming,
    past,
    events_url: eventsUrl,
    cpd_url: cpdUrl,
}: {
    upcoming: Registration[];
    past: Registration[];
    events_url: string;
    cpd_url: string;
}) {
    const toPay = upcoming.filter(
        (item) => item.status === 'awaiting_payment' && !item.cancelled,
    );
    const next = upcoming.find(
        (item) => item.status === 'confirmed' && !item.cancelled,
    );
    const rest = upcoming.filter(
        (item) => item !== next && !toPay.includes(item),
    );
    const attended = past.filter((item) => item.attended);
    const pastHours = attended.reduce((sum, item) => sum + item.cpd_hours, 0);

    return (
        <>
            <Head title="My events" />
            <div className="@container w-full max-w-6xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0 flex-1">
                        <Heading
                            title="My events"
                            description="Events you registered for. The online link shows here once your place is confirmed."
                        />
                    </div>
                    <Button asChild variant="outline">
                        <a href={eventsUrl}>Find more events</a>
                    </Button>
                </div>

                <div className="grid gap-8">
                    {toPay.length > 0 && <ToDo items={toPay} />}

                    {next && <NextUp registration={next} />}

                    {upcoming.length === 0 && (
                        <div className="rounded-card border border-dashed border-border p-8 text-center">
                            <p className="font-semibold">
                                No events coming up for you.
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Workshops and webinars count towards your CPD.
                            </p>
                            <Button asChild variant="outline" className="mt-4">
                                <a href={eventsUrl}>See what is on</a>
                            </Button>
                        </div>
                    )}

                    {rest.length > 0 && (
                        <section
                            aria-labelledby="coming-up"
                            className="grid gap-3"
                        >
                            <h2
                                id="coming-up"
                                className="flex items-center gap-4 font-display text-lg font-bold after:h-px after:flex-1 after:bg-border"
                            >
                                {next || toPay.length > 0
                                    ? 'Also coming up'
                                    : 'Coming up'}
                            </h2>
                            <ul className="divide-y divide-border rounded-card border border-border bg-background">
                                {rest.map((registration) => (
                                    <Row
                                        key={registration.id}
                                        registration={registration}
                                    />
                                ))}
                            </ul>
                        </section>
                    )}

                    {past.length > 0 && (
                        <section aria-labelledby="past" className="grid gap-3">
                            <div className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                                <h2
                                    id="past"
                                    className="font-display text-lg font-bold"
                                >
                                    Past events
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {attended.length > 0
                                        ? `${hoursText(pastHours)} from ${attended.length} ${attended.length === 1 ? 'event' : 'events'} you attended. `
                                        : 'No attendance marked yet. '}
                                    <Link
                                        href={cpdUrl}
                                        className="font-semibold text-foreground underline underline-offset-4"
                                    >
                                        See My CPD
                                    </Link>
                                </p>
                            </div>
                            <ul className="divide-y divide-border rounded-card border border-border bg-background">
                                {past.map((registration) => (
                                    <Row
                                        key={registration.id}
                                        registration={registration}
                                    />
                                ))}
                            </ul>
                        </section>
                    )}
                </div>
            </div>
        </>
    );
}

MyEvents.layout = {
    breadcrumbs: [{ title: 'My events', href: myEvents() }],
};
