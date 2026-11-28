<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\EmailOtpController;
use App\Http\Controllers\GoogleAuthController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1,studyprep-email-login')
        ->block(120, 10)
        ->name('login.store');

    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:5,1,studyprep-email-register')
        ->block(120, 10)
        ->name('register.store');

    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])
        ->middleware('throttle:15,1,studyprep-google-start')
        ->block(10, 10)
        ->name('google.redirect');

    Route::get('/register/google', [GoogleAuthController::class, 'startRegistration'])
        ->middleware('throttle:15,1,studyprep-google-register-start')
        ->block(10, 10)
        ->name('google.register.start');

    Route::get('/register/google/confirm', [EmailOtpController::class, 'form'])
        ->defaults('flow', 'register')
        ->block(10, 10)
        ->name('google.register.form');

    Route::post('/register/google/verify', [EmailOtpController::class, 'verify'])
        ->defaults('flow', 'register')
        ->middleware('throttle:10,1,studyprep-google-register-code')
        ->block(30, 10)
        ->name('google.register.verify');

    Route::post('/register/google/password', [EmailOtpController::class, 'completeRegistration'])
        ->middleware('throttle:10,1,studyprep-google-register-password')
        ->block(30, 10)
        ->name('google.register.password');

    Route::post('/forgot-password', [EmailOtpController::class, 'sendResetCode'])
        ->middleware('throttle:5,1,studyprep-reset-send')
        ->block(30, 10)
        ->name('password.email');

    Route::get('/auth/code/{flow}', [EmailOtpController::class, 'form'])
        ->whereIn('flow', ['login', 'register', 'reset'])
        ->block(10, 10)
        ->name('auth.otp.form');

    Route::post('/auth/code/{flow}', [EmailOtpController::class, 'verify'])
        ->whereIn('flow', ['login', 'register', 'reset'])
        ->middleware('throttle:10,1,studyprep-otp-verify')
        ->block(30, 10)
        ->name('auth.otp.verify');

    Route::post('/auth/code/{flow}/resend', [EmailOtpController::class, 'resend'])
        ->whereIn('flow', ['login', 'register', 'reset'])
        ->middleware('throttle:5,1,studyprep-otp-resend')
        ->block(120, 10)
        ->name('auth.otp.resend');

    Route::post('/auth/register/password', [EmailOtpController::class, 'completeRegistration'])
        ->middleware('throttle:10,1,studyprep-register-password')
        ->block(30, 10)
        ->name('auth.otp.register.password');

    Route::post('/reset-password', [EmailOtpController::class, 'updatePassword'])
        ->middleware('throttle:10,1,studyprep-reset-password')
        ->block(30, 10)
        ->name('password.update');
});

Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
    ->middleware('throttle:15,1,studyprep-google-callback')
    ->block(120, 10)
    ->name('google.callback');

Route::post('/ho-so/lien-ket-google', [GoogleAuthController::class, 'link'])
    ->middleware(['auth', 'throttle:5,1,studyprep-google-link'])
    ->block(10, 10)
    ->name('google.link');
