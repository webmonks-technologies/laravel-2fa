<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Exceptions;

/**
 * WebAuthn Registration Exception
 *
 * Thrown when WebAuthn credential registration fails.
 */
class WebAuthnRegistrationException extends WebAuthnException
{
    /**
     * Common error codes for registration failures.
     */
    const ERROR_INVALID_ATTESTATION = 'invalid_attestation';
    const ERROR_ATTESTATION_VERIFICATION_FAILED = 'attestation_verification_failed';
    const ERROR_CREDENTIAL_ALREADY_EXISTS = 'credential_already_exists';
    const ERROR_INVALID_CHALLENGE = 'invalid_challenge';
    const ERROR_CHALLENGE_EXPIRED = 'challenge_expired';
    const ERROR_CHALLENGE_ALREADY_USED = 'challenge_already_used';
    const ERROR_INVALID_ORIGIN = 'invalid_origin';
    const ERROR_INVALID_RP_ID = 'invalid_rp_id';
    const ERROR_USER_VERIFICATION_FAILED = 'user_verification_failed';
    const ERROR_UNSUPPORTED_ALGORITHM = 'unsupported_algorithm';
    const ERROR_INVALID_CLIENT_DATA = 'invalid_client_data';
    const ERROR_MALFORMED_ATTESTATION_OBJECT = 'malformed_attestation_object';
    const ERROR_UNTRUSTED_ATTESTATION = 'untrusted_attestation';
    const ERROR_RATE_LIMIT_EXCEEDED = 'rate_limit_exceeded';
    const ERROR_STORAGE_FAILURE = 'storage_failure';

    /**
     * Create exception for invalid attestation response.
     */
    public static function invalidAttestation(string $reason = '', array $context = []): self
    {
        return new self(
            'Invalid attestation response' . ($reason ? ': ' . $reason : ''),
            self::ERROR_INVALID_ATTESTATION,
            $context
        );
    }

    /**
     * Create exception for attestation verification failure.
     */
    public static function attestationVerificationFailed(string $reason = '', array $context = []): self
    {
        return new self(
            'Attestation verification failed' . ($reason ? ': ' . $reason : ''),
            self::ERROR_ATTESTATION_VERIFICATION_FAILED,
            $context
        );
    }

    /**
     * Create exception for credential already exists.
     */
    public static function credentialAlreadyExists(string $credentialId = '', array $context = []): self
    {
        return new self(
            'Credential already exists' . ($credentialId ? ': ' . $credentialId : ''),
            self::ERROR_CREDENTIAL_ALREADY_EXISTS,
            $context
        );
    }

    /**
     * Create exception for invalid challenge.
     */
    public static function invalidChallenge(string $reason = '', array $context = []): self
    {
        return new self(
            'Invalid challenge' . ($reason ? ': ' . $reason : ''),
            self::ERROR_INVALID_CHALLENGE,
            $context
        );
    }

    /**
     * Create exception for expired challenge.
     */
    public static function challengeExpired(array $context = []): self
    {
        return new self(
            'Challenge has expired',
            self::ERROR_CHALLENGE_EXPIRED,
            $context
        );
    }

    /**
     * Create exception for already used challenge.
     */
    public static function challengeAlreadyUsed(array $context = []): self
    {
        return new self(
            'Challenge has already been used',
            self::ERROR_CHALLENGE_ALREADY_USED,
            $context
        );
    }

    /**
     * Create exception for invalid origin.
     */
    public static function invalidOrigin(string $origin = '', array $context = []): self
    {
        return new self(
            'Invalid origin' . ($origin ? ': ' . $origin : ''),
            self::ERROR_INVALID_ORIGIN,
            $context
        );
    }

    /**
     * Create exception for invalid relying party ID.
     */
    public static function invalidRelyingPartyId(string $rpId = '', array $context = []): self
    {
        return new self(
            'Invalid relying party ID' . ($rpId ? ': ' . $rpId : ''),
            self::ERROR_INVALID_RP_ID,
            $context
        );
    }

    /**
     * Create exception for user verification failure.
     */
    public static function userVerificationFailed(string $reason = '', array $context = []): self
    {
        return new self(
            'User verification failed' . ($reason ? ': ' . $reason : ''),
            self::ERROR_USER_VERIFICATION_FAILED,
            $context
        );
    }

    /**
     * Create exception for unsupported algorithm.
     */
    public static function unsupportedAlgorithm(int $algorithm = 0, array $context = []): self
    {
        return new self(
            'Unsupported algorithm' . ($algorithm ? ': ' . $algorithm : ''),
            self::ERROR_UNSUPPORTED_ALGORITHM,
            $context
        );
    }

    /**
     * Create exception for invalid client data.
     */
    public static function invalidClientData(string $reason = '', array $context = []): self
    {
        return new self(
            'Invalid client data' . ($reason ? ': ' . $reason : ''),
            self::ERROR_INVALID_CLIENT_DATA,
            $context
        );
    }

    /**
     * Create exception for malformed attestation object.
     */
    public static function malformedAttestationObject(string $reason = '', array $context = []): self
    {
        return new self(
            'Malformed attestation object' . ($reason ? ': ' . $reason : ''),
            self::ERROR_MALFORMED_ATTESTATION_OBJECT,
            $context
        );
    }

    /**
     * Create exception for untrusted attestation.
     */
    public static function untrustedAttestation(string $reason = '', array $context = []): self
    {
        return new self(
            'Untrusted attestation' . ($reason ? ': ' . $reason : ''),
            self::ERROR_UNTRUSTED_ATTESTATION,
            $context
        );
    }

    /**
     * Create exception for rate limit exceeded.
     */
    public static function rateLimitExceeded(string $reason = '', array $context = []): self
    {
        return new self(
            'Rate limit exceeded' . ($reason ? ': ' . $reason : ''),
            self::ERROR_RATE_LIMIT_EXCEEDED,
            $context
        );
    }

    /**
     * Create exception for storage failure.
     */
    public static function storageFailed(string $reason = '', array $context = []): self
    {
        return new self(
            'Failed to store credential' . ($reason ? ': ' . $reason : ''),
            self::ERROR_STORAGE_FAILURE,
            $context
        );
    }
}