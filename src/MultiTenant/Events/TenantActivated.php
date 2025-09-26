<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use WebMonks\Laravel2FA\Models\Tenant;

/**
 * Tenant Activated Event
 *
 * Fired when a tenant context is activated.
 */
class TenantActivated
{
    use Dispatchable, SerializesModels;

    public Tenant $tenant;
    public ?Tenant $previousTenant;

    /**
     * Create a new event instance.
     */
    public function __construct(Tenant $tenant, ?Tenant $previousTenant = null)
    {
        $this->tenant = $tenant;
        $this->previousTenant = $previousTenant;
    }
}