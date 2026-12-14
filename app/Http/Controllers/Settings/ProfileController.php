<?php

namespace App\Http\Controllers\Settings;

use App\Account\AccountRemoval;
use App\Account\EmailChange;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            // What deleting the account would do to this person's records.
            'removal' => AccountRemoval::preview($request->user()),
            // A new address waiting to be confirmed, if any.
            'pendingEmail' => $request->user()->pending_email,
            // How long the link to a new address works.
            'emailLinkMinutes' => (int) config('auth.verification.expire', 60),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->safe()->only(['first_name', 'last_name', 'email']);

        // A confirmed address stays in use until the new one is confirmed from its own inbox.
        if ($request->changesConfirmedEmail()) {
            $user->fill(Arr::except($data, 'email'))->save();
            EmailChange::request($user, $data['email']);
            Inertia::flash('toast', ['type' => 'success', 'message' => "Check {$data['email']} for a link. Until you click it, we keep using {$user->email}."]);

            return to_route('profile.edit');
        }

        $user->fill($data);
        $emailChanged = $user->isDirty('email');

        // Not yet confirmed (a mistyped address at sign-up, say): the new one simply replaces it.
        if ($emailChanged) {
            $user->email_verified_at = null;
            $user->pending_email = null;
        }

        $user->save();

        // A new address needs confirming: send the link to it straight away, and go back to "Check your email".
        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
            Inertia::flash('toast', ['type' => 'success', 'message' => "Email changed. We have sent a link to {$user->email}."]);

            return to_route('verification.notice');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): SymfonyResponse
    {
        $user = $request->user();

        Auth::logout();

        // Deleted, or closed when the register entry, payments or service requests must be kept.
        AccountRemoval::remove($user);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // The home page is a Blade page: a full page visit, not Inertia's pop-up.
        return Inertia::location(route('home'));
    }
}
