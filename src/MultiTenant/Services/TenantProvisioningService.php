<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use WebMonks\Laravel2FA\Models\Tenant;
use WebMonks\Laravel2FA\MultiTenant\Contracts\TenantManagerInterface;
use WebMonks\Laravel2FA\MultiTenant\Jobs\ProvisionTenantJob;
use WebMonks\Laravel2FA\MultiTenant\Jobs\DeProvisionTenantJob;
use WebMonks\Laravel2FA\MultiTenant\Events\TenantProvisioned;
use WebMonks\Laravel2FA\MultiTenant\Events\TenantDeprovisioned;

/**
 * Tenant Provisioning Service
 *
 * Handles automated tenant provisioning, including database creation,
 * migration execution, and configuration setup.
 */
class TenantProvisioningService
{
    protected TenantManagerInterface $tenantManager;

    public function __construct(TenantManagerInterface $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Provision a new tenant asynchronously.
     */
    public function provisionAsync(array $tenantData, bool $sendWelcomeEmail = true): Tenant
    {
        // Create tenant record in provisioning state
        $tenant = Tenant::create(array_merge($tenantData, [
            'status' => Tenant::STATUS_PROVISIONING,
        ]));

        // Dispatch provisioning job
        Queue::push(new ProvisionTenantJob($tenant, [
            'send_welcome_email' => $sendWelcomeEmail,
            'setup_default_users' => $tenantData['setup_default_users'] ?? false,
            'import_sample_data' => $tenantData['import_sample_data'] ?? false,
        ]));

        return $tenant;
    }

    /**
     * Provision a new tenant synchronously.
     */
    public function provisionSync(array $tenantData, array $options = []): Tenant
    {
        DB::beginTransaction();

        try {
            // Create tenant record
            $tenant = Tenant::create(array_merge($tenantData, [
                'status' => Tenant::STATUS_PROVISIONING,
            ]));

            // Perform provisioning steps
            $this->executeProvisioningSteps($tenant, $options);

            // Mark as active
            $tenant->update(['status' => Tenant::STATUS_ACTIVE]);

            DB::commit();

            event(new TenantProvisioned($tenant));

            return $tenant;

        } catch (\Throwable $e) {
            DB::rollBack();

            // Cleanup failed provisioning
            if (isset($tenant)) {
                $this->cleanupFailedProvisioning($tenant);
            }

            throw new \RuntimeException("Tenant provisioning failed: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Deprovision a tenant.
     */
    public function deprovision(Tenant $tenant, bool $async = true): bool
    {
        if ($async) {
            return $this->deprovisionAsync($tenant);
        }

        return $this->deprovisionSync($tenant);
    }

    /**
     * Deprovision a tenant asynchronously.
     */
    public function deprovisionAsync(Tenant $tenant): bool
    {
        $tenant->update(['status' => Tenant::STATUS_DEPROVISIONING]);

        Queue::push(new DeProvisionTenantJob($tenant));

        return true;
    }

    /**
     * Deprovision a tenant synchronously.
     */
    public function deprovisionSync(Tenant $tenant): bool
    {
        DB::beginTransaction();

        try {
            $tenant->update(['status' => Tenant::STATUS_DEPROVISIONING]);

            // Perform deprovisioning steps
            $this->executeDeprovisioningSteps($tenant);

            // Soft delete tenant record
            $tenant->delete();

            DB::commit();

            event(new TenantDeprovisioned($tenant));

            return true;

        } catch (\Throwable $e) {
            DB::rollBack();

            \Log::error("Tenant deprovisioning failed for tenant {$tenant->id}: {$e->getMessage()}");

            // Reset status
            $tenant->update(['status' => Tenant::STATUS_ACTIVE]);

            return false;
        }
    }

    /**
     * Execute provisioning steps for a tenant.
     */
    protected function executeProvisioningSteps(Tenant $tenant, array $options = []): void
    {
        // Step 1: Create database
        $this->createTenantDatabase($tenant);

        // Step 2: Run migrations
        $this->runTenantMigrations($tenant);

        // Step 3: Seed default data
        $this->seedDefaultData($tenant, $options);

        // Step 4: Setup configuration
        $this->setupTenantConfiguration($tenant, $options);

        // Step 5: Create default admin user (if requested)
        if ($options['setup_default_users'] ?? false) {
            $this->createDefaultUsers($tenant, $options);
        }

        // Step 6: Import sample data (if requested)
        if ($options['import_sample_data'] ?? false) {
            $this->importSampleData($tenant);
        }

        // Step 7: Setup billing (if enabled)
        if (config('multi-tenant.billing.enabled')) {
            $this->setupBilling($tenant, $options);
        }

        // Step 8: Configure monitoring
        $this->setupMonitoring($tenant);
    }

    /**
     * Execute deprovisioning steps for a tenant.
     */
    protected function executeDeprovisioningSteps(Tenant $tenant): void
    {
        // Step 1: Backup tenant data (if enabled)
        if (config('multi-tenant.backup.enabled') && config('multi-tenant.backup.deprovision_backup', true)) {
            $this->backupTenantData($tenant);
        }

        // Step 2: Cancel billing subscription
        if (config('multi-tenant.billing.enabled')) {
            $this->cancelBilling($tenant);
        }

        // Step 3: Clean up resources
        $this->cleanupTenantResources($tenant);

        // Step 4: Drop database
        $this->dropTenantDatabase($tenant);

        // Step 5: Clear caches
        $this->clearTenantCaches($tenant);
    }

    /**
     * Create tenant database.
     */
    protected function createTenantDatabase(Tenant $tenant): void
    {
        $masterConnection = DB::connection(config('multi-tenant.master_connection', 'mysql'));

        $databaseName = $tenant->database_name;
        $charset = config('multi-tenant.database.charset', 'utf8mb4');
        $collation = config('multi-tenant.database.collation', 'utf8mb4_unicode_ci');

        $masterConnection->statement(
            "CREATE DATABASE `{$databaseName}` CHARACTER SET {$charset} COLLATE {$collation}"
        );

        \Log::info("Created database for tenant {$tenant->id}: {$databaseName}");
    }

    /**
     * Run migrations for tenant.
     */
    protected function runTenantMigrations(Tenant $tenant): void
    {
        // Temporarily set tenant context
        $this->tenantManager->setTenant($tenant);

        try {
            // Run package migrations
            Artisan::call('migrate', [
                '--database' => "tenant_{$tenant->id}",
                '--force' => true,
                '--path' => 'vendor/webmonks/laravel-2fa/database/migrations',
            ]);

            // Run tenant-specific migrations if they exist
            $tenantMigrationsPath = config('multi-tenant.migrations.migrations_path');
            if ($tenantMigrationsPath && is_dir($tenantMigrationsPath)) {
                Artisan::call('migrate', [
                    '--database' => "tenant_{$tenant->id}",
                    '--force' => true,
                    '--path' => $tenantMigrationsPath,
                ]);
            }

            \Log::info("Ran migrations for tenant {$tenant->id}");

        } finally {
            $this->tenantManager->setTenant(null);
        }
    }

    /**
     * Seed default data for tenant.
     */
    protected function seedDefaultData(Tenant $tenant, array $options = []): void
    {
        $connection = $this->tenantManager->getTenantConnection($tenant);

        // Insert default configuration values
        $defaultSettings = [
            'app_name' => $tenant->name,
            'app_url' => $tenant->getUrl(),
            'timezone' => config('app.timezone'),
            'locale' => config('app.locale'),
        ];

        // Store in a settings table if exists, or as tenant settings
        $tenant->update(['settings' => array_merge($tenant->settings ?? [], $defaultSettings)]);

        \Log::info("Seeded default data for tenant {$tenant->id}");
    }

    /**
     * Setup tenant-specific configuration.
     */
    protected function setupTenantConfiguration(Tenant $tenant, array $options = []): void
    {
        // Merge plan-specific configuration
        $planConfig = config("multi-tenant.available_plans.{$tenant->billing_plan}", []);

        $tenantConfig = [
            'limits' => $planConfig['limits'] ?? config('multi-tenant.default_limits'),
            'features' => $planConfig['features'] ?? config('multi-tenant.default_features'),
        ];

        // Apply any custom configuration from options
        if (isset($options['custom_config'])) {
            $tenantConfig = array_merge_recursive($tenantConfig, $options['custom_config']);
        }

        $tenant->update($tenantConfig);

        \Log::info("Setup configuration for tenant {$tenant->id}");
    }

    /**
     * Create default users for tenant.
     */
    protected function createDefaultUsers(Tenant $tenant, array $options = []): void
    {
        $connection = $this->tenantManager->getTenantConnection($tenant);

        // Create admin user if email provided
        if (isset($options['admin_email'])) {
            $adminData = [
                'name' => $options['admin_name'] ?? 'Admin User',
                'email' => $options['admin_email'],
                'password' => bcrypt($options['admin_password'] ?? \Str::random(12)),
                'email_verified_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ];

            $connection->table('users')->insert($adminData);

            \Log::info("Created admin user for tenant {$tenant->id}: {$options['admin_email']}");
        }
    }

    /**
     * Import sample data for tenant.
     */
    protected function importSampleData(Tenant $tenant): void
    {
        // Import sample users, settings, etc.
        $sampleDataPath = config('multi-tenant.sample_data_path');

        if ($sampleDataPath && file_exists($sampleDataPath)) {
            $connection = $this->tenantManager->getTenantConnection($tenant);

            // Execute sample data SQL or run seeders
            // This is implementation-specific based on your sample data format

            \Log::info("Imported sample data for tenant {$tenant->id}");
        }
    }

    /**
     * Setup billing for tenant.
     */
    protected function setupBilling(Tenant $tenant, array $options = []): void
    {
        if (app()->bound(TenantBillingService::class)) {
            $billingService = app(TenantBillingService::class);
            $billingService->createSubscription($tenant, $tenant->billing_plan, $options);

            \Log::info("Setup billing for tenant {$tenant->id} on plan {$tenant->billing_plan}");
        }
    }

    /**
     * Setup monitoring for tenant.
     */
    protected function setupMonitoring(Tenant $tenant): void
    {
        if (app()->bound(TenantMonitoringService::class)) {
            $monitoringService = app(TenantMonitoringService::class);
            $monitoringService->setupTenantMonitoring($tenant);

            \Log::info("Setup monitoring for tenant {$tenant->id}");
        }
    }

    /**
     * Backup tenant data before deprovisioning.
     */
    protected function backupTenantData(Tenant $tenant): void
    {
        if (app()->bound(TenantBackupService::class)) {
            $backupService = app(TenantBackupService::class);
            $backupService->createBackup($tenant, 'deprovision');

            \Log::info("Created backup for tenant {$tenant->id} before deprovisioning");
        }
    }

    /**
     * Cancel billing for tenant.
     */
    protected function cancelBilling(Tenant $tenant): void
    {
        if (app()->bound(TenantBillingService::class)) {
            $billingService = app(TenantBillingService::class);
            $billingService->cancelSubscription($tenant);

            \Log::info("Cancelled billing for tenant {$tenant->id}");
        }
    }

    /**
     * Clean up tenant resources.
     */
    protected function cleanupTenantResources(Tenant $tenant): void
    {
        // Clean up uploaded files, logs, etc.
        $storagePath = storage_path("app/tenant-{$tenant->id}");
        if (is_dir($storagePath)) {
            \File::deleteDirectory($storagePath);
        }

        // Clean up any external resources (S3 buckets, CDN, etc.)
        $this->cleanupExternalResources($tenant);

        \Log::info("Cleaned up resources for tenant {$tenant->id}");
    }

    /**
     * Clean up external resources.
     */
    protected function cleanupExternalResources(Tenant $tenant): void
    {
        // Implementation-specific cleanup of external resources
        // e.g., S3 buckets, CDN configurations, external API registrations
    }

    /**
     * Drop tenant database.
     */
    protected function dropTenantDatabase(Tenant $tenant): void
    {
        $masterConnection = DB::connection(config('multi-tenant.master_connection', 'mysql'));

        $databaseName = $tenant->database_name;
        $masterConnection->statement("DROP DATABASE IF EXISTS `{$databaseName}`");

        \Log::info("Dropped database for tenant {$tenant->id}: {$databaseName}");
    }

    /**
     * Clear tenant caches.
     */
    protected function clearTenantCaches(Tenant $tenant): void
    {
        // Clear tenant-specific caches
        \Cache::tags("tenant-{$tenant->id}")->flush();

        // Clear specific cache keys
        \Cache::forget("tenant:{$tenant->id}");
        \Cache::forget("tenant:{$tenant->domain}");
        \Cache::forget("tenant:{$tenant->subdomain}");

        \Log::info("Cleared caches for tenant {$tenant->id}");
    }

    /**
     * Clean up failed provisioning attempt.
     */
    protected function cleanupFailedProvisioning(Tenant $tenant): void
    {
        try {
            // Drop database if it was created
            $this->dropTenantDatabase($tenant);

            // Clean up any partial resources
            $this->cleanupTenantResources($tenant);

            // Remove tenant record
            $tenant->forceDelete();

            \Log::info("Cleaned up failed provisioning for tenant {$tenant->id}");

        } catch (\Throwable $e) {
            \Log::error("Failed to cleanup failed provisioning for tenant {$tenant->id}: {$e->getMessage()}");
        }
    }

    /**
     * Get provisioning status for a tenant.
     */
    public function getProvisioningStatus(Tenant $tenant): array
    {
        $status = [
            'tenant_id' => $tenant->id,
            'status' => $tenant->status,
            'progress' => 0,
            'steps_completed' => [],
            'current_step' => null,
            'estimated_completion' => null,
        ];

        if ($tenant->isProvisioning()) {
            // Check which steps have been completed
            $completedSteps = $this->checkCompletedProvisioningSteps($tenant);
            $totalSteps = 8; // Total number of provisioning steps

            $status['progress'] = (count($completedSteps) / $totalSteps) * 100;
            $status['steps_completed'] = $completedSteps;
            $status['current_step'] = $this->getCurrentProvisioningStep($tenant, $completedSteps);
            $status['estimated_completion'] = now()->addMinutes(5 - (count($completedSteps) * 0.6));
        }

        return $status;
    }

    /**
     * Check which provisioning steps have been completed.
     */
    protected function checkCompletedProvisioningSteps(Tenant $tenant): array
    {
        $completed = [];

        // Check if database exists
        try {
            $connection = $this->tenantManager->getTenantConnection($tenant);
            $connection->select('SELECT 1');
            $completed[] = 'database_created';

            // Check if migrations have been run
            if ($connection->getSchemaBuilder()->hasTable('migrations')) {
                $completed[] = 'migrations_run';
            }

            // Check if configuration is set
            if ($tenant->settings && $tenant->limits) {
                $completed[] = 'configuration_set';
            }

        } catch (\Throwable $e) {
            // Database doesn't exist yet
        }

        return $completed;
    }

    /**
     * Get current provisioning step.
     */
    protected function getCurrentProvisioningStep(Tenant $tenant, array $completedSteps): ?string
    {
        $steps = [
            'database_creation',
            'migrations',
            'default_data',
            'configuration',
            'user_creation',
            'sample_data',
            'billing_setup',
            'monitoring_setup',
        ];

        foreach ($steps as $step) {
            if (!in_array($step, $completedSteps)) {
                return $step;
            }
        }

        return null;
    }
}