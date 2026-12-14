<?php

namespace App\Account;

use App\Models\User;
use App\Notifications\Auth\ConfirmNewEmail;
use App\Notifications\Auth\EmailChangeNotice;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Changing a confirmed email address in Settings (decided 2026-12-13).
 *
 * The new address waits in pending_email and the old one stays in use (for
 * signing in, password resets and every email) until the new one is
 * confirmed from its own inbox. The old address hears about the request,
 * with a link to stop it, and again once the change is done.
 */
class EmailChange
{
    /** How long the link to the old address can stop a change. */
    public const CANCEL_DAYS = 7;

    /**
     * Hold the new address and send the confirm link to it.
     */
    public static function request(User $user, string $email): void
    {
        $user->forceFill(['pending_email' => $email])->save();

        self::sendConfirmLink($user);
        $user->notify(new EmailChangeNotice(EmailChangeNotice::REQUESTED, $email, self::cancelUrl($user)));
    }

    public static function sendConfirmLink(User $user): void
    {
        if ($user->pending_email === null) {
            return;
        }

        Notification::route('mail', $user->pending_email)
            ->notify(new ConfirmNewEmail($user->first_name, self::confirmUrl($user)));
    }

    /**
     * Swap the address in, if the link is for the change still waiting and
     * nobody else has taken the address meanwhile.
     *
     * @return 'done'|'stale'|'taken'
     */
    public static function confirm(User $user, string $hash): string
    {
        if ($user->pending_email === null || ! hash_equals(self::hash($user->pending_email), $hash)) {
            return 'stale';
        }

        $new = $user->pending_email;
        $old = $user->email;

        $taken = User::query()->where('email', $new)->whereKeyNot($user->getKey())->exists();
        if ($taken) {
            $user->forceFill(['pending_email' => null])->save();

            return 'taken';
        }

        DB::transaction(function () use ($user, $new) {
            $user->forceFill([
                'email' => $new,
                'email_verified_at' => now(),
                'pending_email' => null,
            ])->save();
        });

        // To the address that just stopped being used: the last word it gets.
        Notification::route('mail', $old)
            ->notify(new EmailChangeNotice(EmailChangeNotice::DONE, $new, null, $user->first_name));

        return 'done';
    }

    /**
     * Stop a waiting change. With a hash (from the old address's email), only
     * the change that email was about is stopped.
     */
    public static function cancel(User $user, ?string $hash = null): bool
    {
        if ($user->pending_email === null) {
            return false;
        }

        if ($hash !== null && ! hash_equals(self::hash($user->pending_email), $hash)) {
            return false;
        }

        $user->forceFill(['pending_email' => null])->save();

        return true;
    }

    /**
     * What the old address's stop link finds: its change still waiting, its
     * change already confirmed (the account now uses that address), or gone
     * (stopped, or replaced by a later change).
     *
     * @return 'waiting'|'confirmed'|'gone'
     */
    public static function stopState(User $user, string $hash): string
    {
        if ($user->pending_email !== null && hash_equals(self::hash($user->pending_email), $hash)) {
            return 'waiting';
        }

        return hash_equals(self::hash($user->email), $hash) ? 'confirmed' : 'gone';
    }

    public static function confirmUrl(User $user): string
    {
        return URL::temporarySignedRoute(
            'email-change.confirm',
            now()->addMinutes((int) Config::get('auth.verification.expire', 60)),
            ['user' => $user->getKey(), 'hash' => self::hash((string) $user->pending_email)],
        );
    }

    public static function cancelUrl(User $user): string
    {
        return URL::temporarySignedRoute(
            'email-change.stop',
            now()->addDays(self::CANCEL_DAYS),
            ['user' => $user->getKey(), 'hash' => self::hash((string) $user->pending_email)],
        );
    }

    private static function hash(string $email): string
    {
        return sha1(strtolower($email));
    }
}
