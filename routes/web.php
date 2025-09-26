<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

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
            Route::get('/challenge', function () {
                return view('two-factor::challenge');
            })->name('challenge');

            Route::post('/verify', function () {
                // This would be handled by a controller
                return redirect()->intended();
            })->name('verify');

            // Two-factor setup routes
            Route::get('/setup', function () {
                return view('two-factor::setup');
            })->name('setup');

            Route::post('/enable', function () {
                // This would be handled by a controller
                return redirect()->route('two-factor.setup');
            })->name('enable');

            Route::post('/disable', function () {
                // This would be handled by a controller
                return redirect()->route('two-factor.setup');
            })->name('disable');

            // Recovery routes
            Route::get('/recovery', function () {
                return view('two-factor::recovery');
            })->name('recovery');

            Route::post('/recovery/verify', function () {
                // This would be handled by a controller
                return redirect()->intended();
            })->name('recovery.verify');

            // TOTP routes
            Route::post('/totp/qr-code', function () {
                // This would be handled by a controller
                return response()->json(['qr_code_url' => '']);
            })->name('totp.qr-code');

            Route::post('/totp/confirm', function () {
                // This would be handled by a controller
                return response()->json(['success' => true]);
            })->name('totp.confirm');

            // Recovery codes routes
            Route::post('/recovery-codes/generate', function () {
                // This would be handled by a controller
                return response()->json(['codes' => []]);
            })->name('recovery-codes.generate');

            // Trusted devices routes
            Route::get('/devices', function () {
                return view('two-factor::devices');
            })->name('devices');

            Route::post('/devices/trust', function () {
                // This would be handled by a controller
                return response()->json(['success' => true]);
            })->name('devices.trust');

            Route::delete('/devices/{fingerprint}', function ($fingerprint) {
                // This would be handled by a controller
                return response()->json(['success' => true]);
            })->name('devices.remove');

            // WebAuthn routes
            if (config('two-factor.enabled_methods.webauthn', false) && config('two-factor.webauthn.enabled', false)) {
                Route::prefix('webauthn')
                    ->name('webauthn.')
                    ->group(__DIR__ . '/webauthn.php');
            }
        });
}