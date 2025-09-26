<?php

declare(strict_types=1);

namespace WebMonks\LaravelTwoFA\Tests\MultiTenant\Unit;

use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use WebMonks\LaravelTwoFA\MultiTenant\Exceptions\TenantNotFoundException;
use WebMonks\LaravelTwoFA\MultiTenant\Exceptions\TenantSuspendedException;
use WebMonks\LaravelTwoFA\MultiTenant\Models\Tenant;
use WebMonks\LaravelTwoFA\MultiTenant\Services\TenantService;
use WebMonks\LaravelTwoFA\Tests\MultiTenant\MultiTenantTestCase;

/**
 * Unit tests for tenant service with isolation validation
 */
#[CoversClass(TenantService::class)]
class TenantServiceTest extends MultiTenantTestCase
{
    use WithFaker;

    #[Test]
    public function it_can_identify_tenant_by_domain(): void
    {
        $tenant = $this->primaryTenant;

        $identifiedTenant = $this->tenantService->identifyByDomain($tenant->domain);

        $this->assertInstanceOf(Tenant::class, $identifiedTenant);
        $this->assertEquals($tenant->id, $identifiedTenant->id);
        $this->assertEquals($tenant->domain, $identifiedTenant->domain);
    }

    #[Test]
    public function it_throws_exception_for_unknown_domain(): void
    {
        $this->expectException(TenantNotFoundException::class);
        $this->expectExceptionMessage('Tenant not found for domain: unknown.test');

        $this->tenantService->identifyByDomain('unknown.test');
    }

    #[Test]
    public function it_can_identify_tenant_by_slug(): void
    {
        $tenant = $this->primaryTenant;

        $identifiedTenant = $this->tenantService->identifyBySlug($tenant->slug);

        $this->assertInstanceOf(Tenant::class, $identifiedTenant);
        $this->assertEquals($tenant->id, $identifiedTenant->id);
        $this->assertEquals($tenant->slug, $identifiedTenant->slug);
    }

    #[Test]
    public function it_can_set_and_get_current_tenant(): void
    {
        $tenant = $this->primaryTenant;

        $this->tenantService->setCurrentTenant($tenant);

        $currentTenant = $this->tenantService->getCurrentTenant();
        $this->assertInstanceOf(Tenant::class, $currentTenant);
        $this->assertEquals($tenant->id, $currentTenant->id);
    }

    #[Test]
    public function it_can_clear_current_tenant(): void
    {
        $this->tenantService->setCurrentTenant($this->primaryTenant);
        $this->assertNotNull($this->tenantService->getCurrentTenant());

        $this->tenantService->clearCurrentTenant();
        $this->assertNull($this->tenantService->getCurrentTenant());
    }

    #[Test]
    public function it_switches_database_connection_when_setting_tenant(): void
    {
        $tenant = $this->primaryTenant;
        $originalConnection = DB::getDefaultConnection();

        $this->tenantService->setCurrentTenant($tenant);

        $this->assertEquals($tenant->database, DB::getDefaultConnection());

        $this->tenantService->clearCurrentTenant();
        $this->assertEquals($originalConnection, DB::getDefaultConnection());
    }

    #[Test]
    public function it_enforces_tenant_isolation_in_database_operations(): void
    {
        // Create users in different tenants
        $user1 = $this->createTenantUser($this->primaryTenant, ['email' => 'test@example.com']);
        $user2 = $this->createTenantUser($this->secondaryTenant, ['email' => 'test@example.com']);

        // Switch to primary tenant
        $this->tenantService->setCurrentTenant($this->primaryTenant);
        $primaryUsers = DB::table('users')->get();
        $this->assertCount(1, $primaryUsers);
        $this->assertEquals($user1->email, $primaryUsers->first()->email);

        // Switch to secondary tenant
        $this->tenantService->setCurrentTenant($this->secondaryTenant);
        $secondaryUsers = DB::table('users')->get();
        $this->assertCount(1, $secondaryUsers);
        $this->assertEquals($user2->email, $secondaryUsers->first()->email);
    }

    #[Test]
    public function it_creates_tenant_database_connection(): void
    {
        $tenant = $this->primaryTenant;

        $result = $this->tenantService->createTenantDatabase($tenant);

        $this->assertTrue($result);

        // Verify connection exists and is functional
        $connection = DB::connection($tenant->database);
        $this->assertNotNull($connection->getPdo());
    }

    #[Test]
    public function it_validates_tenant_limits(): void
    {
        $tenant = $this->createTenant([
            'limits' => [
                'max_users' => 5,
                'max_storage' => 1024 * 1024, // 1MB
            ],
        ]);

        // Create users up to limit
        for ($i = 0; $i < 5; $i++) {
            $this->createTenantUser($tenant);
        }

        $this->assertTrue($this->tenantService->isWithinUserLimit($tenant));

        // Try to exceed limit
        $this->createTenantUser($tenant);
        $this->assertFalse($this->tenantService->isWithinUserLimit($tenant));
    }

    #[Test]
    public function it_handles_suspended_tenants(): void
    {
        $tenant = $this->createTenant(['status' => 'suspended']);

        $this->expectException(TenantSuspendedException::class);
        $this->expectExceptionMessage('Tenant is suspended');

        $this->tenantService->setCurrentTenant($tenant);
    }

    #[Test]
    public function it_provides_tenant_configuration(): void
    {
        $tenant = $this->primaryTenant;

        $this->tenantService->setCurrentTenant($tenant);

        $config = $this->tenantService->getTenantConfiguration();

        $this->assertIsArray($config);
        $this->assertArrayHasKey('two_factor_required', $config);
        $this->assertArrayHasKey('allowed_methods', $config);
        $this->assertArrayHasKey('session_timeout', $config);
    }

    #[Test]
    public function it_can_migrate_tenant_database(): void
    {
        $tenant = $this->createTenant();

        $result = $this->tenantService->migrateTenantDatabase($tenant);

        $this->assertTrue($result);

        // Verify migrations ran
        $this->switchToTenant($tenant);
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('two_factor_authentications'));
    }

    #[Test]
    public function it_can_backup_tenant_data(): void
    {
        $tenant = $this->primaryTenant;

        // Create some test data
        $this->simulateTenantLoad($tenant, 3, 10);

        $backupPath = $this->tenantService->backupTenantData($tenant);

        $this->assertNotNull($backupPath);
        $this->assertStringContains($tenant->slug, $backupPath);
    }

    #[Test]
    public function it_can_restore_tenant_data(): void
    {
        $tenant = $this->primaryTenant;

        // Create backup first
        $this->simulateTenantLoad($tenant, 2, 5);
        $backupPath = $this->tenantService->backupTenantData($tenant);

        // Clear data
        $this->switchToTenant($tenant);
        DB::table('users')->delete();
        $this->assertEquals(0, DB::table('users')->count());

        // Restore data
        $result = $this->tenantService->restoreTenantData($tenant, $backupPath);

        $this->assertTrue($result);
        $this->assertEquals(2, DB::table('users')->count());
    }

    #[Test]
    public function it_enforces_tenant_cache_isolation(): void
    {
        $key = 'test_cache_key';
        $value1 = 'tenant_1_value';
        $value2 = 'tenant_2_value';

        // Set cache for tenant 1
        $this->tenantService->setCurrentTenant($this->primaryTenant);
        $this->tenantService->setCacheValue($key, $value1);

        // Set cache for tenant 2
        $this->tenantService->setCurrentTenant($this->secondaryTenant);
        $this->tenantService->setCacheValue($key, $value2);

        // Verify isolation
        $this->tenantService->setCurrentTenant($this->primaryTenant);
        $this->assertEquals($value1, $this->tenantService->getCacheValue($key));

        $this->tenantService->setCurrentTenant($this->secondaryTenant);
        $this->assertEquals($value2, $this->tenantService->getCacheValue($key));
    }

    #[Test]
    public function it_can_provision_new_tenant(): void
    {
        $tenantData = [
            'name' => 'New Test Tenant',
            'slug' => 'new-test',
            'domain' => 'new-test.example.com',
            'admin_email' => 'admin@new-test.example.com',
            'settings' => [
                'two_factor_required' => true,
                'allowed_methods' => ['totp', 'sms'],
            ],
        ];

        $tenant = $this->tenantService->provisionTenant($tenantData);

        $this->assertInstanceOf(Tenant::class, $tenant);
        $this->assertEquals($tenantData['name'], $tenant->name);
        $this->assertEquals($tenantData['slug'], $tenant->slug);
        $this->assertEquals('active', $tenant->status);

        // Verify database was created
        $this->assertNotNull(DB::connection($tenant->database)->getPdo());
    }

    #[Test]
    public function it_can_deprovision_tenant(): void
    {
        $tenant = $this->createTenant();
        $this->createTenantUser($tenant); // Create some data

        $result = $this->tenantService->deprovisionTenant($tenant);

        $this->assertTrue($result);

        // Verify tenant is marked as deleted
        $tenant->refresh();
        $this->assertEquals('deleted', $tenant->status);
        $this->assertNotNull($tenant->deleted_at);
    }

    #[Test]
    public function it_monitors_tenant_resource_usage(): void
    {
        $tenant = $this->primaryTenant;

        // Create some load
        $this->simulateTenantLoad($tenant, 5, 20);

        $usage = $this->tenantService->getTenantResourceUsage($tenant);

        $this->assertIsArray($usage);
        $this->assertArrayHasKey('user_count', $usage);
        $this->assertArrayHasKey('database_size', $usage);
        $this->assertArrayHasKey('cache_usage', $usage);
        $this->assertArrayHasKey('last_activity', $usage);

        $this->assertEquals(5, $usage['user_count']);
        $this->assertGreaterThan(0, $usage['database_size']);
    }

    #[Test]
    public function it_handles_concurrent_tenant_operations(): void
    {
        $tenant = $this->primaryTenant;

        // Simulate concurrent operations
        $operations = [];
        for ($i = 0; $i < 5; $i++) {
            $operations[] = function () use ($tenant, $i) {
                $this->tenantService->setCurrentTenant($tenant);
                $this->createTenantUser($tenant, ['name' => "Concurrent User {$i}"]);
                return $i;
            };
        }

        // Execute operations
        $results = array_map(fn($op) => $op(), $operations);

        $this->assertCount(5, $results);

        // Verify all users were created
        $this->switchToTenant($tenant);
        $this->assertEquals(5, DB::table('users')->count());
    }

    #[Test]
    public function it_validates_tenant_domain_uniqueness(): void
    {
        $existingDomain = $this->primaryTenant->domain;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Domain already exists');

        $this->tenantService->provisionTenant([
            'name' => 'Duplicate Domain Tenant',
            'slug' => 'duplicate',
            'domain' => $existingDomain,
        ]);
    }

    #[Test]
    public function it_can_transfer_data_between_tenants(): void
    {
        $sourceTenant = $this->primaryTenant;
        $targetTenant = $this->secondaryTenant;

        // Create data in source tenant
        $sourceData = $this->simulateTenantLoad($sourceTenant, 3, 10);

        $result = $this->tenantService->transferData($sourceTenant, $targetTenant, [
            'include_users' => true,
            'include_analytics' => false,
        ]);

        $this->assertTrue($result);

        // Verify data was copied to target tenant
        $this->switchToTenant($targetTenant);
        $this->assertGreaterThan(0, DB::table('users')->count());
    }

    #[Test]
    public function it_provides_tenant_health_metrics(): void
    {
        $tenant = $this->primaryTenant;

        // Create some activity
        $this->simulateTenantLoad($tenant, 10, 50);

        $health = $this->tenantService->getTenantHealth($tenant);

        $this->assertIsArray($health);
        $this->assertArrayHasKey('status', $health);
        $this->assertArrayHasKey('database_connectivity', $health);
        $this->assertArrayHasKey('user_activity', $health);
        $this->assertArrayHasKey('resource_utilization', $health);
        $this->assertArrayHasKey('last_backup', $health);

        $this->assertEquals('healthy', $health['status']);
        $this->assertTrue($health['database_connectivity']);
    }

    #[Test]
    public function it_handles_tenant_configuration_updates(): void
    {
        $tenant = $this->primaryTenant;
        $newSettings = [
            'two_factor_required' => false,
            'allowed_methods' => ['totp'],
            'session_timeout' => 7200,
        ];

        $result = $this->tenantService->updateTenantConfiguration($tenant, $newSettings);

        $this->assertTrue($result);

        $tenant->refresh();
        $this->assertEquals($newSettings, $tenant->settings);
    }

    #[Test]
    public function it_enforces_tenant_isolation_in_file_operations(): void
    {
        $tenant1 = $this->primaryTenant;
        $tenant2 = $this->secondaryTenant;

        // Create tenant-specific file paths
        $file1 = $this->tenantService->getTenantFilePath($tenant1, 'test.txt');
        $file2 = $this->tenantService->getTenantFilePath($tenant2, 'test.txt');

        $this->assertStringContains($tenant1->slug, $file1);
        $this->assertStringContains($tenant2->slug, $file2);
        $this->assertNotEquals($file1, $file2);
    }
}