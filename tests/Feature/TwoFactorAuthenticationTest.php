<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Feature;

use Illuminate\Support\Facades\Mail;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticationProvider;
use WebMonks\Laravel2FA\Mail\TwoFactorCodeMail;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\User;

class TwoFactorAuthenticationTest extends TestCase
{
    protected TwoFactorAuthenticationProvider $twoFactorProvider;
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->twoFactorProvider = app(TwoFactorAuthenticationProvider::class);
    }

    protected function createUser(): User
    {
        return User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
            'phone' => '+1234567890',
        ]);
    }

    public function test_can_enable_two_factor_authentication(): void
    {
        $user = $this->createUser();

        $result = $this->twoFactorProvider->enable($user, 'email');

        expect($result)->toBeTrue();
        expect($this->twoFactorProvider->isEnabled($user))->toBeTrue();
        expect($user->fresh()->hasTwoFactorAuthenticationEnabled())->toBeTrue();
    }

    public function test_can_disable_two_factor_authentication(): void
    {
        $user = $this->createUser();
        $this->twoFactorProvider->enable($user, 'email');

        $result = $this->twoFactorProvider->disable($user);

        expect($result)->toBeTrue();
        expect($this->twoFactorProvider->isEnabled($user))->toBeFalse();
        expect($user->fresh()->hasTwoFactorAuthenticationEnabled())->toBeFalse();
    }

    public function test_can_generate_email_code(): void
    {
        Mail::fake();
        $user = $this->createUser();

        $this->twoFactorProvider->enable($user, 'email');

        $result = $this->twoFactorProvider->generateCode($user, 'email');

        expect($result)->toBeTrue();

        Mail::assertQueued(TwoFactorCodeMail::class, function ($mail) use ($user) {
            return $mail->hasTo($user->email);
        });
    }

    public function test_can_verify_email_code(): void
    {
        Mail::fake();
        $user = $this->createUser();

        $this->twoFactorProvider->enable($user, 'email');
        $this->twoFactorProvider->generateCode($user, 'email');

        // Get the generated code from the database
        $twoFactorAuth = $user->fresh()->twoFactorAuth;
        $code = $twoFactorAuth->email_otp_secret;

        $result = $this->twoFactorProvider->verifyCode($user, $code, 'email');

        expect($result)->toBeTrue();
    }

    public function test_can_generate_totp_secret(): void
    {
        $user = $this->createUser();
        $this->twoFactorProvider->enable($user, 'totp');

        $secret = $this->twoFactorProvider->generateTotpSecret($user);

        expect($secret)->toBeString();
        expect(strlen($secret))->toBeGreaterThan(10); // TOTP secrets can vary in length
    }

    public function test_can_generate_totp_qr_code_url(): void
    {
        $user = $this->createUser();
        $this->twoFactorProvider->enable($user, 'totp');
        $this->twoFactorProvider->generateTotpSecret($user);

        $qrCodeUrl = $this->twoFactorProvider->getTotpQrCodeUrl($user);

        expect($qrCodeUrl)->toBeString();
        expect($qrCodeUrl)->toContain('otpauth://totp/');
    }

    public function test_can_generate_recovery_codes(): void
    {
        $user = $this->createUser();
        $this->twoFactorProvider->enable($user, 'recovery_codes');

        $codes = $this->twoFactorProvider->generateRecoveryCodes($user);

        expect($codes)->toBeArray();
        expect(count($codes))->toBe(config('two-factor.recovery_codes.count', 8));

        foreach ($codes as $code) {
            expect($code)->toBeString();
            expect(strlen($code))->toBe(config('two-factor.recovery_codes.length', 10));
        }
    }

    public function test_can_verify_recovery_code(): void
    {
        $user = $this->createUser();
        $this->twoFactorProvider->enable($user, 'recovery_codes');
        $codes = $this->twoFactorProvider->generateRecoveryCodes($user);

        $result = $this->twoFactorProvider->verifyRecoveryCode($user, $codes[0]);

        expect($result)->toBeTrue();

        // Code should not work twice
        $result = $this->twoFactorProvider->verifyRecoveryCode($user, $codes[0]);
        expect($result)->toBeFalse();
    }

    public function test_can_set_phone_number(): void
    {
        $user = $this->createUser();
        $phoneNumber = '+1987654321';

        $result = $this->twoFactorProvider->setPhoneNumber($user, $phoneNumber);

        expect($result)->toBeTrue();
        expect($user->fresh()->getTwoFactorPhoneNumber())->toBe($phoneNumber);
    }

    public function test_can_trust_device(): void
    {
        $user = $this->createUser();
        $deviceFingerprint = 'test-device-fingerprint';

        $result = $this->twoFactorProvider->trustDevice($user, $deviceFingerprint);

        expect($result)->toBeTrue();
        expect($this->twoFactorProvider->isDeviceTrusted($user, $deviceFingerprint))->toBeTrue();
    }

    public function test_can_remove_trusted_device(): void
    {
        $user = $this->createUser();
        $deviceFingerprint = 'test-device-fingerprint';

        $this->twoFactorProvider->trustDevice($user, $deviceFingerprint);
        expect($this->twoFactorProvider->isDeviceTrusted($user, $deviceFingerprint))->toBeTrue();

        $result = $this->twoFactorProvider->removeTrustedDevice($user, $deviceFingerprint);

        expect($result)->toBeTrue();
        expect($this->twoFactorProvider->isDeviceTrusted($user, $deviceFingerprint))->toBeFalse();
    }

    public function test_can_get_available_methods(): void
    {
        $methods = $this->twoFactorProvider->getAvailableMethods();

        expect($methods)->toBeArray();
        expect($methods)->toContain('email');
        expect($methods)->toContain('totp');
        expect($methods)->toContain('recovery_codes');
    }

    public function test_can_get_enabled_methods(): void
    {
        $user = $this->createUser();
        $this->twoFactorProvider->enable($user, 'email');

        $methods = $this->twoFactorProvider->getEnabledMethods($user);

        expect($methods)->toBeArray();
        expect($methods)->toContain('email');
    }

    public function test_rate_limiting_works(): void
    {
        $user = $this->createUser();
        config(['two-factor.rate_limiting.enabled' => true]);
        config(['two-factor.rate_limiting.max_attempts' => 3]);

        $this->twoFactorProvider->enable($user, 'email');
        $this->twoFactorProvider->generateCode($user, 'email'); // Need to generate a code first

        // Make failed attempts
        for ($i = 0; $i < 3; $i++) {
            $result = $this->twoFactorProvider->verifyCode($user, 'wrong-code', 'email');
            expect($result)->toBeFalse(); // Verification should fail
            // Refresh the user model to get updated data
            $user->refresh();
        }

        // Check that user is rate limited after 3 failed attempts
        expect($this->twoFactorProvider->isRateLimited($user))->toBeTrue();
        expect($this->twoFactorProvider->getRemainingAttempts($user))->toBe(0);
    }

    public function test_can_clear_rate_limit(): void
    {
        $user = $this->createUser();
        config(['two-factor.rate_limiting.enabled' => true]);
        config(['two-factor.rate_limiting.max_attempts' => 3]);

        $this->twoFactorProvider->enable($user, 'email');
        $this->twoFactorProvider->generateCode($user, 'email'); // Need to generate a code first

        // Make failed attempts to trigger rate limit
        for ($i = 0; $i < 3; $i++) {
            $this->twoFactorProvider->verifyCode($user, 'wrong-code', 'email');
            $user->refresh();
        }

        expect($this->twoFactorProvider->isRateLimited($user))->toBeTrue();

        $result = $this->twoFactorProvider->clearRateLimit($user);

        expect($result)->toBeTrue();
        expect($this->twoFactorProvider->isRateLimited($user))->toBeFalse();
    }

    public function test_passed_challenge_expires_after_the_session_timeout(): void
    {
        $user = $this->createUser();
        $middleware = app(\WebMonks\Laravel2FA\Http\Middleware\RequiresTwoFactorAuthentication::class);
        $passed = (fn () => $this->hasPassedTwoFactorAuth(request(), $user, 'web'));

        config(['two-factor.session.timeout_minutes' => 60]);
        session(["two_factor.web.{$user->getTwoFactorAuthenticatableId()}" => ['timestamp' => now()]]);

        expect($passed->call($middleware))->toBeTrue();

        $this->travel(61)->minutes();

        expect($passed->call($middleware))->toBeFalse();
    }
}
