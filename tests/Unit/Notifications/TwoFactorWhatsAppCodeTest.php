<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Notifications;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Mockery;
use WebMonks\Laravel2FA\Tests\UnitTestCase;
use WebMonks\Laravel2FA\Channels\WhatsAppChannel;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Notifications\TwoFactorWhatsAppCode;

class TwoFactorWhatsAppCodeTest extends UnitTestCase
{
    protected function tearDown(): void
    {
parent::tearDown();
    }

    public function test_notification_uses_whatsapp_channel(): void
    {
        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $notification = new TwoFactorWhatsAppCode('123456', $user);
        $notifiable = Mockery::mock();

        $channels = $notification->via($notifiable);

        $this->assertEquals([WhatsAppChannel::class], $channels);
    }

    public function test_notification_returns_correct_whatsapp_data(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.message_template', Mockery::any())->andReturn(
            'Your {app_name} verification code is: *{code}*\n\nThis code expires in {expiry_minutes} minutes. Do not share this code with anyone.'
        );
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.whatsapp.expire_minutes', 10)->andReturn(5);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorWhatsAppCode('123456', $user);
        $whatsappData = $notification->toWhatsApp($notifiable);

        $this->assertEquals('+15551234567', $whatsappData['to']);
        $this->assertEquals('Your TestApp verification code is: *123456*\n\nThis code expires in 5 minutes. Do not share this code with anyone.', $whatsappData['message']);
        $this->assertArrayHasKey('options', $whatsappData);
        $this->assertEquals(1, $whatsappData['options']['user_id']);
        $this->assertArrayHasKey('notification_id', $whatsappData['options']);
        $this->assertArrayHasKey('timestamp', $whatsappData['options']);
    }

    public function test_notification_gets_phone_number_from_getTwoFactorPhoneNumber_method(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.whatsapp.expire_minutes', 10)->andReturn(10);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorWhatsAppCode('123456', $user);
        $whatsappData = $notification->toWhatsApp($notifiable);

        $this->assertEquals('+15551234567', $whatsappData['to']);
    }

    public function test_notification_gets_phone_number_from_phone_number_property(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.whatsapp.expire_minutes', 10)->andReturn(10);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = new \stdClass();
        $notifiable->phone_number = '+15551234567';

        $notification = new TwoFactorWhatsAppCode('123456', $user);
        $whatsappData = $notification->toWhatsApp($notifiable);

        $this->assertEquals('+15551234567', $whatsappData['to']);
    }

    public function test_notification_gets_phone_number_from_phone_property(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.whatsapp.expire_minutes', 10)->andReturn(10);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = new \stdClass();
        $notifiable->phone = '+15551234567';

        $notification = new TwoFactorWhatsAppCode('123456', $user);
        $whatsappData = $notification->toWhatsApp($notifiable);

        $this->assertEquals('+15551234567', $whatsappData['to']);
    }

    public function test_notification_throws_exception_when_no_phone_number_available(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.whatsapp.expire_minutes', 10)->andReturn(10);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = new \stdClass();
        // No phone number properties

        $notification = new TwoFactorWhatsAppCode('123456', $user);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No phone number available for WhatsApp notification');

        $notification->toWhatsApp($notifiable);
    }

    public function test_notification_builds_message_with_custom_template(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.message_template', Mockery::any())->andReturn(
            'Hello! Your {app_name} code: {code}. Valid for {expiry_minutes}min.'
        );
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('MyApp');
        Config::shouldReceive('get')->with('two-factor.whatsapp.expire_minutes', 10)->andReturn(15);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorWhatsAppCode('789012', $user);
        $whatsappData = $notification->toWhatsApp($notifiable);

        $this->assertEquals('Hello! Your MyApp code: 789012. Valid for 15min.', $whatsappData['message']);
    }

    public function test_notification_includes_webhook_url_in_options(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.whatsapp.expire_minutes', 10)->andReturn(10);
        Config::shouldReceive('get')->with('two-factor.whatsapp.webhook_url')->andReturn('https://example.com/webhook');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorWhatsAppCode('123456', $user);
        $whatsappData = $notification->toWhatsApp($notifiable);

        $this->assertEquals('https://example.com/webhook', $whatsappData['options']['status_callback']);
        $this->assertEquals('POST', $whatsappData['options']['status_callback_method']);
    }

    public function test_notification_does_not_include_webhook_when_not_configured(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.whatsapp.expire_minutes', 10)->andReturn(10);
        Config::shouldReceive('get')->with('two-factor.whatsapp.webhook_url')->andReturn(null);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorWhatsAppCode('123456', $user);
        $whatsappData = $notification->toWhatsApp($notifiable);

        $this->assertArrayNotHasKey('status_callback', $whatsappData['options']);
        $this->assertArrayNotHasKey('status_callback_method', $whatsappData['options']);
    }

    public function test_notification_accepts_custom_options_in_constructor(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.whatsapp.expire_minutes', 10)->andReturn(10);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $customOptions = [
            'priority' => 'high',
            'tracking_id' => 'custom-tracking-123',
        ];

        $notification = new TwoFactorWhatsAppCode('123456', $user, $customOptions);
        $whatsappData = $notification->toWhatsApp($notifiable);

        $this->assertEquals('high', $whatsappData['options']['priority']);
        $this->assertEquals('custom-tracking-123', $whatsappData['options']['tracking_id']);
    }

    public function test_notification_sets_queue_name_from_config(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.queue_name', 'default')->andReturn('whatsapp-notifications');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notification = new TwoFactorWhatsAppCode('123456', $user);

        $this->assertEquals('whatsapp-notifications', $notification->queue);
    }

    public function test_notification_uses_default_queue_when_not_configured(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.queue_name', 'default')->andReturn('default');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notification = new TwoFactorWhatsAppCode('123456', $user);

        $this->assertEquals('default', $notification->queue);
    }

    public function test_notification_should_send_returns_true_when_enabled_and_phone_available(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorWhatsAppCode('123456', $user);

        $this->assertTrue($notification->shouldSend($notifiable, 'whatsapp'));
    }

    public function test_notification_should_send_returns_false_when_disabled(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(false);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notifiable = Mockery::mock();

        $notification = new TwoFactorWhatsAppCode('123456', $user);

        $this->assertFalse($notification->shouldSend($notifiable, 'whatsapp'));
    }

    public function test_notification_should_send_returns_false_when_no_phone_number(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.enabled', false)->andReturn(true);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notifiable = new \stdClass(); // No phone number properties

        $notification = new TwoFactorWhatsAppCode('123456', $user);

        $this->assertFalse($notification->shouldSend($notifiable, 'whatsapp'));
    }

    public function test_notification_with_delay_returns_null_by_default(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.throttle_minutes', 1)->andReturn(0);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notifiable = Mockery::mock();

        $notification = new TwoFactorWhatsAppCode('123456', $user);

        $this->assertNull($notification->withDelay($notifiable));
    }

    public function test_notification_with_delay_returns_null_when_throttle_enabled(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.throttle_minutes', 1)->andReturn(2);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notifiable = Mockery::mock();

        $notification = new TwoFactorWhatsAppCode('123456', $user);

        // For now, this returns null as throttling logic would need to be implemented
        $this->assertNull($notification->withDelay($notifiable));
    }

    public function test_notification_logs_failure(): void
    {
        Log::shouldReceive('error')->once()->with('WhatsApp 2FA notification failed', Mockery::on(function ($data) {
            return $data['user_id'] === 1 &&
                   $data['code'] === '12****' &&
                   $data['error'] === 'Test error message';
        }));

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notification = new TwoFactorWhatsAppCode('123456', $user);

        $exception = new \Exception('Test error message');
        $notification->failed($exception);

        // Assert that the mock expectations were met
        $this->assertTrue(true);
    }

    public function test_notification_retry_until_returns_datetime(): void
    {
        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notification = new TwoFactorWhatsAppCode('123456', $user);

        $retryUntil = $notification->retryUntil();

        $this->assertInstanceOf(\DateTime::class, $retryUntil);
        $this->assertGreaterThan(now(), $retryUntil);
    }

    public function test_notification_backoff_returns_array(): void
    {
        $user = Mockery::mock(TwoFactorAuthenticatable::class);

        $notification = new TwoFactorWhatsAppCode('123456', $user);

        $backoff = $notification->backoff();

        $this->assertEquals([30, 60, 120], $backoff);
    }

    public function test_notification_generates_unique_notification_id(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.whatsapp.expire_minutes', 10)->andReturn(10);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification1 = new TwoFactorWhatsAppCode('123456', $user);
        $notification2 = new TwoFactorWhatsAppCode('123456', $user);

        $data1 = $notification1->toWhatsApp($notifiable);
        $data2 = $notification2->toWhatsApp($notifiable);

        $this->assertNotEquals($data1['options']['notification_id'], $data2['options']['notification_id']);
        $this->assertStringStartsWith('whatsapp_', $data1['options']['notification_id']);
        $this->assertStringStartsWith('whatsapp_', $data2['options']['notification_id']);
    }

    public function test_notification_includes_timestamp_in_iso_format(): void
    {
        Config::shouldReceive('get')->with('two-factor.whatsapp.message_template', Mockery::any())->andReturn('{code}');
        Config::shouldReceive('get')->with('app.name', 'Laravel')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.whatsapp.expire_minutes', 10)->andReturn(10);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorPhoneNumber')->andReturn('+15551234567');

        $notification = new TwoFactorWhatsAppCode('123456', $user);
        $whatsappData = $notification->toWhatsApp($notifiable);

        $timestamp = $whatsappData['options']['timestamp'];

        // Verify it's a valid ISO 8601 timestamp
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $timestamp);
    }

    public function test_notification_masks_code_in_failure_log(): void
    {
        Log::shouldReceive('error')->once()->with('WhatsApp 2FA notification failed', Mockery::on(function ($data) {
            return $data['code'] === '78****'; // First two digits + asterisks
        }));

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notification = new TwoFactorWhatsAppCode('789012', $user);

        $exception = new \Exception('Test error');
        $notification->failed($exception);

        // Assert that the mock expectations were met
        $this->assertTrue(true);
    }
}