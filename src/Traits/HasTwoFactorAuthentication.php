<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Traits;

use Illuminate\Database\Eloquent\Relations\MorphOne;
use WebMonks\Laravel2FA\Models\TwoFactorAuth;

trait HasTwoFactorAuthentication
{
    /**
     * Get the two-factor authentication record for the authenticatable entity.
     */
    public function twoFactorAuth(): MorphOne
    {
        return $this->morphOne(TwoFactorAuth::class, 'authenticatable');
    }

    /**
     * Determine if two-factor authentication is enabled for the authenticatable entity.
     */
    public function hasTwoFactorAuthenticationEnabled(): bool
    {
        return $this->twoFactorAuth?->enabled ?? false;
    }

    /**
     * Get the email address for two-factor authentication.
     */
    public function getTwoFactorEmail(): string
    {
        return $this->email ?? '';
    }

    /**
     * Get the phone number for two-factor authentication.
     */
    public function getTwoFactorPhoneNumber(): ?string
    {
        return $this->twoFactorAuth?->phone_number ?? $this->phone ?? $this->phone_number;
    }

    /**
     * Get the display name for two-factor authentication QR codes.
     */
    public function getTwoFactorDisplayName(): string
    {
        return $this->name ?? $this->username ?? $this->email ?? 'User';
    }

    /**
     * Get the authenticatable identifier for two-factor authentication.
     */
    public function getTwoFactorAuthenticatableId(): string|int
    {
        return $this->getKey();
    }

    /**
     * Get the guard name for this authenticatable entity.
     */
    public function getTwoFactorGuardName(): string
    {
        return property_exists($this, 'guard_name') ? $this->guard_name : 'web';
    }

    /**
     * Determine if the authenticatable entity can use the specified two-factor method.
     */
    public function canUseTwoFactorMethod(string $method): bool
    {
        $enabledMethods = config('two-factor.enabled_methods', []);
        $guardConfig = config("two-factor.guards.{$this->getTwoFactorGuardName()}", []);

        // Check if method is enabled in global config
        if (!($enabledMethods[$method] ?? true)) {
            return false;
        }

        // Check if guard is enabled (default to true for testing)
        if (!($guardConfig['enabled'] ?? true)) {
            return false;
        }

        return match ($method) {
            'email' => !empty($this->getTwoFactorEmail()),
            'sms' => !empty($this->getTwoFactorPhoneNumber()),
            'totp', 'recovery_codes' => true,
            default => false,
        };
    }

    /**
     * Get the preferred two-factor authentication method for the authenticatable entity.
     */
    public function getPreferredTwoFactorMethod(): ?string
    {
        return $this->twoFactorAuth?->metadata['preferred_method']
            ?? config('two-factor.default_method');
    }

    /**
     * Set the preferred two-factor authentication method for the authenticatable entity.
     */
    public function setPreferredTwoFactorMethod(string $method): void
    {
        $twoFactorAuth = $this->twoFactorAuth ?? $this->twoFactorAuth()->firstOrCreate(
            [
                'authenticatable_type' => get_class($this),
                'authenticatable_id' => $this->getTwoFactorAuthenticatableId(),
                'guard_name' => $this->getTwoFactorGuardName(),
            ],
            [
                'guard_name' => $this->getTwoFactorGuardName(),
            ]
        );

        $metadata = $twoFactorAuth->metadata ?? [];
        $metadata['preferred_method'] = $method;

        $twoFactorAuth->update(['metadata' => $metadata]);
    }

    /**
     * Determine if the authenticatable entity has verified their email for two-factor authentication.
     */
    public function hasTwoFactorEmailVerified(): bool
    {
        if (method_exists($this, 'hasVerifiedEmail')) {
            return $this->hasVerifiedEmail();
        }

        return !empty($this->email_verified_at);
    }

    /**
     * Determine if the authenticatable entity has verified their phone number for two-factor authentication.
     */
    public function hasTwoFactorPhoneVerified(): bool
    {
        return $this->twoFactorAuth?->metadata['phone_verified'] ?? false;
    }

    /**
     * Boot the trait.
     */
    protected static function bootHasTwoFactorAuthentication(): void
    {
        static::deleted(function ($model) {
            $model->twoFactorAuth()?->delete();
        });
    }
}