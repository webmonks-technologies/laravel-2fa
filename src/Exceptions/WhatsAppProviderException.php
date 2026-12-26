<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Exceptions;

use Exception;
use Throwable;

/**
 * Exception thrown when WhatsApp provider operations fail.
 */
class WhatsAppProviderException extends Exception
{
    protected ?string $provider = null;
    protected array $context = [];

    public function __construct(
        string $message,
        ?string $provider = null,
        array $context = [],
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);

        $this->provider = $provider;
        $this->context = $context;
    }

    /**
     * Get the provider name that caused the exception.
     */
    public function getProvider(): ?string
    {
        return $this->provider;
    }

    /**
     * Get additional context information.
     */
    public function getContext(): array
    {
        return $this->context;
    }

    /**
     * Create exception for missing configuration.
     */
    public static function missingConfiguration(string $provider, array $missingKeys): self
    {
        $keys = implode(', ', $missingKeys);

        return new self(
            "WhatsApp provider '{$provider}' is missing required configuration: {$keys}",
            $provider,
            ['missing_keys' => $missingKeys]
        );
    }

    /**
     * Create exception for provider not available.
     */
    public static function providerNotAvailable(string $provider, string $reason): self
    {
        return new self(
            "WhatsApp provider '{$provider}' is not available: {$reason}",
            $provider,
            ['reason' => $reason]
        );
    }

    /**
     * Create exception for API errors.
     */
    public static function apiError(string $provider, string $message, array $context = []): self
    {
        return new self(
            "WhatsApp API error from '{$provider}': {$message}",
            $provider,
            $context
        );
    }

    /**
     * Create exception for rate limiting.
     */
    public static function rateLimited(string $provider, ?int $retryAfterSeconds = null): self
    {
        $message = "WhatsApp provider '{$provider}' rate limit exceeded";
        if ($retryAfterSeconds) {
            $message .= ". Retry after {$retryAfterSeconds} seconds";
        }

        return new self(
            $message,
            $provider,
            ['retry_after' => $retryAfterSeconds]
        );
    }

    /**
     * Create exception for invalid phone number.
     */
    public static function invalidPhoneNumber(string $phoneNumber, string $provider): self
    {
        return new self(
            "Invalid WhatsApp phone number '{$phoneNumber}' for provider '{$provider}'",
            $provider,
            ['phone_number' => $phoneNumber]
        );
    }

    /**
     * Create exception for message too long.
     */
    public static function messageTooLong(string $provider, int $length, int $maxLength): self
    {
        return new self(
            "WhatsApp message too long for provider '{$provider}': {$length} characters (max: {$maxLength})",
            $provider,
            ['message_length' => $length, 'max_length' => $maxLength]
        );
    }

    /**
     * Create exception for unsupported feature.
     */
    public static function unsupportedFeature(string $provider, string $feature): self
    {
        return new self(
            "WhatsApp provider '{$provider}' does not support feature: {$feature}",
            $provider,
            ['feature' => $feature]
        );
    }
}