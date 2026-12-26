<?php

use Illuminate\Support\Facades\Route;
use WebMonks\Laravel2FA\Http\Controllers\AnalyticsController;

/*
|--------------------------------------------------------------------------
| Analytics Dashboard Routes
|--------------------------------------------------------------------------
|
| These routes handle the analytics dashboard API endpoints and serve
| the Vue.js dashboard interface for Laravel 2FA analytics.
|
*/

// Dashboard view route
Route::get('/', function () {
    return view('two-factor::analytics.dashboard');
})->name('two-factor.analytics.dashboard');

// API Routes for analytics data
Route::prefix('api')->name('api.')->group(function () {

    // Overview and dashboard metrics
    Route::get('/overview', [AnalyticsController::class, 'overview'])
        ->name('overview');

    Route::get('/stats', [AnalyticsController::class, 'stats'])
        ->name('stats');

    // Authentication methods analytics
    Route::get('/methods', [AnalyticsController::class, 'methods'])
        ->name('methods');

    // Geographic distribution
    Route::get('/geographic', [AnalyticsController::class, 'geographic'])
        ->name('geographic');

    // Security monitoring
    Route::get('/security', [AnalyticsController::class, 'security'])
        ->name('security');

    // Real-time activity feed
    Route::get('/realtime', [AnalyticsController::class, 'realtime'])
        ->name('realtime');

    // Provider performance metrics
    Route::get('/providers', [AnalyticsController::class, 'providers'])
        ->name('providers');

    // Export functionality
    Route::post('/export', [AnalyticsController::class, 'export'])
        ->name('export');
});

/**
 * Helper functions for health checks
 */
$checkDatabaseConnection = function (): array
{
    try {
        DB::connection()->getPdo();
        return ['status' => 'healthy', 'message' => 'Database connection successful'];
    } catch (\Exception $e) {
        return ['status' => 'unhealthy', 'message' => 'Database connection failed: ' . $e->getMessage()];
    }
};

$checkCacheConnection = function (): array
{
    try {
        Cache::put('health_check', 'test', 1);
        $value = Cache::get('health_check');
        Cache::forget('health_check');

        return $value === 'test'
            ? ['status' => 'healthy', 'message' => 'Cache connection successful']
            : ['status' => 'unhealthy', 'message' => 'Cache test failed'];
    } catch (\Exception $e) {
        return ['status' => 'unhealthy', 'message' => 'Cache connection failed: ' . $e->getMessage()];
    }
};

$checkWebSocketConnection = function (): array
{
    try {
        // This would check the WebSocket server status
        // For now, we'll assume it's healthy if broadcast driver is configured
        $driver = config('broadcasting.default');
        return $driver !== 'log'
            ? ['status' => 'healthy', 'message' => "WebSocket driver '{$driver}' configured"]
            : ['status' => 'warning', 'message' => 'WebSocket using log driver (development mode)'];
    } catch (\Exception $e) {
        return ['status' => 'unhealthy', 'message' => 'WebSocket check failed: ' . $e->getMessage()];
    }
};

// Health check endpoint
Route::get('/health', function () use ($checkDatabaseConnection, $checkCacheConnection, $checkWebSocketConnection) {
    return response()->json([
        'status' => 'healthy',
        'timestamp' => now()->toISOString(),
        'version' => '1.2.0',
        'services' => [
            'database' => $checkDatabaseConnection(),
            'cache' => $checkCacheConnection(),
            'websocket' => $checkWebSocketConnection(),
        ]
    ]);
})->name('two-factor.analytics.health');
