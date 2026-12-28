<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');

    Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:register');

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');

        // JavaScript OAuth Callback Routes
        Route::post('auth/google/callback', [SocialAuthController::class, 'handleGoogleCallback'])
            ->name('auth.google.callback');
        
        // Google OAuth Redirect Route (fallback)
        Route::get('auth/google/callback', [SocialAuthController::class, 'handleGoogleRedirect'])
            ->name('auth.google.redirect');
        
        // Alternative Google OAuth Redirect Route
        Route::get('auth/google/redirect', [SocialAuthController::class, 'handleGoogleRedirect'])
            ->name('auth.google.redirect.alt');
        
        // Server-side start of the Google sign-in (one tap from the guest prediction prompt).
        Route::get('auth/google', [SocialAuthController::class, 'redirectToGoogle'])
            ->name('auth.google.start');

        Route::get('auth/twitter/callback', [SocialAuthController::class, 'handleTwitterCallback'])
            ->name('auth.twitter.callback');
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

    // Social Account Management Routes
    Route::post('auth/{provider}/link', [SocialAuthController::class, 'linkAccount'])
        ->name('auth.link');
    
    Route::delete('auth/{provider}/unlink', [SocialAuthController::class, 'unlinkAccount'])
        ->name('auth.unlink');
});
