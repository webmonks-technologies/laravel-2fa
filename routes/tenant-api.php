<?php

use Illuminate\Support\Facades\Route;
use WebMonks\Laravel2FA\MultiTenant\Http\Controllers\Api\TenantApiController;
use WebMonks\Laravel2FA\MultiTenant\Http\Controllers\Api\TenantUsageApiController;
use WebMonks\Laravel2FA\MultiTenant\Http\Controllers\Api\TenantLimitsApiController;

/*
|--------------------------------------------------------------------------
| Tenant API Routes
|--------------------------------------------------------------------------
|
| These routes provide API access to tenant information and management.
| All routes are automatically scoped to the current tenant context.
|
*/

// Tenant Information
Route::get('/', [TenantApiController::class, 'show'])->name('show');
Route::put('/', [TenantApiController::class, 'update'])->name('update');

// Usage Statistics
Route::prefix('usage')->name('usage.')->group(function () {
    Route::get('/', [TenantUsageApiController::class, 'current'])->name('current');
    Route::get('/history', [TenantUsageApiController::class, 'history'])->name('history');
    Route::get('/trends/{days?}', [TenantUsageApiController::class, 'trends'])->name('trends');
});

// Limits and Quotas
Route::prefix('limits')->name('limits.')->group(function () {
    Route::get('/', [TenantLimitsApiController::class, 'index'])->name('index');
    Route::get('/check/{resource}', [TenantLimitsApiController::class, 'check'])->name('check');
    Route::get('/approaching', [TenantLimitsApiController::class, 'approaching'])->name('approaching');
});

// Webhooks (Enterprise feature)
Route::middleware('tenant.limits:features')->group(function () {
    Route::apiResource('webhooks', WebhookController::class);
    Route::post('webhooks/{webhook}/test', [WebhookController::class, 'test'])->name('webhooks.test');
});