import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Notice } from '@/components/notice';
import TextLink from '@/components/text-link';
import { Spinner } from '@/components/ui/spinner';
import { accountForm } from '@/lib/account-form';
import { login } from '@/routes';
import { email as sendLink, request } from '@/routes/password';

/**
 * A reset link that has expired, been used or been replaced by a newer one.
 * The new link can be sent from here, to the address the old one was for,
 * without a trip back to Forgot password.
 */
export default function ResetLinkExpired({
    email,
    sentTo,
    linkMinutes,
}: {
    email: string;
    sentTo?: string | null;
    linkMinutes: number;
}) {
    const otherEmail = request({ query: email ? { email } : {} });

    return (
        <>
            <Head title="This link no longer works" />

            {sentTo ? (
                // Sent: the same answer as Forgot password, which never says whether the address has an account.
                <Notice
                    tone="success"
                    title="Check your email"
                    className="mb-6"
                >
                    <p>
                        If there is an account for{' '}
                        <span className="font-semibold break-all text-foreground">
                            {sentTo}
                        </span>
                        , we have sent it a new link to choose a password. It
                        works for {linkMinutes} minutes.
                    </p>
                    <ul className="mt-2 grid list-disc gap-1 pl-5">
                        <li>Not there? Check your spam or junk folder.</li>
                        <li>
                            Use the newest email: it replaces any older link.
                        </li>
                    </ul>
                </Notice>
            ) : email ? (
                <Form
                    {...sendLink.form()}
                    // The address the old link was for; Forgot password covers any other.
                    transform={(data) => ({ ...data, email })}
                    className="mb-6 rounded-card border border-border bg-background p-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <p className="text-sm text-muted-foreground">
                                A new link goes to
                            </p>
                            <p className="mt-0.5 font-semibold break-all">
                                {email}
                            </p>
                            <button
                                type="submit"
                                disabled={processing}
                                className={`${accountForm.submit} mt-4 w-full`}
                            >
                                {processing && <Spinner />}
                                Send me a new link
                            </button>
                            <InputError
                                message={errors.email}
                                className={`${accountForm.error} mt-2`}
                            />
                        </>
                    )}
                </Form>
            ) : (
                <Link
                    href={otherEmail}
                    className={`${accountForm.submit} mb-6 w-full`}
                >
                    Send me a new link
                </Link>
            )}

            {/* Once sent, the notice above already says this. */}
            {!sentTo && (
                <ul className="mb-6 grid list-disc gap-1 pl-5 text-sm text-muted-foreground">
                    <li>
                        A reset link works for {linkMinutes} minutes, and only
                        once.
                    </li>
                    <li>Asking for a new link replaces any older one.</li>
                </ul>
            )}

            <div
                className={`${accountForm.footer} flex flex-wrap justify-center gap-x-6 gap-y-1`}
            >
                {email && (
                    <TextLink href={otherEmail} className="font-semibold">
                        Use a different email
                    </TextLink>
                )}
                <span>
                    Remembered it?{' '}
                    <TextLink href={login()} className="font-semibold">
                        Log in
                    </TextLink>
                </span>
            </div>
        </>
    );
}

ResetLinkExpired.layout = {
    title: 'This link no longer works',
    description:
        'The password reset link has expired or has already been used. You can send yourself a new one here.',
};
