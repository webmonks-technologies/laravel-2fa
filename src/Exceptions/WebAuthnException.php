<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Exceptions;

use Exception;
use Throwable;

/**
 * Base WebAuthn Exception
 *
 * Base class for all WebAuthn-related exceptions in the Laravel 2FA package.
 */
class WebAuthnException extends Exception
{
    /**
     * The error code for client-side handling.
     *
     * @var string|null
     */
    protected $errorCode;

    /**
     * Additional context data for debugging.
     *
     * @var array
     */
    protected $context = [];

    /**
     * Whether this exception should be logged.
     *
     * @var bool
     */
    protected $shouldLog = true;

    /**
     * Create a new WebAuthn exception instance.
     *
     * @param string $message
     * @param string|null $errorCode
     * @param array $context
     * @param int $code
     * @param Throwable|null $previous
     */
    public function __construct(
        string $message = "",
        ?string $errorCode = null,
        array $context = [],
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);

        $this->errorCode = $errorCode;
        $this->context = $context;
    }

    /**
     * Get the error code.
     *
     * @return string|null
     */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * Get the context data.
     *
     * @return array
     */
    public function getContext(): array
    {
        return $this->context;
    }

    /**
     * Set additional context data.
     *
     * @param array $context
     * @return $this
     */
    public function setContext(array $context): self
    {
        $this->context = array_merge($this->context, $context);
        return $this;
    }

    /**
     * Check if this exception should be logged.
     *
     * @return bool
     */
    public function shouldLog(): bool
    {
        return $this->shouldLog;
    }

    /**
     * Set whether this exception should be logged.
     *
     * @param bool $shouldLog
     * @return $this
     */
    public function setShouldLog(bool $shouldLog): self
    {
        $this->shouldLog = $shouldLog;
        return $this;
    }

    /**
     * Get the exception as an array for JSON responses.
     *
     * @return array
     */
    public function toArray(): array
    {
        return [
            'error' => true,
            'error_code' => $this->getErrorCode(),
            'message' => $this->getMessage(),
            'context' => $this->getContext(),
        ];
    }
}