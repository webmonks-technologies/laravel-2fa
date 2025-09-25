<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Mockery;
use WebMonks\Laravel2FA\Tests\UnitTestCase;
use WebMonks\Laravel2FA\Channels\VoiceChannel;
use WebMonks\Laravel2FA\Contracts\VoiceProvider;
use WebMonks\Laravel2FA\Exceptions\VoiceProviderException;

class VoiceChannelTest extends UnitTestCase
{
    protected VoiceProvider $mockProvider;
    protected VoiceChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mockProvider = Mockery::mock(VoiceProvider::class);
        $this->channel = new VoiceChannel($this->mockProvider);
    }

    protected function tearDown(): void
    {
parent::tearDown();
    }

    public function test_sends_notification_successfully(): void
    {
        // Mock configuration
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.voice.throw_exceptions', false)->andReturn(false);

        // Mock provider
        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('call')
            ->with('+15551234567', 'Your verification code is: one two three four five six', [])
            ->once()
            ->andReturn(true);

        // Mock notification
        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Your verification code is: one two three four five six',
            'options' => [],
        ]);

        // Mock notifiable
        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        // Mock Log
        Log::shouldReceive('info')->twice();

        $this->channel->send($notifiable, $notification);
    }

    public function test_throws_exception_when_notification_missing_to_voice_method(): void
    {
        $notification = Mockery::mock(Notification::class);
        $notifiable = Mockery::mock();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Notification must implement toVoice method');

        $this->channel->send($notifiable, $notification);
    }

    public function test_skips_notification_when_voice_disabled(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(false);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->never();

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('warning')->once()->with('Voice channel disabled, skipping notification', Mockery::any());

        $this->channel->send($notifiable, $notification);
    }

    public function test_handles_provider_not_configured(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.voice.throw_exceptions', false)->andReturn(false);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(false);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('getRequiredConfig')->once()->andReturn(['sid', 'token', 'from']);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
        ]);

        $notifiable = Mockery::mock();

        Log::shouldReceive('error')->once()->with('Voice provider not configured', Mockery::any());

        $this->channel->send($notifiable, $notification);
    }

    public function test_throws_exception_when_provider_not_configured_and_exceptions_enabled(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.voice.throw_exceptions', false)->andReturn(true);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(false);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('getRequiredConfig')->once()->andReturn(['sid', 'token', 'from']);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
        ]);

        $notifiable = Mockery::mock();

        Log::shouldReceive('error')->once()->with('Voice provider not configured', Mockery::any());

        $this->expectException(VoiceProviderException::class);
        $this->expectExceptionMessage('missing required configuration');

        $this->channel->send($notifiable, $notification);
    }

    public function test_throws_exception_when_notification_missing_to_field(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'message' => 'Test message',
            // Missing 'to' field
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Voice notification must specify "to" phone number');

        $this->channel->send($notifiable, $notification);
    }

    public function test_throws_exception_when_notification_missing_message_field(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            // Missing or empty 'message' field
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Voice notification must specify "message" content');

        $this->channel->send($notifiable, $notification);
    }

    public function test_throws_exception_when_notification_has_empty_message(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            'message' => '', // Empty message
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Voice notification must specify "message" content');

        $this->channel->send($notifiable, $notification);
    }

    public function test_handles_provider_call_failure(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.voice.throw_exceptions', false)->andReturn(false);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('call')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andReturn(false);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once();
        Log::shouldReceive('error')->once()->with('Voice notification call failed to initiate', Mockery::any());

        $this->channel->send($notifiable, $notification);
    }

    public function test_throws_exception_when_provider_call_fails_and_exceptions_enabled(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.voice.throw_exceptions', false)->andReturn(true);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('call')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andReturn(false);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once();
        Log::shouldReceive('error')->once()->with('Voice notification call failed to initiate', Mockery::any());

        $this->expectException(VoiceProviderException::class);
        $this->expectExceptionMessage('Failed to initiate voice call notification');

        $this->channel->send($notifiable, $notification);
    }

    public function test_handles_voice_provider_exception(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.voice.throw_exceptions', false)->andReturn(false);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('call')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andThrow(new VoiceProviderException('API error', 'test_provider', ['error_code' => 400]));

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once();
        Log::shouldReceive('error')->once()->with('Voice provider error', Mockery::any());

        $this->channel->send($notifiable, $notification);
    }

    public function test_rethrows_voice_provider_exception_when_exceptions_enabled(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.voice.throw_exceptions', false)->andReturn(true);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('call')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andThrow(new VoiceProviderException('API error', 'test_provider', ['error_code' => 400]));

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once();
        Log::shouldReceive('error')->once()->with('Voice provider error', Mockery::any());

        $this->expectException(VoiceProviderException::class);
        $this->expectExceptionMessage('API error');

        $this->channel->send($notifiable, $notification);
    }

    public function test_handles_unexpected_exception(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.voice.throw_exceptions', false)->andReturn(false);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('call')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andThrow(new \RuntimeException('Unexpected error'));

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once();
        Log::shouldReceive('error')->once()->with('Unexpected voice notification error', Mockery::any());

        $this->channel->send($notifiable, $notification);
    }

    public function test_wraps_and_throws_unexpected_exception_when_exceptions_enabled(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.voice.throw_exceptions', false)->andReturn(true);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('call')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andThrow(new \RuntimeException('Unexpected error'));

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once();
        Log::shouldReceive('error')->once()->with('Unexpected voice notification error', Mockery::any());

        $this->expectException(VoiceProviderException::class);
        $this->expectExceptionMessage('Unexpected error making voice call notification: Unexpected error');

        $this->channel->send($notifiable, $notification);
    }

    public function test_masks_phone_number_in_logs(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.voice.throw_exceptions', false)->andReturn(false);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('call')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andReturn(true);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once()->with('Making voice call notification', Mockery::on(function ($data) {
            return $data['to'] === '+15****567'; // Masked phone number
        }));

        Log::shouldReceive('info')->once()->with('Voice notification call initiated successfully', Mockery::on(function ($data) {
            return $data['to'] === '+15****567'; // Masked phone number
        }));

        $this->channel->send($notifiable, $notification);
    }

    public function test_masks_short_phone_numbers_completely(): void
    {
        $reflection = new \ReflectionClass($this->channel);
        $method = $reflection->getMethod('maskPhoneNumber');
        $method->setAccessible(true);

        $this->assertEquals('****', $method->invoke($this->channel, '1234'));
        $this->assertEquals('***', $method->invoke($this->channel, '123'));
        $this->assertEquals('*', $method->invoke($this->channel, '1'));
    }

    public function test_sanitizes_options_for_logging(): void
    {
        $reflection = new \ReflectionClass($this->channel);
        $method = $reflection->getMethod('sanitizeOptionsForLogging');
        $method->setAccessible(true);

        $options = [
            'language' => 'en-US',
            'voice' => 'woman',
            'status_callback' => 'https://example.com/webhook',
            'api_key' => 'secret-api-key',
            'token' => 'secret-token',
            'timeout' => 30,
        ];

        $sanitized = $method->invoke($this->channel, $options);

        $this->assertEquals('en-US', $sanitized['language']);
        $this->assertEquals('woman', $sanitized['voice']);
        $this->assertEquals('***REDACTED***', $sanitized['status_callback']);
        $this->assertEquals('***REDACTED***', $sanitized['api_key']);
        $this->assertEquals('***REDACTED***', $sanitized['token']);
        $this->assertEquals(30, $sanitized['timeout']);
    }

    public function test_sends_notification_with_options(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.voice.throw_exceptions', false)->andReturn(false);

        $options = [
            'language' => 'es-ES',
            'voice' => 'man',
            'timeout' => 45,
            'machine_detection' => 'Enable',
        ];

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('call')
            ->with('+15551234567', 'Test message', $options)
            ->once()
            ->andReturn(true);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => $options,
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->twice();

        $this->channel->send($notifiable, $notification);
    }

    public function test_logs_message_length_and_provider_info(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.voice.throw_exceptions', false)->andReturn(false);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('call')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andReturn(true);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once()->with('Making voice call notification', Mockery::on(function ($data) {
            return $data['provider'] === 'test_provider' &&
                   $data['message_length'] === 12 &&
                   $data['notifiable_id'] === 1 &&
                   $data['to'] === 'Tes****age';
        }));

        Log::shouldReceive('info')->once()->with('Voice notification call initiated successfully', Mockery::any());

        $this->channel->send($notifiable, $notification);
    }

    public function test_can_get_voice_provider(): void
    {
        $provider = $this->channel->getVoiceProvider();

        $this->assertSame($this->mockProvider, $provider);
    }

    public function test_can_set_voice_provider(): void
    {
        $newProvider = Mockery::mock(VoiceProvider::class);

        $this->channel->setVoiceProvider($newProvider);

        $this->assertSame($newProvider, $this->channel->getVoiceProvider());
    }

    public function test_sanitizes_sensitive_webhook_urls(): void
    {
        $reflection = new \ReflectionClass($this->channel);
        $method = $reflection->getMethod('sanitizeOptionsForLogging');
        $method->setAccessible(true);

        $options = [
            'webhook_url' => 'https://secret-webhook.com/callback',
            'access_token' => 'secret-access-token',
            'auth_token' => 'secret-auth-token',
            'password' => 'secret-password',
            'secret' => 'secret-value',
            'safe_option' => 'this-is-ok',
        ];

        $sanitized = $method->invoke($this->channel, $options);

        $this->assertEquals('***REDACTED***', $sanitized['webhook_url']);
        $this->assertEquals('***REDACTED***', $sanitized['access_token']);
        $this->assertEquals('***REDACTED***', $sanitized['auth_token']);
        $this->assertEquals('***REDACTED***', $sanitized['password']);
        $this->assertEquals('***REDACTED***', $sanitized['secret']);
        $this->assertEquals('this-is-ok', $sanitized['safe_option']);
    }

    public function test_logs_sanitized_options(): void
    {
        Config::shouldReceive('get')->with('two-factor.voice.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.voice.throw_exceptions', false)->andReturn(false);

        $options = [
            'language' => 'en-US',
            'status_callback' => 'https://secret.com/webhook',
            'api_key' => 'secret-key',
        ];

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('call')
            ->with('+15551234567', 'Test message', $options)
            ->once()
            ->andReturn(true);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toVoice')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => $options,
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once()->with('Making voice call notification', Mockery::on(function ($data) {
            return $data['options']['language'] === 'en-US' &&
                   $data['options']['status_callback'] === '***REDACTED***' &&
                   $data['options']['api_key'] === '***REDACTED***';
        }));

        Log::shouldReceive('info')->once()->with('Voice notification call initiated successfully', Mockery::any());

        $this->channel->send($notifiable, $notification);
    }
}