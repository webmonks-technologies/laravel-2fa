<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Commands;

use Illuminate\Console\Command;
use WebMonks\Laravel2FA\MultiTenant\Services\TenantProvisioningService;
use WebMonks\Laravel2FA\Models\Tenant;

/**
 * Tenant Create Command
 *
 * Creates and provisions a new tenant via Artisan command.
 */
class TenantCreateCommand extends Command
{
    protected $signature = 'tenant:create
                            {name : The tenant name}
                            {--slug= : The tenant slug (auto-generated if not provided)}
                            {--domain= : The tenant domain}
                            {--subdomain= : The tenant subdomain}
                            {--plan=basic : The billing plan}
                            {--admin-email= : Admin user email}
                            {--admin-name= : Admin user name}
                            {--admin-password= : Admin user password}
                            {--async : Provision asynchronously}
                            {--sample-data : Import sample data}
                            {--no-welcome-email : Skip welcome email}';

    protected $description = 'Create and provision a new tenant';

    protected TenantProvisioningService $provisioningService;

    public function __construct(TenantProvisioningService $provisioningService)
    {
        parent::__construct();
        $this->provisioningService = $provisioningService;
    }

    public function handle(): int
    {
        $name = $this->argument('name');
        $slug = $this->option('slug') ?: \Str::slug($name);
        $domain = $this->option('domain');
        $subdomain = $this->option('subdomain') ?: $slug;
        $plan = $this->option('plan');
        $async = $this->option('async');
        $sampleData = $this->option('sample-data');
        $noWelcomeEmail = $this->option('no-welcome-email');

        // Validate inputs
        if (!$domain && !$subdomain) {
            $this->error('Either domain or subdomain must be provided');
            return 1;
        }

        // Check if tenant already exists
        if (Tenant::where('slug', $slug)->orWhere('domain', $domain)->orWhere('subdomain', $subdomain)->exists()) {
            $this->error('Tenant with this slug, domain, or subdomain already exists');
            return 1;
        }

        // Validate billing plan
        $availablePlans = array_keys(config('multi-tenant.available_plans', []));
        if (!in_array($plan, $availablePlans)) {
            $this->error("Invalid billing plan. Available plans: " . implode(', ', $availablePlans));
            return 1;
        }

        $this->info("Creating tenant: {$name}");
        $this->info("Slug: {$slug}");
        $this->info("Domain: " . ($domain ?: 'N/A'));
        $this->info("Subdomain: " . ($subdomain ?: 'N/A'));
        $this->info("Plan: {$plan}");

        if (!$this->confirm('Do you wish to continue?')) {
            $this->info('Operation cancelled.');
            return 0;
        }

        try {
            // Prepare tenant data
            $tenantData = [
                'name' => $name,
                'slug' => $slug,
                'domain' => $domain,
                'subdomain' => $subdomain,
                'billing_plan' => $plan,
            ];

            // Prepare provisioning options
            $options = [
                'setup_default_users' => (bool) $this->option('admin-email'),
                'admin_email' => $this->option('admin-email'),
                'admin_name' => $this->option('admin-name') ?: 'Admin User',
                'admin_password' => $this->option('admin-password') ?: \Str::random(12),
                'import_sample_data' => $sampleData,
                'send_welcome_email' => !$noWelcomeEmail,
            ];

            // Create tenant
            if ($async) {
                $tenant = $this->provisioningService->provisionAsync($tenantData, !$noWelcomeEmail);
                $this->info("Tenant created and queued for provisioning. ID: {$tenant->id}");
                $this->info("Use 'tenant:status {$tenant->id}' to check provisioning progress.");
            } else {
                $this->info('Provisioning tenant...');
                $progressBar = $this->output->createProgressBar(8);

                $tenant = $this->provisioningService->provisionSync($tenantData, $options);

                $progressBar->finish();
                $this->newLine(2);

                $this->info("Tenant successfully created and provisioned!");
                $this->info("Tenant ID: {$tenant->id}");
                $this->info("Database: {$tenant->database_name}");

                if ($options['admin_email']) {
                    $this->info("Admin Email: {$options['admin_email']}");
                    if (!$this->option('admin-password')) {
                        $this->warn("Admin Password: {$options['admin_password']} (auto-generated)");
                    }
                }

                $this->info("Tenant URL: {$tenant->getUrl()}");
            }

            return 0;

        } catch (\Throwable $e) {
            $this->error("Failed to create tenant: {$e->getMessage()}");

            if ($this->getOutput()->isVerbose()) {
                $this->error($e->getTraceAsString());
            }

            return 1;
        }
    }
}