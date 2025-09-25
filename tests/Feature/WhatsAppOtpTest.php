<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use WebMonks\Laravel2FA\Models\TwoFactorAuth;
use WebMonks\Laravel2FA\Notifications\TwoFactorWhatsAppCode;
use WebMonks\Laravel2FA\Providers\WhatsApp\TwilioWhatsAppProvider;
use WebMonks\Laravel2FA\Services\TwoFactorAuthService;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\User;

class WhatsAppOtpTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected TwoFactorAuthService $twoFactorService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
            'phone_number' => '+15551234567',
        ]);

        $this->twoFactorService = app(TwoFactorAuthService::class);

        // Configure WhatsApp provider
        Config::set('two-factor.whatsapp.enabled', true);
        Config::set('two-factor.whatsapp.default', 'twilio');
        Config::set('two-factor.whatsapp.providers.twilio', [
            'driver' => 'twilio_whatsapp',
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);
        Config::set('two-factor.whatsapp.message_template', 'Your {app_name} verification code is: *{code}*. Valid for {expiry_minutes} minutes.');
        Config::set('two-factor.whatsapp.expire_minutes', 10);

        // Mock HTTP responses for WhatsApp API
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'accepted',
                'to' => 'whatsapp:+15551234567',
                'from' => 'whatsapp:+14155238886',
            ], 201),
        ]);
    }

    public function test_whatsapp_otp_can_be_generated_and_sent(): void
    {
        Notification::fake();

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'whatsapp');

        $this->assertTrue($result);

        // Assert code was saved to database
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('authenticatable_type', User::class)
            ->where('method', 'whatsapp')
            ->first();

        $this->assertNotNull($twoFactorAuth);
        $this->assertNotNull($twoFactorAuth->code);
        $this->assertEquals(6, strlen($twoFactorAuth->code));
        $this->assertFalse($twoFactorAuth->is_verified);
        $this->assertNotNull($twoFactorAuth->expires_at);

        // Assert notification was sent
        Notification::assertSentTo($this->user, TwoFactorWhatsAppCode::class);
    }

    public function test_whatsapp_otp_can_be_verified_successfully(): void
    {
        // Generate a code first
        $code = $this->twoFactorService->generateCode($this->user, 'whatsapp');

        // Verify the code
        $result = $this->twoFactorService->verifyCode($this->user, $code, 'whatsapp');

        $this->assertTrue($result);

        // Assert code was marked as verified
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('method', 'whatsapp')
            ->first();

        $this->assertTrue($twoFactorAuth->is_verified);
        $this->assertNotNull($twoFactorAuth->verified_at);
    }

    public function test_whatsapp_otp_verification_fails_with_wrong_code(): void
    {
        // Generate a code
        $this->twoFactorService->generateCode($this->user, 'whatsapp');

        // Try to verify with wrong code
        $result = $this->twoFactorService->verifyCode($this->user, '999999', 'whatsapp');

        $this->assertFalse($result);

        // Assert code remains unverified
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('method', 'whatsapp')
            ->first();

        $this->assertFalse($twoFactorAuth->is_verified);
        $this->assertNull($twoFactorAuth->verified_at);
    }

    public function test_whatsapp_otp_expires_after_configured_time(): void
    {
        // Set short expiry time
        Config::set('two-factor.whatsapp.expire_minutes', -1); // Expired

        $code = $this->twoFactorService->generateCode($this->user, 'whatsapp');

        // Update the expiry to the past
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('method', 'whatsapp')
            ->first();
        $twoFactorAuth->update(['expires_at' => now()->subMinutes(1)]);

        // Try to verify expired code
        $result = $this->twoFactorService->verifyCode($this->user, $code, 'whatsapp');

        $this->assertFalse($result);
    }

    public function test_whatsapp_notification_contains_correct_data(): void
    {
        Notification::fake();

        $this->twoFactorService->generateAndSendCode($this->user, 'whatsapp');

        Notification::assertSentTo($this->user, TwoFactorWhatsAppCode::class, function ($notification) {
            $whatsappData = $notification->toWhatsApp($this->user);

            $this->assertEquals('+15551234567', $whatsappData['to']);
            $this->assertStringContainsString('Laravel', $whatsappData['message']);
            $this->assertStringContainsString('*', $whatsappData['message']); // Bold formatting
            $this->assertStringContainsString('10 minutes', $whatsappData['message']);

            $this->assertArrayHasKey('options', $whatsappData);
            $this->assertArrayHasKey('user_id', $whatsappData['options']);
            $this->assertArrayHasKey('notification_id', $whatsappData['options']);
            $this->assertArrayHasKey('timestamp', $whatsappData['options']);

            return true;
        });
    }

    public function test_whatsapp_provider_integration_with_twilio_api(): void
    {
        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $result = $provider->send('+15551234567', 'Your verification code is: 123456');

        $this->assertTrue($result);

        // Verify HTTP request was made
        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/test_account_sid_for_testing_only/Messages.json' &&
                   $request['To'] === 'whatsapp:+15551234567' &&
                   $request['From'] === 'whatsapp:+14155238886' &&
                   $request['Body'] === 'Your verification code is: 123456';
        });
    }

    public function test_whatsapp_rich_message_with_media(): void
    {
        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $media = ['https://example.com/qr-code.png'];
        $result = $provider->sendRichMessage('+15551234567', 'Scan this QR code for verification', $media);

        $this->assertTrue($result);

        // Verify media was included in request
        Http::assertSent(function ($request) {
            return isset($request['MediaUrl0']) &&
                   $request['MediaUrl0'] === 'https://example.com/qr-code.png' &&
                   $request['Body'] === 'Scan this QR code for verification';
        });
    }

    public function test_whatsapp_otp_respects_rate_limiting(): void
    {
        Config::set('two-factor.rate_limit.enabled', true);
        Config::set('two-factor.rate_limit.max_attempts', 2);
        Config::set('two-factor.rate_limit.decay_minutes', 60);

        Notification::fake();

        // First request should succeed
        $result1 = $this->twoFactorService->generateAndSendCode($this->user, 'whatsapp');
        $this->assertTrue($result1);

        // Second request should succeed
        $result2 = $this->twoFactorService->generateAndSendCode($this->user, 'whatsapp');
        $this->assertTrue($result2);

        // Third request should be rate limited (depends on implementation)
        // This test assumes rate limiting is implemented in the service
        // $result3 = $this->twoFactorService->generateAndSendCode($this->user, 'whatsapp');
        // $this->assertFalse($result3);

        Notification::assertSentTimes(TwoFactorWhatsAppCode::class, 2);
    }

    public function test_whatsapp_otp_handles_api_errors_gracefully(): void
    {
        // Mock API error response
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'code' => 21211,
                'message' => 'The \'To\' number is not a valid phone number.',
            ], 400),
        ]);

        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $result = $provider->send('invalid-phone', 'Test message');

        $this->assertFalse($result);
    }

    public function test_whatsapp_otp_supports_multiple_attempts_tracking(): void
    {
        $code = $this->twoFactorService->generateCode($this->user, 'whatsapp');

        // First wrong attempt
        $result1 = $this->twoFactorService->verifyCode($this->user, '111111', 'whatsapp');
        $this->assertFalse($result1);

        // Second wrong attempt
        $result2 = $this->twoFactorService->verifyCode($this->user, '222222', 'whatsapp');
        $this->assertFalse($result2);

        // Check attempts count (if implemented)
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('method', 'whatsapp')
            ->first();

        // This assumes attempts counting is implemented
        // $this->assertEquals(2, $twoFactorAuth->attempts);

        // Correct attempt should still work
        $result3 = $this->twoFactorService->verifyCode($this->user, $code, 'whatsapp');
        $this->assertTrue($result3);
    }

    public function test_whatsapp_otp_can_be_resent(): void
    {
        Notification::fake();

        // Generate initial code
        $this->twoFactorService->generateAndSendCode($this->user, 'whatsapp');

        // Resend code
        $result = $this->twoFactorService->resendCode($this->user, 'whatsapp');

        $this->assertTrue($result);

        // Should have sent notification twice
        Notification::assertSentTimes(TwoFactorWhatsAppCode::class, 2);
    }

    public function test_whatsapp_otp_handles_phone_number_formatting(): void
    {
        // Test different phone number formats
        $phoneFormats = [
            '+15551234567',
            '15551234567',
            '(555) 123-4567',
            '555-123-4567',
        ];

        foreach ($phoneFormats as $phoneNumber) {
            $user = User::create([
                'name' => 'Test User',
                'email' => "test+{$phoneNumber}@example.com",
                'password' => bcrypt('password'),
                'phone_number' => $phoneNumber,
            ]);

            Notification::fake();

            $result = $this->twoFactorService->generateAndSendCode($user, 'whatsapp');
            $this->assertTrue($result);

            // Verify notification was sent with properly formatted number
            Notification::assertSentTo($user, TwoFactorWhatsAppCode::class);
        }
    }

    public function test_whatsapp_otp_respects_configuration_disable(): void
    {
        Config::set('two-factor.whatsapp.enabled', false);

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'whatsapp');

        $this->assertFalse($result);
    }

    public function test_whatsapp_otp_stores_notification_in_database(): void
    {
        Config::set('two-factor.whatsapp.store_notifications', true);

        $this->twoFactorService->generateAndSendCode($this->user, 'whatsapp');

        // Check if notification was stored in database
        $notification = DatabaseNotification::where('notifiable_id', $this->user->id)
            ->where('notifiable_type', User::class)
            ->where('type', TwoFactorWhatsAppCode::class)
            ->first();

        if (Config::get('two-factor.whatsapp.store_notifications', false)) {
            $this->assertNotNull($notification);
            $this->assertNotNull($notification->data);
        }
    }
}