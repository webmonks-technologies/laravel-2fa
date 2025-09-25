<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Contracts;

use Illuminate\Database\Eloquent\Relations\MorphOne;

interface TwoFactorAuthenticatable
{
    /**
     * Get the two-factor authentication record for the authenticatable entity.
     */
    public function twoFactorAuth(): MorphOne;

    /**
     * Determine if two-factor authentication is enabled for the authenticatable entity.
     */
    public function hasTwoFactorAuthenticationEnabled(): bool;

    /**
     * Get the email address for two-factor authentication.
     */
    public function getTwoFactorEmail(): string;

    /**
     * Get the phone number for two-factor authentication.
     */
    public function getTwoFactorPhoneNumber(): ?string;

    /**
     * Get the display name for two-factor authentication QR codes.
     */
    public function getTwoFactorDisplayName(): string;

    /**
     * Get the authenticatable identifier for two-factor authentication.
     */
    public function getTwoFactorAuthenticatableId(): string|int;

    /**
     * Get the guard name for this authenticatable entity.
     */
    public function getTwoFactorGuardName(): string;

    /**
     * Determine if the authenticatable entity can use the specified two-factor method.
     */
    public function canUseTwoFactorMethod(string $method): bool;

    /**
     * Get the preferred two-factor authentication method for the authenticatable entity.
     */
    public function getPreferredTwoFactorMethod(): ?string;

    /**
     * Set the preferred two-factor authentication method for the authenticatable entity.
     */
    public function setPreferredTwoFactorMethod(string $method): void;

    /**
     * Determine if the authenticatable entity has verified their email for two-factor authentication.
     */
    public function hasTwoFactorEmailVerified(): bool;

    /**
     * Determine if the authenticatable entity has verified their phone number for two-factor authentication.
     */
    public function hasTwoFactorPhoneVerified(): bool;
}