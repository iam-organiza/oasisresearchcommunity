import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import EmailChangeController from '@/actions/App/Http/Controllers/Settings/EmailChangeController';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import type { Removal } from '@/components/delete-user';
import InputError from '@/components/input-error';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import type { Auth } from '@/types';
import { send } from '@/routes/verification';

type PageProps = {
    auth: Auth;
};

export default function Profile({
    mustVerifyEmail,
    status,
    removal,
    pendingEmail,
    emailLinkMinutes,
}: {
    mustVerifyEmail: boolean;
    status?: string;
    removal: Removal;
    pendingEmail: string | null;
    emailLinkMinutes: number;
}) {
    const { auth } = usePage<PageProps>().props;
    const [email, setEmail] = useState(auth.user.email);
    // Replacing a confirmed address takes the password too.
    const needsPassword =
        auth.user.email_verified_at !== null &&
        email.trim().toLowerCase() !== auth.user.email.toLowerCase();

    return (
        <>
            <Head title="Profile settings" />

            <h1 className="sr-only">Profile settings</h1>

            <div className="space-y-10">
                {/* Your details on a white panel; the card on the left already shows who you are. */}
                <section className="max-w-3xl rounded-card border border-border bg-background p-6 md:p-8">
                    <header className="mb-8">
                        <h2 className="text-heading03 font-semibold">
                            Profile
                        </h2>
                        <p className="mt-1 text-muted-foreground">
                            Update your name and email address
                        </p>
                    </header>

                    <Form
                        {...ProfileController.update.form()}
                        // A new start after each change, so the field shows the address in use and the password is gone.
                        key={`${auth.user.email}|${pendingEmail ?? ''}`}
                        onSuccess={(page) =>
                            setEmail((page.props as PageProps).auth.user.email)
                        }
                        options={{
                            preserveScroll: true,
                        }}
                        className="space-y-6"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-6 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor="first_name"
                                            className="font-semibold"
                                        >
                                            First name
                                        </Label>

                                        <Input
                                            id="first_name"
                                            className="w-full"
                                            defaultValue={auth.user.first_name}
                                            name="first_name"
                                            required
                                            autoComplete="given-name"
                                        />

                                        <InputError
                                            className="font-semibold text-destructive"
                                            message={errors.first_name}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor="last_name"
                                            className="font-semibold"
                                        >
                                            Last name
                                        </Label>

                                        <Input
                                            id="last_name"
                                            className="w-full"
                                            defaultValue={auth.user.last_name}
                                            name="last_name"
                                            required
                                            autoComplete="family-name"
                                        />

                                        <InputError
                                            className="font-semibold text-destructive"
                                            message={errors.last_name}
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-2">
                                    <Label
                                        htmlFor="email"
                                        className="font-semibold"
                                    >
                                        Email address
                                    </Label>

                                    <Input
                                        id="email"
                                        type="email"
                                        className="w-full"
                                        defaultValue={auth.user.email}
                                        onChange={(event) =>
                                            setEmail(event.target.value)
                                        }
                                        name="email"
                                        required
                                        autoComplete="username"
                                        placeholder="Email address"
                                        aria-describedby={
                                            auth.user.email_verified_at !== null
                                                ? 'email-change-note'
                                                : undefined
                                        }
                                    />

                                    <InputError
                                        className="font-semibold text-destructive"
                                        message={errors.email}
                                    />

                                    {auth.user.email_verified_at !== null &&
                                        !pendingEmail && (
                                            <p
                                                id="email-change-note"
                                                className="text-sm text-muted-foreground"
                                            >
                                                A new address takes over only
                                                after you click the link we send
                                                to it. We also email your
                                                current address.
                                            </p>
                                        )}

                                    {pendingEmail && (
                                        <PendingEmail
                                            pendingEmail={pendingEmail}
                                            currentEmail={auth.user.email}
                                            linkMinutes={emailLinkMinutes}
                                        />
                                    )}
                                </div>

                                {needsPassword && (
                                    <div className="grid gap-2">
                                        {pendingEmail && (
                                            <p className="mb-2 text-sm font-semibold text-foreground">
                                                This replaces the change waiting
                                                for{' '}
                                                <span className="wrap-break-word">
                                                    {pendingEmail}
                                                </span>
                                                .
                                            </p>
                                        )}

                                        <Label
                                            htmlFor="current_password"
                                            className="font-semibold"
                                        >
                                            Your password, to confirm the change
                                        </Label>

                                        <Input
                                            id="current_password"
                                            type="password"
                                            className="w-full sm:max-w-sm"
                                            name="current_password"
                                            required
                                            autoComplete="current-password"
                                        />

                                        <InputError
                                            className="font-semibold text-destructive"
                                            message={errors.current_password}
                                        />
                                    </div>
                                )}

                                {mustVerifyEmail &&
                                    auth.user.email_verified_at === null && (
                                        <div>
                                            <p className="-mt-2 rounded-control bg-muted px-4 py-3 text-muted-foreground">
                                                Your email address is
                                                unverified.{' '}
                                                <Link
                                                    href={send()}
                                                    as="button"
                                                    className="font-semibold text-foreground underline decoration-border underline-offset-4 transition-colors hover:decoration-current"
                                                >
                                                    Click here to re-send the
                                                    verification email.
                                                </Link>
                                            </p>

                                            {status ===
                                                'verification-link-sent' && (
                                                <div
                                                    role="status"
                                                    className="mt-2 font-semibold text-green-700 dark:text-green-400"
                                                >
                                                    A new verification link has
                                                    been sent to your email
                                                    address.
                                                </div>
                                            )}
                                        </div>
                                    )}

                                <div className="flex items-center gap-4 pt-2">
                                    <Button
                                        size="lg"
                                        disabled={processing}
                                        data-test="update-profile-button"
                                    >
                                        {needsPassword
                                            ? 'Save and send the link'
                                            : 'Save'}
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </section>

                <DeleteUser removal={removal} />
            </div>
        </>
    );
}

/**
 * A new address waiting to be confirmed: the address in use beside the one
 * waiting (dashed, as it is not in use yet), how long the link works, and the
 * two things to do about it. Same pairing as the old address's stop page.
 */
function PendingEmail({
    pendingEmail,
    currentEmail,
    linkMinutes,
}: {
    pendingEmail: string;
    currentEmail: string;
    linkMinutes: number;
}) {
    const action = buttonVariants({ variant: 'outline', size: 'lg' });

    return (
        <div id="email-change-note" role="status" className="mt-2">
            <dl className="grid gap-3 sm:grid-cols-2">
                <div className="rounded-control bg-muted px-4 py-3">
                    <dt className="text-sm text-muted-foreground">In use</dt>
                    <dd className="mt-1 font-semibold wrap-break-word text-foreground">
                        {currentEmail}
                    </dd>
                </div>
                <div className="rounded-control border border-dashed border-foreground/40 px-4 py-3">
                    <dt className="text-sm text-muted-foreground">
                        Waiting for you to confirm
                    </dt>
                    <dd className="mt-1 font-semibold wrap-break-word text-foreground">
                        {pendingEmail}
                    </dd>
                </div>
            </dl>
            <p className="mt-3 text-sm text-muted-foreground">
                Click the link we sent to the new address. It works for{' '}
                {linkMinutes} minutes; if it has run out, send it again.
            </p>
            <div className="mt-3 flex flex-wrap gap-3">
                <Link
                    href={EmailChangeController.resend()}
                    as="button"
                    preserveScroll
                    className={action}
                >
                    Send the link again
                </Link>
                <Link
                    href={EmailChangeController.cancel()}
                    as="button"
                    preserveScroll
                    className={action}
                >
                    Stop this change
                </Link>
            </div>
        </div>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Profile settings',
            href: edit(),
        },
    ],
};
