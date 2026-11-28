import { Form, Head, setLayoutProps } from '@inertiajs/react';
import { Mail } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { accountForm } from '@/lib/account-form';
import { login } from '@/routes';
import { email as sendLink } from '@/routes/password';

const ASK = {
    title: 'Forgot your password?',
    description:
        'Enter the email you use for OASIS Research Community and we will send you a link to choose a new one.',
};

const SENT = {
    title: 'Check your email',
    description:
        'If there is an account for this address, we have sent it a link to choose a new password.',
};

/**
 * Ask for a reset link. Once sent, the page becomes the next step: where the
 * link went (so a typo shows), how long it lasts and what to do if it does not
 * come, without ever saying whether the address has an account. "Change it"
 * brings the form back for a mistyped address.
 */
export default function ForgotPassword({
    email,
    sentTo,
    linkMinutes,
}: {
    email: string;
    sentTo?: string | null;
    linkMinutes: number;
}) {
    const [changing, setChanging] = useState(false);
    const sent = Boolean(sentTo) && !changing;
    setLayoutProps(sent ? SENT : ASK);

    if (sent) {
        return (
            <>
                <Head title={SENT.title} />

                <div className="flex items-center gap-4 rounded-card bg-brand-sheet p-4 ring-1 ring-brand-line">
                    <span
                        aria-hidden
                        className="flex size-11 shrink-0 items-center justify-center rounded-full bg-brand-navy text-white"
                    >
                        <Mail className="size-5" />
                    </span>
                    <p className="min-w-0 text-lg font-semibold break-all text-brand-navy">
                        {sentTo}
                    </p>
                </div>

                <ul className="mt-6 grid list-disc gap-1.5 pl-5 text-brand-navy/80">
                    <li>
                        The link works for {linkMinutes} minutes, and only once.
                    </li>
                    <li>
                        Not there after a few minutes? Check your spam or junk
                        folder.
                    </li>
                    <li>
                        Asking again replaces the older link, so use the newest
                        email.
                    </li>
                </ul>

                <Form
                    {...sendLink.form()}
                    transform={(data) => ({ ...data, email: sentTo })}
                    className="mt-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <button
                                type="submit"
                                disabled={processing}
                                className="btn min-h-14 w-full btn-quiet text-body01 disabled:opacity-60"
                            >
                                {processing && <Spinner />}
                                Send another link
                            </button>
                            <InputError
                                message={errors.email}
                                className={`${accountForm.error} mt-2`}
                            />
                        </>
                    )}
                </Form>

                <div
                    className={`${accountForm.footer} mt-6 flex flex-wrap justify-center gap-x-6 gap-y-1`}
                >
                    <span>
                        Wrong address?{' '}
                        <button
                            type="button"
                            onClick={() => setChanging(true)}
                            className="font-semibold text-brand-navy underline decoration-brand-line underline-offset-4 hover:decoration-current"
                        >
                            Change it
                        </button>
                    </span>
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

    return (
        <>
            <Head title={ASK.title} />

            {/* noValidate: the site's messages instead of the browser's pop-up. */}
            <Form
                {...sendLink.form()}
                noValidate
                onSuccess={() => setChanging(false)}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label
                                htmlFor="email"
                                className={accountForm.label}
                            >
                                Email address
                            </Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                autoComplete="email"
                                autoFocus
                                defaultValue={sentTo ?? email}
                                placeholder="email@example.com"
                                className={accountForm.field}
                            />
                            <InputError
                                message={errors.email}
                                className={accountForm.error}
                            />
                        </div>

                        <button
                            type="submit"
                            className={accountForm.submit}
                            disabled={processing}
                            data-test="email-password-reset-link-button"
                        >
                            {processing && <Spinner />}
                            Send me a reset link
                        </button>

                        <div className={accountForm.footer}>
                            Remembered it?{' '}
                            <TextLink href={login()} className="font-semibold">
                                Log in
                            </TextLink>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

ForgotPassword.layout = ASK;
