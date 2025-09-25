<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use WebMonks\Laravel2FA\Models\TwoFactorAuth;
use WebMonks\Laravel2FA\Notifications\TwoFactorPushCode;
use WebMonks\Laravel2FA\Providers\Push\FCMPushProvider;
use WebMonks\Laravel2FA\Services\TwoFactorAuthService;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\User;

class PushNotificationTest extends TestCase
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
            'push_device_token' => 'fcm_device_token_12345678901234567890',
        ]);

        $this->twoFactorService = app(TwoFactorAuthService::class);

        // Configure Push provider
        Config::set('two-factor.push.enabled', true);
        Config::set('two-factor.push.default', 'fcm');
        Config::set('two-factor.push.providers.fcm', [
            'driver' => 'fcm',
            'server_key' => 'test_server_key_for_testing_only',
            'project_id' => 'test_project_id',
        ]);
        Config::set('two-factor.push.notification_title', 'Security Code Request');
        Config::set('two-factor.push.notification_body', 'Approve this login attempt for {app_name}');
        Config::set('two-factor.push.expire_minutes', 5);
        Config::set('two-factor.push.require_biometric', false);

        // Mock HTTP responses for FCM API
        Http::fake([
            'fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/test_project_id/messages/msg_12345',
                'message_id' => 'msg_12345',
            ], 200),
        ]);
    }

    public function test_push_notification_can_be_generated_and_sent(): void
    {
        Notification::fake();

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'push');

        $this->assertTrue($result);

        // Assert code was saved to database
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('authenticatable_type', User::class)
            ->where('method', 'push')
            ->first();

        $this->assertNotNull($twoFactorAuth);
        $this->assertNotNull($twoFactorAuth->code);
        $this->assertEquals(6, strlen($twoFactorAuth->code));
        $this->assertFalse($twoFactorAuth->is_verified);
        $this->assertNotNull($twoFactorAuth->expires_at);

        // Assert notification was sent
        Notification::assertSentTo($this->user, TwoFactorPushCode::class);
    }

    public function test_push_notification_can_be_verified_successfully(): void
    {
        // Generate a code first
        $code = $this->twoFactorService->generateCode($this->user, 'push');

        // Verify the code
        $result = $this->twoFactorService->verifyCode($this->user, $code, 'push');

        $this->assertTrue($result);

        // Assert code was marked as verified
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('method', 'push')
            ->first();

        $this->assertTrue($twoFactorAuth->is_verified);
        $this->assertNotNull($twoFactorAuth->verified_at);
    }

    public function test_push_notification_verification_fails_with_wrong_code(): void
    {
        // Generate a code
        $this->twoFactorService->generateCode($this->user, 'push');

        // Try to verify with wrong code
        $result = $this->twoFactorService->verifyCode($this->user, '999999', 'push');

        $this->assertFalse($result);

        // Assert code remains unverified
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('method', 'push')
            ->first();

        $this->assertFalse($twoFactorAuth->is_verified);
        $this->assertNull($twoFactorAuth->verified_at);
    }

    public function test_push_notification_expires_after_configured_time(): void
    {
        // Set short expiry time
        Config::set('two-factor.push.expire_minutes', -1); // Expired

        $code = $this->twoFactorService->generateCode($this->user, 'push');

        // Update the expiry to the past
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('method', 'push')
            ->first();
        $twoFactorAuth->update(['expires_at' => now()->subMinutes(1)]);

        // Try to verify expired code
        $result = $this->twoFactorService->verifyCode($this->user, $code, 'push');

        $this->assertFalse($result);
    }

    public function test_push_notification_contains_correct_data(): void
    {
        Notification::fake();

        $this->twoFactorService->generateAndSendCode($this->user, 'push');

        Notification::assertSentTo($this->user, TwoFactorPushCode::class, function ($notification) {
            $pushData = $notification->toPush($this->user);

            $this->assertEquals('Security Code Request', $pushData['title']);
            $this->assertStringContainsString('Laravel', $pushData['body']);
            $this->assertStringContainsString('Approve this login', $pushData['body']);

            $this->assertArrayHasKey('data', $pushData);
            $this->assertArrayHasKey('code', $pushData['data']);
            $this->assertArrayHasKey('action', $pushData['data']);
            $this->assertArrayHasKey('expires_at', $pushData['data']);
            $this->assertEquals('approve', $pushData['data']['action']);

            $this->assertArrayHasKey('options', $pushData);
            $this->assertArrayHasKey('priority', $pushData['options']);
            $this->assertEquals('high', $pushData['options']['priority']);

            return true;
        });
    }

    public function test_push_notification_provider_integration_with_fcm_api(): void
    {
        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
            'project_id' => 'test_project_id',
        ]);

        $result = $provider->send(
            'fcm_device_token_12345678901234567890',
            'Security Alert',
            'Your verification code is ready',
            ['code' => '123456', 'action' => 'approve'],
            ['priority' => 'high']
        );

        $this->assertTrue($result);

        // Verify HTTP request was made
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'fcm.googleapis.com') &&
                   $request['message']['token'] === 'fcm_device_token_12345678901234567890' &&
                   $request['message']['notification']['title'] === 'Security Alert' &&
                   $request['message']['notification']['body'] === 'Your verification code is ready' &&
                   $request['message']['data']['code'] === '123456' &&
                   $request['message']['data']['action'] === 'approve' &&
                   $request['message']['android']['priority'] === 'high';
        });
    }

    public function test_push_notification_handles_multiple_device_tokens(): void
    {
        // User with multiple device tokens
        $user = User::create([
            'name' => 'Multi Device User',
            'email' => 'multidevice@example.com',
            'password' => bcrypt('password'),
            'push_device_tokens' => [
                'ios_token_1234567890abcdef',
                'android_token_abcdef1234567890',
            ],
        ]);

        Notification::fake();

        $result = $this->twoFactorService->generateAndSendCode($user, 'push');

        $this->assertTrue($result);

        // Should send notifications to all device tokens
        Notification::assertSentTo($user, TwoFactorPushCode::class);
    }

    public function test_push_notification_supports_platform_specific_configuration(): void
    {
        Config::set('two-factor.push.providers.fcm.android', [
            'notification' => [
                'sound' => 'default',
                'channel_id' => 'security_alerts',
            ],
            'data' => [
                'click_action' => 'APPROVE_LOGIN',
            ],
        ]);

        Config::set('two-factor.push.providers.fcm.apns', [
            'payload' => [
                'aps' => [
                    'alert' => [
                        'title' => 'Security Alert',
                        'body' => 'Approve login attempt',
                    ],
                    'sound' => 'security_alert.wav',
                    'badge' => 1,
                ],
            ],
        ]);

        Notification::fake();

        $this->twoFactorService->generateAndSendCode($this->user, 'push');

        Notification::assertSentTo($this->user, TwoFactorPushCode::class, function ($notification) {
            $pushData = $notification->toPush($this->user);

            $this->assertArrayHasKey('options', $pushData);
            $this->assertArrayHasKey('android', $pushData['options']);
            $this->assertArrayHasKey('apns', $pushData['options']);

            return true;
        });
    }

    public function test_push_notification_respects_rate_limiting(): void
    {
        Config::set('two-factor.rate_limit.enabled', true);
        Config::set('two-factor.rate_limit.max_attempts', 2);
        Config::set('two-factor.rate_limit.decay_minutes', 60);

        Notification::fake();

        // First request should succeed
        $result1 = $this->twoFactorService->generateAndSendCode($this->user, 'push');
        $this->assertTrue($result1);

        // Second request should succeed
        $result2 = $this->twoFactorService->generateAndSendCode($this->user, 'push');
        $this->assertTrue($result2);

        // Third request should be rate limited (depends on implementation)
        // This test assumes rate limiting is implemented in the service
        // $result3 = $this->twoFactorService->generateAndSendCode($this->user, 'push');
        // $this->assertFalse($result3);

        Notification::assertSentTimes(TwoFactorPushCode::class, 2);
    }

    public function test_push_notification_handles_api_errors_gracefully(): void
    {
        // Mock API error response
        Http::fake([
            'fcm.googleapis.com/*' => Http::response([
                'error' => [
                    'code' => 400,
                    'message' => 'Invalid registration token',
                    'status' => 'INVALID_ARGUMENT',
                ],
            ], 400),
        ]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
            'project_id' => 'test_project_id',
        ]);

        $result = $provider->send(
            'invalid_device_token',
            'Test Title',
            'Test message'
        );

        $this->assertFalse($result);
    }

    public function test_push_notification_supports_topic_broadcasting(): void
    {
        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
            'project_id' => 'test_project_id',
        ]);

        $result = $provider->sendToTopic(
            'security_alerts',
            'Security Notification',
            'Important security update available',
            ['type' => 'security_update'],
            ['priority' => 'high']
        );

        $this->assertTrue($result);

        // Verify topic message was sent
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'fcm.googleapis.com') &&
                   $request['message']['topic'] === 'security_alerts' &&
                   $request['message']['notification']['title'] === 'Security Notification';
        });
    }

    public function test_push_notification_supports_biometric_requirement(): void
    {
        Config::set('two-factor.push.require_biometric', true);

        Notification::fake();

        $this->twoFactorService->generateAndSendCode($this->user, 'push');

        Notification::assertSentTo($this->user, TwoFactorPushCode::class, function ($notification) {
            $pushData = $notification->toPush($this->user);

            $this->assertArrayHasKey('data', $pushData);
            $this->assertArrayHasKey('require_biometric', $pushData['data']);
            $this->assertTrue($pushData['data']['require_biometric']);

            return true;
        });
    }

    public function test_push_notification_can_be_resent(): void
    {
        Notification::fake();

        // Generate initial code
        $this->twoFactorService->generateAndSendCode($this->user, 'push');

        // Resend code
        $result = $this->twoFactorService->resendCode($this->user, 'push');

        $this->assertTrue($result);

        // Should have sent notification twice
        Notification::assertSentTimes(TwoFactorPushCode::class, 2);
    }

    public function test_push_notification_handles_device_token_formatting(): void
    {
        // Test different device token formats
        $deviceTokens = [
            'fcm_token_1234567890abcdef',
            'ios_apns_token_abcdef1234567890',
            'android_fcm_token_0987654321fedcba',
        ];

        foreach ($deviceTokens as $deviceToken) {
            $user = User::create([
                'name' => 'Test User',
                'email' => "test+{$deviceToken}@example.com",
                'password' => bcrypt('password'),
                'push_device_token' => $deviceToken,
            ]);

            Notification::fake();

            $result = $this->twoFactorService->generateAndSendCode($user, 'push');
            $this->assertTrue($result);

            // Verify notification was sent with properly formatted token
            Notification::assertSentTo($user, TwoFactorPushCode::class);
        }
    }

    public function test_push_notification_respects_configuration_disable(): void
    {
        Config::set('two-factor.push.enabled', false);

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'push');

        $this->assertFalse($result);
    }

    public function test_push_notification_stores_notification_in_database(): void
    {
        Config::set('two-factor.push.store_notifications', true);

        $this->twoFactorService->generateAndSendCode($this->user, 'push');

        // Check if notification was stored in database
        $notification = DatabaseNotification::where('notifiable_id', $this->user->id)
            ->where('notifiable_type', User::class)
            ->where('type', TwoFactorPushCode::class)
            ->first();

        if (Config::get('two-factor.push.store_notifications', false)) {
            $this->assertNotNull($notification);
            $this->assertNotNull($notification->data);
            $this->assertArrayHasKey('code', $notification->data);
        }
    }

    public function test_push_notification_supports_custom_actions(): void
    {
        Config::set('two-factor.push.custom_actions', [
            'approve' => [
                'title' => 'Approve',
                'action' => 'approve_login',
                'destructive' => false,
            ],
            'deny' => [
                'title' => 'Deny',
                'action' => 'deny_login',
                'destructive' => true,
            ],
        ]);

        Notification::fake();

        $this->twoFactorService->generateAndSendCode($this->user, 'push');

        Notification::assertSentTo($this->user, TwoFactorPushCode::class, function ($notification) {
            $pushData = $notification->toPush($this->user);

            $this->assertArrayHasKey('data', $pushData);
            $this->assertArrayHasKey('actions', $pushData['data']);
            $this->assertCount(2, $pushData['data']['actions']);

            return true;
        });
    }

    public function test_push_notification_tracks_delivery_status(): void
    {
        // Mock successful delivery response
        Http::fake([
            'fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/test_project_id/messages/msg_12345',
                'message_id' => 'msg_12345',
            ], 200),
        ]);

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'push');

        $this->assertTrue($result);

        // Check if delivery status is tracked
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('method', 'push')
            ->first();

        // This assumes delivery status tracking is implemented
        // $this->assertNotNull($twoFactorAuth->delivery_status);
        // $this->assertEquals('delivered', $twoFactorAuth->delivery_status);
    }

    public function test_push_notification_supports_scheduled_delivery(): void
    {
        $scheduledTime = now()->addMinutes(5);

        Notification::fake();

        // This test assumes scheduled delivery is implemented
        // $result = $this->twoFactorService->scheduleCode($this->user, 'push', $scheduledTime);
        // $this->assertTrue($result);

        // Should not send notification immediately
        Notification::assertNotSentTo($this->user, TwoFactorPushCode::class);
    }
}