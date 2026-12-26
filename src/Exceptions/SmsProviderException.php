<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Exceptions;

use Exception;

class SmsProviderException extends Exception
{
    /**
     * Create a new SMS provider exception.
     *
     * @param string $message The exception message
     * @param string|null $provider The SMS provider name
     * @param array $context Additional context information
     * @param \Throwable|null $previous Previous exception
     */
    public function __construct(
        string $message,
        protected ?string $provider = null,
        protected array $context = [],
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Get the SMS provider name.
     */
    public function getProvider(): ?string
    {
        return $this->provider;
    }

    /**
     * Get the exception context.
     */
    public function getContext(): array
    {
        return $this->context;
    }

    /**
     * Create an exception for missing configuration.
     */
    public static function missingConfiguration(string $provider, array $missingKeys): static
    {
        $keys = implode(', ', $missingKeys);
        return new static(
            "SMS provider '{$provider}' is missing required configuration: {$keys}",
            $provider,
            ['missing_config' => $missingKeys]
        );
    }

    /**
     * Create an exception for provider not being available.
     */
    public static function providerNotAvailable(string $provider, string $reason = ''): static
    {
        $message = "SMS provider '{$provider}' is not available";
        if ($reason) {
            $message .= ": {$reason}";
        }

        return new static($message, $provider, ['reason' => $reason]);
    }

    /**
     * Create an exception for API communication errors.
     */
    public static function apiError(string $provider, string $message, array $context = []): static
    {
        return new static(
            "SMS provider '{$provider}' API error: {$message}",
            $provider,
            $context
        );
    }

    /**
     * Create an exception for invalid phone numbers.
     */
    public static function invalidPhoneNumber(string $phoneNumber, ?string $provider = null): static
    {
        return new static(
            "Invalid phone number format: {$phoneNumber}",
            $provider,
            ['phone_number' => $phoneNumber]
        );
    }

    /**
     * Create an exception for rate limiting.
     */
    public static function rateLimited(string $provider, ?int $retryAfter = null): static
    {
        $message = "SMS provider '{$provider}' rate limit exceeded";
        if ($retryAfter) {
            $message .= ", retry after {$retryAfter} seconds";
        }

        return new static($message, $provider, ['retry_after' => $retryAfter]);
    }
}