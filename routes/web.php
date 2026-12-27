<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use WebMonks\Laravel2FA\Http\Controllers\ChallengeController;

/*
|--------------------------------------------------------------------------
| Two-Factor Authentication Web Routes
|--------------------------------------------------------------------------
|
| Here are the web routes for the two-factor authentication package.
| These routes are automatically loaded by the service provider and
| assigned the "web" and "auth" middleware groups.
|
*/

if (config('two-factor.routes.enabled', true)) {
    $prefix = config('two-factor.routes.prefix', 'two-factor');
    $middleware = config('two-factor.routes.middleware', ['web', 'auth']);
    $namePrefix = config('two-factor.routes.name_prefix', 'two-factor.');

    Route::prefix($prefix)
        ->middleware($middleware)
        ->name($namePrefix)
        ->group(function () {
            // Two-factor challenge routes
            Route::get('/challenge', [ChallengeController::class, 'show'])->name('challenge');
            Route::post('/resend', [ChallengeController::class, 'resend'])->middleware('throttle:3,1')->name('resend');

            Route::post('/verify', [ChallengeController::class, 'verify'])->name('verify');

            Route::post('/recovery/verify', [ChallengeController::class, 'verify'])->name('recovery.verify');

            // WebAuthn routes
            if (config('two-factor.enabled_methods.webauthn', false) && config('two-factor.webauthn.enabled', false)) {
                Route::prefix('webauthn')
                    ->name('webauthn.')
                    ->group(__DIR__ . '/webauthn.php');
            }
        });
}