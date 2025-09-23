<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Feature;

use Illuminate\Support\Facades\Notification;
use Mockery;
use WebMonks\Laravel2FA\Contracts\SmsProvider;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticationProvider;
use WebMonks\Laravel2FA\Models\TwoFactorAuth;
use WebMonks\Laravel2FA\Notifications\TwoFactorSmsCode;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\User;

class SmsOtpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Enable SMS OTP for testing
        config([
            'two-factor.sms.enabled' => true,
            'two-factor.enabled_methods.sms' => true,
        ]);

        Notification::fake();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_sms_otp_generation_requires_phone_number(): void
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $mockSmsProvider = Mockery::mock(SmsProvider::class);
        $mockSmsProvider->shouldReceive('isConfigured')->andReturn(true);

        $this->app->instance(SmsProvider::class, $mockSmsProvider);

        $twoFactorService = $this->app->make(TwoFactorAuthenticationProvider::class);

        // Try to generate SMS code without phone number
        $result = $twoFactorService->generateCode($user, 'sms');

        $this->assertFalse($result);
    }

    public function test_sms_otp_generation_with_phone_number(): void
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $mockSmsProvider = Mockery::mock(SmsProvider::class);
        $mockSmsProvider->shouldReceive('isConfigured')->andReturn(true);

        $this->app->instance(SmsProvider::class, $mockSmsProvider);

        $twoFactorService = $this->app->make(TwoFactorAuthenticationProvider::class);

        // Enable 2FA first
        $twoFactorService->enable($user, 'sms');

        // Set phone number
        $twoFactorService->setPhoneNumber($user, '+15551234567');

        // Generate SMS code
        $result = $twoFactorService->generateCode($user, 'sms');

        $this->assertTrue($result);

        // Check that notification was sent
        Notification::assertSentTo($user, TwoFactorSmsCode::class);

        // Check database
        $twoFactorAuth = $user->fresh()->twoFactorAuth;
        $this->assertNotNull($twoFactorAuth->sms_otp_secret);
        $this->assertNotNull($twoFactorAuth->sms_otp_expires_at);
        $this->assertEquals('+15551234567', $twoFactorAuth->phone_number);
        $this->assertEquals(0, $twoFactorAuth->sms_otp_attempts);
        $this->assertNotNull($twoFactorAuth->sms_otp_last_sent_at);
    }

    public function test_sms_otp_verification_success(): void
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $mockSmsProvider = Mockery::mock(SmsProvider::class);
        $mockSmsProvider->shouldReceive('isConfigured')->andReturn(true);

        $this->app->instance(SmsProvider::class, $mockSmsProvider);

        $twoFactorService = $this->app->make(TwoFactorAuthenticationProvider::class);

        // Enable 2FA and set phone
        $twoFactorService->enable($user, 'sms');
        $twoFactorService->setPhoneNumber($user, '+15551234567');

        // Generate code
        $twoFactorService->generateCode($user, 'sms');

        // Get the generated code from database
        $twoFactorAuth = $user->fresh()->twoFactorAuth;
        $code = $twoFactorAuth->sms_otp_secret;

        // Verify the code
        $result = $twoFactorService->verifyCode($user, $code, 'sms');

        $this->assertTrue($result);

        // Check that OTP data is cleared
        $twoFactorAuth = $user->fresh()->twoFactorAuth;
        $this->assertNull($twoFactorAuth->sms_otp_secret);
        $this->assertNull($twoFactorAuth->sms_otp_expires_at);
        $this->assertEquals(0, $twoFactorAuth->sms_otp_attempts);
    }

    public function test_sms_otp_verification_failure(): void
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $mockSmsProvider = Mockery::mock(SmsProvider::class);
        $mockSmsProvider->shouldReceive('isConfigured')->andReturn(true);

        $this->app->instance(SmsProvider::class, $mockSmsProvider);

        $twoFactorService = $this->app->make(TwoFactorAuthenticationProvider::class);

        // Enable 2FA and set phone
        $twoFactorService->enable($user, 'sms');
        $twoFactorService->setPhoneNumber($user, '+15551234567');

        // Generate code
        $twoFactorService->generateCode($user, 'sms');

        // Verify with wrong code
        $result = $twoFactorService->verifyCode($user, '000000', 'sms');

        $this->assertFalse($result);

        // Check that attempts are incremented
        $twoFactorAuth = $user->fresh()->twoFactorAuth;
        $this->assertNotNull($twoFactorAuth->sms_otp_secret);
        $this->assertEquals(1, $twoFactorAuth->sms_otp_attempts);
    }

    public function test_sms_otp_expires(): void
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $mockSmsProvider = Mockery::mock(SmsProvider::class);
        $mockSmsProvider->shouldReceive('isConfigured')->andReturn(true);

        $this->app->instance(SmsProvider::class, $mockSmsProvider);

        $twoFactorService = $this->app->make(TwoFactorAuthenticationProvider::class);

        // Enable 2FA and set phone
        $twoFactorService->enable($user, 'sms');
        $twoFactorService->setPhoneNumber($user, '+15551234567');

        // Generate code
        $twoFactorService->generateCode($user, 'sms');

        // Manually expire the code
        $twoFactorAuth = $user->fresh()->twoFactorAuth;
        $code = $twoFactorAuth->sms_otp_secret;
        $twoFactorAuth->update(['sms_otp_expires_at' => now()->subMinutes(1)]);

        // Refresh user to get updated expiry
        $user = $user->fresh();

        // Try to verify expired code
        $result = $twoFactorService->verifyCode($user, $code, 'sms');

        $this->assertFalse($result);
    }

    public function test_sms_otp_max_attempts(): void
    {
        config(['two-factor.sms.max_attempts' => 3]);

        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $mockSmsProvider = Mockery::mock(SmsProvider::class);
        $mockSmsProvider->shouldReceive('isConfigured')->andReturn(true);

        $this->app->instance(SmsProvider::class, $mockSmsProvider);

        $twoFactorService = $this->app->make(TwoFactorAuthenticationProvider::class);

        // Enable 2FA and set phone
        $twoFactorService->enable($user, 'sms');
        $twoFactorService->setPhoneNumber($user, '+15551234567');

        // Generate code
        $twoFactorService->generateCode($user, 'sms');

        // Try wrong code 3 times
        for ($i = 0; $i < 3; $i++) {
            $result = $twoFactorService->verifyCode($user, '000000', 'sms');
            $this->assertFalse($result);
        }

        // Get the correct code
        $twoFactorAuth = $user->fresh()->twoFactorAuth;
        $code = $twoFactorAuth->sms_otp_secret;

        // Try with correct code but should fail due to max attempts
        $result = $twoFactorService->verifyCode($user, $code, 'sms');
        $this->assertFalse($result);
    }

    public function test_sms_otp_throttling(): void
    {
        config(['two-factor.sms.throttle_minutes' => 2]);

        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $mockSmsProvider = Mockery::mock(SmsProvider::class);
        $mockSmsProvider->shouldReceive('isConfigured')->andReturn(true);

        $this->app->instance(SmsProvider::class, $mockSmsProvider);

        $twoFactorService = $this->app->make(TwoFactorAuthenticationProvider::class);

        // Enable 2FA and set phone
        $twoFactorService->enable($user, 'sms');
        $twoFactorService->setPhoneNumber($user, '+15551234567');

        // Generate first code
        $result1 = $twoFactorService->generateCode($user, 'sms');
        $this->assertTrue($result1);

        // Try to generate second code immediately (should be throttled)
        $result2 = $twoFactorService->generateCode($user, 'sms');
        $this->assertFalse($result2);
    }

    public function test_sms_otp_fails_when_provider_not_configured(): void
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $mockSmsProvider = Mockery::mock(SmsProvider::class);
        $mockSmsProvider->shouldReceive('isConfigured')->andReturn(false);

        $this->app->instance(SmsProvider::class, $mockSmsProvider);

        $twoFactorService = $this->app->make(TwoFactorAuthenticationProvider::class);

        // Enable 2FA and set phone
        $twoFactorService->enable($user, 'sms');
        $twoFactorService->setPhoneNumber($user, '+15551234567');

        // Try to generate code with unconfigured provider
        $result = $twoFactorService->generateCode($user, 'sms');

        $this->assertFalse($result);
    }

    public function test_sms_otp_fails_when_sms_disabled(): void
    {
        config(['two-factor.enabled_methods.sms' => false]);

        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $mockSmsProvider = Mockery::mock(SmsProvider::class);
        $mockSmsProvider->shouldReceive('isConfigured')->andReturn(true);

        $this->app->instance(SmsProvider::class, $mockSmsProvider);

        $twoFactorService = $this->app->make(TwoFactorAuthenticationProvider::class);

        // Enable 2FA and set phone
        $twoFactorService->enable($user, 'email'); // Use email since SMS is disabled
        $twoFactorService->setPhoneNumber($user, '+15551234567');

        // Try to generate SMS code when SMS is disabled
        $result = $twoFactorService->generateCode($user, 'sms');

        $this->assertFalse($result);
    }

    public function test_setting_phone_number(): void
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $twoFactorService = $this->app->make(TwoFactorAuthenticationProvider::class);

        // Set phone number
        $result = $twoFactorService->setPhoneNumber($user, '+15551234567');

        $this->assertTrue($result);

        // Check database
        $twoFactorAuth = $user->fresh()->twoFactorAuth;
        $this->assertEquals('+15551234567', $twoFactorAuth->phone_number);
    }

    public function test_sms_is_available_method(): void
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $twoFactorService = $this->app->make(TwoFactorAuthenticationProvider::class);

        // Enable 2FA
        $twoFactorService->enable($user, 'sms');
        $twoFactorService->setPhoneNumber($user, '+15551234567');

        // Check available methods
        $availableMethods = $twoFactorService->getAvailableMethods();
        $this->assertContains('sms', $availableMethods);

        // Check enabled methods for user
        $enabledMethods = $twoFactorService->getEnabledMethods($user);
        $this->assertContains('sms', $enabledMethods);
    }
}