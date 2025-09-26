<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Exceptions;

/**
 * WebAuthn Configuration Exception
 *
 * Thrown when WebAuthn configuration is invalid or missing.
 */
class WebAuthnConfigurationException extends WebAuthnException
{
    /**
     * Common error codes for configuration issues.
     */
    const ERROR_MISSING_CONFIG = 'missing_config';
    const ERROR_INVALID_RP_ID = 'invalid_rp_id';
    const ERROR_INVALID_RP_NAME = 'invalid_rp_name';
    const ERROR_INVALID_ORIGIN = 'invalid_origin';
    const ERROR_MISSING_HTTPS = 'missing_https';
    const ERROR_INVALID_TIMEOUT = 'invalid_timeout';
    const ERROR_INVALID_CHALLENGE_LENGTH = 'invalid_challenge_length';
    const ERROR_INVALID_USER_VERIFICATION = 'invalid_user_verification';
    const ERROR_INVALID_AUTHENTICATOR_ATTACHMENT = 'invalid_authenticator_attachment';
    const ERROR_INVALID_ATTESTATION_PREFERENCE = 'invalid_attestation_preference';
    const ERROR_INVALID_ALGORITHM = 'invalid_algorithm';
    const ERROR_DATABASE_NOT_CONFIGURED = 'database_not_configured';
    const ERROR_INVALID_RATE_LIMITS = 'invalid_rate_limits';

    /**
     * Create exception for missing configuration.
     */
    public static function missingConfig(string $configKey = '', array $context = []): self
    {
        return new self(
            'Missing required configuration' . ($configKey ? ': ' . $configKey : ''),
            self::ERROR_MISSING_CONFIG,
            $context
        );
    }

    /**
     * Create exception for invalid relying party ID.
     */
    public static function invalidRelyingPartyId(string $rpId = '', array $context = []): self
    {
        return new self(
            'Invalid relying party ID' . ($rpId ? ': ' . $rpId : '') . '. Must be a valid domain name.',
            self::ERROR_INVALID_RP_ID,
            $context
        );
    }

    /**
     * Create exception for invalid relying party name.
     */
    public static function invalidRelyingPartyName(string $rpName = '', array $context = []): self
    {
        return new self(
            'Invalid relying party name' . ($rpName ? ': ' . $rpName : '') . '. Must be a non-empty string.',
            self::ERROR_INVALID_RP_NAME,
            $context
        );
    }

    /**
     * Create exception for invalid origin.
     */
    public static function invalidOrigin(string $origin = '', array $context = []): self
    {
        return new self(
            'Invalid origin' . ($origin ? ': ' . $origin : '') . '. Must be a valid HTTPS URL.',
            self::ERROR_INVALID_ORIGIN,
            $context
        );
    }

    /**
     * Create exception for missing HTTPS.
     */
    public static function missingHttps(array $context = []): self
    {
        return new self(
            'WebAuthn requires HTTPS in production environments',
            self::ERROR_MISSING_HTTPS,
            $context
        );
    }

    /**
     * Create exception for invalid timeout.
     */
    public static function invalidTimeout(int $timeout = 0, array $context = []): self
    {
        return new self(
            "Invalid timeout value: {$timeout}. Must be between 30,000 and 600,000 milliseconds.",
            self::ERROR_INVALID_TIMEOUT,
            $context
        );
    }

    /**
     * Create exception for invalid challenge length.
     */
    public static function invalidChallengeLength(int $length = 0, array $context = []): self
    {
        return new self(
            "Invalid challenge length: {$length}. Must be at least 16 bytes.",
            self::ERROR_INVALID_CHALLENGE_LENGTH,
            $context
        );
    }

    /**
     * Create exception for invalid user verification requirement.
     */
    public static function invalidUserVerification(string $requirement = '', array $context = []): self
    {
        return new self(
            "Invalid user verification requirement: {$requirement}. Must be 'required', 'preferred', or 'discouraged'.",
            self::ERROR_INVALID_USER_VERIFICATION,
            $context
        );
    }

    /**
     * Create exception for invalid authenticator attachment.
     */
    public static function invalidAuthenticatorAttachment(string $attachment = '', array $context = []): self
    {
        return new self(
            "Invalid authenticator attachment: {$attachment}. Must be 'platform', 'cross-platform', or null.",
            self::ERROR_INVALID_AUTHENTICATOR_ATTACHMENT,
            $context
        );
    }

    /**
     * Create exception for invalid attestation preference.
     */
    public static function invalidAttestationPreference(string $preference = '', array $context = []): self
    {
        return new self(
            "Invalid attestation preference: {$preference}. Must be 'none', 'indirect', 'direct', or 'enterprise'.",
            self::ERROR_INVALID_ATTESTATION_PREFERENCE,
            $context
        );
    }

    /**
     * Create exception for invalid algorithm.
     */
    public static function invalidAlgorithm(int $algorithm = 0, array $context = []): self
    {
        return new self(
            "Invalid or unsupported algorithm: {$algorithm}.",
            self::ERROR_INVALID_ALGORITHM,
            $context
        );
    }

    /**
     * Create exception for database not configured.
     */
    public static function databaseNotConfigured(string $reason = '', array $context = []): self
    {
        return new self(
            'Database not properly configured for WebAuthn' . ($reason ? ': ' . $reason : ''),
            self::ERROR_DATABASE_NOT_CONFIGURED,
            $context
        );
    }

    /**
     * Create exception for invalid rate limits.
     */
    public static function invalidRateLimits(string $reason = '', array $context = []): self
    {
        return new self(
            'Invalid rate limit configuration' . ($reason ? ': ' . $reason : ''),
            self::ERROR_INVALID_RATE_LIMITS,
            $context
        );
    }
}