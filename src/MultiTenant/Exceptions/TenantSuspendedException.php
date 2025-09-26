<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Exceptions;

use Exception;

/**
 * Tenant Suspended Exception
 *
 * Thrown when attempting to access a suspended tenant.
 */
class TenantSuspendedException extends Exception
{
    public function __construct(string $message = 'Tenant is suspended', int $code = 403, ?Exception $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}