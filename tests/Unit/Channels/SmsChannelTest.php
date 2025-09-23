<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Channels;

use Illuminate\Contracts\Container\Container;
use Illuminate\Notifications\Notification;
use Mockery;
use PHPUnit\Framework\TestCase;
use WebMonks\Laravel2FA\Channels\SmsChannel;
use WebMonks\Laravel2FA\Contracts\SmsProvider;
use WebMonks\Laravel2FA\Exceptions\SmsProviderException;

class SmsChannelTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_channel_sends_notification_successfully(): void
    {
        $smsProvider = Mockery::mock(SmsProvider::class);
        $smsProvider->shouldReceive('isValidPhoneNumber')
            ->with('+15551234567')
            ->andReturn(true);
        $smsProvider->shouldReceive('isConfigured')
            ->andReturn(true);
        $smsProvider->shouldReceive('send')
            ->with('+15551234567', 'Test message', ['option' => 'value'])
            ->andReturn(true);
        $smsProvider->shouldReceive('getName')
            ->andReturn('twilio');

        $config = Mockery::mock('Illuminate\Contracts\Config\Repository');
        $config->shouldReceive('get')
            ->with('two-factor.sms.throw_exceptions', false)
            ->andReturn(false);

        $container = Mockery::mock(Container::class);
        $container->shouldReceive('make')
            ->with(SmsProvider::class)
            ->andReturn($smsProvider);

        $channel = new SmsChannel($container, $config);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toSms')
            ->andReturn([
                'to' => '+15551234567',
                'message' => 'Test message',
                'options' => ['option' => 'value'],
            ]);

        $notifiable = new \stdClass();

        $result = $channel->send($notifiable, $notification);

        $this->assertTrue($result);
    }

    public function test_channel_returns_null_when_notification_has_no_tosms_method(): void
    {
        $smsProvider = Mockery::mock(SmsProvider::class);
        $config = Mockery::mock('Illuminate\Contracts\Config\Repository');
        $config->shouldReceive('get')
            ->with('two-factor.sms.throw_exceptions', false)
            ->andReturn(false);

        $container = Mockery::mock(Container::class);
        $container->shouldReceive('make')
            ->with(SmsProvider::class)
            ->andReturn($smsProvider);

        $channel = new SmsChannel($container, $config);

        $notification = Mockery::mock(Notification::class);
        // No toSms method defined

        $notifiable = new \stdClass();

        $result = $channel->send($notifiable, $notification);

        $this->assertNull($result);
    }

    public function test_channel_returns_false_for_invalid_sms_data(): void
    {
        $smsProvider = Mockery::mock(SmsProvider::class);
        $config = Mockery::mock('Illuminate\Contracts\Config\Repository');
        $config->shouldReceive('get')
            ->with('two-factor.sms.throw_exceptions', false)
            ->andReturn(false);

        $container = Mockery::mock(Container::class);
        $container->shouldReceive('make')
            ->with(SmsProvider::class)
            ->andReturn($smsProvider);

        $channel = new SmsChannel($container, $config);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toSms')
            ->andReturn(['invalid' => 'data']); // Missing 'to' and 'message'

        $notifiable = new \stdClass();

        $result = $channel->send($notifiable, $notification);

        $this->assertFalse($result);
    }

    public function test_channel_returns_false_for_invalid_phone_number(): void
    {
        $smsProvider = Mockery::mock(SmsProvider::class);
        $smsProvider->shouldReceive('isValidPhoneNumber')
            ->with('invalid-phone')
            ->andReturn(false);

        $config = Mockery::mock('Illuminate\Contracts\Config\Repository');
        $config->shouldReceive('get')
            ->with('two-factor.sms.throw_exceptions', false)
            ->andReturn(false);

        $container = Mockery::mock(Container::class);
        $container->shouldReceive('make')
            ->with(SmsProvider::class)
            ->andReturn($smsProvider);

        $channel = new SmsChannel($container, $config);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toSms')
            ->andReturn([
                'to' => 'invalid-phone',
                'message' => 'Test message',
            ]);

        $notifiable = new \stdClass();

        $result = $channel->send($notifiable, $notification);

        $this->assertFalse($result);
    }

    public function test_channel_returns_false_when_provider_not_configured(): void
    {
        $smsProvider = Mockery::mock(SmsProvider::class);
        $smsProvider->shouldReceive('isValidPhoneNumber')
            ->with('+15551234567')
            ->andReturn(true);
        $smsProvider->shouldReceive('isConfigured')
            ->andReturn(false);
        $smsProvider->shouldReceive('getName')
            ->andReturn('twilio');

        $config = Mockery::mock('Illuminate\Contracts\Config\Repository');
        $config->shouldReceive('get')
            ->with('two-factor.sms.throw_exceptions', false)
            ->andReturn(false);

        $container = Mockery::mock(Container::class);
        $container->shouldReceive('make')
            ->with(SmsProvider::class)
            ->andReturn($smsProvider);

        $channel = new SmsChannel($container, $config);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toSms')
            ->andReturn([
                'to' => '+15551234567',
                'message' => 'Test message',
            ]);

        $notifiable = new \stdClass();

        $result = $channel->send($notifiable, $notification);

        $this->assertFalse($result);
    }

    public function test_channel_handles_sms_provider_exception(): void
    {
        $smsProvider = Mockery::mock(SmsProvider::class);
        $smsProvider->shouldReceive('isValidPhoneNumber')
            ->with('+15551234567')
            ->andReturn(true);
        $smsProvider->shouldReceive('isConfigured')
            ->andReturn(true);
        $smsProvider->shouldReceive('send')
            ->andThrow(new SmsProviderException('API Error', 'twilio'));
        $smsProvider->shouldReceive('getName')
            ->andReturn('twilio');

        $config = Mockery::mock('Illuminate\Contracts\Config\Repository');
        $config->shouldReceive('get')
            ->with('two-factor.sms.throw_exceptions', false)
            ->andReturn(false);

        $container = Mockery::mock(Container::class);
        $container->shouldReceive('make')
            ->with(SmsProvider::class)
            ->andReturn($smsProvider);

        $channel = new SmsChannel($container, $config);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toSms')
            ->andReturn([
                'to' => '+15551234567',
                'message' => 'Test message',
            ]);

        $notifiable = new \stdClass();

        $result = $channel->send($notifiable, $notification);

        $this->assertFalse($result);
    }

    public function test_channel_throws_exception_when_configured(): void
    {
        $smsProvider = Mockery::mock(SmsProvider::class);
        $smsProvider->shouldReceive('isValidPhoneNumber')
            ->with('+15551234567')
            ->andReturn(true);
        $smsProvider->shouldReceive('isConfigured')
            ->andReturn(true);
        $smsProvider->shouldReceive('send')
            ->andThrow(new SmsProviderException('API Error', 'twilio'));
        $smsProvider->shouldReceive('getName')
            ->andReturn('twilio');

        $config = Mockery::mock('Illuminate\Contracts\Config\Repository');
        $config->shouldReceive('get')
            ->with('two-factor.sms.throw_exceptions', false)
            ->andReturn(true);

        $container = Mockery::mock(Container::class);
        $container->shouldReceive('make')
            ->with(SmsProvider::class)
            ->andReturn($smsProvider);

        $channel = new SmsChannel($container, $config);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toSms')
            ->andReturn([
                'to' => '+15551234567',
                'message' => 'Test message',
            ]);

        $notifiable = new \stdClass();

        $this->expectException(SmsProviderException::class);
        $this->expectExceptionMessage('API Error');

        $channel->send($notifiable, $notification);
    }

    public function test_channel_handles_generic_exception(): void
    {
        $smsProvider = Mockery::mock(SmsProvider::class);
        $smsProvider->shouldReceive('isValidPhoneNumber')
            ->with('+15551234567')
            ->andReturn(true);
        $smsProvider->shouldReceive('isConfigured')
            ->andReturn(true);
        $smsProvider->shouldReceive('send')
            ->andThrow(new \Exception('Generic error'));
        $smsProvider->shouldReceive('getName')
            ->andReturn('twilio');

        $config = Mockery::mock('Illuminate\Contracts\Config\Repository');
        $config->shouldReceive('get')
            ->with('two-factor.sms.throw_exceptions', false)
            ->andReturn(false);

        $container = Mockery::mock(Container::class);
        $container->shouldReceive('make')
            ->with(SmsProvider::class)
            ->andReturn($smsProvider);

        $channel = new SmsChannel($container, $config);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toSms')
            ->andReturn([
                'to' => '+15551234567',
                'message' => 'Test message',
            ]);

        $notifiable = new \stdClass();

        $result = $channel->send($notifiable, $notification);

        $this->assertFalse($result);
    }

    public function test_channel_returns_false_when_provider_send_fails(): void
    {
        $smsProvider = Mockery::mock(SmsProvider::class);
        $smsProvider->shouldReceive('isValidPhoneNumber')
            ->with('+15551234567')
            ->andReturn(true);
        $smsProvider->shouldReceive('isConfigured')
            ->andReturn(true);
        $smsProvider->shouldReceive('send')
            ->with('+15551234567', 'Test message', [])
            ->andReturn(false);
        $smsProvider->shouldReceive('getName')
            ->andReturn('twilio');

        $config = Mockery::mock('Illuminate\Contracts\Config\Repository');
        $config->shouldReceive('get')
            ->with('two-factor.sms.throw_exceptions', false)
            ->andReturn(false);

        $container = Mockery::mock(Container::class);
        $container->shouldReceive('make')
            ->with(SmsProvider::class)
            ->andReturn($smsProvider);

        $channel = new SmsChannel($container, $config);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toSms')
            ->andReturn([
                'to' => '+15551234567',
                'message' => 'Test message',
            ]);

        $notifiable = new \stdClass();

        $result = $channel->send($notifiable, $notification);

        $this->assertFalse($result);
    }

    public function test_channel_provides_provider_access(): void
    {
        $smsProvider = Mockery::mock(SmsProvider::class);
        $config = Mockery::mock('Illuminate\Contracts\Config\Repository');
        $config->shouldReceive('get')
            ->with('two-factor.sms.throw_exceptions', false)
            ->andReturn(false);

        $container = Mockery::mock(Container::class);
        $container->shouldReceive('make')
            ->with(SmsProvider::class)
            ->andReturn($smsProvider);

        $channel = new SmsChannel($container, $config);

        $this->assertSame($smsProvider, $channel->getProvider());
    }

    public function test_channel_handles_options_correctly(): void
    {
        $smsProvider = Mockery::mock(SmsProvider::class);
        $smsProvider->shouldReceive('isValidPhoneNumber')
            ->with('+15551234567')
            ->andReturn(true);
        $smsProvider->shouldReceive('isConfigured')
            ->andReturn(true);
        $smsProvider->shouldReceive('send')
            ->with('+15551234567', 'Test message', [])
            ->andReturn(true);
        $smsProvider->shouldReceive('getName')
            ->andReturn('twilio');

        $config = Mockery::mock('Illuminate\Contracts\Config\Repository');
        $config->shouldReceive('get')
            ->with('two-factor.sms.throw_exceptions', false)
            ->andReturn(false);

        $container = Mockery::mock(Container::class);
        $container->shouldReceive('make')
            ->with(SmsProvider::class)
            ->andReturn($smsProvider);

        $channel = new SmsChannel($container, $config);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toSms')
            ->andReturn([
                'to' => '+15551234567',
                'message' => 'Test message',
                // No options key
            ]);

        $notifiable = new \stdClass();

        $result = $channel->send($notifiable, $notification);

        $this->assertTrue($result);
    }
}