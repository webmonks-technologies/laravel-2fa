<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Crypt;

class TwoFactorAuth extends Model
{
    /**
     * The table associated with the model.
     */
    protected $table = 'two_factor_auth';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'authenticatable_type',
        'authenticatable_id',
        'guard_name',
        'enabled',
        'enabled_at',
        'disabled_at',
        'email_otp_secret',
        'email_otp_expires_at',
        'email_otp_attempts',
        'email_otp_last_sent_at',
        'phone_number',
        'sms_otp_secret',
        'sms_otp_expires_at',
        'sms_otp_attempts',
        'sms_otp_last_sent_at',
        'totp_secret',
        'totp_confirmed_at',
        'totp_backup_codes',
        'recovery_codes',
        'recovery_codes_generated_at',
        'used_recovery_codes',
        'trusted_devices',
        'last_used_at',
        'last_used_method',
        'failed_attempts',
        'locked_until',
        'last_ip_address',
        'user_agent',
        'metadata',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'enabled' => 'boolean',
        'enabled_at' => 'datetime',
        'disabled_at' => 'datetime',
        'email_otp_expires_at' => 'datetime',
        'email_otp_attempts' => 'integer',
        'email_otp_last_sent_at' => 'datetime',
        'sms_otp_expires_at' => 'datetime',
        'sms_otp_attempts' => 'integer',
        'sms_otp_last_sent_at' => 'datetime',
        'totp_confirmed_at' => 'datetime',
        'totp_backup_codes' => 'array',
        'recovery_codes' => 'array',
        'recovery_codes_generated_at' => 'datetime',
        'used_recovery_codes' => 'array',
        'trusted_devices' => 'array',
        'last_used_at' => 'datetime',
        'failed_attempts' => 'integer',
        'locked_until' => 'datetime',
        'metadata' => 'array',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'email_otp_secret',
        'sms_otp_secret',
        'totp_secret',
        'totp_backup_codes',
        'recovery_codes',
    ];

    /**
     * Initialize the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $model) {
            if (is_null($model->guard_name)) {
                $model->guard_name = 'web';
            }
        });
    }

    /**
     * Get the table name from configuration.
     */
    public function getTable(): string
    {
        return config('two-factor.database.table', parent::getTable());
    }

    /**
     * Get the database connection from configuration.
     */
    public function getConnectionName(): ?string
    {
        return config('two-factor.database.connection') ?? parent::getConnectionName();
    }

    /**
     * Get the authenticatable entity that owns the two-factor authentication record.
     */
    public function authenticatable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Determine if two-factor authentication is currently enabled.
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Determine if the user is currently locked out.
     */
    public function isLockedOut(): bool
    {
        return $this->locked_until && $this->locked_until->isFuture();
    }

    /**
     * Get the encrypted email OTP secret.
     */
    public function getEmailOtpSecretAttribute(?string $value): ?string
    {
        if (is_null($value)) {
            return null;
        }

        return config('two-factor.encryption.enabled', true)
            ? Crypt::decryptString($value)
            : $value;
    }

    /**
     * Set the encrypted email OTP secret.
     */
    public function setEmailOtpSecretAttribute(?string $value): void
    {
        if (is_null($value)) {
            $this->attributes['email_otp_secret'] = null;
            return;
        }

        $this->attributes['email_otp_secret'] = config('two-factor.encryption.enabled', true)
            ? Crypt::encryptString($value)
            : $value;
    }

    /**
     * Get the encrypted SMS OTP secret.
     */
    public function getSmsOtpSecretAttribute(?string $value): ?string
    {
        if (is_null($value)) {
            return null;
        }

        return config('two-factor.encryption.enabled', true)
            ? Crypt::decryptString($value)
            : $value;
    }

    /**
     * Set the encrypted SMS OTP secret.
     */
    public function setSmsOtpSecretAttribute(?string $value): void
    {
        if (is_null($value)) {
            $this->attributes['sms_otp_secret'] = null;
            return;
        }

        $this->attributes['sms_otp_secret'] = config('two-factor.encryption.enabled', true)
            ? Crypt::encryptString($value)
            : $value;
    }

    /**
     * Get the encrypted TOTP secret.
     */
    public function getTotpSecretAttribute(?string $value): ?string
    {
        if (is_null($value)) {
            return null;
        }

        return config('two-factor.encryption.enabled', true)
            ? Crypt::decryptString($value)
            : $value;
    }

    /**
     * Set the encrypted TOTP secret.
     */
    public function setTotpSecretAttribute(?string $value): void
    {
        if (is_null($value)) {
            $this->attributes['totp_secret'] = null;
            return;
        }

        $this->attributes['totp_secret'] = config('two-factor.encryption.enabled', true)
            ? Crypt::encryptString($value)
            : $value;
    }

    /**
     * Get the encrypted recovery codes.
     */
    public function getRecoveryCodesAttribute(?string $value): ?array
    {
        if (is_null($value)) {
            return null;
        }

        $codes = json_decode($value, true);

        if (!config('two-factor.encryption.enabled', true)) {
            return $codes;
        }

        return array_map(fn ($code) => Crypt::decryptString($code), $codes);
    }

    /**
     * Set the encrypted recovery codes.
     */
    public function setRecoveryCodesAttribute(?array $value): void
    {
        if (is_null($value)) {
            $this->attributes['recovery_codes'] = null;
            return;
        }

        $codes = config('two-factor.encryption.enabled', true)
            ? array_map(fn ($code) => Crypt::encryptString($code), $value)
            : $value;

        $this->attributes['recovery_codes'] = json_encode($codes);
    }

    /**
     * Determine if TOTP is confirmed.
     */
    public function isTotpConfirmed(): bool
    {
        return !is_null($this->totp_confirmed_at);
    }

    /**
     * Determine if the entity has any recovery codes available.
     */
    public function hasRecoveryCodes(): bool
    {
        $codes = $this->recovery_codes ?? [];
        $usedCodes = $this->used_recovery_codes ?? [];

        return count(array_diff($codes, $usedCodes)) > 0;
    }

    /**
     * Get the number of remaining recovery codes.
     */
    public function getRemainingRecoveryCodesCount(): int
    {
        $codes = $this->recovery_codes ?? [];
        $usedCodes = $this->used_recovery_codes ?? [];

        return count(array_diff($codes, $usedCodes));
    }

    /**
     * Determine if a device is trusted.
     */
    public function isDeviceTrusted(string $deviceFingerprint): bool
    {
        $trustedDevices = $this->trusted_devices ?? [];

        foreach ($trustedDevices as $device) {
            if ($device['fingerprint'] === $deviceFingerprint) {
                // Handle both Carbon instances and ISO strings
                $expiresAt = is_string($device['expires_at'])
                    ? now()->parse($device['expires_at'])
                    : $device['expires_at'];

                return now()->isBefore($expiresAt);
            }
        }

        return false;
    }

    /**
     * Add a trusted device.
     */
    public function addTrustedDevice(string $deviceFingerprint, ?string $deviceName = null): void
    {
        $trustedDevices = $this->trusted_devices ?? [];

        // Remove existing device with same fingerprint
        $trustedDevices = array_filter(
            $trustedDevices,
            fn ($device) => $device['fingerprint'] !== $deviceFingerprint
        );

        // Add new trusted device
        $trustedDevices[] = [
            'fingerprint' => $deviceFingerprint,
            'name' => $deviceName,
            'added_at' => now()->toISOString(),
            'expires_at' => now()->addDays(config('two-factor.session.remember_device_days', 30))->toISOString(),
        ];

        $this->update(['trusted_devices' => array_values($trustedDevices)]);
    }

    /**
     * Remove a trusted device.
     */
    public function removeTrustedDevice(string $deviceFingerprint): void
    {
        $trustedDevices = $this->trusted_devices ?? [];

        $trustedDevices = array_filter(
            $trustedDevices,
            fn ($device) => $device['fingerprint'] !== $deviceFingerprint
        );

        $this->update(['trusted_devices' => array_values($trustedDevices)]);
    }

    /**
     * Clean up expired trusted devices.
     */
    public function cleanupExpiredTrustedDevices(): void
    {
        $trustedDevices = $this->trusted_devices ?? [];

        $trustedDevices = array_filter(
            $trustedDevices,
            function ($device) {
                // Handle both Carbon instances and ISO strings
                $expiresAt = is_string($device['expires_at'])
                    ? now()->parse($device['expires_at'])
                    : $device['expires_at'];

                return now()->isBefore($expiresAt);
            }
        );

        $this->update(['trusted_devices' => array_values($trustedDevices)]);
    }
}