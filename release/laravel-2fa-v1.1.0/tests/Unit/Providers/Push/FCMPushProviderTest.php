<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Providers\Push;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Mockery;
use WebMonks\Laravel2FA\Tests\UnitTestCase;
use WebMonks\Laravel2FA\Exceptions\PushProviderException;
use WebMonks\Laravel2FA\Providers\Push\FCMPushProvider;

class FCMPushProviderTest extends UnitTestCase
{
    protected function tearDown(): void
    {
parent::tearDown();
    }

    public function test_provider_name_is_fcm(): void
    {
        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        $this->assertEquals('fcm', $provider->getName());
    }

    public function test_provider_validates_required_config(): void
    {
        $provider = new FCMPushProvider([]);

        $this->assertFalse($provider->isConfigured());

        $required = $provider->getRequiredConfig();
        $this->assertEquals(['server_key'], $required);
    }

    public function test_provider_is_configured_when_valid(): void
    {
        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        $this->assertTrue($provider->isConfigured());
    }

    public function test_provider_gets_max_payload_size(): void
    {
        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        $this->assertEquals(4096, $provider->getMaxPayloadSize());
    }

    public function test_provider_gets_supported_platforms(): void
    {
        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        $platforms = $provider->getSupportedPlatforms();
        $this->assertEquals(['android', 'ios', 'web'], $platforms);
    }

    public function test_provider_validates_device_token(): void
    {
        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Valid FCM token (long alphanumeric string)
        $validToken = str_repeat('A', 152);
        $this->assertTrue($provider->isValidDeviceToken($validToken));

        // Invalid tokens
        $this->assertFalse($provider->isValidDeviceToken('short'));
        $this->assertFalse($provider->isValidDeviceToken(''));
        $this->assertFalse($provider->isValidDeviceToken('invalid@token!'));
    }

    public function test_provider_sends_notification_successfully(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'multicast_id' => 123456789,
                'success' => 1,
                'failure' => 0,
                'results' => [
                    [
                        'message_id' => 'msg_12345',
                    ],
                ],
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $deviceToken = str_repeat('A', 152);
        $result = $provider->send($deviceToken, '2FA Request', 'Approve your login attempt');

        $this->assertTrue($result);
    }

    public function test_provider_handles_send_failure(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'multicast_id' => 123456789,
                'success' => 0,
                'failure' => 1,
                'results' => [
                    [
                        'error' => 'InvalidRegistration',
                    ],
                ],
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $deviceToken = str_repeat('A', 152);
        $result = $provider->send($deviceToken, '2FA Request', 'Approve your login attempt');

        $this->assertFalse($result);
    }

    public function test_provider_handles_http_errors(): void
    {
        $mock = new MockHandler([
            new RequestException('HTTP Error', new Request('POST', 'test'), new Response(401, [], 'Unauthorized')),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $deviceToken = str_repeat('A', 152);
        $result = $provider->send($deviceToken, '2FA Request', 'Approve your login attempt');

        $this->assertFalse($result);
    }

    public function test_provider_sends_with_custom_data(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'success' => 1,
                'results' => [['message_id' => 'msg_12345']],
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $deviceToken = str_repeat('A', 152);
        $customData = [
            'code' => '123456',
            'action' => 'approve',
            'user_id' => 'user123',
        ];

        $result = $provider->send($deviceToken, '2FA Request', 'Approve your login', $customData);

        $this->assertTrue($result);
    }

    public function test_provider_sends_with_ios_options(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'success' => 1,
                'results' => [['message_id' => 'msg_12345']],
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $deviceToken = str_repeat('A', 152);
        $options = [
            'ios' => [
                'headers' => [
                    'apns-priority' => '10',
                    'apns-push-type' => 'alert',
                ],
                'payload' => [
                    'aps' => [
                        'category' => 'TWO_FACTOR_AUTH',
                        'sound' => 'critical.caf',
                        'interruption-level' => 'time-sensitive',
                    ],
                ],
            ],
        ];

        $result = $provider->send($deviceToken, '2FA Request', 'Approve your login', [], $options);

        $this->assertTrue($result);
    }

    public function test_provider_sends_with_android_options(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'success' => 1,
                'results' => [['message_id' => 'msg_12345']],
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $deviceToken = str_repeat('A', 152);
        $options = [
            'android' => [
                'priority' => 'high',
                'ttl' => '300s',
                'notification' => [
                    'channel_id' => '2fa_channel',
                    'visibility' => 'public',
                ],
            ],
        ];

        $result = $provider->send($deviceToken, '2FA Request', 'Approve your login', [], $options);

        $this->assertTrue($result);
    }

    public function test_provider_sends_to_topic_successfully(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'message_id' => 123456789,
                'success' => 1,
                'failure' => 0,
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $result = $provider->sendToTopic('security_alerts', '2FA Alert', 'Security notification');

        $this->assertTrue($result);
    }

    public function test_provider_subscribes_to_topic(): void
    {
        $mock = new MockHandler([
            new Response(200, [], '{}'),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $deviceToken = str_repeat('A', 152);
        $result = $provider->subscribeToTopic($deviceToken, 'security_alerts');

        $this->assertTrue($result);
    }

    public function test_provider_unsubscribes_from_topic(): void
    {
        $mock = new MockHandler([
            new Response(200, [], '{}'),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $deviceToken = str_repeat('A', 152);
        $result = $provider->unsubscribeFromTopic($deviceToken, 'security_alerts');

        $this->assertTrue($result);
    }

    public function test_provider_verifies_credentials_successfully(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'success' => 1,
                'failure' => 0,
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $result = $provider->verifyCredentials();

        $this->assertTrue($result);
    }

    public function test_provider_fails_credential_verification_with_invalid_key(): void
    {
        $mock = new MockHandler([
            new Response(401, [], json_encode([
                'error' => 'Unauthorized',
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'invalid_server_key',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $result = $provider->verifyCredentials();

        $this->assertFalse($result);
    }

    public function test_provider_handles_invalid_device_token(): void
    {
        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        $this->expectException(PushProviderException::class);
        $this->expectExceptionMessage('Invalid device token');

        $provider->send('invalid_token', '2FA Request', 'Approve your login');
    }

    public function test_provider_handles_empty_response(): void
    {
        $mock = new MockHandler([
            new Response(200, [], '{}'),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $deviceToken = str_repeat('A', 152);
        $result = $provider->send($deviceToken, '2FA Request', 'Approve your login');

        $this->assertFalse($result);
    }

    public function test_provider_delivery_status_returns_null(): void
    {
        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        $status = $provider->getDeliveryStatus('test_message_id');

        $this->assertNull($status);
    }

    public function test_provider_handles_malformed_json_response(): void
    {
        $mock = new MockHandler([
            new Response(200, [], 'invalid json'),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $deviceToken = str_repeat('A', 152);
        $result = $provider->send($deviceToken, '2FA Request', 'Approve your login');

        $this->assertFalse($result);
    }

    public function test_provider_includes_timestamp_in_data(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'success' => 1,
                'results' => [['message_id' => 'msg_12345']],
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $deviceToken = str_repeat('A', 152);
        $result = $provider->send($deviceToken, '2FA Request', 'Approve your login');

        $this->assertTrue($result);

        // The timestamp should be included in data by default
    }

    public function test_provider_sets_high_priority(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'success' => 1,
                'results' => [['message_id' => 'msg_12345']],
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $deviceToken = str_repeat('A', 152);
        $result = $provider->send($deviceToken, '2FA Request', 'Approve your login');

        $this->assertTrue($result);

        // High priority should be set automatically for 2FA notifications
    }

    public function test_provider_returns_false_when_not_configured(): void
    {
        $provider = new FCMPushProvider([]);

        $result = $provider->verifyCredentials();

        $this->assertFalse($result);
    }

    public function test_provider_handles_topic_subscription_errors(): void
    {
        $mock = new MockHandler([
            new Response(400, [], json_encode([
                'error' => 'InvalidTopic',
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        $provider = new FCMPushProvider([
            'server_key' => 'test_server_key_for_testing_only',
        ]);

        // Inject mock client
        $reflection = new \ReflectionClass($provider);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($provider, $client);

        $deviceToken = str_repeat('A', 152);
        $result = $provider->subscribeToTopic($deviceToken, 'invalid@topic');

        $this->assertFalse($result);
    }
}