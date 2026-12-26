<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Facades;

use Illuminate\Support\Facades\Facade;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;

/**
 * @method static bool enable(TwoFactorAuthenticatable $authenticatable, ?string $method = null, string $guard = 'web')
 * @method static bool disable(TwoFactorAuthenticatable $authenticatable, string $guard = 'web')
 * @method static bool generateCode(TwoFactorAuthenticatable $authenticatable, string $method, string $guard = 'web')
 * @method static bool verifyCode(TwoFactorAuthenticatable $authenticatable, string $code, ?string $method = null, string $guard = 'web')
 * @method static bool verifyRecoveryCode(TwoFactorAuthenticatable $authenticatable, string $code, string $guard = 'web')
 * @method static array generateRecoveryCodes(TwoFactorAuthenticatable $authenticatable, string $guard = 'web')
 * @method static string generateTotpSecret(TwoFactorAuthenticatable $authenticatable, string $guard = 'web')
 * @method static string getTotpQrCodeUrl(TwoFactorAuthenticatable $authenticatable, string $guard = 'web')
 * @method static bool confirmTotpSetup(TwoFactorAuthenticatable $authenticatable, string $code, string $guard = 'web')
 * @method static bool isEnabled(TwoFactorAuthenticatable $authenticatable, string $guard = 'web')
 * @method static array getAvailableMethods(string $guard = 'web')
 * @method static array getEnabledMethods(TwoFactorAuthenticatable $authenticatable, string $guard = 'web')
 * @method static bool setPhoneNumber(TwoFactorAuthenticatable $authenticatable, string $phoneNumber, string $guard = 'web')
 * @method static bool trustDevice(TwoFactorAuthenticatable $authenticatable, string $deviceFingerprint, string $guard = 'web')
 * @method static bool isDeviceTrusted(TwoFactorAuthenticatable $authenticatable, string $deviceFingerprint, string $guard = 'web')
 * @method static bool removeTrustedDevice(TwoFactorAuthenticatable $authenticatable, string $deviceFingerprint, string $guard = 'web')
 * @method static array getTrustedDevices(TwoFactorAuthenticatable $authenticatable, string $guard = 'web')
 * @method static bool isRateLimited(TwoFactorAuthenticatable $authenticatable, string $guard = 'web')
 * @method static int getRemainingAttempts(TwoFactorAuthenticatable $authenticatable, string $guard = 'web')
 * @method static bool clearRateLimit(TwoFactorAuthenticatable $authenticatable, string $guard = 'web')
 *
 * @see \WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticationProvider
 */
class TwoFactor extends Facade
{
    /**
     * Get the registered name of the component.
     */
    protected static function getFacadeAccessor(): string
    {
        return 'two-factor';
    }
}