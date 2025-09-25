<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Notifications;

use Illuminate\Support\Facades\Config;
use Mockery;
use WebMonks\Laravel2FA\Tests\UnitTestCase;
use WebMonks\Laravel2FA\Channels\PushChannel;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Notifications\TwoFactorPushCode;

class TwoFactorPushCodeTest extends UnitTestCase
{
    protected function tearDown(): void
    {
parent::tearDown();
    }

    public function test_notification_uses_push_channel(): void
    {
        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $notification = new TwoFactorPushCode('123456', $user);
        $notifiable = Mockery::mock();

        $channels = $notification->via($notifiable);

        $this->assertEquals([PushChannel::class], $channels);
    }

    public function test_notification_returns_correct_push_data(): void
    {
        Config::shouldReceive('get')->with('two-factor.push.title')->andReturn(null);
        Config::shouldReceive('get')->with('two-factor.push.message_template')->andReturn(null);
        Config::shouldReceive('get')->with('app.name', 'Application')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.push.expire_minutes', 5)->andReturn(5);
        Config::shouldReceive('get')->with('two-factor.push.requires_biometric', false)->andReturn(false);
        Config::shouldReceive('get')->with('two-factor.push.approve_url', Mockery::any())->andReturn('https://app.com/approve');
        Config::shouldReceive('get')->with('two-factor.push.deny_url', Mockery::any())->andReturn('https://app.com/deny');
        Config::shouldReceive('get')->with('app.url')->andReturn('https://app.com');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorDeviceToken')->andReturn('device_token_12345');

        $notification = new TwoFactorPushCode('123456', $user);
        $pushData = $notification->toPush($notifiable);

        $this->assertEquals('device_token_12345', $pushData['device_token']);
        $this->assertEquals('Sign-in Request', $pushData['title']);
        $this->assertStringContainsString('TestApp', $pushData['body']);
        $this->assertArrayHasKey('data', $pushData);
        $this->assertArrayHasKey('options', $pushData);

        $this->assertEquals('two_factor_auth', $pushData['data']['type']);
        $this->assertEquals('approval_request', $pushData['data']['action']);
        $this->assertEquals('123456', $pushData['data']['code']);
        $this->assertEquals('1', $pushData['data']['authenticatable_id']);
    }

    public function test_notification_gets_device_token_from_getTwoFactorDeviceToken(): void
    {
        Config::shouldReceive('get')->with('two-factor.push.title')->andReturn(null);
        Config::shouldReceive('get')->with('two-factor.push.message_template')->andReturn(null);
        Config::shouldReceive('get')->with('app.name', 'Application')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.push.expire_minutes', 5)->andReturn(5);
        Config::shouldReceive('get')->with('two-factor.push.requires_biometric', false)->andReturn(false);
        Config::shouldReceive('get')->with('two-factor.push.approve_url', Mockery::any())->andReturn('https://app.com/approve');
        Config::shouldReceive('get')->with('two-factor.push.deny_url', Mockery::any())->andReturn('https://app.com/deny');
        Config::shouldReceive('get')->with('app.url')->andReturn('https://app.com');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorDeviceToken')->andReturn('token_from_method');

        $notification = new TwoFactorPushCode('123456', $user);
        $pushData = $notification->toPush($notifiable);

        $this->assertEquals('token_from_method', $pushData['device_token']);
    }

    public function test_notification_gets_device_token_from_property(): void
    {
        Config::shouldReceive('get')->with('two-factor.push.title')->andReturn(null);
        Config::shouldReceive('get')->with('two-factor.push.message_template')->andReturn(null);
        Config::shouldReceive('get')->with('app.name', 'Application')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.push.expire_minutes', 5)->andReturn(5);
        Config::shouldReceive('get')->with('two-factor.push.requires_biometric', false)->andReturn(false);
        Config::shouldReceive('get')->with('two-factor.push.approve_url', Mockery::any())->andReturn('https://app.com/approve');
        Config::shouldReceive('get')->with('two-factor.push.deny_url', Mockery::any())->andReturn('https://app.com/deny');
        Config::shouldReceive('get')->with('app.url')->andReturn('https://app.com');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = new \stdClass();
        $notifiable->device_token = 'token_from_property';

        $notification = new TwoFactorPushCode('123456', $user);
        $pushData = $notification->toPush($notifiable);

        $this->assertEquals('token_from_property', $pushData['device_token']);
    }

    public function test_notification_throws_exception_when_no_device_token(): void
    {
        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = new \stdClass(); // No device token

        $notification = new TwoFactorPushCode('123456', $user);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No device token found for notifiable entity');

        $notification->toPush($notifiable);
    }

    public function test_notification_uses_custom_title(): void
    {
        Config::shouldReceive('get')->with('two-factor.push.title')->andReturn(null);
        Config::shouldReceive('get')->with('two-factor.push.message_template')->andReturn(null);
        Config::shouldReceive('get')->with('app.name', 'Application')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.push.expire_minutes', 5)->andReturn(5);
        Config::shouldReceive('get')->with('two-factor.push.requires_biometric', false)->andReturn(false);
        Config::shouldReceive('get')->with('two-factor.push.approve_url', Mockery::any())->andReturn('https://app.com/approve');
        Config::shouldReceive('get')->with('two-factor.push.deny_url', Mockery::any())->andReturn('https://app.com/deny');
        Config::shouldReceive('get')->with('app.url')->andReturn('https://app.com');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorDeviceToken')->andReturn('device_token');

        $options = ['title' => 'Custom Auth Request'];
        $notification = new TwoFactorPushCode('123456', $user, $options);
        $pushData = $notification->toPush($notifiable);

        $this->assertEquals('Custom Auth Request', $pushData['title']);
    }

    public function test_notification_uses_custom_template(): void
    {
        Config::shouldReceive('get')->with('two-factor.push.title')->andReturn(null);
        Config::shouldReceive('get')->with('two-factor.push.message_template')->andReturn(null);
        Config::shouldReceive('get')->with('app.name', 'Application')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.push.expire_minutes', 5)->andReturn(5);
        Config::shouldReceive('get')->with('two-factor.push.requires_biometric', false)->andReturn(false);
        Config::shouldReceive('get')->with('two-factor.push.approve_url', Mockery::any())->andReturn('https://app.com/approve');
        Config::shouldReceive('get')->with('two-factor.push.deny_url', Mockery::any())->andReturn('https://app.com/deny');
        Config::shouldReceive('get')->with('app.url')->andReturn('https://app.com');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorDeviceToken')->andReturn('device_token');

        $options = ['template' => 'Login attempt for {app_name}. Code: {code}'];
        $notification = new TwoFactorPushCode('789012', $user, $options);
        $pushData = $notification->toPush($notifiable);

        $this->assertEquals('Login attempt for TestApp. Code: 789012', $pushData['body']);
    }

    public function test_notification_determines_platform_from_device_token(): void
    {
        Config::shouldReceive('get')->with('two-factor.push.title')->andReturn(null);
        Config::shouldReceive('get')->with('two-factor.push.message_template')->andReturn(null);
        Config::shouldReceive('get')->with('app.name', 'Application')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.push.expire_minutes', 5)->andReturn(5);
        Config::shouldReceive('get')->with('two-factor.push.requires_biometric', false)->andReturn(false);
        Config::shouldReceive('get')->with('two-factor.push.approve_url', Mockery::any())->andReturn('https://app.com/approve');
        Config::shouldReceive('get')->with('two-factor.push.deny_url', Mockery::any())->andReturn('https://app.com/deny');
        Config::shouldReceive('get')->with('app.url')->andReturn('https://app.com');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        // Test iOS token (64 hex characters)
        $notifiableIos = Mockery::mock();
        $notifiableIos->shouldReceive('getTwoFactorDeviceToken')->andReturn(str_repeat('A', 64));

        $notification = new TwoFactorPushCode('123456', $user);
        $pushData = $notification->toPush($notifiableIos);

        $this->assertEquals('ios', $pushData['options']['platform']);

        // Test Android token (longer)
        $notifiableAndroid = Mockery::mock();
        $notifiableAndroid->shouldReceive('getTwoFactorDeviceToken')->andReturn(str_repeat('B', 152));

        $pushData = $notification->toPush($notifiableAndroid);

        $this->assertEquals('android', $pushData['options']['platform']);
    }

    public function test_notification_includes_biometric_requirement(): void
    {
        Config::shouldReceive('get')->with('two-factor.push.title')->andReturn(null);
        Config::shouldReceive('get')->with('two-factor.push.message_template')->andReturn(null);
        Config::shouldReceive('get')->with('app.name', 'Application')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.push.expire_minutes', 5)->andReturn(5);
        Config::shouldReceive('get')->with('two-factor.push.requires_biometric', false)->andReturn(true);
        Config::shouldReceive('get')->with('two-factor.push.approve_url', Mockery::any())->andReturn('https://app.com/approve');
        Config::shouldReceive('get')->with('two-factor.push.deny_url', Mockery::any())->andReturn('https://app.com/deny');
        Config::shouldReceive('get')->with('app.url')->andReturn('https://app.com');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorDeviceToken')->andReturn('device_token');

        $notification = new TwoFactorPushCode('123456', $user);
        $pushData = $notification->toPush($notifiable);

        $this->assertTrue($pushData['data']['requires_biometric']);
        $this->assertTrue($pushData['options']['requires_biometric']);
    }

    public function test_notification_includes_ios_specific_options(): void
    {
        Config::shouldReceive('get')->with('two-factor.push.title')->andReturn(null);
        Config::shouldReceive('get')->with('two-factor.push.message_template')->andReturn(null);
        Config::shouldReceive('get')->with('app.name', 'Application')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.push.expire_minutes', 5)->andReturn(5);
        Config::shouldReceive('get')->with('two-factor.push.requires_biometric', false)->andReturn(false);
        Config::shouldReceive('get')->with('two-factor.push.approve_url', Mockery::any())->andReturn('https://app.com/approve');
        Config::shouldReceive('get')->with('two-factor.push.deny_url', Mockery::any())->andReturn('https://app.com/deny');
        Config::shouldReceive('get')->with('app.url')->andReturn('https://app.com');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        // iOS token (64 hex characters)
        $notifiable->shouldReceive('getTwoFactorDeviceToken')->andReturn(str_repeat('A', 64));

        $notification = new TwoFactorPushCode('123456', $user);
        $pushData = $notification->toPush($notifiable);

        $this->assertEquals('default', $pushData['options']['sound']);
        $this->assertEquals(1, $pushData['options']['badge']);
        $this->assertTrue($pushData['options']['mutable_content']);
        $this->assertEquals('time-sensitive', $pushData['options']['interruption_level']);
        $this->assertEquals('alert', $pushData['options']['push_type']);
    }

    public function test_notification_includes_android_specific_options(): void
    {
        Config::shouldReceive('get')->with('two-factor.push.title')->andReturn(null);
        Config::shouldReceive('get')->with('two-factor.push.message_template')->andReturn(null);
        Config::shouldReceive('get')->with('app.name', 'Application')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.push.expire_minutes', 5)->andReturn(5);
        Config::shouldReceive('get')->with('two-factor.push.requires_biometric', false)->andReturn(false);
        Config::shouldReceive('get')->with('two-factor.push.approve_url', Mockery::any())->andReturn('https://app.com/approve');
        Config::shouldReceive('get')->with('two-factor.push.deny_url', Mockery::any())->andReturn('https://app.com/deny');
        Config::shouldReceive('get')->with('app.url')->andReturn('https://app.com');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        // Android token (long)
        $notifiable->shouldReceive('getTwoFactorDeviceToken')->andReturn(str_repeat('B', 152));

        $notification = new TwoFactorPushCode('123456', $user);
        $pushData = $notification->toPush($notifiable);

        $this->assertEquals('default', $pushData['options']['sound']);
        $this->assertEquals('high', $pushData['options']['priority']);
        $this->assertEquals(300, $pushData['options']['ttl']); // 5 minutes * 60
        $this->assertEquals('two_factor_auth', $pushData['options']['collapse_key']);
    }

    public function test_notification_generates_request_id(): void
    {
        Config::shouldReceive('get')->with('two-factor.push.title')->andReturn(null);
        Config::shouldReceive('get')->with('two-factor.push.message_template')->andReturn(null);
        Config::shouldReceive('get')->with('app.name', 'Application')->andReturn('TestApp');
        Config::shouldReceive('get')->with('two-factor.push.expire_minutes', 5)->andReturn(5);
        Config::shouldReceive('get')->with('two-factor.push.requires_biometric', false)->andReturn(false);
        Config::shouldReceive('get')->with('two-factor.push.approve_url', Mockery::any())->andReturn('https://app.com/approve');
        Config::shouldReceive('get')->with('two-factor.push.deny_url', Mockery::any())->andReturn('https://app.com/deny');
        Config::shouldReceive('get')->with('app.url')->andReturn('https://app.com');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorDeviceToken')->andReturn('device_token');

        $notification = new TwoFactorPushCode('123456', $user);
        $pushData = $notification->toPush($notifiable);

        $this->assertStringStartsWith('tfa_', $pushData['data']['request_id']);
        $this->assertNotEmpty($pushData['data']['request_id']);
    }

    public function test_notification_masks_device_token(): void
    {
        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorDeviceToken')->andReturn('device_token_123456789');

        $notification = new TwoFactorPushCode('123456', $user);

        $reflection = new \ReflectionClass($notification);
        $method = $reflection->getMethod('maskDeviceToken');
        $method->setAccessible(true);

        $masked = $method->invoke($notification, 'device_token_123456789');

        $this->assertEquals('devic' . str_repeat('*', 10) . '56789', $masked);
    }

    public function test_notification_parses_user_agent(): void
    {
        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $notification = new TwoFactorPushCode('123456', $user);

        $reflection = new \ReflectionClass($notification);
        $method = $reflection->getMethod('parseUserAgent');
        $method->setAccessible(true);

        $this->assertEquals('iPhone', $method->invoke($notification, 'Mozilla/5.0 (iPhone; CPU iPhone OS 15_0 like Mac OS X)'));
        $this->assertEquals('iPad', $method->invoke($notification, 'Mozilla/5.0 (iPad; CPU OS 15_0 like Mac OS X)'));
        $this->assertEquals('Android Device', $method->invoke($notification, 'Mozilla/5.0 (Linux; Android 11)'));
        $this->assertEquals('Windows Device', $method->invoke($notification, 'Mozilla/5.0 (Windows NT 10.0)'));
        $this->assertEquals('Mac', $method->invoke($notification, 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15)'));
        $this->assertEquals('Unknown Device', $method->invoke($notification, 'Unknown User Agent'));
    }

    public function test_notification_database_type(): void
    {
        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $notification = new TwoFactorPushCode('123456', $user);

        $this->assertEquals('two-factor-push', $notification->databaseType());
    }

    public function test_notification_to_database(): void
    {
        Config::shouldReceive('get')->with('two-factor.push.expire_minutes', 5)->andReturn(10);

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorDeviceToken')->andReturn(str_repeat('A', 64)); // iOS token

        $notification = new TwoFactorPushCode('123456', $user);
        $databaseData = $notification->toDatabase($notifiable);

        $this->assertEquals('two_factor_push_code', $databaseData['type']);
        $this->assertEquals(1, $databaseData['authenticatable_id']);
        $this->assertEquals('AAAAA' . str_repeat('*', 54) . 'AAAAA', $databaseData['device_token']);
        $this->assertEquals('ios', $databaseData['platform']);
        $this->assertArrayHasKey('sent_at', $databaseData);
        $this->assertArrayHasKey('expires_at', $databaseData);
        $this->assertArrayHasKey('request_id', $databaseData);
    }

    public function test_notification_to_array(): void
    {
        Config::shouldReceive('get')->with('two-factor.push.title')->andReturn(null);
        Config::shouldReceive('get')->with('two-factor.push.message_template')->andReturn(null);
        Config::shouldReceive('get')->with('app.name', 'Application')->andReturn('TestApp');

        $user = Mockery::mock(TwoFactorAuthenticatable::class);
        $user->shouldReceive('getTwoFactorAuthenticatableId')->andReturn(1);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getTwoFactorDeviceToken')->andReturn('device_token_12345');

        $notification = new TwoFactorPushCode('123456', $user);
        $arrayData = $notification->toArray($notifiable);

        $this->assertEquals('two_factor_push_code', $arrayData['type']);
        $this->assertEquals(1, $arrayData['authenticatable_id']);
        $this->assertEquals('devic' . str_repeat('*', 7) . '12345', $arrayData['device_token']);
        $this->assertEquals('Sign-in Request', $arrayData['title']);
        $this->assertArrayHasKey('body_length', $arrayData);
        $this->assertArrayHasKey('sent_at', $arrayData);
    }
}