<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Exceptions;

/**
 * WebAuthn Authentication Exception
 *
 * Thrown when WebAuthn authentication fails.
 */
class WebAuthnAuthenticationException extends WebAuthnException
{
    /**
     * Common error codes for authentication failures.
     */
    const ERROR_INVALID_ASSERTION = 'invalid_assertion';
    const ERROR_ASSERTION_VERIFICATION_FAILED = 'assertion_verification_failed';
    const ERROR_CREDENTIAL_NOT_FOUND = 'credential_not_found';
    const ERROR_CREDENTIAL_REVOKED = 'credential_revoked';
    const ERROR_CREDENTIAL_EXPIRED = 'credential_expired';
    const ERROR_CREDENTIAL_LOCKED = 'credential_locked';
    const ERROR_INVALID_CHALLENGE = 'invalid_challenge';
    const ERROR_CHALLENGE_EXPIRED = 'challenge_expired';
    const ERROR_CHALLENGE_ALREADY_USED = 'challenge_already_used';
    const ERROR_INVALID_ORIGIN = 'invalid_origin';
    const ERROR_INVALID_RP_ID = 'invalid_rp_id';
    const ERROR_USER_VERIFICATION_FAILED = 'user_verification_failed';
    const ERROR_INVALID_CLIENT_DATA = 'invalid_client_data';
    const ERROR_COUNTER_TOO_LOW = 'counter_too_low';
    const ERROR_SIGNATURE_VERIFICATION_FAILED = 'signature_verification_failed';
    const ERROR_RATE_LIMIT_EXCEEDED = 'rate_limit_exceeded';
    const ERROR_USER_NOT_PRESENT = 'user_not_present';
    const ERROR_INVALID_USER_HANDLE = 'invalid_user_handle';

    /**
     * Create exception for invalid assertion response.
     */
    public static function invalidAssertion(string $reason = '', array $context = []): self
    {
        return new self(
            'Invalid assertion response' . ($reason ? ': ' . $reason : ''),
            self::ERROR_INVALID_ASSERTION,
            $context
        );
    }

    /**
     * Create exception for assertion verification failure.
     */
    public static function assertionVerificationFailed(string $reason = '', array $context = []): self
    {
        return new self(
            'Assertion verification failed' . ($reason ? ': ' . $reason : ''),
            self::ERROR_ASSERTION_VERIFICATION_FAILED,
            $context
        );
    }

    /**
     * Create exception for credential not found.
     */
    public static function credentialNotFound(string $credentialId = '', array $context = []): self
    {
        return new self(
            'Credential not found' . ($credentialId ? ': ' . $credentialId : ''),
            self::ERROR_CREDENTIAL_NOT_FOUND,
            $context
        );
    }

    /**
     * Create exception for revoked credential.
     */
    public static function credentialRevoked(string $credentialId = '', array $context = []): self
    {
        return new self(
            'Credential has been revoked' . ($credentialId ? ': ' . $credentialId : ''),
            self::ERROR_CREDENTIAL_REVOKED,
            $context
        );
    }

    /**
     * Create exception for expired credential.
     */
    public static function credentialExpired(string $credentialId = '', array $context = []): self
    {
        return new self(
            'Credential has expired' . ($credentialId ? ': ' . $credentialId : ''),
            self::ERROR_CREDENTIAL_EXPIRED,
            $context
        );
    }

    /**
     * Create exception for locked credential.
     */
    public static function credentialLocked(string $credentialId = '', array $context = []): self
    {
        return new self(
            'Credential is locked due to failed attempts' . ($credentialId ? ': ' . $credentialId : ''),
            self::ERROR_CREDENTIAL_LOCKED,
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
     * Create exception for counter too low.
     */
    public static function counterTooLow(int $expected = 0, int $actual = 0, array $context = []): self
    {
        return new self(
            "Signature counter too low. Expected >= {$expected}, got {$actual}",
            self::ERROR_COUNTER_TOO_LOW,
            $context
        );
    }

    /**
     * Create exception for signature verification failure.
     */
    public static function signatureVerificationFailed(string $reason = '', array $context = []): self
    {
        return new self(
            'Signature verification failed' . ($reason ? ': ' . $reason : ''),
            self::ERROR_SIGNATURE_VERIFICATION_FAILED,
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
     * Create exception for user not present.
     */
    public static function userNotPresent(array $context = []): self
    {
        return new self(
            'User presence is required but not detected',
            self::ERROR_USER_NOT_PRESENT,
            $context
        );
    }

    /**
     * Create exception for invalid user handle.
     */
    public static function invalidUserHandle(string $reason = '', array $context = []): self
    {
        return new self(
            'Invalid user handle' . ($reason ? ': ' . $reason : ''),
            self::ERROR_INVALID_USER_HANDLE,
            $context
        );
    }
}