<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use WebMonks\Laravel2FA\Models\Tenant;

/**
 * Tenant Created Event
 *
 * Fired when a new tenant is created.
 */
class TenantCreated
{
    use Dispatchable, SerializesModels;

    public Tenant $tenant;

    /**
     * Create a new event instance.
     */
    public function __construct(Tenant $tenant)
    {
        $this->tenant = $tenant;
    }
}