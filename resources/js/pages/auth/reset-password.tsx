import { Form, Head } from '@inertiajs/react';
import { Check, UserRound } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Notice } from '@/components/notice';
import { meetsAll, PasswordChecklist } from '@/components/password-checklist';
import type { PasswordRequirement } from '@/components/password-checklist';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { accountForm } from '@/lib/account-form';
import { cn } from '@/lib/utils';
import { login } from '@/routes';
import { request, update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    status?: string | null;
    passwordRules: string;
    passwordChecklist: PasswordRequirement[];
};

export default function ResetPassword({
    token,
    email,
    status,
    passwordRules,
    passwordChecklist,
}: Props) {
    const [password, setPassword] = useState('');
    const [again, setAgain] = useState('');
    const matches = again !== '' && again === password;
    // The button waits until the rules the page can check are met and both copies match.
    const ready = meetsAll(passwordChecklist, password) && matches;
    const newLink = request({ query: email ? { email } : {} });

    return (
        <>
            <Head title="Choose a new password" />

            {status && (
                <Notice tone="info" className="mb-6">
                    {status}
                </Notice>
            )}

            <Form
                {...update.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
                noValidate
            >
                {({ processing, errors }) => (
                    <div className="grid gap-6">
                        <div className="grid gap-2">
                            {/* Whose password this is: fixed by the reset link. */}
                            <div className="flex items-center gap-3 rounded-card bg-brand-sheet p-4 ring-1 ring-brand-line">
                                <span
                                    aria-hidden
                                    className="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-desk text-brand-navy"
                                >
                                    <UserRound className="size-5" />
                                </span>
                                <p className="min-w-0 text-brand-navy/70">
                                    For{' '}
                                    <span className="font-semibold break-all text-brand-navy">
                                        {email}
                                    </span>
                                </p>
                            </div>
                            {/* Kept for password managers, so they save the new password against this account. */}
                            <input
                                type="email"
                                name="email"
                                autoComplete="username"
                                value={email}
                                readOnly
                                tabIndex={-1}
                                aria-hidden
                                className="sr-only"
                            />
                            <InputError
                                message={errors.email}
                                className={accountForm.error}
                            />
                            {/* Expired while the page was open: offer a new one. */}
                            {errors.email && (
                                <p className="text-sm">
                                    <TextLink
                                        href={newLink}
                                        className="font-semibold"
                                    >
                                        Send me a new link
                                    </TextLink>
                                </p>
                            )}
                        </div>

                        <div className="grid gap-2">
                            <Label
                                htmlFor="password"
                                className={accountForm.label}
                            >
                                New password
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                autoComplete="new-password"
                                className={accountForm.field}
                                autoFocus
                                passwordrules={passwordRules}
                                aria-describedby="password-rules"
                                onChange={(event) =>
                                    setPassword(event.target.value)
                                }
                            />
                            <InputError
                                message={errors.password}
                                className={accountForm.error}
                            />
                            <PasswordChecklist
                                id="password-rules"
                                items={passwordChecklist}
                                value={password}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label
                                htmlFor="password_confirmation"
                                className={accountForm.label}
                            >
                                Type it again
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                autoComplete="new-password"
                                className={accountForm.field}
                                passwordrules={passwordRules}
                                aria-describedby="password-match"
                                onChange={(event) =>
                                    setAgain(event.target.value)
                                }
                            />
                            <InputError
                                message={errors.password_confirmation}
                                className={accountForm.error}
                            />
                            <p
                                id="password-match"
                                aria-live="polite"
                                className={cn(
                                    'flex items-start gap-2 text-sm',
                                    matches
                                        ? 'text-foreground'
                                        : 'text-muted-foreground',
                                )}
                            >
                                <span
                                    aria-hidden
                                    className={cn(
                                        'mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full border',
                                        matches
                                            ? 'border-brand-navy bg-brand-navy text-white'
                                            : 'border-current opacity-60',
                                    )}
                                >
                                    {matches && (
                                        <Check
                                            className="size-3"
                                            strokeWidth={3.5}
                                        />
                                    )}
                                </span>
                                {matches
                                    ? 'Matches'
                                    : again === ''
                                      ? 'Type the same password again'
                                      : 'Doesn’t match yet'}
                            </p>
                        </div>

                        <button
                            type="submit"
                            className={accountForm.submit}
                            disabled={processing || !ready}
                            data-test="reset-password-button"
                        >
                            {processing && <Spinner />}
                            Save new password
                        </button>

                        <div className={accountForm.footer}>
                            Not your account?{' '}
                            <TextLink href={login()} className="font-semibold">
                                Log in
                            </TextLink>
                        </div>
                    </div>
                )}
            </Form>
        </>
    );
}

ResetPassword.layout = {
    title: 'Choose a new password',
    description:
        'Saving it logs your account out on any other devices, and you log in again with the new one.',
};
