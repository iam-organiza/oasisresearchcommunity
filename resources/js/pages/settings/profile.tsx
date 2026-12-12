import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import EmailChangeController from '@/actions/App/Http/Controllers/Settings/EmailChangeController';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import type { Removal } from '@/components/delete-user';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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
}: {
    mustVerifyEmail: boolean;
    status?: string;
    removal: Removal;
    pendingEmail: string | null;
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
                                                A new address is used only once
                                                you confirm it from its inbox.
                                                We tell this one too.
                                            </p>
                                        )}
                                </div>

                                {needsPassword && (
                                    <div className="grid gap-2">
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

                                {pendingEmail && (
                                    <PendingEmail
                                        pendingEmail={pendingEmail}
                                        currentEmail={auth.user.email}
                                    />
                                )}

                                <div className="flex items-center gap-4 pt-2">
                                    <Button
                                        size="lg"
                                        disabled={processing}
                                        data-test="update-profile-button"
                                    >
                                        Save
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
 * A new address waiting to be confirmed: where the link went, what stays in
 * use meanwhile, and the two things to do about it.
 */
function PendingEmail({
    pendingEmail,
    currentEmail,
}: {
    pendingEmail: string;
    currentEmail: string;
}) {
    return (
        <div
            id="email-change-note"
            role="status"
            className="-mt-2 rounded-control border border-border bg-muted px-4 py-3"
        >
            <p className="text-muted-foreground">
                Waiting for you to confirm{' '}
                <strong className="font-semibold wrap-break-word text-foreground">
                    {pendingEmail}
                </strong>
                . We sent a link there; until you click it, we keep using{' '}
                <span className="wrap-break-word">{currentEmail}</span>.
            </p>
            <p className="mt-2 flex flex-wrap gap-x-5 gap-y-1">
                <Link
                    href={EmailChangeController.resend()}
                    as="button"
                    preserveScroll
                    className="font-semibold text-foreground underline decoration-border underline-offset-4 transition-colors hover:decoration-current"
                >
                    Send the link again
                </Link>
                <Link
                    href={EmailChangeController.cancel()}
                    as="button"
                    preserveScroll
                    className="font-semibold text-foreground underline decoration-border underline-offset-4 transition-colors hover:decoration-current"
                >
                    Stop this change
                </Link>
            </p>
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
