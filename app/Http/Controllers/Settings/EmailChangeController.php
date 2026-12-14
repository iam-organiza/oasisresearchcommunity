<?php

namespace App\Http\Controllers\Settings;

use App\Account\EmailChange;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Inertia\Inertia;

/**
 * A waiting email change: confirmed from the new inbox, stopped from the
 * old one or from Settings, or its link sent again.
 */
class EmailChangeController extends Controller
{
    /**
     * The link in the email to the new address. Signed, so it works on any
     * device, signed in or not.
     */
    public function confirm(Request $request, User $user, string $hash): RedirectResponse
    {
        $result = EmailChange::confirm($user, $hash);

        [$type, $message] = match ($result) {
            'done' => ['success', "Email address changed. You now sign in with {$user->email}."],
            'taken' => ['error', 'That address now belongs to another account, so your email address has not changed.'],
            'stale' => ['error', 'This link is for a change that was stopped or replaced. Your email address has not changed.'],
        };

        if ($request->user()?->is($user)) {
            Inertia::flash('toast', ['type' => $type, 'message' => $message]);

            return to_route('profile.edit');
        }

        return to_route('login')->with('status', $message);
    }

    /**
     * The page the old address's "Stop this change" link opens. Stopping is a
     * button, so a mail scanner opening the link changes nothing.
     */
    public function show(User $user, string $hash): View
    {
        $stopped = session('stopped');

        return view('site.email-change-stop', [
            'user' => $user,
            'state' => is_string($stopped) ? 'stopped' : EmailChange::stopState($user, $hash),
            'stoppedEmail' => $stopped,
            'stopUrl' => URL::temporarySignedRoute('email-change.stop.store', now()->addHour(), ['user' => $user->getKey(), 'hash' => $hash]),
        ]);
    }

    public function stop(User $user, string $hash): RedirectResponse
    {
        $pending = $user->pending_email;
        $redirect = redirect()->to(URL::temporarySignedRoute('email-change.stop', now()->addHour(), ['user' => $user->getKey(), 'hash' => $hash]));

        // Only a change this link was about is stopped; otherwise the page shows what it finds.
        return EmailChange::cancel($user, $hash) ? $redirect->with('stopped', $pending) : $redirect;
    }

    /**
     * "Cancel" beside the waiting address in Settings.
     */
    public function cancel(Request $request): RedirectResponse
    {
        EmailChange::cancel($request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Change stopped. Your email address stays as it was.']);

        return to_route('profile.edit');
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $request->user();
        EmailChange::sendConfirmLink($user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "We have sent the link to {$user->pending_email} again."]);

        return to_route('profile.edit');
    }
}
