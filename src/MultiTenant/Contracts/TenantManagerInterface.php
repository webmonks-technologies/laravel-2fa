<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Contracts;

use Illuminate\Database\ConnectionInterface;
use WebMonks\Laravel2FA\Models\Tenant;

/**
 * Tenant Manager Contract
 *
 * Defines the interface for managing multi-tenant operations.
 */
interface TenantManagerInterface
{
    /**
     * Set the current tenant context.
     */
    public function setTenant(?Tenant $tenant): void;

    /**
     * Get the current tenant.
     */
    public function getCurrentTenant(): ?Tenant;

    /**
     * Find tenant by identifier.
     */
    public function findTenant(string $identifier): ?Tenant;

    /**
     * Create a new tenant.
     */
    public function createTenant(array $tenantData): Tenant;

    /**
     * Get tenant database connection.
     */
    public function getTenantConnection(?Tenant $tenant = null): ConnectionInterface;

    /**
     * Get tenant-specific configuration.
     */
    public function getTenantConfig(string $key, $default = null);

    /**
     * Check if tenant has feature enabled.
     */
    public function hasFeature(string $feature): bool;

    /**
     * Check tenant resource limits.
     */
    public function checkLimit(string $resource, int $currentUsage): bool;

    /**
     * Get tenant usage statistics.
     */
    public function getTenantUsage(?Tenant $tenant = null): array;
}