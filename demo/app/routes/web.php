<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\EnterpriseAdminController;
use App\Http\Controllers\SalesPresentationController;
use App\Http\Controllers\MobileDemoController;

/*
|--------------------------------------------------------------------------
| Laravel 2FA Enterprise Demo Routes
|--------------------------------------------------------------------------
|
| Here are the demo routes for the Laravel 2FA Enterprise sales demonstration
| environment. These routes showcase all enterprise features with interactive
| demonstrations designed to impress prospects and close deals.
|
*/

// Main Demo Landing Page
Route::get('/', [DemoController::class, 'index'])->name('demo.index');

// Demo Feature Showcases
Route::prefix('demo')->name('demo.')->group(function () {
    Route::get('/webauthn', [DemoController::class, 'webauthn'])->name('webauthn');
    Route::get('/biometric', [DemoController::class, 'biometric'])->name('biometric');
    Route::get('/multi-tenant', [DemoController::class, 'multiTenant'])->name('multi-tenant');
    Route::get('/analytics', [DemoController::class, 'analytics'])->name('analytics');
    Route::get('/performance', [DemoController::class, 'performance'])->name('performance');
    Route::get('/security', [DemoController::class, 'security'])->name('security');

    // ROI Calculator
    Route::match(['GET', 'POST'], '/roi-calculator', [DemoController::class, 'roiCalculator'])->name('roi-calculator');
});

// Enterprise Admin Dashboard
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [EnterpriseAdminController::class, 'dashboard'])->name('dashboard');

    // Multi-tenant Management
    Route::get('/tenants', [EnterpriseAdminController::class, 'tenants'])->name('tenants.index');
    Route::get('/tenants/{tenant}', [EnterpriseAdminController::class, 'tenantShow'])->name('tenants.show');

    // User Management
    Route::get('/users', [EnterpriseAdminController::class, 'users'])->name('users.index');

    // Security Monitoring
    Route::get('/security', [EnterpriseAdminController::class, 'security'])->name('security.index');

    // Analytics & Reporting
    Route::get('/analytics', [EnterpriseAdminController::class, 'analytics'])->name('analytics.index');

    // Compliance
    Route::get('/compliance', [EnterpriseAdminController::class, 'compliance'])->name('compliance.index');
    Route::post('/compliance/report', [EnterpriseAdminController::class, 'generateComplianceReport'])->name('compliance.report');
    Route::get('/compliance/download/{id}', [EnterpriseAdminController::class, 'downloadComplianceReport'])->name('compliance.download');

    // System Settings
    Route::get('/settings', [EnterpriseAdminController::class, 'settings'])->name('settings.index');
});

// Sales Presentations
Route::prefix('sales')->name('sales.')->group(function () {
    Route::get('/', [SalesPresentationController::class, 'index'])->name('index');

    // Individual Presentations
    Route::get('/executive-overview', [SalesPresentationController::class, 'executiveOverview'])->name('executive-overview');
    Route::get('/technical-deep-dive', [SalesPresentationController::class, 'technicalDeepDive'])->name('technical-deep-dive');
    Route::get('/security-compliance', [SalesPresentationController::class, 'securityCompliance'])->name('security-compliance');
    Route::get('/competitive-analysis', [SalesPresentationController::class, 'competitiveAnalysis'])->name('competitive-analysis');

    // Supporting Materials
    Route::get('/roi-calculator', [SalesPresentationController::class, 'roiCalculator'])->name('roi-calculator');
    Route::get('/testimonials', [SalesPresentationController::class, 'testimonials'])->name('testimonials');
    Route::get('/next-steps', [SalesPresentationController::class, 'nextSteps'])->name('next-steps');

    // Downloads and Actions
    Route::get('/download/{type}', [SalesPresentationController::class, 'downloadReport'])->name('download-report');
    Route::post('/schedule-demo', [SalesPresentationController::class, 'scheduleDemo'])->name('schedule-demo');
});

// Mobile Demonstrations
Route::prefix('mobile')->name('mobile.')->group(function () {
    Route::get('/', [MobileDemoController::class, 'index'])->name('index');

    // Platform-specific demos
    Route::get('/web', [MobileDemoController::class, 'web'])->name('web');
    Route::get('/ios', [MobileDemoController::class, 'ios'])->name('ios');
    Route::get('/android', [MobileDemoController::class, 'android'])->name('android');
    Route::get('/cross-platform', [MobileDemoController::class, 'crossPlatform'])->name('cross-platform');

    // Hardware Integration
    Route::get('/hardware-keys', [MobileDemoController::class, 'hardwareKeys'])->name('hardware-keys');
    Route::get('/performance', [MobileDemoController::class, 'performance'])->name('performance');

    // App Downloads
    Route::get('/download/{platform}', [MobileDemoController::class, 'downloadApp'])->name('download-app');
    Route::get('/qr-code/{platform}', [MobileDemoController::class, 'qrCode'])->name('qr-code');
});

// API Routes for Demo Interactions
Route::prefix('api/demo')->name('api.demo.')->group(function () {
    // WebAuthn Demo APIs
    Route::post('/webauthn/register-begin', function () {
        return response()->json([
            'status' => 'success',
            'publicKey' => [
                'challenge' => base64_encode(random_bytes(32)),
                'rp' => ['name' => 'Laravel 2FA Demo', 'id' => 'localhost'],
                'user' => [
                    'id' => base64_encode('demo-user-123'),
                    'name' => 'demo@example.com',
                    'displayName' => 'Demo User'
                ],
                'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7]],
                'authenticatorSelection' => [
                    'authenticatorAttachment' => 'cross-platform',
                    'userVerification' => 'preferred'
                ],
                'timeout' => 60000
            ]
        ]);
    })->name('webauthn.register.begin');

    Route::post('/webauthn/register-complete', function () {
        return response()->json([
            'status' => 'success',
            'message' => 'Hardware key registered successfully! This is a demo environment.',
            'keyInfo' => [
                'name' => 'Demo Security Key',
                'type' => 'USB Security Key',
                'transports' => ['usb', 'nfc'],
                'registered_at' => now()->toISOString()
            ]
        ]);
    })->name('webauthn.register.complete');

    Route::post('/webauthn/authenticate-begin', function () {
        return response()->json([
            'status' => 'success',
            'publicKey' => [
                'challenge' => base64_encode(random_bytes(32)),
                'timeout' => 60000,
                'rpId' => 'localhost',
                'allowCredentials' => [
                    [
                        'type' => 'public-key',
                        'id' => base64_encode(random_bytes(64)),
                        'transports' => ['usb', 'nfc']
                    ]
                ],
                'userVerification' => 'preferred'
            ]
        ]);
    })->name('webauthn.authenticate.begin');

    Route::post('/webauthn/authenticate-complete', function () {
        return response()->json([
            'status' => 'success',
            'message' => 'Authentication successful! This demonstrates the complete WebAuthn flow.',
            'authInfo' => [
                'method' => 'webauthn',
                'device' => 'USB Security Key',
                'timestamp' => now()->toISOString(),
                'location' => 'Demo Environment'
            ]
        ]);
    })->name('webauthn.authenticate.complete');

    // Biometric Demo APIs
    Route::post('/biometric/authenticate', function () {
        $type = request('type', 'fingerprint');

        // Simulate biometric authentication
        sleep(1); // Simulate processing time

        return response()->json([
            'status' => 'success',
            'message' => "Biometric authentication successful! This demonstrates {$type} authentication.",
            'authInfo' => [
                'method' => 'biometric',
                'type' => $type,
                'confidence' => rand(95, 99) . '%',
                'timestamp' => now()->toISOString()
            ]
        ]);
    })->name('biometric.authenticate');

    // Real-time Analytics Data
    Route::get('/analytics/realtime', function () {
        return response()->json([
            'timestamp' => now()->toISOString(),
            'metrics' => [
                'active_users' => rand(25800, 26000),
                'authentications_per_minute' => rand(450, 550),
                'success_rate' => rand(980, 999) / 10,
                'average_response_time' => rand(180, 220) . 'ms'
            ],
            'events' => [
                [
                    'type' => 'authentication',
                    'method' => 'webauthn',
                    'status' => 'success',
                    'timestamp' => now()->subSeconds(5)->toISOString()
                ],
                [
                    'type' => 'authentication',
                    'method' => 'biometric',
                    'status' => 'success',
                    'timestamp' => now()->subSeconds(12)->toISOString()
                ],
                [
                    'type' => 'security_event',
                    'method' => 'blocked_login',
                    'status' => 'blocked',
                    'timestamp' => now()->subSeconds(18)->toISOString()
                ]
            ]
        ]);
    })->name('analytics.realtime');

    // Performance Testing
    Route::post('/performance/test', function () {
        $testType = request('test_type', 'authentication_speed');

        // Simulate performance test
        sleep(2);

        $results = match ($testType) {
            'authentication_speed' => [
                'webauthn' => rand(150, 200) . 'ms',
                'biometric' => rand(100, 150) . 'ms',
                'totp' => rand(120, 180) . 'ms',
                'sms' => rand(2000, 3000) . 'ms'
            ],
            'scalability' => [
                'concurrent_users' => '100,000+',
                'requests_per_second' => '50,000+',
                'cpu_usage' => rand(30, 40) . '%',
                'memory_usage' => rand(20, 30) . '%'
            ],
            'availability' => [
                'uptime' => '99.99%',
                'response_time' => rand(180, 220) . 'ms',
                'error_rate' => '0.01%',
                'sla_compliance' => '100%'
            ],
            default => ['status' => 'Unknown test type']
        };

        return response()->json([
            'status' => 'success',
            'test_type' => $testType,
            'results' => $results,
            'timestamp' => now()->toISOString(),
            'note' => 'This is a demo environment with simulated performance data.'
        ]);
    })->name('performance.test');
});

// Demo Status and Health Check
Route::get('/demo-status', function () {
    return response()->json([
        'status' => 'operational',
        'version' => '1.2.0-demo',
        'environment' => 'demo',
        'features' => [
            'webauthn' => 'enabled',
            'biometric' => 'enabled',
            'multi_tenant' => 'enabled',
            'analytics' => 'enabled',
            'compliance' => 'enabled'
        ],
        'uptime' => '99.99%',
        'last_updated' => now()->toISOString()
    ]);
})->name('demo.status');

// Fallback Route for Demo
Route::fallback(function () {
    return view('demo.404', [
        'message' => 'Page not found in Laravel 2FA Enterprise Demo',
        'suggestions' => [
            ['name' => 'Main Demo', 'url' => route('demo.index')],
            ['name' => 'WebAuthn Demo', 'url' => route('demo.webauthn')],
            ['name' => 'Admin Dashboard', 'url' => route('admin.dashboard')],
            ['name' => 'Sales Presentations', 'url' => route('sales.index')]
        ]
    ]);
});