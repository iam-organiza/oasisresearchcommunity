<?php

use App\Http\Controllers\Settings\EmailChangeController;
use App\Http\Controllers\Settings\ForgottenPasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->middleware('throttle:10,1')->name('profile.update');

    // A new address waiting to be confirmed: stop it, or send its link again.
    Route::delete('settings/email', [EmailChangeController::class, 'cancel'])->name('email-change.cancel');
    Route::post('settings/email/resend', [EmailChangeController::class, 'resend'])->middleware('throttle:6,1')->name('email-change.resend');

    // From the "confirm your password" step: forgotten it, so log out and reset it.
    Route::post('settings/password/forgotten', ForgottenPasswordController::class)->name('password.forgotten');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});

// Signed links in the email-change emails: confirming from the new inbox, and
// stopping the change from the old one. No sign-in needed for either.
Route::middleware('signed')->group(function () {
    Route::get('email-change/{user}/{hash}/confirm', [EmailChangeController::class, 'confirm'])->middleware('throttle:10,1')->name('email-change.confirm');
    Route::get('email-change/{user}/{hash}/stop', [EmailChangeController::class, 'show'])->name('email-change.stop');
    Route::post('email-change/{user}/{hash}/stop', [EmailChangeController::class, 'stop'])->middleware('throttle:10,1')->name('email-change.stop.store');
});
