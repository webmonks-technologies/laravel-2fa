<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Exceptions;

use Exception;

/**
 * Tenant Maintenance Exception
 *
 * Thrown when attempting to access a tenant in maintenance mode.
 */
class TenantMaintenanceException extends Exception
{
    public function __construct(string $message = 'Tenant is in maintenance mode', int $code = 503, ?Exception $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}