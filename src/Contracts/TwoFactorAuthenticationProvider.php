<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Contracts;

interface TwoFactorAuthenticationProvider
{
    /**
     * Enable two-factor authentication for the given authenticatable entity.
     */
    public function enable(TwoFactorAuthenticatable $authenticatable, ?string $method = null, string $guard = 'web'): bool;

    /**
     * Disable two-factor authentication for the given authenticatable entity.
     */
    public function disable(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): bool;

    /**
     * Generate and send a two-factor authentication code for the given authenticatable entity.
     */
    public function generateCode(TwoFactorAuthenticatable $authenticatable, string $method, string $guard = 'web'): bool;

    /**
     * Verify a two-factor authentication code for the given authenticatable entity.
     */
    public function verifyCode(TwoFactorAuthenticatable $authenticatable, string $code, ?string $method = null, string $guard = 'web'): bool;

    /**
     * Verify a recovery code for the given authenticatable entity.
     */
    public function verifyRecoveryCode(TwoFactorAuthenticatable $authenticatable, string $code, string $guard = 'web'): bool;

    /**
     * Generate recovery codes for the given authenticatable entity.
     */
    public function generateRecoveryCodes(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): array;

    /**
     * Generate a TOTP secret for the given authenticatable entity.
     */
    public function generateTotpSecret(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): string;

    /**
     * Generate a TOTP QR code URL for the given authenticatable entity.
     */
    public function getTotpQrCodeUrl(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): string;

    /**
     * Confirm TOTP setup for the given authenticatable entity.
     */
    public function confirmTotpSetup(TwoFactorAuthenticatable $authenticatable, string $code, string $guard = 'web'): bool;

    /**
     * Determine if the given authenticatable entity is using two-factor authentication.
     */
    public function isEnabled(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): bool;

    /**
     * Get the available two-factor authentication methods for the given guard.
     */
    public function getAvailableMethods(string $guard = 'web'): array;

    /**
     * Get the enabled two-factor authentication methods for the given authenticatable entity.
     */
    public function getEnabledMethods(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): array;

    /**
     * Set the phone number for the given authenticatable entity.
     */
    public function setPhoneNumber(TwoFactorAuthenticatable $authenticatable, string $phoneNumber, string $guard = 'web'): bool;

    /**
     * Mark a device as trusted for the given authenticatable entity.
     */
    public function trustDevice(TwoFactorAuthenticatable $authenticatable, string $deviceFingerprint, string $guard = 'web'): bool;

    /**
     * Check if a device is trusted for the given authenticatable entity.
     */
    public function isDeviceTrusted(TwoFactorAuthenticatable $authenticatable, string $deviceFingerprint, string $guard = 'web'): bool;

    /**
     * Remove a trusted device for the given authenticatable entity.
     */
    public function removeTrustedDevice(TwoFactorAuthenticatable $authenticatable, string $deviceFingerprint, string $guard = 'web'): bool;

    /**
     * Get all trusted devices for the given authenticatable entity.
     */
    public function getTrustedDevices(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): array;

    /**
     * Check if the authenticatable entity is rate limited.
     */
    public function isRateLimited(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): bool;

    /**
     * Get the remaining rate limit attempts for the authenticatable entity.
     */
    public function getRemainingAttempts(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): int;

    /**
     * Clear rate limiting for the authenticatable entity.
     */
    public function clearRateLimit(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): bool;
}