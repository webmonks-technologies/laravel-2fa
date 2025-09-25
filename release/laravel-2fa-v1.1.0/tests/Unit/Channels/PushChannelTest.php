<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Mockery;
use WebMonks\Laravel2FA\Tests\UnitTestCase;
use WebMonks\Laravel2FA\Channels\PushChannel;
use WebMonks\Laravel2FA\Managers\PushProviderManager;

class PushChannelTest extends UnitTestCase
{
    protected PushProviderManager $mockManager;
    protected PushChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mockManager = Mockery::mock(PushProviderManager::class);
        $this->channel = new PushChannel($this->mockManager);
    }

    protected function tearDown(): void
    {
parent::tearDown();
    }

    public function test_sends_notification_successfully(): void
    {
        // Mock notification
        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->once()->andReturn([
            'title' => '2FA Request',
            'body' => 'Approve your login attempt',
            'data' => ['code' => '123456', 'action' => 'approve'],
            'options' => ['priority' => 'high'],
        ]);

        // Mock notifiable
        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getPushDeviceToken')->andReturn('test_device_token_12345');

        // Mock manager
        $this->mockManager->shouldReceive('sendWithFallback')
            ->with('test_device_token_12345', '2FA Request', 'Approve your login attempt',
                   ['code' => '123456', 'action' => 'approve'], ['priority' => 'high'])
            ->once()
            ->andReturn(true);

        // Mock Log
        Log::shouldReceive('info')->once();

        $result = $this->channel->send($notifiable, $notification);

        $this->assertTrue($result);
    }

    public function test_handles_notification_without_toPush_method(): void
    {
        $notification = Mockery::mock(Notification::class);
        $notifiable = Mockery::mock();

        Log::shouldReceive('warning')->once()->with('Notification does not support push delivery', Mockery::any());

        $result = $this->channel->send($notifiable, $notification);

        $this->assertFalse($result);
    }

    public function test_handles_empty_push_data(): void
    {
        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->once()->andReturn([]);

        $notifiable = Mockery::mock();

        Log::shouldReceive('warning')->once()->with('Notification returned empty push data', Mockery::any());

        $result = $this->channel->send($notifiable, $notification);

        $this->assertFalse($result);
    }

    public function test_handles_missing_device_token(): void
    {
        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->once()->andReturn([
            'title' => '2FA Request',
            'body' => 'Approve your login',
        ]);

        $notifiable = new \stdClass(); // No device token methods/properties

        Log::shouldReceive('warning')->once()->with('No device token found for notifiable', Mockery::any());

        $result = $this->channel->send($notifiable, $notification);

        $this->assertFalse($result);
    }

    public function test_gets_device_token_from_getPushDeviceToken_method(): void
    {
        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->once()->andReturn([
            'title' => '2FA Request',
            'body' => 'Approve your login',
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getPushDeviceToken')->andReturn('device_token_from_method');

        $this->mockManager->shouldReceive('sendWithFallback')
            ->with('device_token_from_method', Mockery::any(), Mockery::any(), Mockery::any(), Mockery::any())
            ->once()
            ->andReturn(true);

        Log::shouldReceive('info')->once();

        $result = $this->channel->send($notifiable, $notification);

        $this->assertTrue($result);
    }

    public function test_gets_device_token_from_routeNotificationForPush_method(): void
    {
        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->once()->andReturn([
            'title' => '2FA Request',
            'body' => 'Approve your login',
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('routeNotificationForPush')->andReturn('device_token_from_route');

        $this->mockManager->shouldReceive('sendWithFallback')
            ->with('device_token_from_route', Mockery::any(), Mockery::any(), Mockery::any(), Mockery::any())
            ->once()
            ->andReturn(true);

        Log::shouldReceive('info')->once();

        $result = $this->channel->send($notifiable, $notification);

        $this->assertTrue($result);
    }

    public function test_gets_device_token_from_property(): void
    {
        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->once()->andReturn([
            'title' => '2FA Request',
            'body' => 'Approve your login',
        ]);

        $notifiable = new \stdClass();
        $notifiable->push_device_token = 'device_token_from_property';

        $this->mockManager->shouldReceive('sendWithFallback')
            ->with('device_token_from_property', Mockery::any(), Mockery::any(), Mockery::any(), Mockery::any())
            ->once()
            ->andReturn(true);

        Log::shouldReceive('info')->once();

        $result = $this->channel->send($notifiable, $notification);

        $this->assertTrue($result);
    }

    public function test_handles_send_failure(): void
    {
        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->once()->andReturn([
            'title' => '2FA Request',
            'body' => 'Approve your login',
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getPushDeviceToken')->andReturn('test_device_token');

        $this->mockManager->shouldReceive('sendWithFallback')->andReturn(false);

        Log::shouldReceive('error')->once()->with('Failed to send push notification', Mockery::any());

        $result = $this->channel->send($notifiable, $notification);

        $this->assertFalse($result);
    }

    public function test_uses_default_title_and_body_from_config(): void
    {
        $channel = new PushChannel($this->mockManager, [
            'notification_title' => 'Default Title',
            'notification_body' => 'Default Body',
        ]);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->once()->andReturn([
            'data' => ['test' => 'data'],
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getPushDeviceToken')->andReturn('test_device_token');

        $this->mockManager->shouldReceive('sendWithFallback')
            ->with('test_device_token', 'Default Title', 'Default Body', ['test' => 'data'], [])
            ->once()
            ->andReturn(true);

        Log::shouldReceive('info')->once();

        $result = $channel->send($notifiable, $notification);

        $this->assertTrue($result);
    }

    public function test_replaces_placeholders_in_message(): void
    {
        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->once()->andReturn([
            'title' => 'Hello {user_name}',
            'body' => 'Welcome to {app_name}!',
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getPushDeviceToken')->andReturn('test_device_token');
        $notifiable->shouldReceive('getName')->andReturn('John Doe');

        // Mock config
        config(['app.name' => 'TestApp']);

        $this->mockManager->shouldReceive('sendWithFallback')
            ->with('test_device_token', 'Hello John Doe', 'Welcome to TestApp!', Mockery::any(), Mockery::any())
            ->once()
            ->andReturn(true);

        Log::shouldReceive('info')->once();

        $result = $this->channel->send($notifiable, $notification);

        $this->assertTrue($result);
    }

    public function test_masks_device_token_in_logs(): void
    {
        $reflection = new \ReflectionClass($this->channel);
        $method = $reflection->getMethod('maskDeviceToken');
        $method->setAccessible(true);

        // Long token
        $longToken = 'abcdefghijklmnopqrstuvwxyz1234567890';
        $masked = $method->invoke($this->channel, $longToken);
        $this->assertEquals('abcde' . str_repeat('*', 26) . '67890', $masked);

        // Short token
        $shortToken = '12345';
        $masked = $method->invoke($this->channel, $shortToken);
        $this->assertEquals('*****', $masked);
    }

    public function test_sends_to_multiple_devices(): void
    {
        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->twice()->andReturn([
            'title' => '2FA Request',
            'body' => 'Approve your login',
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getPushDeviceToken')->andReturn('original_token');
        $notifiable->shouldReceive('setPushDeviceToken')->twice();

        $this->mockManager->shouldReceive('sendWithFallback')->twice()->andReturn(true, false);

        Log::shouldReceive('info')->once();

        $deviceTokens = ['token1', 'token2'];
        $results = $this->channel->sendToMultiple($notifiable, $notification, $deviceTokens);

        $this->assertTrue($results['token1']);
        $this->assertFalse($results['token2']);
    }

    public function test_sends_to_topic(): void
    {
        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->once()->andReturn([
            'title' => 'Security Alert',
            'body' => 'Important security notification',
            'data' => ['type' => 'security'],
        ]);

        $this->mockManager->shouldReceive('sendToTopic')
            ->with('security_alerts', 'Security Alert', 'Important security notification', ['type' => 'security'], [])
            ->once()
            ->andReturn(true);

        $result = $this->channel->sendToTopic('security_alerts', $notification);

        $this->assertTrue($result);
    }

    public function test_handles_exception_with_throw_exceptions_disabled(): void
    {
        $channel = new PushChannel($this->mockManager, ['throw_exceptions' => false]);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->andThrow(new \RuntimeException('Test error'));

        $notifiable = Mockery::mock();

        Log::shouldReceive('error')->once()->with('Push channel error', Mockery::any());

        $result = $channel->send($notifiable, $notification);

        $this->assertFalse($result);
    }

    public function test_throws_exception_with_throw_exceptions_enabled(): void
    {
        $channel = new PushChannel($this->mockManager, ['throw_exceptions' => true]);

        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->andThrow(new \RuntimeException('Test error'));

        $notifiable = Mockery::mock();

        Log::shouldReceive('error')->once()->with('Push channel error', Mockery::any());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Test error');

        $channel->send($notifiable, $notification);
    }

    public function test_gets_manager_instance(): void
    {
        $manager = $this->channel->getManager();

        $this->assertSame($this->mockManager, $manager);
    }

    public function test_gets_available_providers(): void
    {
        $this->mockManager->shouldReceive('getAvailableDrivers')
            ->once()
            ->andReturn(['fcm', 'apns']);

        $providers = $this->channel->getAvailableProviders();

        $this->assertEquals(['fcm', 'apns'], $providers);
    }

    public function test_verifies_credentials(): void
    {
        $this->mockManager->shouldReceive('verifyAllCredentials')
            ->once()
            ->andReturn([
                'fcm' => true,
                'apns' => false,
            ]);

        $results = $this->channel->verifyCredentials();

        $this->assertTrue($results['fcm']);
        $this->assertFalse($results['apns']);
    }

    public function test_gets_stats(): void
    {
        $this->mockManager->shouldReceive('getStats')
            ->once()
            ->andReturn([
                'total_sent' => 100,
                'success_rate' => 95.5,
                'failed' => 4,
            ]);

        $stats = $this->channel->getStats();

        $this->assertEquals(100, $stats['total_sent']);
        $this->assertEquals(95.5, $stats['success_rate']);
        $this->assertEquals(4, $stats['failed']);
    }

    public function test_handles_empty_device_token(): void
    {
        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->once()->andReturn([
            'title' => '2FA Request',
            'body' => 'Approve your login',
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getPushDeviceToken')->andReturn('');

        Log::shouldReceive('warning')->once()->with('No device token found for notifiable', Mockery::any());

        $result = $this->channel->send($notifiable, $notification);

        $this->assertFalse($result);
    }

    public function test_handles_null_device_token(): void
    {
        $notification = Mockery::mock(Notification::class);
        $notification->shouldReceive('toPush')->once()->andReturn([
            'title' => '2FA Request',
            'body' => 'Approve your login',
        ]);

        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('getPushDeviceToken')->andReturn(null);

        Log::shouldReceive('warning')->once()->with('No device token found for notifiable', Mockery::any());

        $result = $this->channel->send($notifiable, $notification);

        $this->assertFalse($result);
    }

    public function test_sets_device_token_on_notifiable(): void
    {
        $notifiable = Mockery::mock();
        $notifiable->shouldReceive('setPushDeviceToken')->with('new_token')->once();

        $reflection = new \ReflectionClass($this->channel);
        $method = $reflection->getMethod('setDeviceToken');
        $method->setAccessible(true);

        $method->invoke($this->channel, $notifiable, 'new_token');
    }

    public function test_sets_device_token_on_property_when_method_not_available(): void
    {
        $notifiable = new \stdClass();
        $notifiable->push_device_token = 'old_token';

        $reflection = new \ReflectionClass($this->channel);
        $method = $reflection->getMethod('setDeviceToken');
        $method->setAccessible(true);

        $method->invoke($this->channel, $notifiable, 'new_token');

        $this->assertEquals('new_token', $notifiable->push_device_token);
    }
}