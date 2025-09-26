<?php

use Illuminate\Support\Facades\Route;
use WebMonks\Laravel2FA\Http\Controllers\Api\V2\TwoFactorController;
use WebMonks\Laravel2FA\Http\Controllers\Api\V2\ApiKeyController;
use WebMonks\Laravel2FA\Http\Controllers\Api\V2\WebhookController;
use WebMonks\Laravel2FA\Http\Controllers\Api\V2\AnalyticsController;
use WebMonks\Laravel2FA\Http\Controllers\Api\V2\WebAuthnController;
use WebMonks\Laravel2FA\Http\Controllers\Api\V2\TenantController;
use WebMonks\Laravel2FA\Http\Controllers\Api\V2\UserController;
use WebMonks\Laravel2FA\Http\Controllers\Api\V2\SdkController;
use WebMonks\Laravel2FA\Http\Controllers\Api\V2\DocumentationController;

/*
|--------------------------------------------------------------------------
| WebMonks Laravel 2FA API v2.0 Routes
|--------------------------------------------------------------------------
|
| Enterprise-grade API routes with GraphQL, WebSocket, and comprehensive
| 2FA functionality. All routes are protected by authentication and
| tenant isolation middleware.
|
*/

// Apply global middleware
Route::group([
    'prefix' => 'api/v2',
    'middleware' => [
        'api',
        WebMonks\Laravel2FA\Http\Middleware\ApiAuthentication::class,
        WebMonks\Laravel2FA\Http\Middleware\RateLimitMiddleware::class,
        'tenant.isolation',
    ],
], function () {

    /*
    |--------------------------------------------------------------------------
    | Two-Factor Authentication Routes
    |--------------------------------------------------------------------------
    */
    Route::prefix('two-factor')->name('two-factor.')->group(function () {
        Route::get('/', [TwoFactorController::class, 'index'])->name('status');
        Route::post('/', [TwoFactorController::class, 'store'])->name('enable');
        Route::post('/verify', [TwoFactorController::class, 'verify'])->name('verify');
        Route::delete('/', [TwoFactorController::class, 'destroy'])->name('disable');
        Route::post('/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('recovery-codes');

        // Method-specific routes
        Route::prefix('methods')->name('methods.')->group(function () {
            Route::get('/', [TwoFactorController::class, 'availableMethods'])->name('available');
            Route::post('/email/send', [TwoFactorController::class, 'sendEmailCode'])->name('email.send');
            Route::post('/sms/send', [TwoFactorController::class, 'sendSmsCode'])->name('sms.send');
            Route::post('/voice/call', [TwoFactorController::class, 'initiateVoiceCall'])->name('voice.call');
            Route::post('/whatsapp/send', [TwoFactorController::class, 'sendWhatsAppCode'])->name('whatsapp.send');
            Route::post('/push/send', [TwoFactorController::class, 'sendPushNotification'])->name('push.send');
        });

        // TOTP specific routes
        Route::prefix('totp')->name('totp.')->group(function () {
            Route::get('/qr-code', [TwoFactorController::class, 'qrCode'])->name('qr-code');
            Route::get('/secret', [TwoFactorController::class, 'secret'])->name('secret');
            Route::post('/verify-setup', [TwoFactorController::class, 'verifyTotpSetup'])->name('verify-setup');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | WebAuthn Routes
    |--------------------------------------------------------------------------
    */
    Route::prefix('webauthn')->name('webauthn.')->group(function () {
        Route::get('/credentials', [WebAuthnController::class, 'index'])->name('credentials.index');
        Route::post('/register/begin', [WebAuthnController::class, 'beginRegistration'])->name('register.begin');
        Route::post('/register/complete', [WebAuthnController::class, 'completeRegistration'])->name('register.complete');
        Route::post('/authenticate/begin', [WebAuthnController::class, 'beginAuthentication'])->name('authenticate.begin');
        Route::post('/authenticate/complete', [WebAuthnController::class, 'completeAuthentication'])->name('authenticate.complete');
        Route::delete('/credentials/{credentialId}', [WebAuthnController::class, 'deleteCredential'])->name('credentials.delete');
        Route::patch('/credentials/{credentialId}', [WebAuthnController::class, 'updateCredential'])->name('credentials.update');
    });

    /*
    |--------------------------------------------------------------------------
    | API Key Management Routes
    |--------------------------------------------------------------------------
    */
    Route::prefix('api-keys')->name('api-keys.')->group(function () {
        Route::get('/', [ApiKeyController::class, 'index'])->name('index');
        Route::post('/', [ApiKeyController::class, 'store'])->name('store');
        Route::get('/{id}', [ApiKeyController::class, 'show'])->name('show');
        Route::patch('/{id}', [ApiKeyController::class, 'update'])->name('update');
        Route::post('/{id}/rotate', [ApiKeyController::class, 'rotate'])->name('rotate');
        Route::delete('/{id}', [ApiKeyController::class, 'destroy'])->name('destroy');

        // API key usage and analytics
        Route::get('/{id}/usage', [ApiKeyController::class, 'usage'])->name('usage');
        Route::get('/{id}/analytics', [ApiKeyController::class, 'analytics'])->name('analytics');
    });

    /*
    |--------------------------------------------------------------------------
    | Webhook Management Routes
    |--------------------------------------------------------------------------
    */
    Route::prefix('webhooks')->name('webhooks.')->group(function () {
        Route::get('/', [WebhookController::class, 'index'])->name('index');
        Route::post('/', [WebhookController::class, 'store'])->name('store');
        Route::get('/{id}', [WebhookController::class, 'show'])->name('show');
        Route::patch('/{id}', [WebhookController::class, 'update'])->name('update');
        Route::post('/{id}/test', [WebhookController::class, 'test'])->name('test');
        Route::get('/{id}/events', [WebhookController::class, 'events'])->name('events');
        Route::delete('/{id}', [WebhookController::class, 'destroy'])->name('destroy');

        // Webhook event management
        Route::prefix('events')->name('events.')->group(function () {
            Route::get('/{eventId}', [WebhookController::class, 'showEvent'])->name('show');
            Route::post('/{eventId}/retry', [WebhookController::class, 'retryEvent'])->name('retry');
        });

        // Available event types
        Route::get('/event-types', [WebhookController::class, 'eventTypes'])->name('event-types');
    });

    /*
    |--------------------------------------------------------------------------
    | Analytics & Monitoring Routes
    |--------------------------------------------------------------------------
    */
    Route::prefix('analytics')->name('analytics.')->group(function () {
        Route::get('/overview', [AnalyticsController::class, 'overview'])->name('overview');
        Route::get('/two-factor-metrics', [AnalyticsController::class, 'twoFactorMetrics'])->name('two-factor-metrics');
        Route::get('/authentication-rates', [AnalyticsController::class, 'authenticationRates'])->name('authentication-rates');
        Route::get('/method-adoption', [AnalyticsController::class, 'methodAdoption'])->name('method-adoption');
        Route::get('/api-usage', [AnalyticsController::class, 'apiUsage'])->name('api-usage');
        Route::get('/security-events', [AnalyticsController::class, 'securityEvents'])->name('security-events');
        Route::get('/performance', [AnalyticsController::class, 'performance'])->name('performance');
        Route::get('/realtime', [AnalyticsController::class, 'realtime'])->name('realtime');
        Route::post('/export', [AnalyticsController::class, 'export'])->name('export');
        Route::get('/download/{file}', [AnalyticsController::class, 'download'])->name('download');

        // Custom reports
        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/', [AnalyticsController::class, 'listReports'])->name('index');
            Route::post('/', [AnalyticsController::class, 'createReport'])->name('create');
            Route::get('/{id}', [AnalyticsController::class, 'getReport'])->name('show');
            Route::delete('/{id}', [AnalyticsController::class, 'deleteReport'])->name('delete');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Tenant Management Routes
    |--------------------------------------------------------------------------
    */
    Route::prefix('tenants')->name('tenants.')->group(function () {
        Route::get('/current', [TenantController::class, 'current'])->name('current');
        Route::patch('/current', [TenantController::class, 'updateCurrent'])->name('update-current');
        Route::get('/current/usage', [TenantController::class, 'usage'])->name('usage');
        Route::get('/current/limits', [TenantController::class, 'limits'])->name('limits');

        // Admin-only tenant management
        Route::middleware(['role:super-admin'])->group(function () {
            Route::get('/', [TenantController::class, 'index'])->name('index');
            Route::post('/', [TenantController::class, 'store'])->name('store');
            Route::get('/{id}', [TenantController::class, 'show'])->name('show');
            Route::patch('/{id}', [TenantController::class, 'update'])->name('update');
            Route::delete('/{id}', [TenantController::class, 'destroy'])->name('destroy');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | User Management Routes
    |--------------------------------------------------------------------------
    */
    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/me', [UserController::class, 'me'])->name('me');
        Route::patch('/me', [UserController::class, 'updateMe'])->name('update-me');
        Route::get('/me/activity', [UserController::class, 'myActivity'])->name('my-activity');
        Route::get('/me/sessions', [UserController::class, 'mySessions'])->name('my-sessions');

        // Admin-only user management
        Route::middleware(['role:admin,user-manager'])->group(function () {
            Route::get('/', [UserController::class, 'index'])->name('index');
            Route::get('/{id}', [UserController::class, 'show'])->name('show');
            Route::patch('/{id}', [UserController::class, 'update'])->name('update');
            Route::post('/{id}/disable-2fa', [UserController::class, 'disableTwoFactor'])->name('disable-2fa');
            Route::get('/{id}/activity', [UserController::class, 'activity'])->name('activity');
            Route::get('/{id}/sessions', [UserController::class, 'sessions'])->name('sessions');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | System & Health Check Routes
    |--------------------------------------------------------------------------
    */
    Route::prefix('system')->name('system.')->group(function () {
        Route::get('/health', [SystemController::class, 'health'])->name('health');
        Route::get('/status', [SystemController::class, 'status'])->name('status');
        Route::get('/version', [SystemController::class, 'version'])->name('version');
        Route::get('/features', [SystemController::class, 'features'])->name('features');

        // Admin-only system routes
        Route::middleware(['role:admin'])->group(function () {
            Route::get('/metrics', [SystemController::class, 'metrics'])->name('metrics');
            Route::get('/config', [SystemController::class, 'config'])->name('config');
            Route::post('/cache/clear', [SystemController::class, 'clearCache'])->name('cache.clear');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | SDK & Documentation Routes
    |--------------------------------------------------------------------------
    */
    Route::prefix('sdk')->name('sdk.')->group(function () {
        Route::get('/{language}', [SdkController::class, 'download'])
            ->where('language', 'javascript|typescript|php|python|ruby|go')
            ->name('download');

        Route::get('/{language}/examples', [SdkController::class, 'examples'])
            ->where('language', 'javascript|typescript|php|python|ruby|go')
            ->name('examples');
    });

    // API Documentation routes
    Route::prefix('docs')->name('docs.')->group(function () {
        Route::get('/', [DocumentationController::class, 'index'])->name('index');
        Route::get('/openapi.json', [DocumentationController::class, 'openApiSpec'])->name('openapi');
        Route::get('/postman.json', [DocumentationController::class, 'postmanCollection'])->name('postman');
        Route::get('/graphql-schema.json', [DocumentationController::class, 'graphqlSchema'])->name('graphql-schema');
        Route::get('/interactive', [DocumentationController::class, 'interactive'])->name('interactive');
    });

    /*
    |--------------------------------------------------------------------------
    | Real-time Event Streaming Routes
    |--------------------------------------------------------------------------
    */
    Route::prefix('events')->name('events.')->group(function () {
        // Server-Sent Events endpoint
        Route::get('/stream', [EventController::class, 'stream'])->name('stream');

        // WebSocket authentication endpoint
        Route::post('/websocket/auth', [EventController::class, 'websocketAuth'])->name('websocket.auth');
    });

});

/*
|--------------------------------------------------------------------------
| Public API Routes (No Authentication Required)
|--------------------------------------------------------------------------
*/
Route::group([
    'prefix' => 'api/v2/public',
    'middleware' => [
        'api',
        WebMonks\Laravel2FA\Http\Middleware\RateLimitMiddleware::class . ':public',
    ],
], function () {

    // System status (public)
    Route::get('/status', [SystemController::class, 'publicStatus'])->name('public.status');
    Route::get('/health', [SystemController::class, 'publicHealth'])->name('public.health');

    // Available 2FA methods (public)
    Route::get('/two-factor/methods', [TwoFactorController::class, 'publicMethods'])->name('public.methods');

    // API documentation (public)
    Route::get('/docs', [DocumentationController::class, 'publicDocs'])->name('public.docs');
    Route::get('/openapi.json', [DocumentationController::class, 'openApiSpec'])->name('public.openapi');

});

/*
|--------------------------------------------------------------------------
| GraphQL Endpoint
|--------------------------------------------------------------------------
*/
Route::group([
    'prefix' => 'graphql',
    'middleware' => [
        'api',
        WebMonks\Laravel2FA\Http\Middleware\ApiAuthentication::class,
        WebMonks\Laravel2FA\Http\Middleware\RateLimitMiddleware::class . ':graphql',
        'tenant.isolation',
    ],
], function () {

    // Main GraphQL endpoint
    Route::match(['GET', 'POST'], '/', [\Rebing\GraphQL\GraphQLController::class, 'query'])
        ->name('graphql');

    // GraphQL schema introspection
    Route::get('/schema', [\Rebing\GraphQL\GraphQLController::class, 'schema'])
        ->name('graphql.schema');

    // GraphQL Playground (development only)
    if (app()->environment('local', 'development')) {
        Route::get('/playground', [DocumentationController::class, 'graphqlPlayground'])
            ->name('graphql.playground');
    }

});

/*
|--------------------------------------------------------------------------
| WebSocket Broadcasting Routes
|--------------------------------------------------------------------------
*/
Route::group([
    'prefix' => 'broadcasting',
    'middleware' => [
        'api',
        WebMonks\Laravel2FA\Http\Middleware\ApiAuthentication::class,
    ],
], function () {

    // Pusher/WebSocket authentication
    Route::match(['GET', 'POST'], '/auth', function () {
        return Broadcast::auth(request());
    })->name('broadcasting.auth');

    // WebSocket health check
    Route::get('/health', [BroadcastingController::class, 'health'])
        ->name('broadcasting.health');

});