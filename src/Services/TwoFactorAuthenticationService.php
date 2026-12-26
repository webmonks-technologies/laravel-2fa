<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services;

use Illuminate\Auth\AuthManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use WebMonks\Laravel2FA\Contracts\SmsProvider;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticationProvider;
use WebMonks\Laravel2FA\Exceptions\SmsProviderException;
use WebMonks\Laravel2FA\Mail\TwoFactorCodeMail;
use WebMonks\Laravel2FA\Models\TwoFactorAuth;
use WebMonks\Laravel2FA\Notifications\TwoFactorSmsCode;

class TwoFactorAuthenticationService implements TwoFactorAuthenticationProvider
{
    protected Google2FA $google2fa;
    protected ?SmsProvider $smsProvider = null;

    public function __construct(
        protected AuthManager $auth,
        protected array $config,
        ?SmsProvider $smsProvider = null
    ) {
        $this->google2fa = new Google2FA();
        $this->smsProvider = $smsProvider;
    }

    /**
     * Enable two-factor authentication for the given authenticatable entity.
     */
    public function enable(TwoFactorAuthenticatable $authenticatable, ?string $method = null, string $guard = 'web'): bool
    {
        try {
            $method = $method ?: $this->config['default_method'];

            if (!$this->isMethodAvailable($method, $guard)) {
                return false;
            }

            $twoFactorAuth = $this->getOrCreateTwoFactorAuth($authenticatable, $guard);

            $twoFactorAuth->update([
                'enabled' => true,
                'enabled_at' => now(),
                'disabled_at' => null,
                'failed_attempts' => 0,
                'locked_until' => null,
            ]);

            // Set preferred method
            $authenticatable->setPreferredTwoFactorMethod($method);

            // Initialize method-specific settings
            match ($method) {
                'totp' => $this->initializeTotpMethod($authenticatable, $guard),
                'recovery_codes' => $this->generateRecoveryCodes($authenticatable, $guard),
                default => null,
            };

            $this->logEvent('enabled', $authenticatable, $guard, ['method' => $method]);

            // Refresh the relationship
            $authenticatable->refresh();

            return true;
        } catch (\Throwable $e) {
            Log::error('Failed to enable two-factor authentication', [
                'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
                'guard' => $guard,
                'method' => $method,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Disable two-factor authentication for the given authenticatable entity.
     */
    public function disable(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): bool
    {
        try {
            $twoFactorAuth = $authenticatable->twoFactorAuth;

            if (!$twoFactorAuth || !$twoFactorAuth->enabled) {
                return true;
            }

            $twoFactorAuth->update([
                'enabled' => false,
                'disabled_at' => now(),
                'email_otp_secret' => null,
                'email_otp_expires_at' => null,
                'email_otp_attempts' => 0,
                'sms_otp_secret' => null,
                'sms_otp_expires_at' => null,
                'sms_otp_attempts' => 0,
                'totp_secret' => null,
                'totp_confirmed_at' => null,
                'totp_backup_codes' => null,
                'recovery_codes' => null,
                'recovery_codes_generated_at' => null,
                'used_recovery_codes' => null,
                'trusted_devices' => null,
                'failed_attempts' => 0,
                'locked_until' => null,
            ]);

            $this->logEvent('disabled', $authenticatable, $guard);

            // Refresh the relationship
            $authenticatable->refresh();

            return true;
        } catch (\Throwable $e) {
            Log::error('Failed to disable two-factor authentication', [
                'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
                'guard' => $guard,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Generate and send a two-factor authentication code for the given authenticatable entity.
     */
    public function generateCode(TwoFactorAuthenticatable $authenticatable, string $method, string $guard = 'web'): bool
    {
        if (!$this->isEnabled($authenticatable, $guard)) {
            return false;
        }

        if ($this->isRateLimited($authenticatable, $guard)) {
            return false;
        }

        return match ($method) {
            'email' => $this->generateEmailCode($authenticatable, $guard),
            'sms' => $this->generateSmsCode($authenticatable, $guard),
            default => false,
        };
    }

    /**
     * Verify a two-factor authentication code for the given authenticatable entity.
     */
    public function verifyCode(TwoFactorAuthenticatable $authenticatable, ?string $code, ?string $method = null, string $guard = 'web'): bool
    {
        if (!$this->isEnabled($authenticatable, $guard)) {
            return false;
        }

        if (empty($code)) {
            return false;
        }

        if ($this->isRateLimited($authenticatable, $guard)) {
            return false;
        }

        $twoFactorAuth = $authenticatable->twoFactorAuth;
        $method = $method ?: $authenticatable->getPreferredTwoFactorMethod();

        $verified = match ($method) {
            'email' => $this->verifyEmailCode($authenticatable, $code, $guard),
            'sms' => $this->verifySmsCode($authenticatable, $code, $guard),
            'totp' => $this->verifyTotpCode($authenticatable, $code, $guard),
            default => false,
        };

        if ($verified) {
            $this->handleSuccessfulVerification($authenticatable, $method, $guard);
            $this->logEvent('verified', $authenticatable, $guard, ['method' => $method]);
        } else {
            $this->handleFailedVerification($authenticatable, $guard);
            $this->logEvent('failed', $authenticatable, $guard, ['method' => $method]);
        }

        return $verified;
    }

    /**
     * Verify a recovery code for the given authenticatable entity.
     */
    public function verifyRecoveryCode(TwoFactorAuthenticatable $authenticatable, string $code, string $guard = 'web'): bool
    {
        if (!$this->isEnabled($authenticatable, $guard)) {
            return false;
        }

        $twoFactorAuth = $authenticatable->twoFactorAuth;

        if (!$twoFactorAuth) {
            return false;
        }

        $recoveryCodes = $twoFactorAuth->recovery_codes ?? [];
        $usedCodes = $twoFactorAuth->used_recovery_codes ?? [];

        // Check if code exists and hasn't been used
        if (!in_array($code, $recoveryCodes) || in_array($code, $usedCodes)) {
            $this->handleFailedVerification($authenticatable, $guard);
            return false;
        }

        // Mark code as used
        $usedCodes[] = $code;
        $twoFactorAuth->update(['used_recovery_codes' => $usedCodes]);

        $this->handleSuccessfulVerification($authenticatable, 'recovery_code', $guard);
        $this->logEvent('recovery_used', $authenticatable, $guard);

        // Generate new recovery codes if threshold reached
        $remainingCodes = count($recoveryCodes) - count($usedCodes);
        $threshold = $this->config['recovery_codes']['regenerate_threshold'] ?? 3;

        if ($remainingCodes <= $threshold) {
            $this->generateRecoveryCodes($authenticatable, $guard);
        }

        return true;
    }

    /**
     * Generate recovery codes for the given authenticatable entity.
     */
    public function generateRecoveryCodes(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): array
    {
        $count = $this->config['recovery_codes']['count'] ?? 8;
        $length = $this->config['recovery_codes']['length'] ?? 10;

        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $codes[] = Str::upper(Str::random($length));
        }

        $twoFactorAuth = $this->getOrCreateTwoFactorAuth($authenticatable, $guard);
        $twoFactorAuth->update([
            'recovery_codes' => $codes,
            'recovery_codes_generated_at' => now(),
            'used_recovery_codes' => [],
        ]);

        return $codes;
    }

    /**
     * Generate a TOTP secret for the given authenticatable entity.
     */
    public function generateTotpSecret(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): string
    {
        $secret = $this->google2fa->generateSecretKey();

        $twoFactorAuth = $this->getOrCreateTwoFactorAuth($authenticatable, $guard);
        $twoFactorAuth->update([
            'totp_secret' => $secret,
            'totp_confirmed_at' => null,
        ]);

        return $secret;
    }

    /**
     * Generate a TOTP QR code URL for the given authenticatable entity.
     */
    public function getTotpQrCodeUrl(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): string
    {
        $twoFactorAuth = $authenticatable->twoFactorAuth;

        if (!$twoFactorAuth?->totp_secret) {
            $this->generateTotpSecret($authenticatable, $guard);
            $twoFactorAuth = $authenticatable->fresh()->twoFactorAuth;
        }

        $issuer = $this->config['totp']['issuer'] ?? config('app.name', 'Laravel');
        $email = $authenticatable->getTwoFactorEmail();
        $secret = $twoFactorAuth->totp_secret;

        return $this->google2fa->getQRCodeUrl(
            $issuer,
            $email,
            $secret
        );
    }

    /**
     * Confirm TOTP setup for the given authenticatable entity.
     */
    public function confirmTotpSetup(TwoFactorAuthenticatable $authenticatable, string $code, string $guard = 'web'): bool
    {
        $twoFactorAuth = $authenticatable->twoFactorAuth;

        if (!$twoFactorAuth?->totp_secret) {
            return false;
        }

        $window = $this->config['totp']['window'] ?? 1;

        if ($this->google2fa->verifyKey($twoFactorAuth->totp_secret, $code, $window)) {
            $twoFactorAuth->update(['totp_confirmed_at' => now()]);
            return true;
        }

        return false;
    }

    /**
     * Determine if the given authenticatable entity is using two-factor authentication.
     */
    public function isEnabled(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): bool
    {
        return $authenticatable->twoFactorAuth?->enabled ?? false;
    }

    /**
     * Get the available two-factor authentication methods for the given guard.
     */
    public function getAvailableMethods(string $guard = 'web'): array
    {
        $enabledMethods = array_filter($this->config['enabled_methods'] ?? []);
        $guardConfig = $this->config['guards'][$guard] ?? [];

        if (!($guardConfig['enabled'] ?? false)) {
            return [];
        }

        return array_keys($enabledMethods);
    }

    /**
     * Get the enabled two-factor authentication methods for the given authenticatable entity.
     */
    public function getEnabledMethods(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): array
    {
        if (!$this->isEnabled($authenticatable, $guard)) {
            return [];
        }

        $availableMethods = $this->getAvailableMethods($guard);
        $enabledMethods = [];

        foreach ($availableMethods as $method) {
            if ($authenticatable->canUseTwoFactorMethod($method)) {
                $enabledMethods[] = $method;
            }
        }

        // If no methods are enabled but 2FA is enabled, return email as default
        if (empty($enabledMethods) && in_array('email', $availableMethods)) {
            $enabledMethods[] = 'email';
        }

        return $enabledMethods;
    }

    /**
     * Set the phone number for the given authenticatable entity.
     */
    public function setPhoneNumber(TwoFactorAuthenticatable $authenticatable, string $phoneNumber, string $guard = 'web'): bool
    {
        $twoFactorAuth = $this->getOrCreateTwoFactorAuth($authenticatable, $guard);
        $twoFactorAuth->update(['phone_number' => $phoneNumber]);

        // Refresh the relationship
        $authenticatable->refresh();

        return true;
    }

    /**
     * Mark a device as trusted for the given authenticatable entity.
     */
    public function trustDevice(TwoFactorAuthenticatable $authenticatable, string $deviceFingerprint, string $guard = 'web'): bool
    {
        $twoFactorAuth = $this->getOrCreateTwoFactorAuth($authenticatable, $guard);
        $twoFactorAuth->addTrustedDevice($deviceFingerprint);

        // Refresh the relationship
        $authenticatable->refresh();

        return true;
    }

    /**
     * Check if a device is trusted for the given authenticatable entity.
     */
    public function isDeviceTrusted(TwoFactorAuthenticatable $authenticatable, string $deviceFingerprint, string $guard = 'web'): bool
    {
        $twoFactorAuth = $authenticatable->twoFactorAuth;

        if (!$twoFactorAuth) {
            return false;
        }

        return $twoFactorAuth->isDeviceTrusted($deviceFingerprint);
    }

    /**
     * Remove a trusted device for the given authenticatable entity.
     */
    public function removeTrustedDevice(TwoFactorAuthenticatable $authenticatable, string $deviceFingerprint, string $guard = 'web'): bool
    {
        $twoFactorAuth = $authenticatable->twoFactorAuth;

        if (!$twoFactorAuth) {
            return false;
        }

        $twoFactorAuth->removeTrustedDevice($deviceFingerprint);

        // Refresh the relationship
        $authenticatable->refresh();

        return true;
    }

    /**
     * Get all trusted devices for the given authenticatable entity.
     */
    public function getTrustedDevices(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): array
    {
        $twoFactorAuth = $authenticatable->twoFactorAuth;

        if (!$twoFactorAuth) {
            return [];
        }

        return $twoFactorAuth->trusted_devices ?? [];
    }

    /**
     * Check if the authenticatable entity is rate limited.
     */
    public function isRateLimited(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): bool
    {
        $rateLimitingEnabled = config('two-factor.rate_limiting.enabled', true);

        if (!$rateLimitingEnabled) {
            return false;
        }

        $twoFactorAuth = $authenticatable->twoFactorAuth;

        if (!$twoFactorAuth) {
            return false;
        }

        return $twoFactorAuth->isLockedOut();
    }

    /**
     * Get the remaining rate limit attempts for the authenticatable entity.
     */
    public function getRemainingAttempts(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): int
    {
        $rateLimitingEnabled = config('two-factor.rate_limiting.enabled', true);

        if (!$rateLimitingEnabled) {
            return PHP_INT_MAX;
        }

        $twoFactorAuth = $authenticatable->twoFactorAuth;
        $maxAttempts = config('two-factor.rate_limiting.max_attempts', 5);

        if (!$twoFactorAuth) {
            return $maxAttempts;
        }

        return max(0, $maxAttempts - $twoFactorAuth->failed_attempts);
    }

    /**
     * Clear rate limiting for the authenticatable entity.
     */
    public function clearRateLimit(TwoFactorAuthenticatable $authenticatable, string $guard = 'web'): bool
    {
        $twoFactorAuth = $authenticatable->twoFactorAuth;

        if (!$twoFactorAuth) {
            return true;
        }

        $twoFactorAuth->update([
            'failed_attempts' => 0,
            'locked_until' => null,
        ]);

        return true;
    }

    /**
     * Generate email OTP code.
     */
    protected function generateEmailCode(TwoFactorAuthenticatable $authenticatable, string $guard): bool
    {
        $length = $this->config['email']['length'] ?? config('two-factor.email.length', 6);
        $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);

        $twoFactorAuth = $this->getOrCreateTwoFactorAuth($authenticatable, $guard);

        // Check throttling
        $throttleMinutes = $this->config['email']['throttle_minutes'] ?? config('two-factor.email.throttle_minutes', 1);
        if ($twoFactorAuth->email_otp_last_sent_at &&
            $twoFactorAuth->email_otp_last_sent_at->diffInMinutes(now()) < $throttleMinutes) {
            return false;
        }

        $expireMinutes = $this->config['email']['expire_minutes'] ?? config('two-factor.email.expire_minutes', 10);

        $twoFactorAuth->update([
            'email_otp_secret' => $code,
            'email_otp_expires_at' => now()->addMinutes($expireMinutes),
            'email_otp_attempts' => 0,
            'email_otp_last_sent_at' => now(),
        ]);

        // Send email
        $mailable = $this->config['email']['mailable'] ?? config('two-factor.email.mailable', TwoFactorCodeMail::class);
        $queue = $this->config['email']['queue'] ?? config('two-factor.email.queue', 'default');

        try {
            \Mail::to($authenticatable->getTwoFactorEmail())
                ->queue(new $mailable($code, $authenticatable));

            return true;
        } catch (\Throwable $e) {
            Log::error('Failed to send two-factor email', [
                'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Verify email OTP code.
     */
    protected function verifyEmailCode(TwoFactorAuthenticatable $authenticatable, string $code, string $guard): bool
    {
        $twoFactorAuth = $authenticatable->twoFactorAuth;

        if (!$twoFactorAuth) {
            return false;
        }

        // Check if code exists and hasn't expired
        if (!$twoFactorAuth->email_otp_secret ||
            !$twoFactorAuth->email_otp_expires_at ||
            $twoFactorAuth->email_otp_expires_at->isPast()) {
            return false;
        }

        // Check max attempts
        $maxAttempts = $this->config['email']['max_attempts'] ?? config('two-factor.email.max_attempts', 5);
        if ($twoFactorAuth->email_otp_attempts >= $maxAttempts) {
            return false;
        }

        // Verify code
        if (hash_equals($twoFactorAuth->email_otp_secret, $code)) {
            // Clear OTP data
            $twoFactorAuth->update([
                'email_otp_secret' => null,
                'email_otp_expires_at' => null,
                'email_otp_attempts' => 0,
            ]);

            return true;
        }

        // Increment attempts on failed verification (but don't increment failed_attempts here as it's done in handleFailedVerification)
        $twoFactorAuth->increment('email_otp_attempts');

        return false;
    }

    /**
     * Generate SMS OTP code.
     */
    protected function generateSmsCode(TwoFactorAuthenticatable $authenticatable, string $guard): bool
    {
        try {
            // Check if SMS is enabled
            if (!$this->config['enabled_methods']['sms'] ?? false) {
                Log::warning('SMS OTP method is not enabled', [
                    'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
                    'guard' => $guard,
                ]);
                return false;
            }

            // Check if SMS provider is available
            if (!$this->smsProvider || !$this->smsProvider->isConfigured()) {
                Log::warning('SMS provider is not configured', [
                    'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
                    'guard' => $guard,
                    'provider' => $this->smsProvider?->getName() ?? 'none',
                ]);
                return false;
            }

            $twoFactorAuth = $this->getOrCreateTwoFactorAuth($authenticatable, $guard);

            // Check if user has a phone number
            if (empty($twoFactorAuth->phone_number)) {
                Log::warning('No phone number set for SMS OTP', [
                    'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
                    'guard' => $guard,
                ]);
                return false;
            }

            // Check throttling
            $throttleMinutes = $this->config['sms']['throttle_minutes'] ?? config('two-factor.sms.throttle_minutes', 1);
            if ($twoFactorAuth->sms_otp_last_sent_at &&
                $twoFactorAuth->sms_otp_last_sent_at->diffInMinutes(now()) < $throttleMinutes) {
                Log::info('SMS OTP generation throttled', [
                    'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
                    'guard' => $guard,
                    'last_sent' => $twoFactorAuth->sms_otp_last_sent_at->toISOString(),
                ]);
                return false;
            }

            // Generate code
            $length = $this->config['sms']['length'] ?? config('two-factor.sms.length', 6);
            $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
            $expireMinutes = $this->config['sms']['expire_minutes'] ?? config('two-factor.sms.expire_minutes', 10);

            // Update database
            $twoFactorAuth->update([
                'sms_otp_secret' => $code,
                'sms_otp_expires_at' => now()->addMinutes($expireMinutes),
                'sms_otp_attempts' => 0,
                'sms_otp_last_sent_at' => now(),
            ]);

            // Send SMS notification
            $notification = new TwoFactorSmsCode($code, $authenticatable, [
                'template' => $this->config['sms']['message_template'] ?? null,
                'sms_options' => $this->config['sms']['options'] ?? [],
            ]);

            if (config('two-factor.sms.queue', true)) {
                Notification::send($authenticatable, $notification);
            } else {
                $authenticatable->notify($notification);
            }

            Log::info('SMS OTP generated and sent', [
                'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
                'guard' => $guard,
                'phone_number' => $twoFactorAuth->phone_number,
                'expires_at' => $twoFactorAuth->sms_otp_expires_at->toISOString(),
            ]);

            return true;

        } catch (SmsProviderException $e) {
            Log::error('SMS provider error during OTP generation', [
                'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
                'guard' => $guard,
                'provider' => $e->getProvider(),
                'error' => $e->getMessage(),
                'context' => $e->getContext(),
            ]);
            return false;

        } catch (\Throwable $e) {
            Log::error('Failed to generate SMS OTP', [
                'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
                'guard' => $guard,
                'error' => $e->getMessage(),
                'exception' => get_class($e),
            ]);
            return false;
        }
    }

    /**
     * Verify SMS OTP code.
     */
    protected function verifySmsCode(TwoFactorAuthenticatable $authenticatable, string $code, string $guard): bool
    {
        $twoFactorAuth = $authenticatable->twoFactorAuth;

        if (!$twoFactorAuth) {
            return false;
        }

        // Check if code exists and hasn't expired
        if (!$twoFactorAuth->sms_otp_secret ||
            !$twoFactorAuth->sms_otp_expires_at ||
            $twoFactorAuth->sms_otp_expires_at->isPast()) {
            Log::info('SMS OTP verification failed: code expired or not found', [
                'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
                'guard' => $guard,
                'has_secret' => !empty($twoFactorAuth->sms_otp_secret),
                'expires_at' => $twoFactorAuth->sms_otp_expires_at?->toISOString(),
            ]);
            return false;
        }

        // Check max attempts
        $maxAttempts = $this->config['sms']['max_attempts'] ?? config('two-factor.sms.max_attempts', 5);
        if ($twoFactorAuth->sms_otp_attempts >= $maxAttempts) {
            Log::warning('SMS OTP verification failed: max attempts exceeded', [
                'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
                'guard' => $guard,
                'attempts' => $twoFactorAuth->sms_otp_attempts,
                'max_attempts' => $maxAttempts,
            ]);
            return false;
        }

        // Verify code
        if (hash_equals($twoFactorAuth->sms_otp_secret, $code)) {
            // Clear OTP data on successful verification
            $twoFactorAuth->update([
                'sms_otp_secret' => null,
                'sms_otp_expires_at' => null,
                'sms_otp_attempts' => 0,
            ]);

            Log::info('SMS OTP verification successful', [
                'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
                'guard' => $guard,
                'phone_number' => $twoFactorAuth->phone_number,
            ]);

            return true;
        }

        // Increment attempts on failed verification
        $twoFactorAuth->increment('sms_otp_attempts');

        Log::warning('SMS OTP verification failed: invalid code', [
            'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
            'guard' => $guard,
            'attempts' => $twoFactorAuth->sms_otp_attempts + 1,
            'max_attempts' => $maxAttempts,
        ]);

        return false;
    }

    /**
     * Verify TOTP code.
     */
    protected function verifyTotpCode(TwoFactorAuthenticatable $authenticatable, string $code, string $guard): bool
    {
        $twoFactorAuth = $authenticatable->twoFactorAuth;

        if (!$twoFactorAuth?->totp_secret || !$twoFactorAuth->isTotpConfirmed()) {
            return false;
        }

        $window = $this->config['totp']['window'] ?? 1;

        return $this->google2fa->verifyKey($twoFactorAuth->totp_secret, $code, $window);
    }

    /**
     * Initialize TOTP method.
     */
    protected function initializeTotpMethod(TwoFactorAuthenticatable $authenticatable, string $guard): void
    {
        if (!$authenticatable->twoFactorAuth?->totp_secret) {
            $this->generateTotpSecret($authenticatable, $guard);
        }
    }

    /**
     * Check if a method is available for the guard.
     */
    protected function isMethodAvailable(string $method, string $guard): bool
    {
        return in_array($method, $this->getAvailableMethods($guard));
    }

    /**
     * Get or create two-factor auth record.
     */
    protected function getOrCreateTwoFactorAuth(TwoFactorAuthenticatable $authenticatable, string $guard): TwoFactorAuth
    {
        return $authenticatable->twoFactorAuth ?: $authenticatable->twoFactorAuth()->firstOrCreate(
            [
                'authenticatable_type' => get_class($authenticatable),
                'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
                'guard_name' => $guard,
            ],
            [
                'guard_name' => $guard,
            ]
        );
    }

    /**
     * Handle successful verification.
     */
    protected function handleSuccessfulVerification(TwoFactorAuthenticatable $authenticatable, string $method, string $guard): void
    {
        $twoFactorAuth = $authenticatable->twoFactorAuth;

        if ($twoFactorAuth) {
            $twoFactorAuth->update([
                'last_used_at' => now(),
                'last_used_method' => $method,
                'failed_attempts' => 0,
                'locked_until' => null,
            ]);
        }
    }

    /**
     * Handle failed verification.
     */
    protected function handleFailedVerification(TwoFactorAuthenticatable $authenticatable, string $guard): void
    {
        $rateLimitingEnabled = config('two-factor.rate_limiting.enabled', true);

        if (!$rateLimitingEnabled) {
            return;
        }

        $twoFactorAuth = $authenticatable->twoFactorAuth;

        if (!$twoFactorAuth) {
            return;
        }

        $twoFactorAuth->increment('failed_attempts');

        $maxAttempts = config('two-factor.rate_limiting.max_attempts', 5);
        $decayMinutes = config('two-factor.rate_limiting.decay_minutes', 15);

        if ($twoFactorAuth->failed_attempts >= $maxAttempts) {
            $twoFactorAuth->update([
                'locked_until' => now()->addMinutes($decayMinutes),
            ]);
        }
    }

    /**
     * Log two-factor authentication events.
     */
    protected function logEvent(string $event, TwoFactorAuthenticatable $authenticatable, string $guard, array $context = []): void
    {
        $loggingEnabled = $this->config['logging']['enabled'] ?? config('two-factor.logging.enabled', true);

        if (!$loggingEnabled) {
            return;
        }

        $eventEnabled = $this->config['logging']['events'][$event] ?? config("two-factor.logging.events.{$event}", true);

        if (!$eventEnabled) {
            return;
        }

        $channel = $this->config['logging']['channel'] ?? config('two-factor.logging.channel', 'stack');

        Log::channel($channel)->info("Two-factor authentication {$event}", [
            'authenticatable_type' => get_class($authenticatable),
            'authenticatable_id' => $authenticatable->getTwoFactorAuthenticatableId(),
            'guard' => $guard,
            'event' => $event,
            ...$context,
        ]);
    }
}