<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Providers\Sms;

use Illuminate\Support\Facades\Http;
use Mockery;
use WebMonks\Laravel2FA\Tests\UnitTestCase;
use WebMonks\Laravel2FA\Exceptions\SmsProviderException;
use WebMonks\Laravel2FA\Providers\Sms\VonageSmsProvider;

class VonageSmsProviderTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Http::fake();
parent::tearDown();
    }

    public function test_provider_name_is_vonage(): void
    {
        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $this->assertEquals('vonage', $provider->getName());
    }

    public function test_provider_validates_configuration(): void
    {
        $this->expectException(SmsProviderException::class);
        $this->expectExceptionMessage('missing required configuration');

        new VonageSmsProvider([]);
    }

    public function test_provider_validates_required_fields(): void
    {
        $incompleteConfigs = [
            ['api_key' => 'test_api_key_for_testing_only'],
            ['api_key' => 'test_api_key_for_testing_only', 'api_secret' => 'test_api_secret_for_testing_only'],
        ];

        foreach ($incompleteConfigs as $config) {
            try {
                new VonageSmsProvider($config);
                $this->fail('Expected SmsProviderException for incomplete config');
            } catch (SmsProviderException $e) {
                $this->assertStringContainsString('missing required configuration', $e->getMessage());
            }
        }
    }

    public function test_provider_is_configured_when_valid(): void
    {
        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $this->assertTrue($provider->isConfigured());
    }

    public function test_provider_gets_required_config(): void
    {
        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $required = $provider->getRequiredConfig();
        $this->assertEquals(['api_key', 'api_secret', 'from'], $required);
    }

    public function test_provider_gets_max_message_length(): void
    {
        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $this->assertEquals(160, $provider->getMaxMessageLength());
    }

    public function test_provider_gets_custom_max_message_length(): void
    {
        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
            'max_message_length' => 320,
        ]);

        $this->assertEquals(320, $provider->getMaxMessageLength());
    }

    public function test_provider_detects_vonage_sdk_availability(): void
    {
        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        // Since we're testing without the actual Vonage SDK installed
        $this->assertFalse($provider->isVonageSDKAvailable());
    }

    public function test_provider_sends_via_http_api_when_sdk_unavailable(): void
    {
        Http::fake([
            'rest.nexmo.com/*' => Http::response([
                'message-count' => 1,
                'messages' => [
                    [
                        'to' => '15551234567',
                        'message-id' => '0C000000AB123456',
                        'status' => '0',
                        'remaining-balance' => '15.23450000',
                        'message-price' => '0.03330000',
                        'network' => '12345',
                    ],
                ],
            ], 200),
        ]);

        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $result = $provider->send('+15551234567', 'Your verification code is: 123456');

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://rest.nexmo.com/sms/json' &&
                   $request['api_key'] === 'test_api_key_for_testing_only' &&
                   $request['api_secret'] === 'test_api_secret_for_testing_only' &&
                   $request['to'] === '+15551234567' &&
                   $request['from'] === 'TestApp' &&
                   $request['text'] === 'Your verification code is: 123456';
        });
    }

    public function test_provider_handles_http_api_errors(): void
    {
        Http::fake([
            'rest.nexmo.com/*' => Http::response([
                'message-count' => 1,
                'messages' => [
                    [
                        'status' => '2',
                        'error-text' => 'Missing from param',
                    ],
                ],
            ], 200),
        ]);

        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_handles_empty_messages_response(): void
    {
        Http::fake([
            'rest.nexmo.com/*' => Http::response([
                'message-count' => 0,
                'messages' => [],
            ], 200),
        ]);

        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_handles_network_errors(): void
    {
        Http::fake([
            'rest.nexmo.com/*' => Http::response('Server Error', 500),
        ]);

        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_validates_phone_numbers(): void
    {
        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
            'default_country_code' => 'US',
        ]);

        $this->assertTrue($provider->isValidPhoneNumber('+15551234567'));
        $this->assertTrue($provider->isValidPhoneNumber('5551234567'));
        $this->assertFalse($provider->isValidPhoneNumber('invalid'));
    }

    public function test_provider_formats_phone_numbers(): void
    {
        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
            'default_country_code' => 'US',
        ]);

        $formatted = $provider->formatPhoneNumber('(555) 123-4567');
        $this->assertEquals('+15551234567', $formatted);
    }

    public function test_provider_sends_with_optional_parameters(): void
    {
        Http::fake([
            'rest.nexmo.com/*' => Http::response([
                'message-count' => 1,
                'messages' => [
                    [
                        'to' => '15551234567',
                        'message-id' => '0C000000AB123456',
                        'status' => '0',
                    ],
                ],
            ], 200),
        ]);

        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $options = [
            'type' => 'unicode',
            'callback' => 'https://example.com/webhook',
            'client_ref' => 'test-reference',
        ];

        $result = $provider->send('+15551234567', 'Test message', $options);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request['type'] === 'unicode' &&
                   $request['callback'] === 'https://example.com/webhook' &&
                   $request['client-ref'] === 'test-reference';
        });
    }

    public function test_provider_handles_message_too_long_error(): void
    {
        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
            'max_message_length' => 10,
        ]);

        $this->expectException(SmsProviderException::class);
        $this->expectExceptionMessage('Message length');

        $provider->send('+15551234567', 'This message is definitely too long for the limit');
    }

    public function test_provider_validates_configuration_before_sending(): void
    {
        $provider = new VonageSmsProvider([
            'api_key' => '',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $this->expectException(SmsProviderException::class);
        $provider->send('+15551234567', 'Test message');
    }

    public function test_provider_masks_phone_number_in_logs(): void
    {
        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $reflection = new \ReflectionClass($provider);
        $method = $reflection->getMethod('maskPhoneNumber');
        $method->setAccessible(true);

        $this->assertEquals('+15****567', $method->invoke($provider, '+15551234567'));
        $this->assertEquals('****', $method->invoke($provider, '1234'));
        $this->assertEquals('***', $method->invoke($provider, '123'));
    }

    public function test_provider_handles_different_error_statuses(): void
    {
        $errorStatuses = [
            ['status' => '1', 'error-text' => 'Throttled'],
            ['status' => '2', 'error-text' => 'Missing from param'],
            ['status' => '3', 'error-text' => 'Invalid to param'],
            ['status' => '4', 'error-text' => 'Invalid text'],
        ];

        foreach ($errorStatuses as $errorMessage) {
            Http::fake([
                'rest.nexmo.com/*' => Http::response([
                    'message-count' => 1,
                    'messages' => [$errorMessage],
                ], 200),
            ]);

            $provider = new VonageSmsProvider([
                'api_key' => 'test_api_key_for_testing_only',
                'api_secret' => 'test_api_secret_for_testing_only',
                'from' => 'TestApp',
            ]);

            $result = $provider->send('+15551234567', 'Test message');
            $this->assertFalse($result, "Status {$errorMessage['status']} should be considered failed");
        }
    }

    public function test_provider_returns_null_for_balance_when_sdk_unavailable(): void
    {
        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $balance = $provider->getBalance();

        $this->assertNull($balance);
    }

    public function test_provider_returns_null_for_pricing_when_sdk_unavailable(): void
    {
        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $pricing = $provider->getPricing('US');

        $this->assertNull($pricing);
    }

    public function test_provider_prepares_phone_numbers_correctly(): void
    {
        Http::fake([
            'rest.nexmo.com/*' => Http::response([
                'message-count' => 1,
                'messages' => [
                    [
                        'to' => '15551234567',
                        'message-id' => '0C000000AB123456',
                        'status' => '0',
                    ],
                ],
            ], 200),
        ]);

        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
            'default_country_code' => 'US',
        ]);

        // Test various phone number formats
        $phoneNumbers = [
            '5551234567' => '+15551234567',
            '+15551234567' => '+15551234567',
            '(555) 123-4567' => '+15551234567',
            '555-123-4567' => '+15551234567',
        ];

        foreach ($phoneNumbers as $input => $expected) {
            $provider->send($input, 'Test message');

            Http::assertSent(function ($request) use ($expected) {
                return $request['to'] === $expected;
            });
        }
    }

    public function test_provider_handles_missing_message_id_in_response(): void
    {
        Http::fake([
            'rest.nexmo.com/*' => Http::response([
                'message-count' => 1,
                'messages' => [
                    [
                        'to' => '15551234567',
                        // Missing message-id
                        'status' => '0',
                    ],
                ],
            ], 200),
        ]);

        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertTrue($result); // Should still return true if status is 0
    }

    public function test_provider_handles_malformed_json_response(): void
    {
        Http::fake([
            'rest.nexmo.com/*' => Http::response('Invalid JSON response', 200),
        ]);

        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_handles_missing_status_in_response(): void
    {
        Http::fake([
            'rest.nexmo.com/*' => Http::response([
                'message-count' => 1,
                'messages' => [
                    [
                        'to' => '15551234567',
                        'message-id' => '0C000000AB123456',
                        // Missing status field
                    ],
                ],
            ], 200),
        ]);

        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => 'TestApp',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertFalse($result); // Should return false when status is missing (defaults to -1)
    }

    public function test_provider_uses_numeric_from_number(): void
    {
        Http::fake([
            'rest.nexmo.com/*' => Http::response([
                'message-count' => 1,
                'messages' => [
                    [
                        'to' => '15551234567',
                        'message-id' => '0C000000AB123456',
                        'status' => '0',
                    ],
                ],
            ], 200),
        ]);

        $provider = new VonageSmsProvider([
            'api_key' => 'test_api_key_for_testing_only',
            'api_secret' => 'test_api_secret_for_testing_only',
            'from' => '+19876543210',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request['from'] === '+19876543210';
        });
    }
}