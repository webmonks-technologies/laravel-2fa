<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use WebMonks\Laravel2FA\Http\Controllers\WebAuthnController;

/*
|--------------------------------------------------------------------------
| WebAuthn Routes
|--------------------------------------------------------------------------
|
| These routes handle WebAuthn/FIDO2 registration and authentication
| operations. All routes require authentication and are protected
| with CSRF and rate limiting.
|
*/

Route::middleware(['web', 'auth'])->group(function () {
    // Configuration and status endpoints
    Route::get('/config', [WebAuthnController::class, 'config'])
        ->name('webauthn.config');

    Route::get('/browser-support', [WebAuthnController::class, 'browserSupport'])
        ->name('webauthn.browser-support');

    // Registration endpoints
    Route::prefix('register')->name('webauthn.register.')->group(function () {
        Route::post('/options', [WebAuthnController::class, 'generateRegistrationOptions'])
            ->name('options')
            ->middleware('throttle:10,1'); // 10 attempts per minute

        Route::post('/verify', [WebAuthnController::class, 'verifyRegistration'])
            ->name('verify')
            ->middleware('throttle:10,1'); // 10 attempts per minute
    });

    // Authentication endpoints
    Route::prefix('authenticate')->name('webauthn.authenticate.')->group(function () {
        Route::post('/options', [WebAuthnController::class, 'generateAuthenticationOptions'])
            ->name('options')
            ->middleware('throttle:20,1'); // 20 attempts per minute

        Route::post('/verify', [WebAuthnController::class, 'verifyAuthentication'])
            ->name('verify')
            ->middleware('throttle:20,1'); // 20 attempts per minute
    });

    // Credential management endpoints
    Route::prefix('credentials')->name('webauthn.credentials.')->group(function () {
        Route::get('/', [WebAuthnController::class, 'getUserCredentials'])
            ->name('index');

        Route::put('/{credentialId}', [WebAuthnController::class, 'updateCredential'])
            ->name('update')
            ->middleware('throttle:30,1'); // 30 updates per minute

        Route::delete('/{credentialId}', [WebAuthnController::class, 'removeCredential'])
            ->name('destroy')
            ->middleware('throttle:10,1'); // 10 deletions per minute
    });
});