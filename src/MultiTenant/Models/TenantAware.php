<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use WebMonks\Laravel2FA\MultiTenant\Contracts\TenantManagerInterface;

/**
 * Tenant-Aware Model Trait
 *
 * Automatically handles tenant scoping and connection management for Eloquent models.
 */
trait TenantAware
{
    /**
     * Boot the tenant-aware trait.
     */
    public static function bootTenantAware()
    {
        static::addGlobalScope(new TenantScope);

        // Set tenant connection when creating models
        static::creating(function (Model $model) {
            if (!$model->getConnectionName() && app()->bound('tenant.manager')) {
                $tenantManager = app('tenant.manager');
                $tenant = $tenantManager->getCurrentTenant();

                if ($tenant) {
                    $model->setConnection("tenant_{$tenant->id}");
                }
            }
        });
    }

    /**
     * Get the tenant manager instance.
     */
    protected function getTenantManager(): ?TenantManagerInterface
    {
        if (app()->bound('tenant.manager')) {
            return app('tenant.manager');
        }

        return null;
    }

    /**
     * Get the current tenant.
     */
    public function getCurrentTenant()
    {
        $tenantManager = $this->getTenantManager();
        return $tenantManager ? $tenantManager->getCurrentTenant() : null;
    }

    /**
     * Scope query to exclude tenant-aware filtering.
     */
    public function scopeWithoutTenantScope(Builder $query)
    {
        return $query->withoutGlobalScope(TenantScope::class);
    }

    /**
     * Get the tenant connection for this model.
     */
    public function getTenantConnection()
    {
        $tenant = $this->getCurrentTenant();

        if (!$tenant) {
            return null;
        }

        return "tenant_{$tenant->id}";
    }

    /**
     * Set the tenant-specific connection.
     */
    public function setTenantConnection()
    {
        $connection = $this->getTenantConnection();

        if ($connection) {
            $this->setConnection($connection);
        }

        return $this;
    }

    /**
     * Create a new Eloquent query builder for the model with tenant connection.
     */
    public function newEloquentBuilder($query)
    {
        $builder = parent::newEloquentBuilder($query);

        // Ensure we're using the tenant connection
        if (!$this->getConnectionName()) {
            $connection = $this->getTenantConnection();
            if ($connection) {
                $this->setConnection($connection);
            }
        }

        return $builder;
    }

    /**
     * Get a new query builder instance for the connection.
     */
    protected function newBaseQueryBuilder()
    {
        // Ensure we're using the tenant connection
        if (!$this->getConnectionName()) {
            $connection = $this->getTenantConnection();
            if ($connection) {
                $this->setConnection($connection);
            }
        }

        return parent::newBaseQueryBuilder();
    }
}

/**
 * Tenant Scope
 *
 * Global scope that ensures tenant isolation at the query level.
 */
class TenantScope implements \Illuminate\Database\Eloquent\Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     */
    public function apply(Builder $builder, Model $model)
    {
        // The tenant isolation is handled by connection switching
        // rather than query filtering, so this scope is primarily
        // for ensuring the correct connection is used
        $this->ensureTenantConnection($builder, $model);
    }

    /**
     * Ensure the query uses the tenant connection.
     */
    protected function ensureTenantConnection(Builder $builder, Model $model)
    {
        if (!$model->getConnectionName() && app()->bound('tenant.manager')) {
            $tenantManager = app('tenant.manager');
            $tenant = $tenantManager->getCurrentTenant();

            if ($tenant) {
                $connectionName = "tenant_{$tenant->id}";
                $model->setConnection($connectionName);
                $builder->getQuery()->connection = app('db')->connection($connectionName);
            }
        }
    }

    /**
     * Extend the query builder with the needed functions.
     */
    public function extend(Builder $builder)
    {
        $builder->macro('withoutTenantScope', function (Builder $builder) {
            return $builder->withoutGlobalScope($this);
        });
    }
}