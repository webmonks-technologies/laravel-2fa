<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Exceptions;

use Exception;
use Throwable;

/**
 * Exception thrown when Push provider operations fail.
 */
class PushProviderException extends Exception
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
            "Push provider '{$provider}' is missing required configuration: {$keys}",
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
            "Push provider '{$provider}' is not available: {$reason}",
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
            "Push API error from '{$provider}': {$message}",
            $provider,
            $context
        );
    }

    /**
     * Create exception for rate limiting.
     */
    public static function rateLimited(string $provider, ?int $retryAfterSeconds = null): self
    {
        $message = "Push provider '{$provider}' rate limit exceeded";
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
     * Create exception for invalid device token.
     */
    public static function invalidDeviceToken(string $deviceToken, string $provider): self
    {
        return new self(
            "Invalid push notification device token for provider '{$provider}'",
            $provider,
            ['device_token' => substr($deviceToken, 0, 10) . '...'] // Partially mask token
        );
    }

    /**
     * Create exception for payload too large.
     */
    public static function payloadTooLarge(string $provider, int $size, int $maxSize): self
    {
        return new self(
            "Push notification payload too large for provider '{$provider}': {$size} bytes (max: {$maxSize})",
            $provider,
            ['payload_size' => $size, 'max_size' => $maxSize]
        );
    }

    /**
     * Create exception for unsupported platform.
     */
    public static function unsupportedPlatform(string $provider, string $platform): self
    {
        return new self(
            "Push provider '{$provider}' does not support platform: {$platform}",
            $provider,
            ['platform' => $platform]
        );
    }

    /**
     * Create exception for credential verification failure.
     */
    public static function credentialVerificationFailed(string $provider, ?string $reason = null): self
    {
        $message = "Push provider '{$provider}' credential verification failed";
        if ($reason) {
            $message .= ": {$reason}";
        }

        return new self(
            $message,
            $provider,
            ['reason' => $reason]
        );
    }

    /**
     * Create exception for delivery failures.
     */
    public static function deliveryFailed(string $provider, array $failures): self
    {
        $failureCount = count($failures);

        return new self(
            "Push provider '{$provider}' delivery failed for {$failureCount} notifications",
            $provider,
            ['failures' => $failures, 'failure_count' => $failureCount]
        );
    }
}