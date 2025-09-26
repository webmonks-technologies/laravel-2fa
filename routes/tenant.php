<?php

use Illuminate\Support\Facades\Route;
use WebMonks\Laravel2FA\MultiTenant\Http\Controllers\TenantDashboardController;
use WebMonks\Laravel2FA\MultiTenant\Http\Controllers\TenantSettingsController;
use WebMonks\Laravel2FA\MultiTenant\Http\Controllers\TenantUpgradeController;
use WebMonks\Laravel2FA\MultiTenant\Http\Controllers\TenantUsageController;

/*
|--------------------------------------------------------------------------
| Tenant Web Routes
|--------------------------------------------------------------------------
|
| These routes are loaded for tenant management and dashboard functionality.
| They are automatically registered when multi-tenant is enabled.
|
*/

// Tenant Dashboard
Route::get('/', [TenantDashboardController::class, 'index'])->name('dashboard');
Route::get('/overview', [TenantDashboardController::class, 'overview'])->name('overview');

// Tenant Settings
Route::prefix('settings')->name('settings.')->group(function () {
    Route::get('/', [TenantSettingsController::class, 'index'])->name('index');
    Route::put('/', [TenantSettingsController::class, 'update'])->name('update');
    Route::get('/limits', [TenantSettingsController::class, 'limits'])->name('limits');
    Route::get('/features', [TenantSettingsController::class, 'features'])->name('features');
});

// Usage and Billing
Route::prefix('usage')->name('usage.')->group(function () {
    Route::get('/', [TenantUsageController::class, 'index'])->name('index');
    Route::get('/analytics', [TenantUsageController::class, 'analytics'])->name('analytics');
    Route::get('/history', [TenantUsageController::class, 'history'])->name('history');
});

// Upgrade and Billing
Route::prefix('upgrade')->name('upgrade.')->group(function () {
    Route::get('/', [TenantUpgradeController::class, 'index'])->name('index');
    Route::post('/plan', [TenantUpgradeController::class, 'changePlan'])->name('plan');
    Route::get('/billing', [TenantUpgradeController::class, 'billing'])->name('billing');
});