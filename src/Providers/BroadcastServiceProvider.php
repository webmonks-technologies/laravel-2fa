<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;
use WebMonks\Laravel2FA\Broadcasting\TwoFactorChannel;
use WebMonks\Laravel2FA\Broadcasting\WebSocketAuthenticator;
use WebMonks\Laravel2FA\Broadcasting\EventFilter;
use WebMonks\Laravel2FA\Broadcasting\MetricsCollector;

class BroadcastServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->registerChannels();
        $this->registerAuthCallbacks();
        $this->registerEventFilters();
        $this->registerMetricsCollector();
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(WebSocketAuthenticator::class, function ($app) {
            return new WebSocketAuthenticator();
        });

        $this->app->singleton(EventFilter::class, function ($app) {
            return new EventFilter();
        });

        $this->app->singleton(MetricsCollector::class, function ($app) {
            return new MetricsCollector();
        });

        $this->app->singleton(TwoFactorChannel::class, function ($app) {
            return new TwoFactorChannel(
                $app->make(WebSocketAuthenticator::class),
                $app->make(EventFilter::class),
                $app->make(MetricsCollector::class)
            );
        });
    }

    /**
     * Register broadcasting channels
     */
    protected function registerChannels(): void
    {
        Broadcast::routes([
            'prefix' => 'api/v2/broadcasting',
            'middleware' => ['api', 'auth:api'],
        ]);

        // Two-factor authentication events channel
        Broadcast::channel('private-user.{userId}.two-factor', function ($user, $userId) {
            return $this->authorizePrivateUserChannel($user, (int) $userId);
        });

        // Audit events channel (admin only)
        Broadcast::channel('private-tenant.{tenantId}.audit', function ($user, $tenantId) {
            return $this->authorizeAuditChannel($user, $tenantId);
        });

        // Webhook events channel (webhook managers only)
        Broadcast::channel('private-tenant.{tenantId}.webhooks', function ($user, $tenantId) {
            return $this->authorizeWebhookChannel($user, $tenantId);
        });

        // Analytics events channel (analytics viewers only)
        Broadcast::channel('private-tenant.{tenantId}.analytics', function ($user, $tenantId) {
            return $this->authorizeAnalyticsChannel($user, $tenantId);
        });

        // System status channel (public)
        Broadcast::channel('system-status', function () {
            return true; // Public channel
        });

        // Real-time dashboard channel
        Broadcast::channel('private-tenant.{tenantId}.dashboard', function ($user, $tenantId) {
            return $this->authorizeDashboardChannel($user, $tenantId);
        });

        // API activity channel
        Broadcast::channel('private-user.{userId}.api-activity', function ($user, $userId) {
            return $this->authorizeApiActivityChannel($user, (int) $userId);
        });
    }

    /**
     * Register authentication callbacks
     */
    protected function registerAuthCallbacks(): void
    {
        $authenticator = $this->app->make(WebSocketAuthenticator::class);

        // Custom authentication for WebSocket connections
        Broadcast::authenticateUsing(function ($request, $channel) use ($authenticator) {
            return $authenticator->authenticate($request, $channel);
        });
    }

    /**
     * Register event filters
     */
    protected function registerEventFilters(): void
    {
        $eventFilter = $this->app->make(EventFilter::class);

        // Filter events before broadcasting
        $this->app['events']->listen('broadcasting.*', function ($eventName, $payload) use ($eventFilter) {
            return $eventFilter->filter($eventName, $payload);
        });
    }

    /**
     * Register metrics collector
     */
    protected function registerMetricsCollector(): void
    {
        if (config('broadcasting.monitoring.collect_metrics', true)) {
            $metricsCollector = $this->app->make(MetricsCollector::class);

            // Collect broadcasting metrics
            $this->app['events']->listen('broadcasting.*', function ($eventName, $payload) use ($metricsCollector) {
                $metricsCollector->collect($eventName, $payload);
            });
        }
    }

    /**
     * Authorize private user channel access
     */
    protected function authorizePrivateUserChannel($user, int $userId): bool
    {
        if (!$user) {
            return false;
        }

        // Users can only subscribe to their own channels unless they have admin role
        if ($user->id !== $userId && !$user->hasRole('admin')) {
            return false;
        }

        return true;
    }

    /**
     * Authorize audit channel access
     */
    protected function authorizeAuditChannel($user, string $tenantId): bool
    {
        if (!$user) {
            return false;
        }

        // Check tenant membership
        if ($user->tenant_id !== $tenantId) {
            return false;
        }

        // Require admin or audit-viewer role
        return $user->hasRole(['admin', 'audit-viewer']);
    }

    /**
     * Authorize webhook channel access
     */
    protected function authorizeWebhookChannel($user, string $tenantId): bool
    {
        if (!$user) {
            return false;
        }

        // Check tenant membership
        if ($user->tenant_id !== $tenantId) {
            return false;
        }

        // Require admin or webhook-manager role
        return $user->hasRole(['admin', 'webhook-manager']);
    }

    /**
     * Authorize analytics channel access
     */
    protected function authorizeAnalyticsChannel($user, string $tenantId): bool
    {
        if (!$user) {
            return false;
        }

        // Check tenant membership
        if ($user->tenant_id !== $tenantId) {
            return false;
        }

        // Require admin or analytics-viewer role
        return $user->hasRole(['admin', 'analytics-viewer']);
    }

    /**
     * Authorize dashboard channel access
     */
    protected function authorizeDashboardChannel($user, string $tenantId): bool
    {
        if (!$user) {
            return false;
        }

        // Check tenant membership
        if ($user->tenant_id !== $tenantId) {
            return false;
        }

        // Any authenticated user in the tenant can access dashboard
        return true;
    }

    /**
     * Authorize API activity channel access
     */
    protected function authorizeApiActivityChannel($user, int $userId): bool
    {
        if (!$user) {
            return false;
        }

        // Users can only see their own API activity unless they have admin role
        if ($user->id !== $userId && !$user->hasRole('admin')) {
            return false;
        }

        return true;
    }
}