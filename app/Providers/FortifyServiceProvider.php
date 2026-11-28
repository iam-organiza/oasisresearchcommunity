<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\LogoutResponse;
use App\Http\Responses\PasswordResetLinkResponse;
use App\Http\Responses\PasswordResetResponse;
use App\Http\Responses\RegisterResponse;
use App\Models\User;
use App\Support\LoginLockout;
use App\Support\PasswordRequirements;
use App\Support\ResetLink;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Contracts\PasswordResetResponse as PasswordResetResponseContract;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
        $this->app->singleton(RegisterResponseContract::class, RegisterResponse::class);
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
        $this->app->bind(PasswordResetResponseContract::class, PasswordResetResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::authenticateUsing($this->authenticateWithLockout(...));
    }

    /**
     * Check the email and password, locking the account for 15 minutes after
     * five wrong passwords in a row, as the first site did.
     */
    private function authenticateWithLockout(Request $request): ?User
    {
        $email = Str::lower((string) $request->input(Fortify::username()));

        if (LoginLockout::locked($email)) {
            throw ValidationException::withMessages([
                Fortify::username() => 'This account is locked for '.LoginLockout::timeLeft($email).' after too many wrong passwords. To get in now, reset your password.',
            ]);
        }

        $user = User::query()->where('email', $email)->first();

        if ($user !== null && Hash::check((string) $request->input('password'), $user->password)) {
            LoginLockout::clear($email);

            return $user;
        }

        $left = LoginLockout::miss($email);

        if ($left === 0) {
            throw ValidationException::withMessages([
                Fortify::username() => 'That is five wrong passwords, so the account is locked for 15 minutes. To get in now, reset your password.',
            ]);
        }

        // A warning before the lock, while there is still time to reset instead.
        if ($left <= 2) {
            throw ValidationException::withMessages([
                Fortify::username() => 'That email and password do not match. '.($left === 1 ? 'One more wrong try locks' : 'Two more wrong tries lock').' the account for 15 minutes.',
            ]);
        }

        return null;
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'email' => $request->session()->get('email'),
        ]));

        Fortify::resetPasswordView(function (Request $request) {
            $email = (string) $request->query('email', '');
            $token = (string) $request->route('token');

            // Checked as the page opens, so a dead link says so before anyone types a password.
            if (! ResetLink::isValid($token, $email)) {
                return Inertia::render('auth/reset-link-expired', [
                    'email' => $email,
                    // After "Send me a new link" on this page: where it went, as on Forgot password.
                    'sentTo' => $request->session()->get('sentTo'),
                    'linkMinutes' => ResetLink::minutes(),
                ]);
            }

            return Inertia::render('auth/reset-password', [
                'email' => $email,
                'token' => $token,
                'status' => $request->session()->get('status'),
                'passwordRules' => Password::defaults()->toPasswordRulesString(),
                'passwordChecklist' => PasswordRequirements::checklist(),
            ]);
        });

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            // Carried over from log in or a dead link, so nobody types it twice.
            'email' => (string) ($request->old('email') ?? $request->query('email', '')),
            'sentTo' => $request->session()->get('sentTo'),
            'linkMinutes' => ResetLink::minutes(),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
            'email' => $request->user()?->email,
            'linkMinutes' => (int) config('auth.verification.expire', 60),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'passwordChecklist' => PasswordRequirements::checklist(),
        ]));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password', [
            // How long a confirmation lasts, so the page can say when it will ask again.
            'timeoutHours' => max(1, intdiv((int) config('auth.password_timeout', 10800), 3600)),
        ]));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        // Sign-ups from one connection: enough for a family or an office, not
        // for a script making accounts or sending verification emails to anyone.
        RateLimiter::for('register', fn (Request $request) => Limit::perHour(5)->by($request->ip())
            ->response(fn () => back()->withInput($request->except('password', 'password_confirmation'))->withErrors([
                'email' => 'Too many accounts have been created from this connection. Try again in an hour.',
            ])));

        // Reset links from one connection: enough to retry a few addresses, not
        // for a script making the site email a list of strangers.
        RateLimiter::for('password-reset-link', fn (Request $request) => Limit::perHour(10)->by($request->ip())
            ->response(fn () => back()->withInput($request->only('email'))->withErrors([
                'email' => 'Too many reset links have been asked for from this connection. Try again in an hour.',
            ])));

        // Fortify registers these routes itself, without a limit, so the limits are added once routes are loaded.
        $this->app->booted(function (): void {
            $routes = $this->app->make(Router::class)->getRoutes();
            $routes->refreshNameLookups();
            $routes->getByName('register.store')?->middleware('throttle:register');
            $routes->getByName('password.email')?->middleware('throttle:password-reset-link');
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });
    }
}
