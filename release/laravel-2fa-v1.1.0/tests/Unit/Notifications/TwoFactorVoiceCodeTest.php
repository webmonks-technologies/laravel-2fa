<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Notifications;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Mockery;
use WebMonks\Laravel2FA\Tests\UnitTestCase;
use WebMonks\Laravel2FA\Channels\VoiceChannel;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Notifications\TwoFactorVoiceCode;

class TwoFactorVoiceCodeTest extends UnitTestCase
{
    protected function tearDown(): void
    {
parent::tearDown();
    }

    public function test_notification_uses_voice_channel(): void
    {
        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $notification = new TwoFactorVoiceCode('123456', $user);
        $notifiable = Mockery::mock();

        $channels = $notification->via($notifiable);

        $this->assertEquals([VoiceChannel::class], $channels);
    }

    public function test_notification_returns_correct_voice_data(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn(
            'Hello, your {app_name} verification code is: {code}. I repeat, your verification code is: {code}. This code expires in {expiry_minutes} minutes.'
        );
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(5);
        Config::shouldReceive('get')->with('two-factor.voice.voice_settings', [])->andReturn([]);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorVoiceCode('123456', $user);
        $voiceData = $notification->toVoice($notifiable);

        $this->assertEquals('+15551234567', $voiceData['to']);
        $this->assertEquals('Hello, your TestApp verification code is: one two three four five six. I repeat, your verification code is: one two three four five six. This code expires in 5 minutes.', $voiceData['message']);
        $this->assertArrayHasKey('options', $voiceData);
        $this->assertEquals(1, $voiceData['options']['user_id']);
        $this->assertEquals(30, $voiceData['options']['timeout']);
        $this->assertEquals('DetectMessageEnd', $voiceData['options']['machine_detection']);
        $this->assertArrayHasKey('notification_id', $voiceData['options']);
        $this->assertArrayHasKey('timestamp', $voiceData['options']);
    }

    public function test_notification_gets_phone_number_from_getTwoFactorPhoneNumber_method(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(10);
        Config::shouldReceive('get')->with('two-factor.voice.voice_settings', [])->andReturn([]);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorVoiceCode('123456', $user);
        $voiceData = $notification->toVoice($notifiable);

        $this->assertEquals('+15551234567', $voiceData['to']);
    }

    public function test_notification_gets_phone_number_from_phone_number_property(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(10);
        Config::shouldReceive('get')->with('two-factor.voice.voice_settings', [])->andReturn([]);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = new \stdClass();
        $notifiable->phone_number = '+15551234567';

        $notification = new TwoFactorVoiceCode('123456', $user);
        $voiceData = $notification->toVoice($notifiable);

        $this->assertEquals('+15551234567', $voiceData['to']);
    }

    public function test_notification_gets_phone_number_from_phone_property(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(10);
        Config::shouldReceive('get')->with('two-factor.voice.voice_settings', [])->andReturn([]);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = new \stdClass();
        $notifiable->phone = '+15551234567';

        $notification = new TwoFactorVoiceCode('123456', $user);
        $voiceData = $notification->toVoice($notifiable);

        $this->assertEquals('+15551234567', $voiceData['to']);
    }

    public function test_notification_throws_exception_when_no_phone_number_available(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(10);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = new \stdClass();
        // No phone number properties

        $notification = new TwoFactorVoiceCode('123456', $user);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No phone number available for Voice notification');

        $notification->toVoice($notifiable);
    }

    public function test_notification_builds_message_with_custom_template(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn(
            'Hello! Your {app_name} code is {code}. Valid for {expiry_minutes} minutes.'
        );
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('MyApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(15);
        Config::shouldReceive('get')->with('two-factor.voice.voice_settings', [])->andReturn([]);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorVoiceCode('789012', $user);
        $voiceData = $notification->toVoice($notifiable);

        $this->assertEquals('Hello! Your MyApp code is seven eight nine zero one two. Valid for 15 minutes.', $voiceData['message']);
    }

    public function test_notification_spells_out_code_correctly(): void
    {
        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $notification = new TwoFactorVoiceCode('123456', $user);

        $reflection = new \ReflectionClass($notification);
        $method = $reflection->getMethod('spellOutCode');
        $method->setAccessible(true);

        $spokenCode = $method->invoke($notification, '123456');

        $this->assertEquals('one two three four five six', $spokenCode);
    }

    public function test_notification_converts_digits_to_words_correctly(): void
    {
        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $notification = new TwoFactorVoiceCode('123456', $user);

        $reflection = new \ReflectionClass($notification);
        $method = $reflection->getMethod('digitToWord');
        $method->setAccessible(true);

        $this->assertEquals('zero', $method->invoke($notification, '0'));
        $this->assertEquals('one', $method->invoke($notification, '1'));
        $this->assertEquals('two', $method->invoke($notification, '2'));
        $this->assertEquals('three', $method->invoke($notification, '3'));
        $this->assertEquals('four', $method->invoke($notification, '4'));
        $this->assertEquals('five', $method->invoke($notification, '5'));
        $this->assertEquals('six', $method->invoke($notification, '6'));
        $this->assertEquals('seven', $method->invoke($notification, '7'));
        $this->assertEquals('eight', $method->invoke($notification, '8'));
        $this->assertEquals('nine', $method->invoke($notification, '9'));
        $this->assertEquals('x', $method->invoke($notification, 'x')); // fallback
    }

    public function test_notification_includes_webhook_url_in_options(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(10);
        Config::shouldReceive('get')->with('two-factor.voice.voice_settings', [])->andReturn([]);
        Config::shouldReceive('get')->with('two-factor.voice.webhook_url')->andReturn('https://example.com/webhook');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorVoiceCode('123456', $user);
        $voiceData = $notification->toVoice($notifiable);

        $this->assertEquals('https://example.com/webhook', $voiceData['options']['status_callback']);
    }

    public function test_notification_does_not_include_webhook_when_not_configured(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(10);
        Config::shouldReceive('get')->with('two-factor.voice.voice_settings', [])->andReturn([]);
        Config::shouldReceive('get')->with('two-factor.voice.webhook_url')->andReturn(null);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorVoiceCode('123456', $user);
        $voiceData = $notification->toVoice($notifiable);

        $this->assertArrayNotHasKey('status_callback', $voiceData['options']);
    }

    public function test_notification_accepts_custom_options_in_constructor(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(10);
        Config::shouldReceive('get')->with('two-factor.voice.voice_settings', [])->andReturn([]);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $customOptions = [
            'language' => 'es-ES',
            'voice' => 'man',
            'timeout' => 60,
        ];

        $notification = new TwoFactorVoiceCode('123456', $user, $customOptions);
        $voiceData = $notification->toVoice($notifiable);

        $this->assertEquals('es-ES', $voiceData['options']['language']);
        $this->assertEquals('man', $voiceData['options']['voice']);
        $this->assertEquals(60, $voiceData['options']['timeout']);
    }

    public function test_notification_merges_voice_settings_from_config(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(10);
        Config::shouldReceive('get')->with('two-factor.voice.voice_settings', [])->andReturn([
            'language' => 'fr-FR',
            'voice' => 'woman',
            'repeat_count' => 2,
        ]);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorVoiceCode('123456', $user);
        $voiceData = $notification->toVoice($notifiable);

        $this->assertEquals('fr-FR', $voiceData['options']['language']);
        $this->assertEquals('woman', $voiceData['options']['voice']);
        $this->assertEquals(2, $voiceData['options']['repeat_count']);
    }

    public function test_notification_constructor_options_override_config(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(10);
        Config::shouldReceive('get')->with('two-factor.voice.voice_settings', [])->andReturn([
            'language' => 'fr-FR',
            'timeout' => 20,
        ]);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $customOptions = [
            'language' => 'es-ES', // Override config
            'voice' => 'man',      // New option
        ];

        $notification = new TwoFactorVoiceCode('123456', $user, $customOptions);
        $voiceData = $notification->toVoice($notifiable);

        $this->assertEquals('es-ES', $voiceData['options']['language']); // Overridden
        $this->assertEquals('man', $voiceData['options']['voice']);       // From constructor
        $this->assertEquals(20, $voiceData['options']['timeout']);        // From config (not overridden)
    }

    public function test_notification_sets_queue_name_from_config(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.queue_name', 'default')->andReturn('voice-notifications');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notification = new TwoFactorVoiceCode('123456', $user);

        $this->assertEquals('voice-notifications', $notification->queue);
    }

    public function test_notification_uses_default_queue_when_not_configured(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.queue_name', 'default')->andReturn('default');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notification = new TwoFactorVoiceCode('123456', $user);

        $this->assertEquals('default', $notification->queue);
    }

    public function test_notification_should_send_returns_true_when_enabled_and_phone_available(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorVoiceCode('123456', $user);

        $this->assertTrue($notification->shouldSend($notifiable, 'voice'));
    }

    public function test_notification_should_send_returns_false_when_disabled(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(false);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notifiable = Mockery::mock();

        $notification = new TwoFactorVoiceCode('123456', $user);

        $this->assertFalse($notification->shouldSend($notifiable, 'voice'));
    }

    public function test_notification_should_send_returns_false_when_no_phone_number(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notifiable = new \stdClass(); // No phone number properties

        $notification = new TwoFactorVoiceCode('123456', $user);

        $this->assertFalse($notification->shouldSend($notifiable, 'voice'));
    }

    public function test_notification_with_delay_returns_null_by_default(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.throttle_minutes', 2)->andReturn(0);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notifiable = Mockery::mock();

        $notification = new TwoFactorVoiceCode('123456', $user);

        $this->assertNull($notification->withDelay($notifiable));
    }

    public function test_notification_with_delay_returns_null_when_throttle_enabled(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.throttle_minutes', 2)->andReturn(3);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notifiable = Mockery::mock();

        $notification = new TwoFactorVoiceCode('123456', $user);

        // For now, this returns null as throttling logic would need to be implemented
        $this->assertNull($notification->withDelay($notifiable));
    }

    public function test_notification_logs_failure(): void
    {
        Log::shouldReceive('error')->once()->with('Voice 2FA notification failed', Mockery::on(function ($data) {
            return $data['user_id'] === 1 &&
                   $data['code'] === '12****' &&
                   $data['error'] === 'Test error message';
        }));

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notification = new TwoFactorVoiceCode('123456', $user);

        $exception = new \Exception('Test error message');
        $notification->failed($exception);

        // Assert that the mock expectations were met
        $this->assertTrue(true);
    }

    public function test_notification_retry_until_returns_datetime(): void
    {
        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notification = new TwoFactorVoiceCode('123456', $user);

        $retryUntil = $notification->retryUntil();

        $this->assertInstanceOf(\DateTime::class, $retryUntil);
        $this->assertGreaterThan(now(), $retryUntil);
    }

    public function test_notification_backoff_returns_shorter_intervals(): void
    {
        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notification = new TwoFactorVoiceCode('123456', $user);

        $backoff = $notification->backoff();

        $this->assertEquals([15, 30], $backoff);
    }

    public function test_notification_generates_unique_notification_id(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(10);
        Config::shouldReceive('get')->with('two-factor.voice.voice_settings', [])->andReturn([]);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification1 = new TwoFactorVoiceCode('123456', $user);
        $notification2 = new TwoFactorVoiceCode('123456', $user);

        $data1 = $notification1->toVoice($notifiable);
        $data2 = $notification2->toVoice($notifiable);

        $this->assertNotEquals($data1['options']['notification_id'], $data2['options']['notification_id']);
        $this->assertStringStartsWith('voice_', $data1['options']['notification_id']);
        $this->assertStringStartsWith('voice_', $data2['options']['notification_id']);
    }

    public function test_notification_includes_timestamp_in_iso_format(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(10);
        Config::shouldReceive('get')->with('two-factor.voice.voice_settings', [])->andReturn([]);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorVoiceCode('123456', $user);
        $voiceData = $notification->toVoice($notifiable);

        $timestamp = $voiceData['options']['timestamp'];

        // Verify it's a valid ISO 8601 timestamp
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $timestamp);
    }

    public function test_notification_masks_code_in_failure_log(): void
    {
        Log::shouldReceive('error')->once()->with('Voice 2FA notification failed', Mockery::on(function ($data) {
            return $data['code'] === '78****'; // First two digits + asterisks
        }));

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notification = new TwoFactorVoiceCode('789012', $user);

        $exception = new \Exception('Test error');
        $notification->failed($exception);
    }

    public function test_notification_handles_complex_code_spelling(): void
    {
        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $notification = new TwoFactorVoiceCode('987654', $user);

        $reflection = new \ReflectionClass($notification);
        $method = $reflection->getMethod('spellOutCode');
        $method->setAccessible(true);

        $spokenCode = $method->invoke($notification, '987654');

        $this->assertEquals('nine eight seven six five four', $spokenCode);
    }

    public function test_notification_sets_default_machine_detection(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(10);
        Config::shouldReceive('get')->with('two-factor.voice.voice_settings', [])->andReturn([]);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorVoiceCode('123456', $user);
        $voiceData = $notification->toVoice($notifiable);

        $this->assertEquals('DetectMessageEnd', $voiceData['options']['machine_detection']);
    }

    public function test_notification_allows_overriding_machine_detection(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.voice.expire_minutes', 10)->andReturn(10);
        Config::shouldReceive('get')->with('two-factor.voice.voice_settings', [])->andReturn([]);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $customOptions = [
            'machine_detection' => 'Enable',
        ];

        $notification = new TwoFactorVoiceCode('123456', $user, $customOptions);
        $voiceData = $notification->toVoice($notifiable);

        $this->assertEquals('Enable', $voiceData['options']['machine_detection']);
    }
}