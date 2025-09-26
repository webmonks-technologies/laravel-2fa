<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use WebMonks\Laravel2FA\Facades\TwoFactor;
use App\Models\DemoMetrics;
use App\Models\DemoScenario;

class DemoController extends Controller
{
    /**
     * Display the main demo dashboard
     */
    public function index()
    {
        $metrics = $this->getDemoMetrics();
        $scenarios = DemoScenario::active()->orderBy('order')->get();

        return view('demo.index', compact('metrics', 'scenarios'));
    }

    /**
     * WebAuthn/FIDO2 demonstration
     */
    public function webauthn()
    {
        $user = Auth::user();
        $registeredKeys = $user ? $user->webAuthnKeys : collect();

        $demoData = [
            'supported_keys' => [
                'YubiKey 5 Series',
                'Google Titan Security Key',
                'Windows Hello',
                'TouchID (macOS)',
                'FaceID (iOS)',
                'Android Biometric'
            ],
            'security_features' => [
                'FIDO2 Compliance',
                'Resident Keys Support',
                'User Verification',
                'Attestation Validation',
                'Anti-Phishing Protection'
            ]
        ];

        $this->trackDemoFeature('webauthn');

        return view('demo.webauthn', compact('registeredKeys', 'demoData'));
    }

    /**
     * Biometric authentication demonstration
     */
    public function biometric()
    {
        $biometricCapabilities = [
            'touchid' => [
                'name' => 'Touch ID',
                'platform' => 'macOS, iOS',
                'description' => 'Fingerprint authentication',
                'security_level' => 'High',
                'supported' => $this->detectBiometricSupport('touchid')
            ],
            'faceid' => [
                'name' => 'Face ID',
                'platform' => 'iOS, iPadOS',
                'description' => 'Facial recognition authentication',
                'security_level' => 'Very High',
                'supported' => $this->detectBiometricSupport('faceid')
            ],
            'windows_hello' => [
                'name' => 'Windows Hello',
                'platform' => 'Windows 10/11',
                'description' => 'Fingerprint, face, or PIN',
                'security_level' => 'High',
                'supported' => $this->detectBiometricSupport('windows_hello')
            ],
            'android_biometric' => [
                'name' => 'Android Biometric',
                'platform' => 'Android 6+',
                'description' => 'Fingerprint, face, voice',
                'security_level' => 'High',
                'supported' => $this->detectBiometricSupport('android_biometric')
            ]
        ];

        $this->trackDemoFeature('biometric');

        return view('demo.biometric', compact('biometricCapabilities'));
    }

    /**
     * Multi-tenant administration demonstration
     */
    public function multiTenant()
    {
        $tenants = [
            [
                'id' => 1,
                'name' => 'Acme Corporation',
                'domain' => 'acme.demo.local',
                'users' => 15420,
                'active_sessions' => 3240,
                'security_events' => 42,
                'compliance_score' => 98.5,
                'status' => 'active'
            ],
            [
                'id' => 2,
                'name' => 'TechStart Inc',
                'domain' => 'techstart.demo.local',
                'users' => 890,
                'active_sessions' => 156,
                'security_events' => 5,
                'compliance_score' => 96.2,
                'status' => 'active'
            ],
            [
                'id' => 3,
                'name' => 'Global Finance Ltd',
                'domain' => 'globalfinance.demo.local',
                'users' => 8750,
                'active_sessions' => 2100,
                'security_events' => 28,
                'compliance_score' => 99.1,
                'status' => 'active'
            ]
        ];

        $this->trackDemoFeature('multi_tenant');

        return view('demo.multi-tenant', compact('tenants'));
    }

    /**
     * Real-time analytics dashboard
     */
    public function analytics()
    {
        $realTimeData = [
            'total_authentications' => [
                'current' => 847293,
                'daily_change' => '+12.5%',
                'trend' => 'up'
            ],
            'security_events' => [
                'current' => 145,
                'daily_change' => '-8.2%',
                'trend' => 'down'
            ],
            'active_users' => [
                'current' => 25847,
                'daily_change' => '+5.7%',
                'trend' => 'up'
            ],
            'threat_level' => [
                'current' => 'Low',
                'score' => 85,
                'trend' => 'stable'
            ]
        ];

        $chartData = [
            'authentication_methods' => [
                'labels' => ['WebAuthn', 'TOTP', 'SMS', 'Email', 'Push'],
                'data' => [45, 25, 15, 10, 5]
            ],
            'security_events' => [
                'labels' => array_map(fn($i) => now()->subDays($i)->format('M d'), range(6, 0)),
                'data' => [12, 8, 15, 6, 22, 18, 10]
            ],
            'geographic_usage' => [
                'North America' => 45,
                'Europe' => 32,
                'Asia Pacific' => 18,
                'Others' => 5
            ]
        ];

        $this->trackDemoFeature('analytics');

        return view('demo.analytics', compact('realTimeData', 'chartData'));
    }

    /**
     * Performance benchmarking demonstration
     */
    public function performance()
    {
        $benchmarks = [
            'authentication_speed' => [
                'webauthn' => ['avg' => 180, 'p95' => 250, 'p99' => 400],
                'totp' => ['avg' => 120, 'p95' => 180, 'p99' => 300],
                'sms' => ['avg' => 2500, 'p95' => 4000, 'p99' => 8000],
                'email' => ['avg' => 1200, 'p95' => 2000, 'p99' => 3500]
            ],
            'scalability' => [
                'concurrent_users' => 100000,
                'requests_per_second' => 50000,
                'database_connections' => 500,
                'memory_usage' => '2.5GB',
                'cpu_utilization' => '35%'
            ],
            'availability' => [
                'uptime' => 99.99,
                'mttr' => '< 2 minutes',
                'mtbf' => '720 hours',
                'sla_compliance' => 99.95
            ]
        ];

        $comparison = [
            'Laravel 2FA' => [
                'authentication_speed' => 180,
                'setup_time' => '30 seconds',
                'enterprise_features' => 15,
                'compliance_standards' => 8,
                'cost_per_user_month' => 0.50
            ],
            'Auth0' => [
                'authentication_speed' => 220,
                'setup_time' => '2-4 hours',
                'enterprise_features' => 12,
                'compliance_standards' => 6,
                'cost_per_user_month' => 4.50
            ],
            'Okta' => [
                'authentication_speed' => 280,
                'setup_time' => '4-8 hours',
                'enterprise_features' => 14,
                'compliance_standards' => 7,
                'cost_per_user_month' => 6.00
            ]
        ];

        $this->trackDemoFeature('performance');

        return view('demo.performance', compact('benchmarks', 'comparison'));
    }

    /**
     * Mobile and cross-platform demonstration
     */
    public function mobile()
    {
        $mobileFeatures = [
            'responsive_web' => [
                'name' => 'Responsive Web Interface',
                'description' => 'Optimized mobile web experience',
                'features' => ['Touch-friendly UI', 'Offline support', 'PWA capabilities'],
                'demo_url' => route('demo.mobile.web')
            ],
            'native_ios' => [
                'name' => 'Native iOS Application',
                'description' => 'Swift-based iOS implementation',
                'features' => ['TouchID/FaceID', 'Keychain integration', 'Push notifications'],
                'demo_url' => route('demo.mobile.ios')
            ],
            'native_android' => [
                'name' => 'Native Android Application',
                'description' => 'Kotlin-based Android implementation',
                'features' => ['Biometric auth', 'Hardware security', 'Firebase integration'],
                'demo_url' => route('demo.mobile.android')
            ],
            'cross_platform' => [
                'name' => 'Cross-Platform Solutions',
                'description' => 'React Native and Flutter implementations',
                'features' => ['Code sharing', 'Native performance', 'Unified UX'],
                'demo_url' => route('demo.mobile.cross-platform')
            ]
        ];

        $this->trackDemoFeature('mobile');

        return view('demo.mobile', compact('mobileFeatures'));
    }

    /**
     * Security features demonstration
     */
    public function security()
    {
        $securityFeatures = [
            'encryption' => [
                'at_rest' => 'AES-256 encryption for all stored data',
                'in_transit' => 'TLS 1.3 for all communications',
                'key_management' => 'Hardware Security Module (HSM) support'
            ],
            'compliance' => [
                'soc2' => ['status' => 'Certified', 'last_audit' => '2024-08-15'],
                'hipaa' => ['status' => 'Compliant', 'last_review' => '2024-09-01'],
                'gdpr' => ['status' => 'Compliant', 'privacy_controls' => 'Enabled'],
                'fedramp' => ['status' => 'In Progress', 'expected' => '2024-12-01']
            ],
            'threat_protection' => [
                'ddos_protection' => 'Advanced rate limiting and traffic analysis',
                'brute_force' => 'Intelligent account lockout and monitoring',
                'phishing' => 'WebAuthn anti-phishing guarantees',
                'session_hijacking' => 'Secure session management and validation'
            ]
        ];

        $auditLog = [
            ['timestamp' => now()->subMinutes(2), 'event' => 'WebAuthn Authentication', 'user' => 'demo@acme.com', 'status' => 'Success', 'ip' => '192.168.1.100'],
            ['timestamp' => now()->subMinutes(5), 'event' => 'TOTP Verification', 'user' => 'admin@techstart.com', 'status' => 'Success', 'ip' => '10.0.0.50'],
            ['timestamp' => now()->subMinutes(8), 'event' => 'Failed Login Attempt', 'user' => 'unknown@malicious.com', 'status' => 'Blocked', 'ip' => '203.0.113.1'],
            ['timestamp' => now()->subMinutes(12), 'event' => 'SMS OTP Sent', 'user' => 'user@globalfinance.com', 'status' => 'Success', 'ip' => '172.16.0.25']
        ];

        $this->trackDemoFeature('security');

        return view('demo.security', compact('securityFeatures', 'auditLog'));
    }

    /**
     * ROI Calculator
     */
    public function roiCalculator(Request $request)
    {
        if ($request->isMethod('post')) {
            $inputs = $request->validate([
                'current_users' => 'required|integer|min:1',
                'expected_growth' => 'required|numeric|min:0|max:500',
                'current_solution_cost' => 'required|numeric|min:0',
                'security_incidents_year' => 'required|integer|min:0',
                'average_incident_cost' => 'required|numeric|min:0',
                'implementation_hours' => 'required|integer|min:1'
            ]);

            $calculations = $this->calculateROI($inputs);

            return view('demo.roi-results', compact('inputs', 'calculations'));
        }

        $this->trackDemoFeature('roi_calculator');

        return view('demo.roi-calculator');
    }

    /**
     * Track demo feature usage
     */
    private function trackDemoFeature(string $feature): void
    {
        DemoMetrics::create([
            'feature' => $feature,
            'session_id' => session()->getId(),
            'user_agent' => request()->header('User-Agent'),
            'ip_address' => request()->ip(),
            'timestamp' => now()
        ]);
    }

    /**
     * Get demo metrics
     */
    private function getDemoMetrics(): array
    {
        return [
            'total_sessions' => DemoMetrics::distinct('session_id')->count(),
            'popular_features' => DemoMetrics::select('feature', DB::raw('count(*) as views'))
                ->groupBy('feature')
                ->orderByDesc('views')
                ->limit(5)
                ->get(),
            'recent_activity' => DemoMetrics::latest()
                ->limit(10)
                ->get()
        ];
    }

    /**
     * Detect biometric support (simplified for demo)
     */
    private function detectBiometricSupport(string $type): bool
    {
        $userAgent = request()->header('User-Agent', '');

        return match($type) {
            'touchid' => str_contains($userAgent, 'Macintosh') || str_contains($userAgent, 'iPhone'),
            'faceid' => str_contains($userAgent, 'iPhone') || str_contains($userAgent, 'iPad'),
            'windows_hello' => str_contains($userAgent, 'Windows NT'),
            'android_biometric' => str_contains($userAgent, 'Android'),
            default => false
        };
    }

    /**
     * Calculate ROI based on inputs
     */
    private function calculateROI(array $inputs): array
    {
        $currentUsers = $inputs['current_users'];
        $growthRate = $inputs['expected_growth'] / 100;
        $currentCost = $inputs['current_solution_cost'];
        $securityIncidents = $inputs['security_incidents_year'];
        $incidentCost = $inputs['average_incident_cost'];
        $implementationHours = $inputs['implementation_hours'];

        // Laravel 2FA costs (simplified)
        $laravel2faCostPerUser = 0.50; // Monthly
        $implementationCost = $implementationHours * 150; // $150/hour

        // 3-year projection
        $years = 3;
        $projectedUsers = $currentUsers * (1 + $growthRate) ** $years;

        // Current solution 3-year cost
        $currentSolution3Year = $currentCost * 12 * $years;
        $currentSecurityCosts = $securityIncidents * $incidentCost * $years;

        // Laravel 2FA 3-year cost
        $laravel2fa3Year = ($projectedUsers * $laravel2faCostPerUser * 12 * $years) + $implementationCost;
        $reducedSecurityCosts = ($securityIncidents * 0.3) * $incidentCost * $years; // 70% reduction

        // Savings calculation
        $totalCurrentCost = $currentSolution3Year + $currentSecurityCosts;
        $totalLaravel2faCost = $laravel2fa3Year + $reducedSecurityCosts;
        $totalSavings = $totalCurrentCost - $totalLaravel2faCost;
        $roiPercentage = ($totalSavings / $totalLaravel2faCost) * 100;

        return [
            'current_solution_3year' => $currentSolution3Year,
            'current_security_costs' => $currentSecurityCosts,
            'total_current_cost' => $totalCurrentCost,
            'laravel_2fa_3year' => $laravel2fa3Year,
            'reduced_security_costs' => $reducedSecurityCosts,
            'total_laravel_2fa_cost' => $totalLaravel2faCost,
            'total_savings' => $totalSavings,
            'roi_percentage' => $roiPercentage,
            'payback_months' => $implementationCost / (($totalSavings / $years) / 12),
            'projected_users' => $projectedUsers
        ];
    }
}