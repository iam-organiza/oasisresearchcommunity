import { Form, Head, router, setLayoutProps, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { accountForm } from '@/lib/account-form';
import { home } from '@/routes';
import { forgotten } from '@/routes/password';
import { store } from '@/routes/password/confirm';

const initials = (name: string): string =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join('');

/**
 * Asked before Security settings open. The member is signed in, so the page
 * says whose account it is, names where the password leads, and offers a way
 * back as well as the way out when the password is the thing forgotten.
 */
export default function ConfirmPassword({
    timeoutHours,
}: {
    timeoutHours: number;
}) {
    const { auth } = usePage().props;
    const user = auth.user;
    setLayoutProps({
        title: 'Confirm it’s you',
        description: `Enter your password to open your security settings. We ask again after ${timeoutHours === 1 ? 'an hour' : `${timeoutHours} hours`}.`,
    });

    // Back where they came from; straight to the site if this was the first page.
    const goBack = () =>
        window.history.length > 1
            ? window.history.back()
            : router.visit(home());

    return (
        <>
            <Head title="Confirm it’s you" />

            <Form {...store.form()} resetOnSuccess={['password']}>
                {({ processing, errors }) => (
                    <div className="grid gap-6">
                        {user && (
                            <div className="flex items-center gap-3 rounded-card bg-brand-sheet p-4 ring-1 ring-brand-line">
                                <span
                                    aria-hidden
                                    className="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-navy text-sm font-semibold text-white"
                                >
                                    {initials(user.name)}
                                </span>
                                <div className="min-w-0">
                                    <p className="text-brand-navy/70">
                                        Signed in as{' '}
                                        <span className="font-semibold text-brand-navy">
                                            {user.name}
                                        </span>
                                    </p>
                                    <p className="text-sm break-all text-brand-navy/70">
                                        {user.email}
                                    </p>
                                </div>
                                {/* For password managers, so they offer this account's password. */}
                                <input
                                    type="email"
                                    name="username"
                                    autoComplete="username"
                                    value={user.email}
                                    readOnly
                                    tabIndex={-1}
                                    aria-hidden
                                    className="sr-only"
                                />
                            </div>
                        )}

                        <div className="grid gap-2">
                            <Label
                                htmlFor="password"
                                className={accountForm.label}
                            >
                                Password
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                autoComplete="current-password"
                                autoFocus
                                className={accountForm.field}
                            />
                            <InputError
                                message={errors.password}
                                className={accountForm.error}
                            />
                        </div>

                        <button
                            type="submit"
                            className={accountForm.submit}
                            disabled={processing}
                            data-test="confirm-password-button"
                        >
                            {processing && <Spinner />}
                            Open security settings
                        </button>

                        <div
                            className={`${accountForm.footer} flex flex-wrap justify-between gap-x-6 gap-y-2`}
                        >
                            <button
                                type="button"
                                onClick={goBack}
                                className="font-semibold text-brand-navy underline decoration-brand-line underline-offset-4 hover:decoration-current"
                            >
                                Not now, go back
                            </button>
                            {/* The way out when the password is the thing forgotten. */}
                            <span>
                                Forgotten it?{' '}
                                <TextLink
                                    href={forgotten()}
                                    className="font-semibold"
                                >
                                    Log out and reset it
                                </TextLink>
                            </span>
                        </div>
                    </div>
                )}
            </Form>
        </>
    );
}

ConfirmPassword.layout = {
    title: 'Confirm it’s you',
    description: 'Enter your password to open your security settings.',
};
