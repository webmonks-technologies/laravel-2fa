<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit;

use WebMonks\Laravel2FA\Models\TwoFactorAuth;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\User;

class TwoFactorAuthModelTest extends TestCase
{
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
            'phone' => '+1234567890',
        ]);
    }

    public function test_can_create_two_factor_auth_record(): void
    {
        $twoFactorAuth = TwoFactorAuth::create([
            'authenticatable_type' => User::class,
            'authenticatable_id' => $this->user->id,
            'guard_name' => 'web',
            'enabled' => true,
        ]);

        expect($twoFactorAuth)->toBeInstanceOf(TwoFactorAuth::class);
        expect($twoFactorAuth->enabled)->toBeTrue();
        expect($twoFactorAuth->guard_name)->toBe('web');
    }

    public function test_belongs_to_authenticatable(): void
    {
        $twoFactorAuth = TwoFactorAuth::create([
            'authenticatable_type' => User::class,
            'authenticatable_id' => $this->user->id,
            'guard_name' => 'web',
        ]);

        $authenticatable = $twoFactorAuth->authenticatable;

        expect($authenticatable)->toBeInstanceOf(User::class);
        expect($authenticatable->id)->toBe($this->user->id);
    }

    public function test_has_two_factor_auth_relationship(): void
    {
        $twoFactorAuth = $this->user->twoFactorAuth()->create([
            'guard_name' => 'web',
            'enabled' => true,
        ]);

        expect($this->user->twoFactorAuth)->toBeInstanceOf(TwoFactorAuth::class);
        expect($this->user->twoFactorAuth->id)->toBe($twoFactorAuth->id);
    }

    public function test_encrypts_secrets_when_enabled(): void
    {
        config(['two-factor.encryption.enabled' => true]);

        $twoFactorAuth = TwoFactorAuth::create([
            'authenticatable_type' => User::class,
            'authenticatable_id' => $this->user->id,
            'guard_name' => 'web',
            'email_otp_secret' => '123456',
            'totp_secret' => 'ABCDEFGHIJKLMNOP',
        ]);

        // The actual database value should be encrypted
        $rawValue = $twoFactorAuth->getAttributes()['email_otp_secret'];
        expect($rawValue)->not->toBe('123456');

        // The accessor should decrypt it
        expect($twoFactorAuth->email_otp_secret)->toBe('123456');
        expect($twoFactorAuth->totp_secret)->toBe('ABCDEFGHIJKLMNOP');
    }

    public function test_does_not_encrypt_when_disabled(): void
    {
        config(['two-factor.encryption.enabled' => false]);

        $twoFactorAuth = TwoFactorAuth::create([
            'authenticatable_type' => User::class,
            'authenticatable_id' => $this->user->id,
            'guard_name' => 'web',
            'email_otp_secret' => '123456',
        ]);

        // The actual database value should be the same as input
        $rawValue = $twoFactorAuth->getAttributes()['email_otp_secret'];
        expect($rawValue)->toBe('123456');
        expect($twoFactorAuth->email_otp_secret)->toBe('123456');
    }

    public function test_recovery_codes_encryption(): void
    {
        config(['two-factor.encryption.enabled' => true]);

        $codes = ['ABCD1234', 'EFGH5678', 'IJKL9012'];

        $twoFactorAuth = TwoFactorAuth::create([
            'authenticatable_type' => User::class,
            'authenticatable_id' => $this->user->id,
            'guard_name' => 'web',
            'recovery_codes' => $codes,
        ]);

        expect($twoFactorAuth->recovery_codes)->toBe($codes);
    }

    public function test_is_locked_out_method(): void
    {
        $twoFactorAuth = TwoFactorAuth::create([
            'authenticatable_type' => User::class,
            'authenticatable_id' => $this->user->id,
            'guard_name' => 'web',
            'locked_until' => now()->addMinutes(15),
        ]);

        expect($twoFactorAuth->isLockedOut())->toBeTrue();

        $twoFactorAuth->update(['locked_until' => now()->subMinutes(15)]);
        expect($twoFactorAuth->isLockedOut())->toBeFalse();
    }

    public function test_has_recovery_codes_method(): void
    {
        $twoFactorAuth = TwoFactorAuth::create([
            'authenticatable_type' => User::class,
            'authenticatable_id' => $this->user->id,
            'guard_name' => 'web',
            'recovery_codes' => ['CODE1', 'CODE2', 'CODE3'],
            'used_recovery_codes' => ['CODE1'],
        ]);

        expect($twoFactorAuth->hasRecoveryCodes())->toBeTrue();
        expect($twoFactorAuth->getRemainingRecoveryCodesCount())->toBe(2);

        $twoFactorAuth->update(['used_recovery_codes' => ['CODE1', 'CODE2', 'CODE3']]);
        expect($twoFactorAuth->hasRecoveryCodes())->toBeFalse();
        expect($twoFactorAuth->getRemainingRecoveryCodesCount())->toBe(0);
    }

    public function test_trusted_device_methods(): void
    {
        $twoFactorAuth = TwoFactorAuth::create([
            'authenticatable_type' => User::class,
            'authenticatable_id' => $this->user->id,
            'guard_name' => 'web',
        ]);

        $deviceFingerprint = 'test-device-fingerprint';

        // Initially not trusted
        expect($twoFactorAuth->isDeviceTrusted($deviceFingerprint))->toBeFalse();

        // Add trusted device
        $twoFactorAuth->addTrustedDevice($deviceFingerprint, 'Test Device');
        expect($twoFactorAuth->fresh()->isDeviceTrusted($deviceFingerprint))->toBeTrue();

        // Remove trusted device
        $twoFactorAuth->removeTrustedDevice($deviceFingerprint);
        expect($twoFactorAuth->fresh()->isDeviceTrusted($deviceFingerprint))->toBeFalse();
    }

    public function test_cleanup_expired_trusted_devices(): void
    {
        $twoFactorAuth = TwoFactorAuth::create([
            'authenticatable_type' => User::class,
            'authenticatable_id' => $this->user->id,
            'guard_name' => 'web',
            'trusted_devices' => [
                [
                    'fingerprint' => 'expired-device',
                    'name' => 'Expired Device',
                    'added_at' => now()->subDays(40)->toISOString(),
                    'expires_at' => now()->subDays(10)->toISOString(),
                ],
                [
                    'fingerprint' => 'valid-device',
                    'name' => 'Valid Device',
                    'added_at' => now()->subDays(10)->toISOString(),
                    'expires_at' => now()->addDays(20)->toISOString(),
                ],
            ],
        ]);

        $twoFactorAuth->cleanupExpiredTrustedDevices();

        $devices = $twoFactorAuth->fresh()->trusted_devices;
        expect(count($devices))->toBe(1);
        expect($devices[0]['fingerprint'])->toBe('valid-device');
    }

    public function test_totp_confirmed_method(): void
    {
        $twoFactorAuth = TwoFactorAuth::create([
            'authenticatable_type' => User::class,
            'authenticatable_id' => $this->user->id,
            'guard_name' => 'web',
        ]);

        expect($twoFactorAuth->isTotpConfirmed())->toBeFalse();

        $twoFactorAuth->update(['totp_confirmed_at' => now()]);
        expect($twoFactorAuth->isTotpConfirmed())->toBeTrue();
    }
}