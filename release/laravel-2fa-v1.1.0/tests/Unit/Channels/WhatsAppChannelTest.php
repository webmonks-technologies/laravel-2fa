<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Mockery;
use WebMonks\Laravel2FA\Tests\UnitTestCase;
use WebMonks\Laravel2FA\Channels\WhatsAppChannel;
use WebMonks\Laravel2FA\Contracts\WhatsAppProvider;
use WebMonks\Laravel2FA\Exceptions\WhatsAppProviderException;

class WhatsAppChannelTest extends UnitTestCase
{
    protected WhatsAppProvider $mockProvider;
    protected WhatsAppChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mockProvider = Mockery::mock(WhatsAppProvider::class);
        $this->channel = new WhatsAppChannel($this->mockProvider);
    }

    protected function tearDown(): void
    {
parent::tearDown();
    }

    public function test_sends_notification_successfully(): void
    {
        // Mock configuration
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.whatsapp.throw_exceptions', false)->andReturn(false);

        // Mock provider
        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('send')
            ->with('+15551234567', 'Your verification code is: 123456', [])
            ->once()
            ->andReturn(true);

        // Mock notification
        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Your verification code is: 123456',
            'options' => [],
        ]);

        // Mock notifiable
        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        // Mock Log
        Log::shouldReceive('info')->twice();

        $this->channel->send($notifiable, $notification);
    }

    public function test_throws_exception_when_notification_missing_to_whatsapp_method(): void
    {
        $notification = Mockery::mock(Notification::class);
        $notifiable = Mockery::mock();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Notification must implement toWhatsApp method');

        $this->channel->send($notifiable, $notification);
    }

    public function test_skips_notification_when_whatsapp_disabled(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(false);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->never();

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('warning')->once()->with('WhatsApp channel disabled, skipping notification', Mockery::any());

        $this->channel->send($notifiable, $notification);
    }

    public function test_handles_provider_not_configured(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.whatsapp.throw_exceptions', false)->andReturn(false);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(false);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('getRequiredConfig')->once()->andReturn(['access_token', 'phone_number_id']);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
        ]);

        $notifiable = Mockery::mock();

        Log::shouldReceive('error')->once()->with('WhatsApp provider not configured', Mockery::any());

        $this->channel->send($notifiable, $notification);
    }

    public function test_throws_exception_when_provider_not_configured_and_exceptions_enabled(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.whatsapp.throw_exceptions', false)->andReturn(true);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(false);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('getRequiredConfig')->once()->andReturn(['access_token', 'phone_number_id']);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
        ]);

        $notifiable = Mockery::mock();

        Log::shouldReceive('error')->once()->with('WhatsApp provider not configured', Mockery::any());

        $this->expectException(WhatsAppProviderException::class);
        $this->expectExceptionMessage('missing required configuration');

        $this->channel->send($notifiable, $notification);
    }

    public function test_throws_exception_when_notification_missing_to_field(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
            'message' => 'Test message',
            // Missing 'to' field
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('WhatsApp notification must specify "to" phone number');

        $this->channel->send($notifiable, $notification);
    }

    public function test_throws_exception_when_notification_missing_message_field(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
            'to' => '+15551234567',
            // Missing or empty 'message' field
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('WhatsApp notification must specify "message" content');

        $this->channel->send($notifiable, $notification);
    }

    public function test_throws_exception_when_notification_has_empty_message(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
            'to' => '+15551234567',
            'message' => '', // Empty message
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('WhatsApp notification must specify "message" content');

        $this->channel->send($notifiable, $notification);
    }

    public function test_handles_provider_send_failure(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.whatsapp.throw_exceptions', false)->andReturn(false);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('send')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andReturn(false);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once();
        Log::shouldReceive('error')->once()->with('WhatsApp notification failed to send', Mockery::any());

        $this->channel->send($notifiable, $notification);
    }

    public function test_throws_exception_when_provider_send_fails_and_exceptions_enabled(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.whatsapp.throw_exceptions', false)->andReturn(true);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('send')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andReturn(false);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once();
        Log::shouldReceive('error')->once()->with('WhatsApp notification failed to send', Mockery::any());

        $this->expectException(WhatsAppProviderException::class);
        $this->expectExceptionMessage('Failed to send WhatsApp notification');

        $this->channel->send($notifiable, $notification);
    }

    public function test_handles_whatsapp_provider_exception(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.whatsapp.throw_exceptions', false)->andReturn(false);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('send')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andThrow(new WhatsAppProviderException('API error', 'test_provider', ['error_code' => 400]));

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once();
        Log::shouldReceive('error')->once()->with('WhatsApp provider error', Mockery::any());

        $this->channel->send($notifiable, $notification);
    }

    public function test_rethrows_whatsapp_provider_exception_when_exceptions_enabled(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.whatsapp.throw_exceptions', false)->andReturn(true);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('send')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andThrow(new WhatsAppProviderException('API error', 'test_provider', ['error_code' => 400]));

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once();
        Log::shouldReceive('error')->once()->with('WhatsApp provider error', Mockery::any());

        $this->expectException(WhatsAppProviderException::class);
        $this->expectExceptionMessage('API error');

        $this->channel->send($notifiable, $notification);
    }

    public function test_handles_unexpected_exception(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.whatsapp.throw_exceptions', false)->andReturn(false);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('send')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andThrow(new \RuntimeException('Unexpected error'));

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once();
        Log::shouldReceive('error')->once()->with('Unexpected WhatsApp notification error', Mockery::any());

        $this->channel->send($notifiable, $notification);
    }

    public function test_wraps_and_throws_unexpected_exception_when_exceptions_enabled(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.whatsapp.throw_exceptions', false)->andReturn(true);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('send')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andThrow(new \RuntimeException('Unexpected error'));

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once();
        Log::shouldReceive('error')->once()->with('Unexpected WhatsApp notification error', Mockery::any());

        $this->expectException(WhatsAppProviderException::class);
        $this->expectExceptionMessage('Unexpected error sending WhatsApp notification: Unexpected error');

        $this->channel->send($notifiable, $notification);
    }

    public function test_masks_phone_number_in_logs(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.whatsapp.throw_exceptions', false)->andReturn(false);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('send')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andReturn(true);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once()->with('Sending WhatsApp notification', Mockery::on(function ($data) {
            return $data['to'] === '+15****567'; // Masked phone number
        }));

        Log::shouldReceive('info')->once()->with('WhatsApp notification sent successfully', Mockery::on(function ($data) {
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

    public function test_sends_notification_with_options(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.whatsapp.throw_exceptions', false)->andReturn(false);

        $options = [
            'status_callback' => 'https://example.com/webhook',
            'notification_id' => 'test-notification-id',
        ];

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('send')
            ->with('+15551234567', 'Test message', $options)
            ->once()
            ->andReturn(true);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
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
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.whatsapp.throw_exceptions', false)->andReturn(false);

        $this->mockProvider->shouldReceive('isConfigured')->once()->andReturn(true);
        $this->mockProvider->shouldReceive('getName')->andReturn('test_provider');
        $this->mockProvider->shouldReceive('send')
            ->with('+15551234567', 'Test message', [])
            ->once()
            ->andReturn(true);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toWhatsApp')->once()->andReturn([
            'to' => '+15551234567',
            'message' => 'Test message',
            'options' => [],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getKey')->andReturn(1);

        Log::shouldReceive('info')->once()->with('Sending WhatsApp notification', Mockery::on(function ($data) {
            return $data['provider'] === 'test_provider' &&
                   $data['message_length'] === 12 &&
                   $data['notifiable_id'] === 1 &&
                   $data['to'] === 'Tes****age';
        }));

        Log::shouldReceive('info')->once()->with('WhatsApp notification sent successfully', Mockery::any());

        $this->channel->send($notifiable, $notification);
    }
}