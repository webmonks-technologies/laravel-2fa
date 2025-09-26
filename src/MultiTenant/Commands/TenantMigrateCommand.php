<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use WebMonks\Laravel2FA\Models\Tenant;
use WebMonks\Laravel2FA\MultiTenant\Contracts\TenantManagerInterface;

/**
 * Tenant Migrate Command
 *
 * Runs migrations for specific tenants or all tenants.
 */
class TenantMigrateCommand extends Command
{
    protected $signature = 'tenant:migrate
                            {tenant? : The tenant ID or slug (omit for all tenants)}
                            {--rollback : Rollback the last batch of migrations}
                            {--refresh : Rollback and re-run migrations}
                            {--fresh : Drop all tables and re-run migrations}
                            {--seed : Seed the database after migration}
                            {--force : Force the operation to run in production}
                            {--path= : The path to the migrations folder}
                            {--step= : Number of migration batches to rollback}';

    protected $description = 'Run database migrations for tenants';

    protected TenantManagerInterface $tenantManager;

    public function __construct(TenantManagerInterface $tenantManager)
    {
        parent::__construct();
        $this->tenantManager = $tenantManager;
    }

    public function handle(): int
    {
        $tenantIdentifier = $this->argument('tenant');
        $rollback = $this->option('rollback');
        $refresh = $this->option('refresh');
        $fresh = $this->option('fresh');
        $seed = $this->option('seed');
        $force = $this->option('force');
        $path = $this->option('path');
        $step = $this->option('step');

        if ($tenantIdentifier) {
            // Run for specific tenant
            $tenant = $this->findTenant($tenantIdentifier);
            if (!$tenant) {
                $this->error("Tenant not found: {$tenantIdentifier}");
                return 1;
            }

            return $this->migrateTenant($tenant, [
                'rollback' => $rollback,
                'refresh' => $refresh,
                'fresh' => $fresh,
                'seed' => $seed,
                'force' => $force,
                'path' => $path,
                'step' => $step,
            ]);
        } else {
            // Run for all tenants
            return $this->migrateAllTenants([
                'rollback' => $rollback,
                'refresh' => $refresh,
                'fresh' => $fresh,
                'seed' => $seed,
                'force' => $force,
                'path' => $path,
                'step' => $step,
            ]);
        }
    }

    protected function findTenant($identifier): ?Tenant
    {
        if (is_numeric($identifier)) {
            return Tenant::find($identifier);
        }

        return Tenant::where('slug', $identifier)
            ->orWhere('domain', $identifier)
            ->orWhere('subdomain', $identifier)
            ->first();
    }

    protected function migrateTenant(Tenant $tenant, array $options): int
    {
        $this->info("Running migrations for tenant: {$tenant->name} (ID: {$tenant->id})");

        if (!$tenant->isActive() && !$options['force']) {
            $this->warn("Tenant is not active (status: {$tenant->status}). Use --force to proceed.");
            return 1;
        }

        // Set tenant context
        $this->tenantManager->setTenant($tenant);

        try {
            $connectionName = "tenant_{$tenant->id}";

            if ($options['fresh']) {
                $this->runMigrationCommand('migrate:fresh', $connectionName, $options);
            } elseif ($options['refresh']) {
                $this->runMigrationCommand('migrate:refresh', $connectionName, $options);
            } elseif ($options['rollback']) {
                $this->runMigrationCommand('migrate:rollback', $connectionName, $options);
            } else {
                $this->runMigrationCommand('migrate', $connectionName, $options);
            }

            if ($options['seed']) {
                $this->runSeedCommand($connectionName);
            }

            $this->info("✓ Completed migrations for tenant: {$tenant->name}");
            return 0;

        } catch (\Throwable $e) {
            $this->error("✗ Failed to migrate tenant {$tenant->name}: {$e->getMessage()}");

            if ($this->getOutput()->isVerbose()) {
                $this->error($e->getTraceAsString());
            }

            return 1;

        } finally {
            // Clear tenant context
            $this->tenantManager->setTenant(null);
        }
    }

    protected function migrateAllTenants(array $options): int
    {
        $tenants = Tenant::where('status', Tenant::STATUS_ACTIVE)->get();

        if ($tenants->isEmpty()) {
            $this->info('No active tenants found.');
            return 0;
        }

        $this->info("Found {$tenants->count()} active tenant(s).");

        if (!$options['force'] && !$this->confirm('Do you want to run migrations for all tenants?')) {
            $this->info('Operation cancelled.');
            return 0;
        }

        $successful = 0;
        $failed = 0;

        $progressBar = $this->output->createProgressBar($tenants->count());

        foreach ($tenants as $tenant) {
            $progressBar->advance();

            $result = $this->migrateTenant($tenant, $options);

            if ($result === 0) {
                $successful++;
            } else {
                $failed++;
            }
        }

        $progressBar->finish();
        $this->newLine(2);

        $this->info("Migration summary:");
        $this->info("✓ Successful: {$successful}");

        if ($failed > 0) {
            $this->error("✗ Failed: {$failed}");
        }

        return $failed > 0 ? 1 : 0;
    }

    protected function runMigrationCommand(string $command, string $connection, array $options): void
    {
        $commandOptions = [
            '--database' => $connection,
            '--force' => $options['force'],
        ];

        if ($options['path']) {
            $commandOptions['--path'] = $options['path'];
        }

        if ($options['step'] && in_array($command, ['migrate:rollback'])) {
            $commandOptions['--step'] = $options['step'];
        }

        // Add seeding option for fresh and refresh commands
        if (in_array($command, ['migrate:fresh', 'migrate:refresh']) && $options['seed']) {
            $commandOptions['--seed'] = true;
        }

        $exitCode = Artisan::call($command, $commandOptions);

        if ($exitCode !== 0) {
            throw new \RuntimeException("Migration command failed with exit code: {$exitCode}");
        }

        // Output the migration results if verbose
        if ($this->getOutput()->isVerbose()) {
            $this->line(Artisan::output());
        }
    }

    protected function runSeedCommand(string $connection): void
    {
        $exitCode = Artisan::call('db:seed', [
            '--database' => $connection,
            '--force' => true,
        ]);

        if ($exitCode !== 0) {
            throw new \RuntimeException("Seeding failed with exit code: {$exitCode}");
        }

        if ($this->getOutput()->isVerbose()) {
            $this->line(Artisan::output());
        }
    }
}