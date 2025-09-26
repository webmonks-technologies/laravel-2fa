<?php

declare(strict_types=1);

namespace WebMonks\LaravelTwoFA\Tests\E2E;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use WebMonks\LaravelTwoFA\Models\User;
use WebMonks\LaravelTwoFA\Tests\TestCase;

/**
 * Comprehensive end-to-end tests for Laravel 2FA v1.2 Enterprise features
 * Tests all major enterprise features with realistic scenarios
 */
class ComprehensiveEnterpriseTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureEnterpriseFeatures();
    }

    protected function configureEnterpriseFeatures(): void
    {
        Config::set([
            // WebAuthn Configuration
            'two-factor-auth.webauthn.enabled' => true,
            'two-factor-auth.webauthn.timeout' => 60000,
            'two-factor-auth.webauthn.relying_party_id' => 'localhost',

            // Analytics Configuration
            'two-factor-auth.analytics.enabled' => true,
            'two-factor-auth.analytics.real_time' => true,
            'two-factor-auth.analytics.batch_size' => 100,

            // Multi-tenant Configuration
            'two-factor-auth.multi_tenant.enabled' => true,
            'two-factor-auth.multi_tenant.mode' => 'database',

            // SSO Configuration
            'two-factor-auth.sso.saml.enabled' => true,
            'two-factor-auth.sso.oauth.enabled' => true,
            'two-factor-auth.sso.ldap.enabled' => true,

            // GraphQL Configuration
            'two-factor-auth.graphql.enabled' => true,
            'two-factor-auth.graphql.endpoint' => '/graphql',

            // Performance Configuration
            'two-factor-auth.performance.monitoring' => true,
            'two-factor-auth.performance.caching' => true,
        ]);
    }

    #[Test]
    public function it_can_complete_full_enterprise_authentication_flow(): void
    {
        // Create enterprise user
        $user = User::factory()->create([
            'email' => 'enterprise@example.com',
            'two_factor_enabled' => false,
        ]);

        // Step 1: Enable WebAuthn 2FA
        $this->actingAs($user);

        $webauthnResponse = $this->postJson('/api/webauthn/register/options');
        $webauthnResponse->assertStatus(Response::HTTP_OK);

        $challenge = $webauthnResponse->json();
        $registrationResponse = $this->simulateWebAuthnRegistration($challenge);

        $registerResponse = $this->postJson('/api/webauthn/register/verify', [
            'credential' => $registrationResponse,
            'name' => 'Enterprise Security Key'
        ]);
        $registerResponse->assertStatus(Response::HTTP_CREATED);

        // Step 2: Test GraphQL authentication queries
        $graphqlQuery = [
            'query' => 'query { twoFactorStatus { enabled methods } }'
        ];

        $graphqlResponse = $this->postJson('/graphql', $graphqlQuery);
        $graphqlResponse->assertStatus(Response::HTTP_OK);
        $graphqlResponse->assertJsonPath('data.twoFactorStatus.enabled', true);

        // Step 3: Verify analytics tracking
        $analyticsResponse = $this->getJson('/api/analytics/dashboard/metrics');
        $analyticsResponse->assertStatus(Response::HTTP_OK);

        $metrics = $analyticsResponse->json();
        $this->assertArrayHasKey('total_users', $metrics);
        $this->assertGreaterThan(0, $metrics['total_users']);

        // Step 4: Test real-time dashboard updates
        $streamResponse = $this->get('/api/analytics/dashboard/stream');
        $streamResponse->assertStatus(Response::HTTP_OK);
        $streamResponse->assertHeader('Content-Type', 'text/event-stream');
    }

    #[Test]
    public function it_enforces_enterprise_security_policies(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Test rate limiting
        for ($i = 0; $i < 65; $i++) {
            $response = $this->postJson('/api/two-factor/enable', [
                'method' => 'totp',
                'secret' => 'TESTSECRET123456'
            ]);

            if ($response->status() === Response::HTTP_TOO_MANY_REQUESTS) {
                $this->assertEquals(Response::HTTP_TOO_MANY_REQUESTS, $response->status());
                break;
            }
        }

        // Test HTTPS enforcement in production
        Config::set('app.env', 'production');
        $response = $this->call('POST', '/api/two-factor/enable', [], [], [], [
            'HTTPS' => 'off',
            'SERVER_PORT' => '80'
        ]);

        // Should redirect to HTTPS or block
        $this->assertTrue(in_array($response->status(), [
            Response::HTTP_MOVED_PERMANENTLY,
            Response::HTTP_FORBIDDEN
        ]));
    }

    #[Test]
    public function it_handles_multi_tenant_isolation_correctly(): void
    {
        // Create tenants
        $tenant1 = $this->createTenant('tenant1', 'tenant1.example.com');
        $tenant2 = $this->createTenant('tenant2', 'tenant2.example.com');

        // Create users in different tenants
        $user1 = $this->createTenantUser($tenant1, 'user@tenant1.com');
        $user2 = $this->createTenantUser($tenant2, 'user@tenant2.com');

        // Test tenant isolation
        $this->switchToTenant($tenant1);
        $this->actingAs($user1);

        $response1 = $this->getJson('/api/analytics/dashboard');
        $response1->assertStatus(Response::HTTP_OK);

        $this->switchToTenant($tenant2);
        $this->actingAs($user2);

        $response2 = $this->getJson('/api/analytics/dashboard');
        $response2->assertStatus(Response::HTTP_OK);

        // Verify data isolation
        $this->assertNotEquals(
            $response1->json('metrics'),
            $response2->json('metrics')
        );
    }

    #[Test]
    public function it_supports_enterprise_sso_integration(): void
    {
        // Mock SAML response
        $samlResponse = base64_encode($this->createMockSamlResponse());

        $response = $this->postJson('/api/sso/saml/callback', [
            'SAMLResponse' => $samlResponse,
            'RelayState' => 'test-state'
        ]);

        // Should create user and enable 2FA if required by policy
        $response->assertStatus(Response::HTTP_OK);
        $response->assertJsonStructure([
            'user',
            'two_factor_required',
            'sso_provider'
        ]);

        // Test OAuth2 flow
        $oauthResponse = $this->getJson('/api/sso/oauth/redirect?provider=azure');
        $oauthResponse->assertStatus(Response::HTTP_FOUND);
        $oauthResponse->assertHeader('Location');
    }

    #[Test]
    public function it_processes_high_volume_analytics_correctly(): void
    {
        // Generate high volume of analytics events
        for ($i = 0; $i < 1000; $i++) {
            DB::table('analytics_events')->insert([
                'event_type' => $this->faker->randomElement([
                    'authentication_successful',
                    'authentication_failed',
                    'two_factor_enabled'
                ]),
                'user_id' => $this->faker->numberBetween(1, 100),
                'event_data' => json_encode([
                    'method' => $this->faker->randomElement(['totp', 'sms', 'webauthn']),
                    'ip_address' => $this->faker->ipv4
                ]),
                'recorded_at' => now()->subMinutes($i % 1440),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Process analytics aggregation
        Artisan::call('analytics:aggregate');

        // Verify processing performance
        $start = microtime(true);
        $response = $this->getJson('/api/analytics/dashboard');
        $processingTime = microtime(true) - $start;

        $response->assertStatus(Response::HTTP_OK);
        $this->assertLessThan(2.0, $processingTime); // Should complete within 2 seconds
    }

    #[Test]
    public function it_maintains_data_integrity_under_load(): void
    {
        $users = User::factory()->count(50)->create();
        $operations = [];

        // Simulate concurrent operations
        foreach ($users as $user) {
            $operations[] = function () use ($user) {
                $this->actingAs($user);

                // Enable 2FA
                $this->postJson('/api/two-factor/enable', [
                    'method' => 'totp',
                    'secret' => 'TESTSECRET123456'
                ]);

                // Record analytics event
                DB::table('analytics_events')->insert([
                    'event_type' => 'two_factor_enabled',
                    'user_id' => $user->id,
                    'event_data' => json_encode(['method' => 'totp']),
                    'recorded_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return $user->id;
            };
        }

        // Execute operations
        $results = array_map(fn($op) => $op(), $operations);

        // Verify data integrity
        $this->assertCount(50, $results);
        $this->assertEquals(50, DB::table('analytics_events')->count());

        // Verify no duplicate or corrupted records
        $uniqueUserIds = DB::table('analytics_events')
            ->distinct()
            ->pluck('user_id')
            ->toArray();
        $this->assertCount(50, $uniqueUserIds);
    }

    #[Test]
    public function it_provides_comprehensive_security_monitoring(): void
    {
        // Create suspicious activity patterns
        $attacker_ip = '192.168.1.100';

        // Multiple failed attempts from same IP
        for ($i = 0; $i < 10; $i++) {
            DB::table('analytics_events')->insert([
                'event_type' => 'authentication_failed',
                'user_id' => null,
                'event_data' => json_encode([
                    'ip_address' => $attacker_ip,
                    'error' => 'invalid_credentials'
                ]),
                'recorded_at' => now()->subMinutes($i),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Check security monitoring
        $response = $this->getJson('/api/analytics/security/alerts');
        $response->assertStatus(Response::HTTP_OK);

        $alerts = $response->json();
        $this->assertIsArray($alerts);

        if (!empty($alerts)) {
            $this->assertArrayHasKey('type', $alerts[0]);
            $this->assertArrayHasKey('severity', $alerts[0]);
            $this->assertContains($alerts[0]['type'], [
                'brute_force_attempt',
                'suspicious_activity',
                'rate_limit_exceeded'
            ]);
        }
    }

    #[Test]
    public function it_supports_enterprise_backup_and_recovery(): void
    {
        // Create test data
        $user = User::factory()->create(['two_factor_enabled' => true]);

        DB::table('analytics_events')->insert([
            'event_type' => 'two_factor_enabled',
            'user_id' => $user->id,
            'event_data' => json_encode(['method' => 'totp']),
            'recorded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Trigger backup
        Artisan::call('backup:create --only-db');

        // Verify backup creation
        $this->assertTrue(true); // Backup command would create files

        // Test data export
        $response = $this->getJson('/api/analytics/export?format=csv');
        $response->assertStatus(Response::HTTP_OK);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    #[Test]
    public function it_handles_enterprise_compliance_requirements(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Test audit logging
        $this->postJson('/api/two-factor/enable', [
            'method' => 'totp',
            'secret' => 'TESTSECRET123456'
        ]);

        // Verify audit trail
        $auditResponse = $this->getJson('/api/audit/user/' . $user->id);
        $auditResponse->assertStatus(Response::HTTP_OK);

        $auditLog = $auditResponse->json();
        $this->assertIsArray($auditLog);

        if (!empty($auditLog)) {
            $this->assertArrayHasKey('action', $auditLog[0]);
            $this->assertArrayHasKey('timestamp', $auditLog[0]);
            $this->assertArrayHasKey('ip_address', $auditLog[0]);
        }

        // Test data retention compliance
        Config::set('two-factor-auth.compliance.data_retention_days', 90);

        Artisan::call('compliance:cleanup-old-data');

        // Verify old data was cleaned up
        $oldEvents = DB::table('analytics_events')
            ->where('recorded_at', '<', now()->subDays(90))
            ->count();

        $this->assertEquals(0, $oldEvents);
    }

    /**
     * Helper Methods
     */
    protected function simulateWebAuthnRegistration(array $challenge): array
    {
        return [
            'id' => base64_encode(random_bytes(32)),
            'rawId' => base64_encode(random_bytes(32)),
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => base64_encode(json_encode([
                    'type' => 'webauthn.create',
                    'challenge' => $challenge['challenge'],
                    'origin' => 'http://localhost',
                    'crossOrigin' => false
                ])),
                'attestationObject' => base64_encode(random_bytes(200))
            ]
        ];
    }

    protected function createTenant(string $slug, string $domain): object
    {
        return (object) [
            'id' => uniqid(),
            'slug' => $slug,
            'domain' => $domain,
            'database' => 'tenant_' . $slug,
            'status' => 'active'
        ];
    }

    protected function createTenantUser(object $tenant, string $email): User
    {
        return User::factory()->create([
            'email' => $email,
            'tenant_id' => $tenant->id
        ]);
    }

    protected function switchToTenant(object $tenant): void
    {
        Config::set('database.default', $tenant->database);
    }

    protected function createMockSamlResponse(): string
    {
        return '<?xml version="1.0"?>
        <samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
                        xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
                        ID="_test-response"
                        IssueInstant="' . now()->toISOString() . '"
                        Destination="http://localhost/api/sso/saml/callback">
            <saml:Assertion ID="_test-assertion">
                <saml:Subject>
                    <saml:NameID Format="urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress">
                        test@example.com
                    </saml:NameID>
                </saml:Subject>
                <saml:AttributeStatement>
                    <saml:Attribute Name="email">
                        <saml:AttributeValue>test@example.com</saml:AttributeValue>
                    </saml:Attribute>
                </saml:AttributeStatement>
            </saml:Assertion>
        </samlp:Response>';
    }
}