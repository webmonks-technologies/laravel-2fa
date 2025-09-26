<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Exceptions;

use Exception;

/**
 * Tenant Not Found Exception
 *
 * Thrown when a tenant cannot be found or resolved.
 */
class TenantNotFoundException extends Exception
{
    public function __construct(string $message = 'Tenant not found', int $code = 404, ?Exception $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}