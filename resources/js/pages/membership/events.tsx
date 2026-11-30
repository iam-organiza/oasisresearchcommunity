import { Head, Link, router } from '@inertiajs/react';
import { Award, ExternalLink } from 'lucide-react';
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
    price: string;
    rate: string;
    status: 'awaiting_payment' | 'confirmed';
    status_label: string;
    cancelled: boolean;
    cancel_reason: string | null;
    over: boolean;
    cpd: string | null;
    online_link: string | null;
    has_online_part: boolean;
    url: string;
    attended: boolean;
    certificate_url: string | null;
};

function DateLeaf({ day, month }: { day: string; month: string }) {
    return (
        <div className="flex h-16 w-14 shrink-0 flex-col items-center justify-center self-start rounded-lg bg-brand-paper text-brand-navy ring-1 ring-brand-line">
            <span className="text-xs font-semibold">{month}</span>
            <span className="font-display text-heading03 leading-none font-black">
                {day}
            </span>
        </div>
    );
}

function EventCard({ registration }: { registration: Registration }) {
    const { confirm, dialog } = useConfirm();
    const awaiting = registration.status === 'awaiting_payment';

    const onWithdraw = async () => {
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
        <li className="flex gap-4 rounded-card border border-border bg-background p-5 md:gap-6 md:p-6">
            <DateLeaf day={registration.day} month={registration.month} />
            <div className="grid min-w-0 flex-1 gap-3">
                <div>
                    <p className="text-sm text-muted-foreground">
                        {registration.kind}
                    </p>
                    <h3 className="text-heading03 font-semibold text-balance">
                        <a
                            href={registration.url}
                            className="underline-offset-4 hover:underline"
                        >
                            {registration.title}
                        </a>
                    </h3>
                    <p className="mt-1 text-sm">
                        {registration.when}. {registration.place}.
                    </p>
                </div>

                {registration.cancelled ? (
                    <p className="rounded-lg bg-brand-crimson-strong/10 p-3 text-sm font-semibold text-brand-crimson-strong dark:bg-brand-crimson-strong/25 dark:text-white">
                        Cancelled by OASIS: {registration.cancel_reason}
                        {registration.price !== 'Free' &&
                            registration.status === 'confirmed' &&
                            ' The Registrar will contact you about a refund.'}
                    </p>
                ) : (
                    <p
                        className={cn(
                            'w-fit rounded-full px-3 py-1 text-sm font-semibold',
                            awaiting
                                ? 'bg-amber-100 text-amber-950 dark:bg-amber-400/20 dark:text-amber-100'
                                : 'bg-emerald-100 text-emerald-950 dark:bg-emerald-400/20 dark:text-emerald-100',
                        )}
                    >
                        {registration.attended
                            ? 'You attended'
                            : registration.over
                              ? awaiting
                                  ? 'Not paid'
                                  : 'You had a place'
                              : registration.status_label}
                    </p>
                )}

                <p className="text-sm text-muted-foreground">
                    {registration.price}
                    {registration.price !== 'Free' &&
                        ` (${registration.rate.toLowerCase()})`}
                    {registration.cpd && `. ${registration.cpd}`}
                </p>

                {registration.certificate_url && (
                    <a
                        href={registration.certificate_url}
                        className="inline-flex w-fit items-center gap-1.5 font-semibold underline underline-offset-4"
                    >
                        <Award className="size-4 shrink-0" aria-hidden />
                        Attendance certificate
                    </a>
                )}

                {registration.online_link !== null &&
                    (registration.online_link !== '' ? (
                        <a
                            href={registration.online_link}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex w-fit items-center gap-1.5 font-semibold break-all underline underline-offset-4"
                        >
                            Join online
                            <ExternalLink
                                className="size-4 shrink-0"
                                aria-hidden
                            />
                            <span className="sr-only">
                                {' '}
                                (opens in a new tab)
                            </span>
                        </a>
                    ) : (
                        <p className="text-sm">
                            The online link is not ready yet. We will email it
                            before the event.
                        </p>
                    ))}

                {awaiting && !registration.cancelled && !registration.over && (
                    <div className="flex flex-wrap gap-2">
                        <Button asChild>
                            <Link href={account()}>
                                Pay {registration.price}
                            </Link>
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onWithdraw}
                        >
                            Withdraw
                        </Button>
                    </div>
                )}
                {awaiting && !registration.cancelled && !registration.over && (
                    <p className="text-sm text-muted-foreground">
                        Your place is confirmed once you pay. Paying by bank
                        transfer? The Registrar records it, and your place is
                        confirmed then.
                    </p>
                )}
            </div>
            {dialog}
        </li>
    );
}

export default function MyEvents({
    upcoming,
    past,
    events_url,
}: {
    upcoming: Registration[];
    past: Registration[];
    events_url: string;
}) {
    return (
        <>
            <Head title="My events" />
            <div className="@container w-full max-w-5xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="My events"
                    description="Events you registered for. The online link shows here once your place is confirmed."
                />

                {upcoming.length === 0 ? (
                    <div className="rounded-card border border-dashed border-border p-8 text-center">
                        <p className="font-semibold">
                            No events coming up for you.
                        </p>
                        <Button asChild variant="outline" className="mt-4">
                            <a href={events_url}>See what is on</a>
                        </Button>
                    </div>
                ) : (
                    <ul className="grid gap-4">
                        {upcoming.map((registration) => (
                            <EventCard
                                key={registration.id}
                                registration={registration}
                            />
                        ))}
                    </ul>
                )}

                {past.length > 0 && (
                    <section className="mt-12">
                        <h2 className="mb-4 text-heading03 font-semibold">
                            Past events
                        </h2>
                        <ul className="grid gap-4">
                            {past.map((registration) => (
                                <EventCard
                                    key={registration.id}
                                    registration={registration}
                                />
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

MyEvents.layout = {
    breadcrumbs: [{ title: 'My events', href: myEvents() }],
};
