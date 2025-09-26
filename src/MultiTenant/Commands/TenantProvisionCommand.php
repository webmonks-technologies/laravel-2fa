<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Commands;

use Illuminate\Console\Command;
use WebMonks\Laravel2FA\Models\Tenant;
use WebMonks\Laravel2FA\MultiTenant\Services\TenantProvisioningService;

/**
 * Tenant Provision Command
 *
 * Provisions or re-provisions existing tenants.
 */
class TenantProvisionCommand extends Command
{
    protected $signature = 'tenant:provision
                            {tenant : The tenant ID or slug}
                            {--force : Force reprovisioning even if already active}
                            {--async : Provision asynchronously}
                            {--sample-data : Import sample data}
                            {--reset-admin : Reset admin user}';

    protected $description = 'Provision or re-provision a tenant';

    protected TenantProvisioningService $provisioningService;

    public function __construct(TenantProvisioningService $provisioningService)
    {
        parent::__construct();
        $this->provisioningService = $provisioningService;
    }

    public function handle(): int
    {
        $tenantIdentifier = $this->argument('tenant');
        $force = $this->option('force');
        $async = $this->option('async');
        $sampleData = $this->option('sample-data');
        $resetAdmin = $this->option('reset-admin');

        // Find tenant
        $tenant = $this->findTenant($tenantIdentifier);
        if (!$tenant) {
            $this->error("Tenant not found: {$tenantIdentifier}");
            return 1;
        }

        // Check if tenant needs provisioning
        if ($tenant->isActive() && !$force) {
            $this->error("Tenant is already active. Use --force to reprovision.");
            return 1;
        }

        if ($tenant->isProvisioning()) {
            $this->error("Tenant is currently being provisioned.");
            return 1;
        }

        $this->info("Provisioning tenant: {$tenant->name} (ID: {$tenant->id})");
        $this->info("Status: {$tenant->status}");
        $this->info("Plan: {$tenant->billing_plan}");

        if (!$this->confirm('Do you wish to continue?')) {
            $this->info('Operation cancelled.');
            return 0;
        }

        try {
            // Prepare options
            $options = [
                'import_sample_data' => $sampleData,
                'setup_default_users' => $resetAdmin,
            ];

            if ($resetAdmin) {
                $adminEmail = $this->ask('Admin email');
                $adminName = $this->ask('Admin name', 'Admin User');
                $adminPassword = $this->secret('Admin password (leave empty to auto-generate)');

                $options['admin_email'] = $adminEmail;
                $options['admin_name'] = $adminName;
                $options['admin_password'] = $adminPassword ?: \Str::random(12);

                if (!$adminPassword) {
                    $this->warn("Auto-generated password: {$options['admin_password']}");
                }
            }

            if ($async) {
                // Set to provisioning status and queue
                $tenant->update(['status' => Tenant::STATUS_PROVISIONING]);

                $tenant = $this->provisioningService->provisionAsync([
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'domain' => $tenant->domain,
                    'subdomain' => $tenant->subdomain,
                    'billing_plan' => $tenant->billing_plan,
                ], true);

                $this->info("Tenant queued for provisioning.");
                $this->info("Use 'tenant:status {$tenant->id}' to check progress.");
            } else {
                $this->info('Provisioning tenant...');

                // Sync provisioning
                $progressBar = $this->output->createProgressBar(8);

                $tenant = $this->provisioningService->provisionSync([
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'domain' => $tenant->domain,
                    'subdomain' => $tenant->subdomain,
                    'billing_plan' => $tenant->billing_plan,
                ], $options);

                $progressBar->finish();
                $this->newLine(2);

                $this->info("✓ Tenant successfully provisioned!");
                $this->info("Tenant URL: {$tenant->getUrl()}");

                if ($resetAdmin && isset($options['admin_email'])) {
                    $this->info("Admin Email: {$options['admin_email']}");
                }
            }

            return 0;

        } catch (\Throwable $e) {
            $this->error("Failed to provision tenant: {$e->getMessage()}");

            if ($this->getOutput()->isVerbose()) {
                $this->error($e->getTraceAsString());
            }

            return 1;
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
}