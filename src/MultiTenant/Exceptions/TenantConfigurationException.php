<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Exceptions;

use Exception;

/**
 * Tenant Configuration Exception
 *
 * Thrown when there are tenant configuration or setup errors.
 */
class TenantConfigurationException extends Exception
{
    public function __construct(string $message = 'Tenant configuration error', int $code = 500, ?Exception $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}