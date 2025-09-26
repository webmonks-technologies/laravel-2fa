<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;
use WebMonks\Laravel2FA\MultiTenant\Contracts\TenantManagerInterface;
use WebMonks\Laravel2FA\MultiTenant\Services\TenantLimitService;
use WebMonks\Laravel2FA\MultiTenant\Services\TenantProvisioningService;
use WebMonks\Laravel2FA\MultiTenant\Services\TenantBillingService;
use WebMonks\Laravel2FA\MultiTenant\Services\TenantBackupService;
use WebMonks\Laravel2FA\MultiTenant\Services\TenantMonitoringService;
use WebMonks\Laravel2FA\MultiTenant\Middleware\TenantResolver;
use WebMonks\Laravel2FA\MultiTenant\Middleware\EnforceTenantLimits;
use WebMonks\Laravel2FA\MultiTenant\Commands\TenantCreateCommand;
use WebMonks\Laravel2FA\MultiTenant\Commands\TenantMigrateCommand;
use WebMonks\Laravel2FA\MultiTenant\Commands\TenantListCommand;
use WebMonks\Laravel2FA\MultiTenant\Commands\TenantProvisionCommand;
use WebMonks\Laravel2FA\MultiTenant\Commands\TenantBackupCommand;
use WebMonks\Laravel2FA\MultiTenant\Commands\TenantMonitorCommand;

/**
 * Multi-Tenant Service Provider
 *
 * Registers all multi-tenant services, middleware, and commands.
 */
class MultiTenantServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../../config/multi-tenant.php',
            'multi-tenant'
        );

        // Register core tenant manager
        $this->registerTenantManager();

        // Register tenant services
        $this->registerTenantServices();

        // Register middleware
        $this->registerMiddleware();
    }

    /**
     * Register the tenant manager.
     */
    protected function registerTenantManager(): void
    {
        $this->app->singleton(TenantManagerInterface::class, function (Application $app) {
            return new TenantManager(
                $app,
                $app->make(DatabaseManager::class)
            );
        });

        $this->app->alias(TenantManagerInterface::class, 'tenant.manager');
    }

    /**
     * Register tenant-related services.
     */
    protected function registerTenantServices(): void
    {
        // Tenant Limit Service
        $this->app->singleton(TenantLimitService::class, function (Application $app) {
            return new TenantLimitService(
                $app->make(TenantManagerInterface::class)
            );
        });

        // Tenant Provisioning Service
        $this->app->singleton(TenantProvisioningService::class, function (Application $app) {
            return new TenantProvisioningService(
                $app->make(TenantManagerInterface::class)
            );
        });

        // Tenant Billing Service
        if (config('multi-tenant.billing.enabled', false)) {
            $this->app->singleton(TenantBillingService::class, function (Application $app) {
                return new TenantBillingService(
                    $app->make(TenantManagerInterface::class)
                );
            });
        }

        // Tenant Backup Service
        if (config('multi-tenant.backup.enabled', false)) {
            $this->app->singleton(TenantBackupService::class, function (Application $app) {
                return new TenantBackupService(
                    $app->make(TenantManagerInterface::class)
                );
            });
        }

        // Tenant Monitoring Service
        if (config('multi-tenant.monitoring.enabled', true)) {
            $this->app->singleton(TenantMonitoringService::class, function (Application $app) {
                return new TenantMonitoringService(
                    $app->make(TenantManagerInterface::class)
                );
            });
        }
    }

    /**
     * Register middleware.
     */
    protected function registerMiddleware(): void
    {
        $this->app->singleton(TenantResolver::class, function (Application $app) {
            return new TenantResolver(
                $app->make(TenantManagerInterface::class)
            );
        });

        $this->app->singleton(EnforceTenantLimits::class, function (Application $app) {
            return new EnforceTenantLimits(
                $app->make(TenantManagerInterface::class),
                $app->make(TenantLimitService::class)
            );
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->registerPublishing();
        $this->registerCommands();
        $this->registerRoutes();
        $this->registerMiddlewareAliases();
        $this->registerMigrations();
        $this->registerViews();

        // Register event listeners
        $this->registerEventListeners();
    }

    /**
     * Register the package's publishable resources.
     */
    protected function registerPublishing(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../../config/multi-tenant.php' => config_path('multi-tenant.php'),
            ], 'multi-tenant-config');

            $this->publishes([
                __DIR__.'/../../database/migrations' => database_path('migrations'),
            ], 'multi-tenant-migrations');

            $this->publishes([
                __DIR__.'/../../resources/views/tenant' => resource_path('views/vendor/two-factor/tenant'),
            ], 'multi-tenant-views');

            // Publish example tenant migrations
            $this->publishes([
                __DIR__.'/../../database/migrations/tenant' => database_path('migrations/tenant'),
            ], 'multi-tenant-example-migrations');
        }
    }

    /**
     * Register the package's Artisan commands.
     */
    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                TenantCreateCommand::class,
                TenantMigrateCommand::class,
                TenantListCommand::class,
                TenantProvisionCommand::class,
            ]);

            if (config('multi-tenant.backup.enabled', false)) {
                $this->commands([TenantBackupCommand::class]);
            }

            if (config('multi-tenant.monitoring.enabled', true)) {
                $this->commands([TenantMonitorCommand::class]);
            }
        }
    }

    /**
     * Register the package's routes.
     */
    protected function registerRoutes(): void
    {
        if (config('multi-tenant.routes.enabled', true)) {
            Route::prefix(config('multi-tenant.routes.prefix', 'tenant'))
                ->middleware(config('multi-tenant.routes.middleware', ['web', 'auth']))
                ->name('tenant.')
                ->group(__DIR__.'/../../routes/tenant.php');
        }

        // Register API routes for tenant management
        if (config('multi-tenant.api.enabled', true)) {
            Route::prefix(config('multi-tenant.api.prefix', 'api/tenant'))
                ->middleware(config('multi-tenant.api.middleware', ['api', 'auth:sanctum']))
                ->name('tenant.api.')
                ->group(__DIR__.'/../../routes/tenant-api.php');
        }
    }

    /**
     * Register middleware aliases.
     */
    protected function registerMiddlewareAliases(): void
    {
        $router = $this->app['router'];

        $router->aliasMiddleware('tenant.resolve', TenantResolver::class);
        $router->aliasMiddleware('tenant.limits', EnforceTenantLimits::class);

        // Register middleware groups
        $router->middlewareGroup('tenant', [
            'tenant.resolve',
        ]);

        $router->middlewareGroup('tenant.protected', [
            'tenant.resolve',
            'tenant.limits',
        ]);
    }

    /**
     * Register the package's migrations.
     */
    protected function registerMigrations(): void
    {
        if (config('multi-tenant.load_migrations', true)) {
            $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');
        }
    }

    /**
     * Register the package's views.
     */
    protected function registerViews(): void
    {
        $this->loadViewsFrom(__DIR__.'/../../resources/views/tenant', 'two-factor');
    }

    /**
     * Register event listeners.
     */
    protected function registerEventListeners(): void
    {
        // Listen for tenant events and perform necessary actions
        $events = $this->app['events'];

        // Tenant created event
        $events->listen(
            \WebMonks\Laravel2FA\MultiTenant\Events\TenantCreated::class,
            function ($event) {
                // Log tenant creation
                \Log::info('Tenant created', [
                    'tenant_id' => $event->tenant->id,
                    'tenant_name' => $event->tenant->name,
                    'billing_plan' => $event->tenant->billing_plan,
                ]);

                // Send welcome email or notification
                if (config('multi-tenant.notifications.welcome_email', true)) {
                    // Dispatch welcome email job
                }
            }
        );

        // Tenant activated event
        $events->listen(
            \WebMonks\Laravel2FA\MultiTenant\Events\TenantActivated::class,
            function ($event) {
                // Set tenant-specific cache tags
                if (config('multi-tenant.cache.tenant_specific', true)) {
                    // Configure cache tags for this request
                }
            }
        );

        // Listen for approaching limits
        $events->listen(
            'tenant.limit.approaching',
            function ($tenantId, $resource, $percentage) {
                \Log::warning('Tenant approaching limit', [
                    'tenant_id' => $tenantId,
                    'resource' => $resource,
                    'usage_percentage' => $percentage,
                ]);

                // Send notification to tenant admin
                // Dispatch upgrade suggestion email
            }
        );

        // Listen for limit exceeded events
        $events->listen(
            'tenant.limit.exceeded',
            function ($tenantId, $resource) {
                \Log::error('Tenant limit exceeded', [
                    'tenant_id' => $tenantId,
                    'resource' => $resource,
                ]);

                // Suspend tenant if critical limit exceeded
                // Send urgent notification
            }
        );
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [
            TenantManagerInterface::class,
            'tenant.manager',
            TenantLimitService::class,
            TenantProvisioningService::class,
            TenantBillingService::class,
            TenantBackupService::class,
            TenantMonitoringService::class,
            TenantResolver::class,
            EnforceTenantLimits::class,
        ];
    }
}