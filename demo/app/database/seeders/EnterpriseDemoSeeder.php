<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\DemoTenant;
use App\Models\DemoUser;
use App\Models\DemoSecurityEvent;
use App\Models\DemoWebAuthnKey;
use App\Models\DemoAnalytics;
use App\Models\DemoScenario;

class EnterpriseDemoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->command->info('Seeding Laravel 2FA Enterprise Demo Data...');

        // Create Demo Tenants
        $this->createDemoTenants();

        // Create Demo Users
        $this->createDemoUsers();

        // Create WebAuthn Keys
        $this->createWebAuthnKeys();

        // Create Security Events
        $this->createSecurityEvents();

        // Create Analytics Data
        $this->createAnalyticsData();

        // Create Demo Scenarios
        $this->createDemoScenarios();

        $this->command->info('Laravel 2FA Enterprise Demo Data seeded successfully!');
    }

    /**
     * Create demo tenant organizations
     */
    private function createDemoTenants(): void
    {
        $tenants = [
            [
                'name' => 'Acme Corporation',
                'domain' => 'acme.demo.local',
                'tier' => 'enterprise',
                'status' => 'active',
                'settings' => [
                    'features' => ['webauthn', 'biometric', 'sso', 'analytics', 'compliance'],
                    'security_level' => 'high',
                    'compliance_standards' => ['soc2', 'hipaa', 'gdpr'],
                    'max_users' => 50000,
                    'custom_branding' => true
                ]
            ],
            [
                'name' => 'TechStart Inc',
                'domain' => 'techstart.demo.local',
                'tier' => 'professional',
                'status' => 'active',
                'settings' => [
                    'features' => ['webauthn', 'totp', 'sms', 'analytics'],
                    'security_level' => 'medium',
                    'compliance_standards' => ['gdpr'],
                    'max_users' => 1000,
                    'custom_branding' => false
                ]
            ],
            [
                'name' => 'Global Finance Ltd',
                'domain' => 'globalfinance.demo.local',
                'tier' => 'enterprise',
                'status' => 'active',
                'settings' => [
                    'features' => ['webauthn', 'biometric', 'sso', 'analytics', 'compliance'],
                    'security_level' => 'very_high',
                    'compliance_standards' => ['soc2', 'pci_dss', 'gdpr'],
                    'max_users' => 25000,
                    'custom_branding' => true
                ]
            ],
            [
                'name' => 'Healthcare Network',
                'domain' => 'healthnet.demo.local',
                'tier' => 'enterprise',
                'status' => 'active',
                'settings' => [
                    'features' => ['webauthn', 'biometric', 'sso', 'analytics', 'compliance'],
                    'security_level' => 'very_high',
                    'compliance_standards' => ['hipaa', 'hitech', 'gdpr'],
                    'max_users' => 15000,
                    'custom_branding' => true
                ]
            ],
            [
                'name' => 'Education Platform',
                'domain' => 'edutech.demo.local',
                'tier' => 'professional',
                'status' => 'active',
                'settings' => [
                    'features' => ['webauthn', 'totp', 'sms', 'email'],
                    'security_level' => 'medium',
                    'compliance_standards' => ['ferpa', 'coppa'],
                    'max_users' => 5000,
                    'custom_branding' => false
                ]
            ]
        ];

        foreach ($tenants as $tenantData) {
            DemoTenant::create($tenantData);
        }

        $this->command->info('Created ' . count($tenants) . ' demo tenants');
    }

    /**
     * Create demo users for each tenant
     */
    private function createDemoUsers(): void
    {
        $tenants = DemoTenant::all();
        $totalUsers = 0;

        foreach ($tenants as $tenant) {
            $userCount = match ($tenant->tier) {
                'enterprise' => rand(500, 1500),
                'professional' => rand(100, 500),
                'standard' => rand(50, 200),
                default => rand(100, 300)
            };

            // Create admin users
            DemoUser::create([
                'tenant_id' => $tenant->id,
                'name' => 'Admin User',
                'email' => "admin@{$tenant->domain}",
                'status' => 'active',
                'two_factor_enabled' => true,
                'authentication_methods' => ['webauthn', 'totp', 'sms'],
                'last_activity' => now()->subMinutes(rand(1, 60))
            ]);

            // Create security officer
            DemoUser::create([
                'tenant_id' => $tenant->id,
                'name' => 'Security Officer',
                'email' => "security@{$tenant->domain}",
                'status' => 'active',
                'two_factor_enabled' => true,
                'authentication_methods' => ['webauthn', 'biometric', 'totp'],
                'last_activity' => now()->subMinutes(rand(1, 30))
            ]);

            // Create regular users
            for ($i = 0; $i < min($userCount, 50); $i++) { // Limit for demo performance
                $authMethods = $this->getRandomAuthMethods($tenant->settings['features'] ?? []);

                DemoUser::create([
                    'tenant_id' => $tenant->id,
                    'name' => fake()->name,
                    'email' => fake()->unique()->safeEmail,
                    'status' => fake()->randomElement(['active', 'active', 'active', 'inactive']), // 75% active
                    'two_factor_enabled' => fake()->boolean(85), // 85% have 2FA
                    'authentication_methods' => $authMethods,
                    'last_activity' => fake()->dateTimeBetween('-7 days', 'now')
                ]);

                $totalUsers++;
            }
        }

        $this->command->info("Created {$totalUsers} demo users across all tenants");
    }

    /**
     * Create WebAuthn keys for users
     */
    private function createWebAuthnKeys(): void
    {
        $users = DemoUser::where('two_factor_enabled', true)
            ->whereJsonContains('authentication_methods', 'webauthn')
            ->limit(100) // Limit for demo
            ->get();

        $keyNames = [
            'YubiKey 5 NFC',
            'Google Titan Security Key',
            'Windows Hello',
            'TouchID',
            'FaceID',
            'Feitian FIDO2',
            'SoloKey',
            'Hardware Security Key'
        ];

        $keyCount = 0;
        foreach ($users as $user) {
            $numKeys = rand(1, 3); // 1-3 keys per user

            for ($i = 0; $i < $numKeys; $i++) {
                DemoWebAuthnKey::create([
                    'user_id' => $user->id,
                    'credential_id' => base64_encode(random_bytes(64)),
                    'name' => fake()->randomElement($keyNames),
                    'type' => fake()->randomElement(['public-key', 'platform']),
                    'transports' => fake()->randomElements(['usb', 'nfc', 'ble', 'internal'], rand(1, 2)),
                    'attestation_type' => fake()->randomElement(['basic', 'self', 'attca', 'ecdaa']),
                    'trust_path' => ['validated' => true, 'type' => 'fido_certified'],
                    'aaguid' => fake()->uuid,
                    'public_key' => base64_encode(random_bytes(77)),
                    'counter' => rand(0, 1000),
                    'last_used_at' => fake()->dateTimeBetween('-30 days', 'now')
                ]);

                $keyCount++;
            }
        }

        $this->command->info("Created {$keyCount} WebAuthn security keys");
    }

    /**
     * Create security events
     */
    private function createSecurityEvents(): void
    {
        $tenants = DemoTenant::all();
        $users = DemoUser::all();
        $eventCount = 0;

        $eventTypes = [
            'successful_auth' => 70,
            'failed_auth' => 15,
            'blocked_login' => 5,
            'suspicious_activity' => 3,
            'account_lockout' => 2,
            'password_reset' => 3,
            'device_registration' => 2
        ];

        foreach ($tenants as $tenant) {
            $tenantUsers = $users->where('tenant_id', $tenant->id);
            $eventsToCreate = rand(100, 500);

            for ($i = 0; $i < $eventsToCreate; $i++) {
                $eventType = $this->weightedRandom($eventTypes);
                $user = $tenantUsers->random();

                $riskLevel = match ($eventType) {
                    'successful_auth' => rand(0, 2),
                    'failed_auth' => rand(2, 5),
                    'blocked_login' => rand(6, 8),
                    'suspicious_activity' => rand(7, 9),
                    'account_lockout' => rand(5, 7),
                    default => rand(1, 4)
                };

                DemoSecurityEvent::create([
                    'tenant_id' => $tenant->id,
                    'user_id' => $user->id,
                    'event_type' => $eventType,
                    'description' => $this->getEventDescription($eventType),
                    'ip_address' => fake()->ipv4,
                    'user_agent' => fake()->userAgent,
                    'location' => fake()->city . ', ' . fake()->country,
                    'risk_level' => $riskLevel,
                    'status' => fake()->randomElement(['processed', 'processed', 'investigating', 'resolved']),
                    'metadata' => [
                        'authentication_method' => fake()->randomElement($user->authentication_methods ?? ['email']),
                        'device_type' => fake()->randomElement(['desktop', 'mobile', 'tablet']),
                        'browser' => fake()->randomElement(['Chrome', 'Firefox', 'Safari', 'Edge'])
                    ],
                    'created_at' => fake()->dateTimeBetween('-30 days', 'now')
                ]);

                $eventCount++;
            }
        }

        $this->command->info("Created {$eventCount} security events");
    }

    /**
     * Create analytics data
     */
    private function createAnalyticsData(): void
    {
        $tenants = DemoTenant::all();
        $analyticsCount = 0;

        foreach ($tenants as $tenant) {
            // Create 30 days of analytics data
            for ($day = 29; $day >= 0; $day--) {
                $date = now()->subDays($day)->toDateString();
                $baseAuth = rand(1000, 5000);
                $successRate = rand(85, 99) / 100;

                DemoAnalytics::create([
                    'tenant_id' => $tenant->id,
                    'date' => $date,
                    'authentications_count' => $baseAuth,
                    'successful_authentications' => (int)($baseAuth * $successRate),
                    'failed_authentications' => $baseAuth - (int)($baseAuth * $successRate),
                    'unique_users' => rand(500, 2000),
                    'new_users' => rand(10, 50),
                    'authentication_methods' => [
                        'webauthn' => rand(40, 50),
                        'biometric' => rand(15, 25),
                        'totp' => rand(20, 30),
                        'sms' => rand(10, 20),
                        'email' => rand(5, 15)
                    ],
                    'geographic_distribution' => [
                        'North America' => rand(40, 50),
                        'Europe' => rand(25, 35),
                        'Asia Pacific' => rand(15, 25),
                        'Others' => rand(5, 15)
                    ],
                    'device_types' => [
                        'desktop' => rand(50, 65),
                        'mobile' => rand(25, 40),
                        'tablet' => rand(5, 15)
                    ],
                    'peak_hours' => array_map(fn($hour) => rand(50, 500), range(0, 23))
                ]);

                $analyticsCount++;
            }
        }

        $this->command->info("Created {$analyticsCount} analytics records");
    }

    /**
     * Create demo scenarios
     */
    private function createDemoScenarios(): void
    {
        $scenarios = [
            [
                'name' => 'WebAuthn Hardware Key Registration',
                'description' => 'Demonstrate hardware security key registration and authentication flow',
                'category' => 'authentication',
                'difficulty_level' => 2,
                'estimated_duration' => '5 minutes',
                'features_demonstrated' => ['webauthn', 'hardware_keys', 'fido2'],
                'prerequisites' => ['hardware_key'],
                'order' => 1,
                'is_active' => true
            ],
            [
                'name' => 'Biometric Authentication',
                'description' => 'Show TouchID, FaceID, and fingerprint authentication methods',
                'category' => 'authentication',
                'difficulty_level' => 1,
                'estimated_duration' => '3 minutes',
                'features_demonstrated' => ['biometric', 'touchid', 'faceid'],
                'prerequisites' => ['biometric_device'],
                'order' => 2,
                'is_active' => true
            ],
            [
                'name' => 'Multi-Tenant Administration',
                'description' => 'Explore enterprise multi-tenant management capabilities',
                'category' => 'administration',
                'difficulty_level' => 3,
                'estimated_duration' => '10 minutes',
                'features_demonstrated' => ['multi_tenant', 'admin_dashboard', 'user_management'],
                'prerequisites' => [],
                'order' => 3,
                'is_active' => true
            ],
            [
                'name' => 'Real-Time Security Analytics',
                'description' => 'View live security events, threat detection, and analytics',
                'category' => 'security',
                'difficulty_level' => 2,
                'estimated_duration' => '7 minutes',
                'features_demonstrated' => ['analytics', 'security_monitoring', 'threat_detection'],
                'prerequisites' => [],
                'order' => 4,
                'is_active' => true
            ],
            [
                'name' => 'Compliance Reporting',
                'description' => 'Generate SOC 2, HIPAA, and GDPR compliance reports',
                'category' => 'compliance',
                'difficulty_level' => 3,
                'estimated_duration' => '8 minutes',
                'features_demonstrated' => ['compliance', 'audit_logging', 'reporting'],
                'prerequisites' => [],
                'order' => 5,
                'is_active' => true
            ],
            [
                'name' => 'Mobile Cross-Platform Demo',
                'description' => 'Experience mobile authentication across iOS, Android, and web',
                'category' => 'mobile',
                'difficulty_level' => 2,
                'estimated_duration' => '6 minutes',
                'features_demonstrated' => ['mobile', 'cross_platform', 'responsive_web'],
                'prerequisites' => ['mobile_device'],
                'order' => 6,
                'is_active' => true
            ],
            [
                'name' => 'Enterprise SSO Integration',
                'description' => 'Connect with Active Directory, SAML, and OAuth providers',
                'category' => 'integration',
                'difficulty_level' => 4,
                'estimated_duration' => '12 minutes',
                'features_demonstrated' => ['sso', 'saml', 'oauth', 'active_directory'],
                'prerequisites' => ['enterprise_environment'],
                'order' => 7,
                'is_active' => true
            ],
            [
                'name' => 'Performance Benchmarking',
                'description' => 'Test authentication speed, scalability, and system performance',
                'category' => 'performance',
                'difficulty_level' => 2,
                'estimated_duration' => '5 minutes',
                'features_demonstrated' => ['performance', 'benchmarking', 'scalability'],
                'prerequisites' => [],
                'order' => 8,
                'is_active' => true
            ]
        ];

        foreach ($scenarios as $scenarioData) {
            DemoScenario::create($scenarioData);
        }

        $this->command->info('Created ' . count($scenarios) . ' demo scenarios');
    }

    /**
     * Get random authentication methods based on tenant features
     */
    private function getRandomAuthMethods(array $features): array
    {
        $availableMethods = array_intersect([
            'webauthn', 'biometric', 'totp', 'sms', 'email', 'push'
        ], $features);

        if (empty($availableMethods)) {
            return ['email']; // fallback
        }

        $numMethods = rand(1, min(3, count($availableMethods)));
        return fake()->randomElements($availableMethods, $numMethods);
    }

    /**
     * Weighted random selection
     */
    private function weightedRandom(array $weightedValues): string
    {
        $totalWeight = array_sum($weightedValues);
        $random = rand(1, $totalWeight);
        $currentWeight = 0;

        foreach ($weightedValues as $value => $weight) {
            $currentWeight += $weight;
            if ($random <= $currentWeight) {
                return $value;
            }
        }

        return array_key_first($weightedValues);
    }

    /**
     * Get event description based on type
     */
    private function getEventDescription(string $eventType): string
    {
        return match ($eventType) {
            'successful_auth' => 'User successfully authenticated',
            'failed_auth' => 'Authentication attempt failed',
            'blocked_login' => 'Login attempt blocked due to suspicious activity',
            'suspicious_activity' => 'Unusual login pattern detected',
            'account_lockout' => 'Account temporarily locked due to failed attempts',
            'password_reset' => 'Password reset request initiated',
            'device_registration' => 'New authentication device registered',
            default => 'Security event occurred'
        };
    }
}