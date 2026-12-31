<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');

    Route::post('register', [RegisteredUserController::class, 'store']);

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    // Two-factor sign-in, second step (Phase 14.1)
    Route::get('two-factor-challenge', [\App\Http\Controllers\Security\TwoFactorChallengeController::class, 'show'])->name('two-factor.challenge');
    Route::post('two-factor-challenge', [\App\Http\Controllers\Security\TwoFactorChallengeController::class, 'store'])->middleware('throttle:20,1,two-factor');
    Route::post('two-factor-challenge/email', [\App\Http\Controllers\Security\TwoFactorChallengeController::class, 'email'])->middleware('throttle:6,1,two-factor-email')->name('two-factor.email');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');
});

Route::middleware('auth')->prefix('security/two-factor')->name('two-factor.')->controller(\App\Http\Controllers\Security\TwoFactorController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/', 'enable')->middleware('throttle:10,1')->name('enable');
    Route::post('/recovery-codes', 'recoveryCodes')->middleware('throttle:10,1')->name('recovery-codes');
    Route::delete('/', 'disable')->middleware('throttle:10,1')->name('disable');
});

// Your data & privacy (GDPR, Phase 14.1)
Route::middleware('auth')->prefix('security/privacy')->name('privacy.')->controller(\App\Http\Controllers\Security\PrivacyController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::get('/export', 'export')->middleware('throttle:5,1')->name('export');
    Route::post('/delete-request', 'requestDeletion')->middleware('throttle:5,1')->name('delete-request');
    Route::delete('/delete-request', 'cancelRequest')->name('cancel-request');
});

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
