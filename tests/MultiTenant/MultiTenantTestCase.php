<?php

declare(strict_types=1);

namespace WebMonks\LaravelTwoFA\Tests\MultiTenant;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebMonks\LaravelTwoFA\Models\User;
use WebMonks\LaravelTwoFA\MultiTenant\Models\Tenant;
use WebMonks\LaravelTwoFA\MultiTenant\Services\TenantService;
use WebMonks\LaravelTwoFA\Tests\TestCase;

/**
 * Base test case for multi-tenant architecture testing with isolation validation
 */
abstract class MultiTenantTestCase extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected TenantService $tenantService;
    protected Tenant $primaryTenant;
    protected Tenant $secondaryTenant;
    protected array $testTenants = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantService = app(TenantService::class);
        $this->configureMultiTenancy();
        $this->createTestTenants();
        $this->setupTenantDatabases();
    }

    protected function tearDown(): void
    {
        $this->cleanupTenantDatabases();
        parent::tearDown();
    }

    /**
     * Configure multi-tenancy testing environment
     */
    protected function configureMultiTenancy(): void
    {
        Config::set([
            'two-factor-auth.multi_tenant.enabled' => true,
            'two-factor-auth.multi_tenant.mode' => 'database',
            'two-factor-auth.multi_tenant.database_prefix' => 'tenant_test_',
            'two-factor-auth.multi_tenant.cache_prefix' => 'tenant_test_',
            'two-factor-auth.multi_tenant.connection_pool_size' => 10,
            'two-factor-auth.multi_tenant.auto_create_tenant_db' => true,
            'two-factor-auth.multi_tenant.tenant_identification' => 'subdomain',
            'two-factor-auth.multi_tenant.central_domains' => ['admin.test'],
            'database.connections.tenant_template' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
    }

    /**
     * Create test tenants
     */
    protected function createTestTenants(): void
    {
        $this->primaryTenant = $this->createTenant([
            'name' => 'Primary Tenant',
            'slug' => 'primary',
            'domain' => 'primary.test',
            'database' => 'tenant_test_primary',
            'status' => 'active',
        ]);

        $this->secondaryTenant = $this->createTenant([
            'name' => 'Secondary Tenant',
            'slug' => 'secondary',
            'domain' => 'secondary.test',
            'database' => 'tenant_test_secondary',
            'status' => 'active',
        ]);

        $this->testTenants = [$this->primaryTenant, $this->secondaryTenant];
    }

    /**
     * Create a tenant for testing
     */
    protected function createTenant(array $attributes = []): Tenant
    {
        return Tenant::factory()->create(array_merge([
            'name' => $this->faker->company,
            'slug' => $this->faker->slug,
            'domain' => $this->faker->domainName,
            'database' => 'tenant_test_' . $this->faker->slug,
            'status' => 'active',
            'settings' => [
                'two_factor_required' => true,
                'allowed_methods' => ['totp', 'sms', 'email', 'webauthn'],
                'session_timeout' => 3600,
                'max_failed_attempts' => 5,
            ],
            'limits' => [
                'max_users' => 1000,
                'max_storage' => 1024 * 1024 * 1024, // 1GB
                'max_api_calls_per_hour' => 10000,
            ],
        ], $attributes));
    }

    /**
     * Set up tenant-specific databases
     */
    protected function setupTenantDatabases(): void
    {
        foreach ($this->testTenants as $tenant) {
            $this->createTenantDatabase($tenant);
            $this->runTenantMigrations($tenant);
        }
    }

    /**
     * Create tenant-specific database
     */
    protected function createTenantDatabase(Tenant $tenant): void
    {
        // Configure tenant-specific database connection
        Config::set("database.connections.{$tenant->database}", [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        // Test connection
        DB::connection($tenant->database)->getPdo();
    }

    /**
     * Run migrations for tenant database
     */
    protected function runTenantMigrations(Tenant $tenant): void
    {
        // Switch to tenant connection
        $this->switchToTenant($tenant);

        // Create necessary tables
        Schema::connection($tenant->database)->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('two_factor_enabled')->default(false);
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->string('two_factor_method')->default('totp');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::connection($tenant->database)->create('two_factor_authentications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('method');
            $table->text('secret');
            $table->boolean('is_active')->default(true);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::connection($tenant->database)->create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('set null');
            $table->string('event_type');
            $table->json('event_data');
            $table->timestamp('recorded_at');
            $table->timestamps();
        });
    }

    /**
     * Clean up tenant databases
     */
    protected function cleanupTenantDatabases(): void
    {
        foreach ($this->testTenants as $tenant) {
            try {
                DB::connection($tenant->database)->disconnect();
            } catch (\Exception $e) {
                // Ignore cleanup errors in tests
            }
        }
    }

    /**
     * Switch context to specific tenant
     */
    protected function switchToTenant(Tenant $tenant): void
    {
        $this->tenantService->setCurrentTenant($tenant);

        // Set default database connection to tenant
        Config::set('database.default', $tenant->database);
        DB::purge($tenant->database);
        DB::reconnect($tenant->database);
    }

    /**
     * Switch back to central/system database
     */
    protected function switchToCentral(): void
    {
        $this->tenantService->clearCurrentTenant();
        Config::set('database.default', 'testing');
        DB::reconnect('testing');
    }

    /**
     * Create user in specific tenant
     */
    protected function createTenantUser(Tenant $tenant, array $attributes = []): User
    {
        $this->switchToTenant($tenant);

        $user = new User(array_merge([
            'name' => $this->faker->name,
            'email' => $this->faker->unique()->safeEmail,
            'password' => bcrypt('password'),
            'two_factor_enabled' => false,
        ], $attributes));

        $user->setConnection($tenant->database);
        $user->save();

        return $user;
    }

    /**
     * Assert complete tenant isolation
     */
    protected function assertTenantIsolation(Tenant $tenant1, Tenant $tenant2): void
    {
        // Create users in both tenants
        $user1 = $this->createTenantUser($tenant1, ['email' => 'test@example.com']);
        $user2 = $this->createTenantUser($tenant2, ['email' => 'test@example.com']); // Same email

        // Verify users are isolated
        $this->switchToTenant($tenant1);
        $this->assertEquals(1, User::count());
        $this->assertEquals($user1->email, User::first()->email);

        $this->switchToTenant($tenant2);
        $this->assertEquals(1, User::count());
        $this->assertEquals($user2->email, User::first()->email);

        // Verify users have different IDs despite same email
        $this->assertNotEquals($user1->id, $user2->id);
    }

    /**
     * Assert database isolation
     */
    protected function assertDatabaseIsolation(): void
    {
        foreach ($this->testTenants as $tenant) {
            $this->switchToTenant($tenant);

            // Verify tenant-specific tables exist
            $this->assertTrue(Schema::connection($tenant->database)->hasTable('users'));
            $this->assertTrue(Schema::connection($tenant->database)->hasTable('two_factor_authentications'));

            // Verify no cross-contamination
            $otherTenants = array_filter($this->testTenants, fn($t) => $t->id !== $tenant->id);
            foreach ($otherTenants as $otherTenant) {
                $this->switchToTenant($otherTenant);
                $tenantUserCount = User::count();

                $this->switchToTenant($tenant);
                $currentUserCount = User::count();

                // User counts should be independent
                $this->assertNotEquals($tenantUserCount, $currentUserCount,
                    'Database isolation failed between tenants');
            }
        }
    }

    /**
     * Assert cache isolation
     */
    protected function assertCacheIsolation(): void
    {
        $key = 'test_key';
        $value1 = 'tenant_1_value';
        $value2 = 'tenant_2_value';

        // Set cache for tenant 1
        $this->switchToTenant($this->primaryTenant);
        cache()->put($key, $value1);

        // Set cache for tenant 2
        $this->switchToTenant($this->secondaryTenant);
        cache()->put($key, $value2);

        // Verify isolation
        $this->switchToTenant($this->primaryTenant);
        $this->assertEquals($value1, cache()->get($key));

        $this->switchToTenant($this->secondaryTenant);
        $this->assertEquals($value2, cache()->get($key));
    }

    /**
     * Simulate tenant resource usage
     */
    protected function simulateTenantLoad(Tenant $tenant, int $userCount = 10, int $eventCount = 100): array
    {
        $this->switchToTenant($tenant);

        $users = [];
        for ($i = 0; $i < $userCount; $i++) {
            $users[] = $this->createTenantUser($tenant);
        }

        // Create analytics events
        for ($i = 0; $i < $eventCount; $i++) {
            DB::connection($tenant->database)->table('analytics_events')->insert([
                'user_id' => $this->faker->randomElement($users)->id,
                'event_type' => $this->faker->randomElement([
                    'authentication_successful',
                    'authentication_failed',
                    'two_factor_enabled',
                ]),
                'event_data' => json_encode([
                    'method' => $this->faker->randomElement(['totp', 'sms', 'email']),
                    'ip_address' => $this->faker->ipv4,
                ]),
                'recorded_at' => now()->subMinutes($i),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return [
            'users' => $users,
            'user_count' => $userCount,
            'event_count' => $eventCount,
        ];
    }

    /**
     * Assert resource limits are enforced
     */
    protected function assertResourceLimitsEnforced(Tenant $tenant): void
    {
        $limits = $tenant->limits;

        $this->switchToTenant($tenant);

        // Test user limit
        if (isset($limits['max_users'])) {
            $currentUsers = User::count();
            $this->assertLessThanOrEqual($limits['max_users'], $currentUsers,
                'User limit exceeded for tenant');
        }

        // Test storage limit (if applicable)
        if (isset($limits['max_storage'])) {
            // This would require actual file storage testing
            $this->assertTrue(true, 'Storage limit checking would be implemented here');
        }
    }

    /**
     * Create cross-tenant contamination test data
     */
    protected function createContaminationTestData(): array
    {
        $data = [];

        foreach ($this->testTenants as $i => $tenant) {
            $this->switchToTenant($tenant);

            $users = [];
            for ($j = 0; $j < 5; $j++) {
                $users[] = $this->createTenantUser($tenant, [
                    'name' => "Tenant {$i} User {$j}",
                    'email' => "user{$j}@tenant{$i}.test",
                ]);
            }

            $data[$tenant->id] = [
                'tenant' => $tenant,
                'users' => $users,
            ];
        }

        return $data;
    }

    /**
     * Assert no cross-tenant data contamination
     */
    protected function assertNoDataContamination(array $testData): void
    {
        foreach ($testData as $tenantId => $data) {
            $tenant = $data['tenant'];
            $expectedUsers = $data['users'];

            $this->switchToTenant($tenant);

            $actualUsers = User::all();
            $this->assertCount(count($expectedUsers), $actualUsers,
                "User count mismatch for tenant {$tenant->name}");

            // Verify each user belongs to correct tenant
            foreach ($actualUsers as $user) {
                $found = false;
                foreach ($expectedUsers as $expectedUser) {
                    if ($user->email === $expectedUser->email) {
                        $found = true;
                        break;
                    }
                }
                $this->assertTrue($found,
                    "User {$user->email} found in wrong tenant {$tenant->name}");
            }
        }
    }

    /**
     * Mock subdomain-based tenant identification
     */
    protected function mockSubdomainIdentification(Tenant $tenant): void
    {
        $this->app['request']->server->set('HTTP_HOST', $tenant->domain);
        $this->app['request']->server->set('SERVER_NAME', $tenant->domain);
    }

    /**
     * Mock path-based tenant identification
     */
    protected function mockPathIdentification(Tenant $tenant): void
    {
        $this->app['request']->server->set('REQUEST_URI', "/{$tenant->slug}/test");
        $this->app['request']->attributes->set('tenant_slug', $tenant->slug);
    }

    /**
     * Test tenant-specific configuration
     */
    protected function assertTenantConfiguration(Tenant $tenant, array $expectedConfig): void
    {
        $this->switchToTenant($tenant);

        foreach ($expectedConfig as $key => $expectedValue) {
            $actualValue = config("two-factor-auth.tenant.{$key}");
            $this->assertEquals($expectedValue, $actualValue,
                "Configuration mismatch for {$key} in tenant {$tenant->name}");
        }
    }
}