<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use WebMonks\Laravel2FA\Models\Tenant;
use WebMonks\Laravel2FA\MultiTenant\Contracts\TenantManagerInterface;
use WebMonks\Laravel2FA\MultiTenant\Exceptions\TenantNotFoundException;
use WebMonks\Laravel2FA\MultiTenant\Exceptions\TenantConfigurationException;
use WebMonks\Laravel2FA\MultiTenant\Events\TenantActivated;
use WebMonks\Laravel2FA\MultiTenant\Events\TenantDeactivated;
use WebMonks\Laravel2FA\MultiTenant\Events\TenantCreated;

/**
 * Enterprise Multi-Tenant Manager
 *
 * Manages tenant lifecycle, database connections, and tenant-specific configurations.
 * Implements database-per-tenant strategy with connection pooling optimization.
 */
class TenantManager implements TenantManagerInterface
{
    protected ?Tenant $currentTenant = null;
    protected array $connectionPool = [];
    protected array $tenantConfigs = [];
    protected DatabaseManager $databaseManager;
    protected Application $app;

    public function __construct(Application $app, DatabaseManager $databaseManager)
    {
        $this->app = $app;
        $this->databaseManager = $databaseManager;
    }

    /**
     * Set the current tenant context.
     */
    public function setTenant(?Tenant $tenant): void
    {
        $previousTenant = $this->currentTenant;
        $this->currentTenant = $tenant;

        if ($tenant) {
            $this->switchDatabaseConnection($tenant);
            $this->loadTenantConfiguration($tenant);

            event(new TenantActivated($tenant, $previousTenant));
        } else {
            $this->switchToMasterConnection();
            $this->clearTenantConfiguration();

            if ($previousTenant) {
                event(new TenantDeactivated($previousTenant));
            }
        }
    }

    /**
     * Get the current tenant.
     */
    public function getCurrentTenant(): ?Tenant
    {
        return $this->currentTenant;
    }

    /**
     * Find tenant by identifier (domain, subdomain, or ID).
     */
    public function findTenant(string $identifier): ?Tenant
    {
        // Check cache first
        $cacheKey = "tenant:{$identifier}";
        if (Cache::has($cacheKey)) {
            $tenantData = Cache::get($cacheKey);
            return $tenantData ? new Tenant($tenantData) : null;
        }

        // Try to find by domain
        $tenant = Tenant::where('domain', $identifier)
            ->orWhere('subdomain', $identifier)
            ->orWhere('id', $identifier)
            ->first();

        // Cache the result (including null results to prevent repeated queries)
        Cache::put($cacheKey, $tenant?->toArray(), config('multi-tenant.cache.ttl', 3600));

        return $tenant;
    }

    /**
     * Create a new tenant with database and configuration.
     */
    public function createTenant(array $tenantData): Tenant
    {
        DB::beginTransaction();

        try {
            // Create tenant record
            $tenant = Tenant::create([
                'name' => $tenantData['name'],
                'slug' => $tenantData['slug'] ?? \Str::slug($tenantData['name']),
                'domain' => $tenantData['domain'] ?? null,
                'subdomain' => $tenantData['subdomain'] ?? $tenantData['slug'],
                'database_name' => $tenantData['database_name'] ?? $this->generateDatabaseName($tenantData['slug']),
                'status' => $tenantData['status'] ?? 'active',
                'settings' => $tenantData['settings'] ?? [],
                'limits' => $tenantData['limits'] ?? $this->getDefaultLimits(),
                'features' => $tenantData['features'] ?? $this->getDefaultFeatures(),
                'billing_plan' => $tenantData['billing_plan'] ?? 'basic',
                'provisioned_at' => now(),
            ]);

            // Create tenant database
            $this->createTenantDatabase($tenant);

            // Run tenant migrations
            $this->runTenantMigrations($tenant);

            // Setup tenant-specific configuration
            $this->setupTenantConfiguration($tenant, $tenantData['config'] ?? []);

            DB::commit();

            // Clear cache
            $this->clearTenantCache($tenant);

            event(new TenantCreated($tenant));

            return $tenant;

        } catch (\Throwable $e) {
            DB::rollBack();

            // Cleanup on failure
            if (isset($tenant)) {
                $this->cleanupTenantDatabase($tenant);
            }

            throw new TenantConfigurationException(
                "Failed to create tenant: {$e->getMessage()}",
                0,
                $e
            );
        }
    }

    /**
     * Get tenant database connection.
     */
    public function getTenantConnection(?Tenant $tenant = null): ConnectionInterface
    {
        $tenant = $tenant ?? $this->getCurrentTenant();

        if (!$tenant) {
            throw new TenantNotFoundException('No tenant context set');
        }

        $connectionName = "tenant_{$tenant->id}";

        // Check connection pool
        if (isset($this->connectionPool[$connectionName])) {
            $connection = $this->connectionPool[$connectionName];

            // Test connection health
            if ($this->isConnectionHealthy($connection)) {
                return $connection;
            }

            // Remove unhealthy connection from pool
            unset($this->connectionPool[$connectionName]);
        }

        // Create new connection
        $connection = $this->createTenantConnection($tenant);
        $this->connectionPool[$connectionName] = $connection;

        return $connection;
    }

    /**
     * Get tenant-specific configuration.
     */
    public function getTenantConfig(string $key, $default = null)
    {
        if (!$this->currentTenant) {
            return $default;
        }

        $tenantId = $this->currentTenant->id;

        if (!isset($this->tenantConfigs[$tenantId])) {
            $this->loadTenantConfiguration($this->currentTenant);
        }

        return data_get($this->tenantConfigs[$tenantId], $key, $default);
    }

    /**
     * Check if tenant has feature enabled.
     */
    public function hasFeature(string $feature): bool
    {
        if (!$this->currentTenant) {
            return false;
        }

        return in_array($feature, $this->currentTenant->features ?? []);
    }

    /**
     * Check tenant resource limits.
     */
    public function checkLimit(string $resource, int $currentUsage): bool
    {
        if (!$this->currentTenant) {
            return true; // No tenant context, allow
        }

        $limit = data_get($this->currentTenant->limits, $resource);

        if ($limit === null || $limit === -1) {
            return true; // No limit set or unlimited
        }

        return $currentUsage < $limit;
    }

    /**
     * Get tenant usage statistics.
     */
    public function getTenantUsage(?Tenant $tenant = null): array
    {
        $tenant = $tenant ?? $this->getCurrentTenant();

        if (!$tenant) {
            return [];
        }

        $cacheKey = "tenant_usage:{$tenant->id}";

        return Cache::remember($cacheKey, 300, function() use ($tenant) {
            $connection = $this->getTenantConnection($tenant);

            return [
                'users' => $connection->table('users')->count(),
                'two_factor_enabled_users' => $connection->table('two_factor_auth')
                    ->where('enabled', true)
                    ->distinct('user_id')
                    ->count(),
                'sms_sent_today' => $connection->table('two_factor_analytics_events')
                    ->where('event_type', 'sms_sent')
                    ->whereDate('created_at', today())
                    ->count(),
                'total_2fa_attempts_today' => $connection->table('two_factor_analytics_events')
                    ->where('event_type', 'verification_attempt')
                    ->whereDate('created_at', today())
                    ->count(),
                'storage_size_mb' => $this->calculateDatabaseSize($tenant),
                'api_requests_today' => $this->getApiUsageToday($tenant),
            ];
        });
    }

    /**
     * Switch to tenant database connection.
     */
    protected function switchDatabaseConnection(Tenant $tenant): void
    {
        $connectionName = "tenant_{$tenant->id}";

        // Configure database connection
        Config::set("database.connections.{$connectionName}", [
            'driver' => config('multi-tenant.database.driver', 'mysql'),
            'host' => config('multi-tenant.database.host', '127.0.0.1'),
            'port' => config('multi-tenant.database.port', '3306'),
            'database' => $tenant->database_name,
            'username' => config('multi-tenant.database.username'),
            'password' => config('multi-tenant.database.password'),
            'unix_socket' => config('multi-tenant.database.unix_socket', ''),
            'charset' => config('multi-tenant.database.charset', 'utf8mb4'),
            'collation' => config('multi-tenant.database.collation', 'utf8mb4_unicode_ci'),
            'prefix' => config('multi-tenant.database.prefix', ''),
            'strict' => config('multi-tenant.database.strict', true),
            'engine' => config('multi-tenant.database.engine', null),
            'options' => config('multi-tenant.database.options', []),
        ]);

        // Set as default connection
        Config::set('database.default', $connectionName);

        // Clear resolved connections to force reconnection
        $this->databaseManager->purge($connectionName);
    }

    /**
     * Switch back to master database connection.
     */
    protected function switchToMasterConnection(): void
    {
        Config::set('database.default', config('multi-tenant.master_connection', 'mysql'));
    }

    /**
     * Load tenant-specific configuration.
     */
    protected function loadTenantConfiguration(Tenant $tenant): void
    {
        $cacheKey = "tenant_config:{$tenant->id}";

        $config = Cache::remember($cacheKey, 3600, function() use ($tenant) {
            // Merge default config with tenant-specific overrides
            $defaultConfig = config('two-factor');
            $tenantOverrides = $tenant->settings ?? [];

            return array_merge_recursive($defaultConfig, $tenantOverrides);
        });

        $this->tenantConfigs[$tenant->id] = $config;

        // Apply tenant config to runtime
        Config::set('two-factor', $config);
    }

    /**
     * Clear tenant configuration.
     */
    protected function clearTenantConfiguration(): void
    {
        // Reset to default configuration
        Config::set('two-factor', config('two-factor-default', config('two-factor')));
    }

    /**
     * Create tenant database.
     */
    protected function createTenantDatabase(Tenant $tenant): void
    {
        $masterConnection = $this->databaseManager->connection(
            config('multi-tenant.master_connection', 'mysql')
        );

        $databaseName = $tenant->database_name;
        $charset = config('multi-tenant.database.charset', 'utf8mb4');
        $collation = config('multi-tenant.database.collation', 'utf8mb4_unicode_ci');

        $masterConnection->statement(
            "CREATE DATABASE `{$databaseName}` CHARACTER SET {$charset} COLLATE {$collation}"
        );
    }

    /**
     * Run migrations for tenant database.
     */
    protected function runTenantMigrations(Tenant $tenant): void
    {
        $originalConnection = Config::get('database.default');

        try {
            $this->switchDatabaseConnection($tenant);

            // Run core Laravel migrations if needed
            if (config('multi-tenant.run_core_migrations', false)) {
                \Artisan::call('migrate', [
                    '--force' => true,
                    '--path' => 'database/migrations',
                ]);
            }

            // Run package migrations
            \Artisan::call('migrate', [
                '--force' => true,
                '--path' => 'vendor/webmonks/laravel-2fa/database/migrations',
            ]);

            // Run tenant-specific migrations if any
            $tenantMigrationsPath = config('multi-tenant.migrations_path');
            if ($tenantMigrationsPath && is_dir($tenantMigrationsPath)) {
                \Artisan::call('migrate', [
                    '--force' => true,
                    '--path' => $tenantMigrationsPath,
                ]);
            }

        } finally {
            Config::set('database.default', $originalConnection);
        }
    }

    /**
     * Setup tenant-specific configuration.
     */
    protected function setupTenantConfiguration(Tenant $tenant, array $config): void
    {
        $tenant->update(['settings' => $config]);
        $this->clearTenantCache($tenant);
    }

    /**
     * Create tenant database connection.
     */
    protected function createTenantConnection(Tenant $tenant): ConnectionInterface
    {
        $connectionName = "tenant_{$tenant->id}";
        return $this->databaseManager->connection($connectionName);
    }

    /**
     * Check if database connection is healthy.
     */
    protected function isConnectionHealthy(ConnectionInterface $connection): bool
    {
        try {
            $connection->select('SELECT 1');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Generate unique database name for tenant.
     */
    protected function generateDatabaseName(string $slug): string
    {
        $prefix = config('multi-tenant.database.tenant_prefix', 'tenant_');
        return $prefix . $slug . '_' . substr(md5(uniqid()), 0, 8);
    }

    /**
     * Get default resource limits for new tenants.
     */
    protected function getDefaultLimits(): array
    {
        return config('multi-tenant.default_limits', [
            'users' => 100,
            'sms_per_month' => 1000,
            'api_requests_per_day' => 10000,
            'storage_mb' => 100,
            'two_factor_methods' => ['email', 'totp'],
        ]);
    }

    /**
     * Get default features for new tenants.
     */
    protected function getDefaultFeatures(): array
    {
        return config('multi-tenant.default_features', [
            'email_2fa',
            'totp_2fa',
            'recovery_codes',
            'basic_analytics',
        ]);
    }

    /**
     * Calculate database size for tenant.
     */
    protected function calculateDatabaseSize(Tenant $tenant): float
    {
        try {
            $connection = $this->getTenantConnection($tenant);

            $result = $connection->select(
                "SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size_mb
                 FROM information_schema.tables
                 WHERE table_schema = ?",
                [$tenant->database_name]
            );

            return $result[0]->size_mb ?? 0.0;
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /**
     * Get API usage for today.
     */
    protected function getApiUsageToday(Tenant $tenant): int
    {
        // This would integrate with your API rate limiting system
        // For now, return a placeholder
        return 0;
    }

    /**
     * Cleanup tenant database on failure.
     */
    protected function cleanupTenantDatabase(Tenant $tenant): void
    {
        try {
            $masterConnection = $this->databaseManager->connection(
                config('multi-tenant.master_connection', 'mysql')
            );

            $masterConnection->statement("DROP DATABASE IF EXISTS `{$tenant->database_name}`");
        } catch (\Throwable $e) {
            // Log but don't throw - this is cleanup
            \Log::warning("Failed to cleanup tenant database: {$e->getMessage()}");
        }
    }

    /**
     * Clear tenant cache.
     */
    protected function clearTenantCache(Tenant $tenant): void
    {
        Cache::forget("tenant:{$tenant->domain}");
        Cache::forget("tenant:{$tenant->subdomain}");
        Cache::forget("tenant:{$tenant->id}");
        Cache::forget("tenant_config:{$tenant->id}");
        Cache::forget("tenant_usage:{$tenant->id}");
    }
}