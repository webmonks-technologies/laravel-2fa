<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use WebMonks\Laravel2FA\Models\TwoFactorAuth;
use WebMonks\Laravel2FA\Notifications\TwoFactorVoiceCode;
use WebMonks\Laravel2FA\Providers\Voice\TwilioVoiceProvider;
use WebMonks\Laravel2FA\Services\TwoFactorAuthService;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\User;

class VoiceOtpTest extends TestCase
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

        // Configure Voice provider
        Config::set('two-factor.voice.enabled', true);
        Config::set('two-factor.voice.default', 'twilio');
        Config::set('two-factor.voice.providers.twilio', [
            'driver' => 'twilio_voice',
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);
        Config::set('two-factor.voice.message_template', 'Hello, your {app_name} verification code is: {code}. I repeat, your verification code is: {code}. This code expires in {expiry_minutes} minutes.');
        Config::set('two-factor.voice.expire_minutes', 10);
        Config::set('two-factor.voice.voice_settings', [
            'language' => 'en-US',
            'voice' => 'woman',
            'repeat_count' => 2,
        ]);

        // Mock HTTP responses for Voice API
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'CA1234567890abcdef1234567890abcdef',
                'status' => 'queued',
                'to' => '+15551234567',
                'from' => '+15551111111',
                'direction' => 'outbound-api',
            ], 201),
        ]);
    }

    public function test_voice_otp_can_be_generated_and_sent(): void
    {
        Notification::fake();

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'voice');

        $this->assertTrue($result);

        // Assert code was saved to database
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('authenticatable_type', User::class)
            ->where('method', 'voice')
            ->first();

        $this->assertNotNull($twoFactorAuth);
        $this->assertNotNull($twoFactorAuth->code);
        $this->assertEquals(6, strlen($twoFactorAuth->code));
        $this->assertFalse($twoFactorAuth->is_verified);
        $this->assertNotNull($twoFactorAuth->expires_at);

        // Assert notification was sent
        Notification::assertSentTo($this->user, TwoFactorVoiceCode::class);
    }

    public function test_voice_otp_can_be_verified_successfully(): void
    {
        // Generate a code first
        $code = $this->twoFactorService->generateCode($this->user, 'voice');

        // Verify the code
        $result = $this->twoFactorService->verifyCode($this->user, $code, 'voice');

        $this->assertTrue($result);

        // Assert code was marked as verified
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('method', 'voice')
            ->first();

        $this->assertTrue($twoFactorAuth->is_verified);
        $this->assertNotNull($twoFactorAuth->verified_at);
    }

    public function test_voice_otp_verification_fails_with_wrong_code(): void
    {
        // Generate a code
        $this->twoFactorService->generateCode($this->user, 'voice');

        // Try to verify with wrong code
        $result = $this->twoFactorService->verifyCode($this->user, '999999', 'voice');

        $this->assertFalse($result);

        // Assert code remains unverified
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('method', 'voice')
            ->first();

        $this->assertFalse($twoFactorAuth->is_verified);
        $this->assertNull($twoFactorAuth->verified_at);
    }

    public function test_voice_notification_contains_correct_data(): void
    {
        Notification::fake();

        $this->twoFactorService->generateAndSendCode($this->user, 'voice');

        Notification::assertSentTo($this->user, TwoFactorVoiceCode::class, function ($notification) {
            $voiceData = $notification->toVoice($this->user);

            $this->assertEquals('+15551234567', $voiceData['to']);
            $this->assertStringContainsString('Laravel', $voiceData['message']);
            $this->assertStringContainsString('one two three four five six', $voiceData['message']); // Spelled out code
            $this->assertStringContainsString('10 minutes', $voiceData['message']);

            $this->assertArrayHasKey('options', $voiceData);
            $this->assertArrayHasKey('user_id', $voiceData['options']);
            $this->assertArrayHasKey('notification_id', $voiceData['options']);
            $this->assertArrayHasKey('language', $voiceData['options']);
            $this->assertArrayHasKey('voice', $voiceData['options']);
            $this->assertArrayHasKey('timeout', $voiceData['options']);
            $this->assertArrayHasKey('machine_detection', $voiceData['options']);

            $this->assertEquals('en-US', $voiceData['options']['language']);
            $this->assertEquals('woman', $voiceData['options']['voice']);
            $this->assertEquals(30, $voiceData['options']['timeout']);
            $this->assertEquals('DetectMessageEnd', $voiceData['options']['machine_detection']);

            return true;
        });
    }

    public function test_voice_provider_integration_with_twilio_api(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $result = $provider->call('+15551234567', 'Hello, your verification code is: one two three four five six');

        $this->assertTrue($result);

        // Verify HTTP request was made with TwiML
        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/test_account_sid_for_testing_only/Calls.json' &&
                   $request['To'] === '+15551234567' &&
                   $request['From'] === '+15551111111' &&
                   str_contains($request['Twiml'], '<Say voice="Polly.Joanna" language="en-US">') &&
                   str_contains($request['Twiml'], 'Hello, your verification code is: one two three four five six');
        });
    }

    public function test_voice_call_with_custom_voice_settings(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $options = [
            'language' => 'es-ES',
            'voice' => 'man',
            'repeat_count' => 1,
            'timeout' => 45,
            'machine_detection' => 'Enable',
        ];

        $result = $provider->call('+15551234567', 'Su código es: uno dos tres', $options);

        $this->assertTrue($result);

        // Verify custom settings were applied
        Http::assertSent(function ($request) {
            return str_contains($request['Twiml'], 'voice="Polly.Matthew"') &&
                   str_contains($request['Twiml'], 'language="es-ES"') &&
                   str_contains($request['Twiml'], 'Su código es: uno dos tres') &&
                   $request['Timeout'] === 45 &&
                   $request['MachineDetection'] === 'Enable';
        });
    }

    public function test_voice_call_with_status_callback(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $options = [
            'status_callback' => 'https://example.com/voice-callback',
        ];

        $result = $provider->call('+15551234567', 'Your code is: one two three', $options);

        $this->assertTrue($result);

        Http::assertSent(function ($request) {
            return $request['StatusCallback'] === 'https://example.com/voice-callback' &&
                   $request['StatusCallbackEvent'] === 'answered completed';
        });
    }

    public function test_voice_call_status_retrieval(): void
    {
        // Mock call status response
        Http::fake([
            'api.twilio.com/*/Calls/*' => Http::response([
                'sid' => 'CA1234567890abcdef1234567890abcdef',
                'status' => 'completed',
                'direction' => 'outbound-api',
                'duration' => '45',
                'price' => '-0.02',
                'price_unit' => 'USD',
                'start_time' => 'Wed, 01 Dec 2023 12:00:00 +0000',
                'end_time' => 'Wed, 01 Dec 2023 12:00:45 +0000',
            ], 200),
        ]);

        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $status = $provider->getCallStatus('CA1234567890abcdef1234567890abcdef');

        $this->assertNotNull($status);
        $this->assertEquals('CA1234567890abcdef1234567890abcdef', $status['sid']);
        $this->assertEquals('completed', $status['status']);
        $this->assertEquals('45', $status['duration']);
        $this->assertEquals('-0.02', $status['price']);
    }

    public function test_voice_otp_digits_are_spelled_out_correctly(): void
    {
        $user = $this->createMock(User::class);
        $twoFactorUser = $this->createMock(\WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable::class);
        $twoFactorUser->method('getTwoFactorAuthenticatableId')->willReturn(1);

        $notification = new TwoFactorVoiceCode('987654', $twoFactorUser);

        $reflection = new \ReflectionClass($notification);
        $method = $reflection->getMethod('spellOutCode');
        $method->setAccessible(true);

        $spokenCode = $method->invoke($notification, '987654');

        $this->assertEquals('nine eight seven six five four', $spokenCode);
    }

    public function test_voice_otp_handles_api_errors_gracefully(): void
    {
        // Mock API error response
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'code' => 21211,
                'message' => 'The \'To\' number is not a valid phone number.',
            ], 400),
        ]);

        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $result = $provider->call('invalid-phone', 'Test message');

        $this->assertFalse($result);
    }

    public function test_voice_otp_supports_different_languages(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $supportedLanguages = $provider->getSupportedLanguages();

        $this->assertIsArray($supportedLanguages);
        $this->assertArrayHasKey('en-US', $supportedLanguages);
        $this->assertArrayHasKey('es-ES', $supportedLanguages);
        $this->assertArrayHasKey('fr-FR', $supportedLanguages);
        $this->assertArrayHasKey('de-DE', $supportedLanguages);

        $this->assertEquals('English (US)', $supportedLanguages['en-US']);
        $this->assertEquals('Spanish (Spain)', $supportedLanguages['es-ES']);
    }

    public function test_voice_otp_supports_different_voices(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $supportedVoices = $provider->getSupportedVoices();

        $this->assertIsArray($supportedVoices);
        $this->assertArrayHasKey('woman', $supportedVoices);
        $this->assertArrayHasKey('man', $supportedVoices);
        $this->assertArrayHasKey('alice', $supportedVoices);

        $this->assertEquals('Woman (Polly.Joanna)', $supportedVoices['woman']);
        $this->assertEquals('Man (Polly.Matthew)', $supportedVoices['man']);
    }

    public function test_voice_otp_respects_configuration_disable(): void
    {
        Config::set('two-factor.voice.enabled', false);

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'voice');

        $this->assertFalse($result);
    }

    public function test_voice_otp_expires_after_configured_time(): void
    {
        // Set short expiry time
        Config::set('two-factor.voice.expire_minutes', -1); // Expired

        $code = $this->twoFactorService->generateCode($this->user, 'voice');

        // Update the expiry to the past
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('method', 'voice')
            ->first();
        $twoFactorAuth->update(['expires_at' => now()->subMinutes(1)]);

        // Try to verify expired code
        $result = $this->twoFactorService->verifyCode($this->user, $code, 'voice');

        $this->assertFalse($result);
    }

    public function test_voice_otp_can_be_resent(): void
    {
        Notification::fake();

        // Generate initial code
        $this->twoFactorService->generateAndSendCode($this->user, 'voice');

        // Resend code
        $result = $this->twoFactorService->resendCode($this->user, 'voice');

        $this->assertTrue($result);

        // Should have sent notification twice
        Notification::assertSentTimes(TwoFactorVoiceCode::class, 2);
    }

    public function test_voice_otp_handles_different_call_statuses(): void
    {
        $successStatuses = ['queued', 'ringing', 'in-progress'];

        foreach ($successStatuses as $status) {
            Http::fake([
                'api.twilio.com/*' => Http::response([
                    'sid' => 'CA1234567890abcdef1234567890abcdef',
                    'status' => $status,
                ], 201),
            ]);

            $provider = new TwilioVoiceProvider([
                'sid' => 'test_account_sid_for_testing_only',
                'token' => 'test_auth_token_for_testing_only',
                'from' => '+15551111111',
            ]);

            $result = $provider->call('+15551234567', 'Test message');
            $this->assertTrue($result, "Status {$status} should be considered successful");
        }
    }

    public function test_voice_otp_handles_phone_number_formatting(): void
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
                'email' => "test+voice+{$phoneNumber}@example.com",
                'password' => bcrypt('password'),
                'phone_number' => $phoneNumber,
            ]);

            Notification::fake();

            $result = $this->twoFactorService->generateAndSendCode($user, 'voice');
            $this->assertTrue($result);

            // Verify notification was sent with properly formatted number
            Notification::assertSentTo($user, TwoFactorVoiceCode::class);
        }
    }

    public function test_voice_otp_includes_request_context(): void
    {
        // Simulate request context
        request()->merge([
            'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 15_0 like Mac OS X)',
        ]);

        Notification::fake();

        $this->twoFactorService->generateAndSendCode($this->user, 'voice');

        Notification::assertSentTo($this->user, TwoFactorVoiceCode::class, function ($notification) {
            $voiceData = $notification->toVoice($this->user);

            $this->assertArrayHasKey('options', $voiceData);
            $this->assertArrayHasKey('timestamp', $voiceData['options']);

            return true;
        });
    }

    public function test_voice_otp_retry_settings(): void
    {
        $user = $this->createMock(\WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable::class);
        $notification = new TwoFactorVoiceCode('123456', $user);

        $retryUntil = $notification->retryUntil();
        $backoff = $notification->backoff();

        $this->assertInstanceOf(\DateTime::class, $retryUntil);
        $this->assertEquals([15, 30], $backoff); // Shorter intervals for voice calls
    }
}