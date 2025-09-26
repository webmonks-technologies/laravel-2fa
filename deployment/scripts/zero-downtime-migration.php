<?php

declare(strict_types=1);

/**
 * Laravel 2FA Enterprise Zero-Downtime Migration System
 *
 * This script orchestrates database migrations with zero downtime by:
 * 1. Validating migration compatibility
 * 2. Creating database snapshots
 * 3. Running migrations in phases
 * 4. Validating data integrity
 * 5. Providing automatic rollback capabilities
 *
 * @author WebMonks Technologies
 * @version 1.2.0
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Database\Schema\Blueprint;

class ZeroDowntimeMigrationSystem
{
    private array $config;
    private string $snapshotId;
    private array $migrationPhases;
    private bool $dryRun;

    public function __construct(array $config = [])
    {
        $this->config = array_merge([
            'backup_enabled' => true,
            'validation_enabled' => true,
            'rollback_timeout' => 300, // 5 minutes
            'migration_timeout' => 1800, // 30 minutes
            'tenant_batch_size' => 100,
            'parallel_tenants' => 5,
        ], $config);

        $this->snapshotId = 'migration_' . date('Y_m_d_H_i_s') . '_' . uniqid();
        $this->dryRun = isset($_ENV['DRY_RUN']) && $_ENV['DRY_RUN'] === 'true';

        $this->initializeMigrationPhases();
    }

    /**
     * Execute zero-downtime migration process
     */
    public function execute(): bool
    {
        $this->log("Starting zero-downtime migration system v1.2.0");

        try {
            // Phase 1: Pre-migration validation
            $this->validatePreMigration();

            // Phase 2: Create database snapshot
            if ($this->config['backup_enabled']) {
                $this->createDatabaseSnapshot();
            }

            // Phase 3: Execute migration phases
            foreach ($this->migrationPhases as $phase => $migrations) {
                $this->executeMigrationPhase($phase, $migrations);
            }

            // Phase 4: Post-migration validation
            $this->validatePostMigration();

            // Phase 5: Multi-tenant migration
            $this->executeTenantMigrations();

            // Phase 6: Cleanup
            $this->cleanup();

            $this->log("Migration completed successfully");
            return true;

        } catch (Exception $e) {
            $this->log("Migration failed: " . $e->getMessage(), 'error');
            $this->rollback();
            return false;
        }
    }

    /**
     * Initialize migration phases for zero-downtime deployment
     */
    private function initializeMigrationPhases(): void
    {
        $this->migrationPhases = [
            // Phase 1: Backward compatible schema changes
            'schema_additions' => [
                '2024_01_08_000000_add_v1_2_columns_to_two_factor_auth_table.php',
                '2024_01_09_000000_create_feature_flags_table.php',
                '2024_01_10_000000_add_indexes_for_performance.php',
            ],

            // Phase 2: Data transformations (safe)
            'data_transformations' => [
                '2024_01_11_000000_migrate_legacy_recovery_codes.php',
                '2024_01_12_000000_update_analytics_data_structure.php',
                '2024_01_13_000000_normalize_tenant_configurations.php',
            ],

            // Phase 3: Feature activations
            'feature_activations' => [
                '2024_01_14_000000_enable_advanced_analytics.php',
                '2024_01_15_000000_activate_enterprise_sso.php',
                '2024_01_16_000000_initialize_audit_system.php',
            ],

            // Phase 4: Cleanup (after deployment)
            'cleanup_migrations' => [
                '2024_01_17_000000_remove_deprecated_columns.php',
                '2024_01_18_000000_cleanup_legacy_data.php',
            ],
        ];
    }

    /**
     * Validate system state before migration
     */
    private function validatePreMigration(): void
    {
        $this->log("Running pre-migration validation");

        // Check database connection
        if (!$this->testDatabaseConnection()) {
            throw new Exception("Database connection failed");
        }

        // Check required tables exist
        $requiredTables = [
            'two_factor_auth',
            'webauthn_credentials',
            'tenants',
            'migrations'
        ];

        foreach ($requiredTables as $table) {
            if (!Schema::hasTable($table)) {
                throw new Exception("Required table '{$table}' not found");
            }
        }

        // Check disk space for snapshots
        if ($this->config['backup_enabled']) {
            $this->validateDiskSpace();
        }

        // Validate migration files
        $this->validateMigrationFiles();

        $this->log("Pre-migration validation passed");
    }

    /**
     * Create database snapshot for rollback capability
     */
    private function createDatabaseSnapshot(): void
    {
        $this->log("Creating database snapshot: {$this->snapshotId}");

        if ($this->dryRun) {
            $this->log("[DRY RUN] Database snapshot would be created");
            return;
        }

        $database = config('database.connections.mysql.database');
        $snapshotPath = storage_path("snapshots/{$this->snapshotId}");

        // Create snapshot directory
        if (!is_dir(dirname($snapshotPath))) {
            mkdir(dirname($snapshotPath), 0755, true);
        }

        // Create MySQL dump
        $command = sprintf(
            'mysqldump --single-transaction --routines --triggers --host=%s --port=%s --user=%s --password=%s %s > %s',
            config('database.connections.mysql.host'),
            config('database.connections.mysql.port', 3306),
            config('database.connections.mysql.username'),
            config('database.connections.mysql.password'),
            $database,
            $snapshotPath . '.sql'
        );

        exec($command, $output, $returnCode);

        if ($returnCode !== 0) {
            throw new Exception("Database snapshot failed with code: {$returnCode}");
        }

        // Compress snapshot
        exec("gzip {$snapshotPath}.sql", $output, $returnCode);

        if ($returnCode !== 0) {
            throw new Exception("Snapshot compression failed");
        }

        $this->log("Database snapshot created successfully");
    }

    /**
     * Execute migration phase with error handling
     */
    private function executeMigrationPhase(string $phase, array $migrations): void
    {
        $this->log("Executing migration phase: {$phase}");

        foreach ($migrations as $migration) {
            $this->log("Running migration: {$migration}");

            if ($this->dryRun) {
                $this->log("[DRY RUN] Migration {$migration} would be executed");
                continue;
            }

            try {
                $startTime = microtime(true);

                // Run migration with timeout
                $command = "timeout {$this->config['migration_timeout']} php artisan migrate --path=database/migrations/{$migration} --force";
                exec($command, $output, $returnCode);

                $duration = microtime(true) - $startTime;

                if ($returnCode !== 0) {
                    throw new Exception("Migration {$migration} failed with code: {$returnCode}");
                }

                $this->log("Migration {$migration} completed in {$duration}s");

                // Validate migration result
                if ($this->config['validation_enabled']) {
                    $this->validateMigrationResult($migration);
                }

            } catch (Exception $e) {
                $this->log("Migration {$migration} failed: " . $e->getMessage(), 'error');
                throw $e;
            }
        }

        $this->log("Phase {$phase} completed successfully");
    }

    /**
     * Execute tenant-specific migrations in parallel
     */
    private function executeTenantMigrations(): void
    {
        $this->log("Starting multi-tenant migrations");

        // Get all tenants
        $tenants = DB::table('tenants')
            ->where('status', 'active')
            ->select('id', 'slug', 'database_name')
            ->get();

        if ($tenants->isEmpty()) {
            $this->log("No active tenants found, skipping tenant migrations");
            return;
        }

        $totalTenants = $tenants->count();
        $this->log("Found {$totalTenants} active tenants");

        // Process tenants in batches
        $tenantChunks = $tenants->chunk($this->config['tenant_batch_size']);
        $processedCount = 0;

        foreach ($tenantChunks as $chunk) {
            $this->processTenantChunk($chunk->toArray());
            $processedCount += count($chunk);
            $this->log("Processed {$processedCount}/{$totalTenants} tenants");
        }

        $this->log("Multi-tenant migrations completed");
    }

    /**
     * Process a chunk of tenants in parallel
     */
    private function processTenantChunk(array $tenants): void
    {
        $processes = [];
        $maxParallel = $this->config['parallel_tenants'];

        foreach (array_chunk($tenants, $maxParallel) as $batch) {
            foreach ($batch as $tenant) {
                if ($this->dryRun) {
                    $this->log("[DRY RUN] Would migrate tenant: {$tenant['slug']}");
                    continue;
                }

                $command = sprintf(
                    'php artisan tenant:migrate %s --force > %s 2>&1 &',
                    $tenant['id'],
                    storage_path("logs/tenant_migration_{$tenant['id']}.log")
                );

                $processes[] = [
                    'tenant_id' => $tenant['id'],
                    'command' => $command,
                    'started_at' => time()
                ];

                exec($command);
            }

            // Wait for batch to complete
            $this->waitForTenantMigrations($processes);
        }
    }

    /**
     * Wait for tenant migrations to complete
     */
    private function waitForTenantMigrations(array $processes): void
    {
        $timeout = time() + $this->config['migration_timeout'];

        while (time() < $timeout) {
            $completed = 0;

            foreach ($processes as $process) {
                $logFile = storage_path("logs/tenant_migration_{$process['tenant_id']}.log");

                if (file_exists($logFile) && strpos(file_get_contents($logFile), 'Migration completed') !== false) {
                    $completed++;
                }
            }

            if ($completed === count($processes)) {
                return; // All processes completed
            }

            sleep(5); // Check every 5 seconds
        }

        throw new Exception("Tenant migration timeout exceeded");
    }

    /**
     * Validate system state after migration
     */
    private function validatePostMigration(): void
    {
        $this->log("Running post-migration validation");

        // Check migration status
        $pendingMigrations = Artisan::call('migrate:status');
        if ($pendingMigrations !== 0) {
            throw new Exception("Migrations are still pending");
        }

        // Validate data integrity
        $this->validateDataIntegrity();

        // Check application health
        $this->validateApplicationHealth();

        $this->log("Post-migration validation passed");
    }

    /**
     * Validate data integrity after migration
     */
    private function validateDataIntegrity(): void
    {
        // Check two-factor auth data integrity
        $corruptedRecords = DB::table('two_factor_auth')
            ->whereNull('user_id')
            ->orWhereNull('secret')
            ->count();

        if ($corruptedRecords > 0) {
            throw new Exception("Found {$corruptedRecords} corrupted two_factor_auth records");
        }

        // Check tenant data consistency
        $orphanedTenants = DB::table('tenants')
            ->leftJoin('two_factor_auth', 'tenants.id', '=', 'two_factor_auth.tenant_id')
            ->whereNull('two_factor_auth.tenant_id')
            ->where('tenants.status', 'active')
            ->count();

        if ($orphanedTenants > 0) {
            $this->log("Warning: Found {$orphanedTenants} tenants without 2FA data", 'warning');
        }

        // Validate WebAuthn credentials
        $invalidCredentials = DB::table('webauthn_credentials')
            ->where('public_key', '')
            ->orWhere('credential_id', '')
            ->count();

        if ($invalidCredentials > 0) {
            throw new Exception("Found {$invalidCredentials} invalid WebAuthn credentials");
        }
    }

    /**
     * Validate application health endpoints
     */
    private function validateApplicationHealth(): void
    {
        $healthEndpoints = [
            '/health',
            '/ready',
            '/api/health',
        ];

        foreach ($healthEndpoints as $endpoint) {
            $url = config('app.url') . $endpoint;
            $response = $this->makeHealthCheck($url);

            if ($response['status'] !== 200) {
                throw new Exception("Health check failed for {$endpoint}: HTTP {$response['status']}");
            }
        }
    }

    /**
     * Rollback migration in case of failure
     */
    private function rollback(): void
    {
        $this->log("Starting migration rollback");

        if (!$this->config['backup_enabled']) {
            $this->log("No backup available, manual rollback required", 'warning');
            return;
        }

        try {
            $snapshotPath = storage_path("snapshots/{$this->snapshotId}.sql.gz");

            if (!file_exists($snapshotPath)) {
                throw new Exception("Snapshot file not found: {$snapshotPath}");
            }

            // Decompress snapshot
            exec("gunzip {$snapshotPath}", $output, $returnCode);
            if ($returnCode !== 0) {
                throw new Exception("Failed to decompress snapshot");
            }

            // Restore database
            $database = config('database.connections.mysql.database');
            $sqlFile = str_replace('.gz', '', $snapshotPath);

            $command = sprintf(
                'mysql --host=%s --port=%s --user=%s --password=%s %s < %s',
                config('database.connections.mysql.host'),
                config('database.connections.mysql.port', 3306),
                config('database.connections.mysql.username'),
                config('database.connections.mysql.password'),
                $database,
                $sqlFile
            );

            exec($command, $output, $returnCode);

            if ($returnCode !== 0) {
                throw new Exception("Database restore failed with code: {$returnCode}");
            }

            $this->log("Database restored successfully from snapshot");

            // Cleanup temp files
            unlink($sqlFile);

        } catch (Exception $e) {
            $this->log("Rollback failed: " . $e->getMessage(), 'error');
        }
    }

    /**
     * Cleanup temporary files and resources
     */
    private function cleanup(): void
    {
        $this->log("Cleaning up migration resources");

        // Remove old snapshots (keep last 5)
        $snapshotDir = storage_path('snapshots');
        if (is_dir($snapshotDir)) {
            $snapshots = glob($snapshotDir . '/migration_*.sql.gz');
            rsort($snapshots);

            $snapshotsToDelete = array_slice($snapshots, 5);
            foreach ($snapshotsToDelete as $snapshot) {
                unlink($snapshot);
            }
        }

        // Clean up migration logs
        $logDir = storage_path('logs');
        $migrationLogs = glob($logDir . '/tenant_migration_*.log');
        foreach ($migrationLogs as $log) {
            if (filemtime($log) < time() - 86400) { // 24 hours old
                unlink($log);
            }
        }

        $this->log("Cleanup completed");
    }

    /**
     * Test database connection
     */
    private function testDatabaseConnection(): bool
    {
        try {
            DB::connection()->getPdo();
            return true;
        } catch (Exception $e) {
            $this->log("Database connection failed: " . $e->getMessage(), 'error');
            return false;
        }
    }

    /**
     * Validate disk space for snapshots
     */
    private function validateDiskSpace(): void
    {
        $snapshotDir = storage_path('snapshots');
        $freeBytes = disk_free_space($snapshotDir);
        $requiredBytes = 1024 * 1024 * 1024; // 1GB minimum

        if ($freeBytes < $requiredBytes) {
            throw new Exception("Insufficient disk space for snapshot: {$freeBytes} bytes available, {$requiredBytes} required");
        }
    }

    /**
     * Validate migration files exist
     */
    private function validateMigrationFiles(): void
    {
        foreach ($this->migrationPhases as $phase => $migrations) {
            foreach ($migrations as $migration) {
                $migrationPath = database_path("migrations/{$migration}");
                if (!file_exists($migrationPath)) {
                    throw new Exception("Migration file not found: {$migrationPath}");
                }
            }
        }
    }

    /**
     * Validate individual migration result
     */
    private function validateMigrationResult(string $migration): void
    {
        // Check if migration was recorded in migrations table
        $migrationExists = DB::table('migrations')
            ->where('migration', str_replace('.php', '', $migration))
            ->exists();

        if (!$migrationExists) {
            throw new Exception("Migration {$migration} was not recorded in migrations table");
        }
    }

    /**
     * Make health check HTTP request
     */
    private function makeHealthCheck(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new Exception("Health check request failed: {$error}");
        }

        return ['status' => $httpCode, 'body' => $response];
    }

    /**
     * Log message with timestamp and level
     */
    private function log(string $message, string $level = 'info'): void
    {
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[{$timestamp}] [{$level}] {$message}";

        echo $logMessage . PHP_EOL;

        // Also log to file
        $logFile = storage_path("logs/zero-downtime-migration-{$this->snapshotId}.log");
        file_put_contents($logFile, $logMessage . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}

// CLI execution
if (php_sapi_name() === 'cli') {
    $config = [
        'backup_enabled' => !isset($_ENV['NO_BACKUP']),
        'validation_enabled' => !isset($_ENV['NO_VALIDATION']),
        'rollback_timeout' => (int)($_ENV['ROLLBACK_TIMEOUT'] ?? 300),
        'migration_timeout' => (int)($_ENV['MIGRATION_TIMEOUT'] ?? 1800),
        'tenant_batch_size' => (int)($_ENV['TENANT_BATCH_SIZE'] ?? 100),
        'parallel_tenants' => (int)($_ENV['PARALLEL_TENANTS'] ?? 5),
    ];

    $migrationSystem = new ZeroDowntimeMigrationSystem($config);
    $success = $migrationSystem->execute();

    exit($success ? 0 : 1);
}