<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Exceptions;

use Exception;
use Throwable;

/**
 * Base SSO Exception
 *
 * This exception is thrown for general SSO-related errors including
 * authentication failures, provider errors, and communication issues.
 */
class SsoException extends Exception
{
    protected string $errorCode;
    protected array $context;

    /**
     * Create a new SSO exception instance
     *
     * @param string $message Error message
     * @param string $errorCode Error code for categorization
     * @param array<string, mixed> $context Additional context information
     * @param int $code HTTP status code
     * @param Throwable|null $previous Previous exception
     */
    public function __construct(
        string $message = '',
        string $errorCode = 'SSO_GENERAL_ERROR',
        array $context = [],
        int $code = 500,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);

        $this->errorCode = $errorCode;
        $this->context = $context;
    }

    /**
     * Get the error code
     *
     * @return string Error code
     */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * Get the context information
     *
     * @return array<string, mixed> Context information
     */
    public function getContext(): array
    {
        return $this->context;
    }

    /**
     * Set additional context
     *
     * @param string $key Context key
     * @param mixed $value Context value
     * @return void
     */
    public function setContext(string $key, $value): void
    {
        $this->context[$key] = $value;
    }

    /**
     * Convert exception to array for logging
     *
     * @return array<string, mixed> Exception array
     */
    public function toArray(): array
    {
        return [
            'exception' => static::class,
            'message' => $this->getMessage(),
            'error_code' => $this->errorCode,
            'context' => $this->context,
            'code' => $this->getCode(),
            'file' => $this->getFile(),
            'line' => $this->getLine(),
            'trace' => $this->getTraceAsString(),
        ];
    }

    /**
     * Create authentication failed exception
     *
     * @param string $provider Provider name
     * @param string $reason Failure reason
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function authenticationFailed(
        string $provider,
        string $reason = 'Invalid credentials',
        array $context = []
    ): static {
        return new static(
            "SSO authentication failed for provider '{$provider}': {$reason}",
            'SSO_AUTH_FAILED',
            array_merge(['provider' => $provider, 'reason' => $reason], $context),
            401
        );
    }

    /**
     * Create provider not available exception
     *
     * @param string $provider Provider name
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function providerNotAvailable(string $provider, array $context = []): static
    {
        return new static(
            "SSO provider '{$provider}' is not available",
            'SSO_PROVIDER_UNAVAILABLE',
            array_merge(['provider' => $provider], $context),
            503
        );
    }

    /**
     * Create invalid token exception
     *
     * @param string $tokenType Token type
     * @param string $reason Invalid reason
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function invalidToken(
        string $tokenType,
        string $reason = 'Token validation failed',
        array $context = []
    ): static {
        return new static(
            "Invalid {$tokenType}: {$reason}",
            'SSO_INVALID_TOKEN',
            array_merge(['token_type' => $tokenType, 'reason' => $reason], $context),
            401
        );
    }

    /**
     * Create session expired exception
     *
     * @param string $sessionId Session identifier
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function sessionExpired(string $sessionId, array $context = []): static
    {
        return new static(
            'SSO session has expired',
            'SSO_SESSION_EXPIRED',
            array_merge(['session_id' => $sessionId], $context),
            401
        );
    }

    /**
     * Create communication error exception
     *
     * @param string $provider Provider name
     * @param string $endpoint Endpoint URL
     * @param string $reason Error reason
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function communicationError(
        string $provider,
        string $endpoint,
        string $reason,
        array $context = []
    ): static {
        return new static(
            "Communication error with SSO provider '{$provider}' at '{$endpoint}': {$reason}",
            'SSO_COMMUNICATION_ERROR',
            array_merge([
                'provider' => $provider,
                'endpoint' => $endpoint,
                'reason' => $reason,
            ], $context),
            502
        );
    }

    /**
     * Create rate limit exceeded exception
     *
     * @param string $provider Provider name
     * @param int $retryAfter Retry after seconds
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function rateLimitExceeded(
        string $provider,
        int $retryAfter = 60,
        array $context = []
    ): static {
        return new static(
            "Rate limit exceeded for SSO provider '{$provider}'. Retry after {$retryAfter} seconds.",
            'SSO_RATE_LIMIT_EXCEEDED',
            array_merge([
                'provider' => $provider,
                'retry_after' => $retryAfter,
            ], $context),
            429
        );
    }

    /**
     * Create security violation exception
     *
     * @param string $violationType Violation type
     * @param string $details Violation details
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function securityViolation(
        string $violationType,
        string $details,
        array $context = []
    ): static {
        return new static(
            "SSO security violation detected: {$violationType} - {$details}",
            'SSO_SECURITY_VIOLATION',
            array_merge([
                'violation_type' => $violationType,
                'details' => $details,
            ], $context),
            403
        );
    }

    /**
     * Create metadata error exception
     *
     * @param string $provider Provider name
     * @param string $reason Error reason
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function metadataError(
        string $provider,
        string $reason,
        array $context = []
    ): static {
        return new static(
            "SSO metadata error for provider '{$provider}': {$reason}",
            'SSO_METADATA_ERROR',
            array_merge(['provider' => $provider, 'reason' => $reason], $context),
            502
        );
    }

    /**
     * Create unsupported feature exception
     *
     * @param string $provider Provider name
     * @param string $feature Feature name
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function unsupportedFeature(
        string $provider,
        string $feature,
        array $context = []
    ): static {
        return new static(
            "SSO provider '{$provider}' does not support feature '{$feature}'",
            'SSO_UNSUPPORTED_FEATURE',
            array_merge(['provider' => $provider, 'feature' => $feature], $context),
            501
        );
    }
}