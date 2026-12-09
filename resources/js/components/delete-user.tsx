import { Form } from '@inertiajs/react';
import { Archive, Trash2 } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useRef } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

/** What deleting this person's account would do (AccountRemoval::preview). */
export type Removal = {
    /** Closed instead of deleted: OASIS keeps some of their records. */
    closes: boolean;
    number: string | null;
    deleted: Partial<Record<DeletedKey, number>>;
    published_articles: number;
    kept: Partial<Record<'payments' | 'service_requests', number>>;
};

type DeletedKey =
    | 'research_profile'
    | 'publications'
    | 'applications'
    | 'upgrade_requests'
    | 'event_places'
    | 'cpd_entries'
    | 'feed_posts'
    | 'feed_comments'
    | 'knowledge_base_sends'
    | 'unpaid_fees'
    | 'open_service_requests';

type Line = { text: string; note?: string };

const plural = (count: number, one: string, many: string) =>
    `${count.toLocaleString('en-NG')} ${count === 1 ? one : many}`;

function deletedLines(removal: Removal): Line[] {
    const d = removal.deleted;
    const lines: Line[] = [
        { text: 'Your profile, email address and password' },
    ];

    if (d.research_profile) lines.push({ text: 'Your research profile' });
    if (d.publications)
        lines.push({
            text: `${plural(d.publications, 'publication', 'publications')} on your profile`,
        });
    if (d.applications)
        lines.push({
            text:
                d.applications === 1
                    ? 'Your application, its documents and exam answers'
                    : `Your ${d.applications} applications, their documents and exam answers`,
        });
    if (d.upgrade_requests)
        lines.push({
            text:
                d.upgrade_requests === 1
                    ? 'Your request to move up a grade'
                    : `Your ${d.upgrade_requests} requests to move up a grade`,
        });
    if (d.event_places)
        lines.push({
            text: plural(d.event_places, 'event place', 'event places'),
        });
    if (d.cpd_entries)
        lines.push({
            text: `Your CPD record (${plural(d.cpd_entries, 'entry', 'entries')})`,
        });
    if (d.feed_posts || d.feed_comments) {
        const parts = [
            d.feed_posts && plural(d.feed_posts, 'post', 'posts'),
            d.feed_comments && plural(d.feed_comments, 'comment', 'comments'),
        ].filter(Boolean);
        lines.push({
            text: `${parts.join(' and ')} on the community feed, with your likes`,
        });
    }
    if (d.knowledge_base_sends)
        lines.push({
            text: `${plural(d.knowledge_base_sends, 'post', 'posts')} you wrote for the Knowledge Base`,
            note:
                removal.published_articles > 0
                    ? `${removal.published_articles === 1 ? 'The one already published stays' : `The ${removal.published_articles} already published stay`} on the Knowledge Base, with your name on the byline.`
                    : undefined,
        });
    if (d.unpaid_fees)
        lines.push({
            text: `${plural(d.unpaid_fees, 'unpaid fee is', 'unpaid fees are')} cancelled, so you owe nothing`,
        });
    if (d.open_service_requests)
        lines.push({
            text: `${plural(d.open_service_requests, 'open service request is', 'open service requests are')} withdrawn`,
        });

    return lines;
}

function keptLines(removal: Removal): Line[] {
    const lines: Line[] = [];

    if (removal.number)
        lines.push({
            text: `Your entry on the register, ${removal.number}`,
            note: 'Your name, number, grade and dates, marked as left.',
        });
    if (removal.kept.payments)
        lines.push({
            text: `${plural(removal.kept.payments, 'payment', 'payments')} and the fees they paid`,
            note: 'For 6 years, then deleted.',
        });
    if (removal.kept.service_requests)
        lines.push({
            text: plural(
                removal.kept.service_requests,
                'service request',
                'service requests',
            ),
            note: 'For 6 years, then deleted.',
        });

    return lines;
}

export default function DeleteUser({ removal }: { removal: Removal }) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const verb = removal.closes ? 'Close' : 'Delete';
    const deleted = deletedLines(removal);
    const kept = keptLines(removal);

    // A quiet row under the panel: the action is rare, so it does not shout until opened.
    return (
        <section className="flex max-w-3xl flex-col gap-4 border-t border-border pt-8 sm:flex-row sm:items-start sm:justify-between sm:gap-8">
            <div>
                <h2 className="font-semibold">{verb} account</h2>
                <p className="mt-1 text-muted-foreground">
                    {removal.closes
                        ? 'Close your account. OASIS keeps your register entry and payments; everything else is deleted.'
                        : 'Delete your account and everything in it. This cannot be undone.'}
                </p>
            </div>

            <Dialog>
                <DialogTrigger asChild>
                    <Button
                        variant="outline"
                        className="shrink-0 border-destructive/40 text-destructive hover:bg-destructive/10 hover:text-destructive"
                        data-test="delete-user-button"
                    >
                        {verb} account
                    </Button>
                </DialogTrigger>
                <DialogContent
                    className={cn(
                        'max-h-[90dvh] overflow-y-auto',
                        kept.length > 0 && 'sm:max-w-2xl',
                    )}
                >
                    <DialogTitle>{verb} your account</DialogTitle>
                    <DialogDescription>
                        {removal.closes
                            ? 'You can no longer sign in, and OASIS stops emailing you. This cannot be undone. Some records stay, as our privacy policy explains.'
                            : 'You can no longer sign in, and everything below is deleted. This cannot be undone.'}
                    </DialogDescription>

                    <div
                        className={cn(
                            'grid gap-6',
                            kept.length > 0 && 'sm:grid-cols-2',
                        )}
                    >
                        <LineList
                            title="Deleted"
                            icon={Trash2}
                            lines={deleted}
                        />
                        {kept.length > 0 && (
                            <LineList
                                title="Kept by OASIS"
                                icon={Archive}
                                lines={kept}
                            />
                        )}
                    </div>

                    <Form
                        {...ProfileController.destroy.form()}
                        options={{
                            preserveScroll: true,
                        }}
                        onError={() => passwordInput.current?.focus()}
                        resetOnSuccess
                        className="grid gap-6 border-t border-border pt-5"
                    >
                        {({ resetAndClearErrors, processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="password">
                                        Your password, to confirm
                                    </Label>

                                    <PasswordInput
                                        className="h-11"
                                        id="password"
                                        name="password"
                                        ref={passwordInput}
                                        autoComplete="current-password"
                                    />

                                    <InputError
                                        message={errors.password}
                                        className="font-semibold text-destructive"
                                    />
                                </div>

                                {/* Cancel comes first on phones too, so the easy tap is the safe one. */}
                                <DialogFooter className="flex-col gap-2 sm:flex-row">
                                    <DialogClose asChild>
                                        <Button
                                            variant="secondary"
                                            onClick={() =>
                                                resetAndClearErrors()
                                            }
                                        >
                                            Cancel
                                        </Button>
                                    </DialogClose>

                                    <Button
                                        variant="destructive"
                                        disabled={processing}
                                        asChild
                                    >
                                        <button
                                            type="submit"
                                            data-test="confirm-delete-user-button"
                                        >
                                            {verb} account
                                        </button>
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </section>
    );
}

function LineList({
    title,
    icon: Icon,
    lines,
}: {
    title: string;
    icon: LucideIcon;
    lines: Line[];
}) {
    return (
        <section className="grid content-start gap-3">
            <h3 className="flex items-center gap-2 text-sm font-semibold">
                <Icon className="size-4 text-muted-foreground" aria-hidden />
                {title}
            </h3>
            <ul className="grid gap-2 text-sm">
                {lines.map((line) => (
                    <li
                        key={line.text}
                        className="grid gap-0.5 border-l-2 border-border pl-3"
                    >
                        <span>{line.text}</span>
                        {line.note && (
                            <span className="text-muted-foreground">
                                {line.note}
                            </span>
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}
