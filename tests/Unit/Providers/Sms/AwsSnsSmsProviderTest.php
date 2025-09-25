<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Providers\Sms;

use Illuminate\Support\Facades\Http;
use Mockery;
use Orchestra\Testbench\TestCase;
use WebMonks\Laravel2FA\Exceptions\SmsProviderException;
use WebMonks\Laravel2FA\Providers\Sms\AwsSnsSmsProvider;
use WebMonks\Laravel2FA\Laravel2FAServiceProvider;

class AwsSnsSmsProviderTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [Laravel2FAServiceProvider::class];
    }

    protected function tearDown(): void
    {
        Http::fake();
        Mockery::close();
        parent::tearDown();
    }

    public function test_provider_name_is_aws_sns(): void
    {
        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $this->assertEquals('aws_sns', $provider->getName());
    }

    public function test_provider_validates_configuration(): void
    {
        $this->expectException(SmsProviderException::class);
        $this->expectExceptionMessage('missing required configuration');

        new AwsSnsSmsProvider([]);
    }

    public function test_provider_validates_required_fields(): void
    {
        $incompleteConfigs = [
            ['access_key_id' => 'test_access_key_id_for_testing_only'],
            ['access_key_id' => 'test_access_key_id_for_testing_only', 'secret_access_key' => 'test_secret_access_key_for_testing_only'],
        ];

        foreach ($incompleteConfigs as $config) {
            try {
                new AwsSnsSmsProvider($config);
                $this->fail('Expected SmsProviderException for incomplete config');
            } catch (SmsProviderException $e) {
                $this->assertStringContainsString('missing required configuration', $e->getMessage());
            }
        }
    }

    public function test_provider_is_configured_when_valid(): void
    {
        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $this->assertTrue($provider->isConfigured());
    }

    public function test_provider_gets_required_config(): void
    {
        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $required = $provider->getRequiredConfig();
        $this->assertEquals(['access_key_id', 'secret_access_key', 'region'], $required);
    }

    public function test_provider_gets_max_message_length(): void
    {
        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $this->assertEquals(160, $provider->getMaxMessageLength());
    }

    public function test_provider_gets_custom_max_message_length(): void
    {
        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
            'max_message_length' => 320,
        ]);

        $this->assertEquals(320, $provider->getMaxMessageLength());
    }

    public function test_provider_detects_aws_sdk_availability(): void
    {
        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        // Since we're testing without the actual AWS SDK installed
        $reflection = new \ReflectionClass($provider);
        $method = $reflection->getMethod('isAwsSdkAvailable');
        $method->setAccessible(true);

        $this->assertFalse($method->invoke($provider));
    }

    public function test_provider_sends_via_http_api_when_sdk_unavailable(): void
    {
        $xmlResponse = '<?xml version="1.0" encoding="UTF-8"?>
        <PublishResponse xmlns="https://sns.amazonaws.com/doc/2010-03-31/">
            <PublishResult>
                <MessageId>94f20ce6-13c5-43a0-9a9e-ca52d816e90b</MessageId>
            </PublishResult>
            <ResponseMetadata>
                <RequestId>f187a3c1-376f-11df-8963-01868b7c937a</RequestId>
            </ResponseMetadata>
        </PublishResponse>';

        Http::fake([
            'sns.us-east-1.amazonaws.com/*' => Http::response($xmlResponse, 200, [
                'Content-Type' => 'application/xml',
            ]),
        ]);

        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $result = $provider->send('+15551234567', 'Your verification code is: 123456');

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'sns.us-east-1.amazonaws.com') &&
                   $request['Action'] === 'Publish' &&
                   $request['PhoneNumber'] === '+15551234567' &&
                   $request['Message'] === 'Your verification code is: 123456' &&
                   $request['MessageAttributes.entry.1.Name'] === 'AWS.SNS.SMS.SMSType' &&
                   $request['MessageAttributes.entry.1.Value.StringValue'] === 'Transactional';
        });
    }

    public function test_provider_uses_different_regions(): void
    {
        $xmlResponse = '<?xml version="1.0" encoding="UTF-8"?>
        <PublishResponse xmlns="https://sns.amazonaws.com/doc/2010-03-31/">
            <PublishResult>
                <MessageId>test-message-id</MessageId>
            </PublishResult>
        </PublishResponse>';

        Http::fake([
            'sns.*.amazonaws.com/*' => Http::response($xmlResponse, 200),
        ]);

        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'eu-west-1',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'sns.eu-west-1.amazonaws.com');
        });
    }

    public function test_provider_includes_sender_id_when_configured(): void
    {
        $xmlResponse = '<?xml version="1.0" encoding="UTF-8"?>
        <PublishResponse xmlns="https://sns.amazonaws.com/doc/2010-03-31/">
            <PublishResult>
                <MessageId>test-message-id</MessageId>
            </PublishResult>
        </PublishResponse>';

        Http::fake([
            'sns.*.amazonaws.com/*' => Http::response($xmlResponse, 200),
        ]);

        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
            'sender_id' => 'TestApp',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request['MessageAttributes.entry.2.Name'] === 'AWS.SNS.SMS.SenderID' &&
                   $request['MessageAttributes.entry.2.Value.StringValue'] === 'TestApp';
        });
    }

    public function test_provider_handles_custom_sms_type_option(): void
    {
        $xmlResponse = '<?xml version="1.0" encoding="UTF-8"?>
        <PublishResponse xmlns="https://sns.amazonaws.com/doc/2010-03-31/">
            <PublishResult>
                <MessageId>test-message-id</MessageId>
            </PublishResult>
        </PublishResponse>';

        Http::fake([
            'sns.*.amazonaws.com/*' => Http::response($xmlResponse, 200),
        ]);

        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $options = ['sms_type' => 'Promotional'];
        $result = $provider->send('+15551234567', 'Test message', $options);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request['MessageAttributes.entry.1.Value.StringValue'] === 'Promotional';
        });
    }

    public function test_provider_handles_max_price_option(): void
    {
        $xmlResponse = '<?xml version="1.0" encoding="UTF-8"?>
        <PublishResponse xmlns="https://sns.amazonaws.com/doc/2010-03-31/">
            <PublishResult>
                <MessageId>test-message-id</MessageId>
            </PublishResult>
        </PublishResponse>';

        Http::fake([
            'sns.*.amazonaws.com/*' => Http::response($xmlResponse, 200),
        ]);

        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
            'sender_id' => 'TestApp',
        ]);

        $options = ['max_price' => 0.50];
        $result = $provider->send('+15551234567', 'Test message', $options);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request['MessageAttributes.entry.3.Name'] === 'AWS.SNS.SMS.MaxPrice' &&
                   $request['MessageAttributes.entry.3.Value.StringValue'] === '0.5';
        });
    }

    public function test_provider_handles_aws_api_errors(): void
    {
        $errorResponse = '<?xml version="1.0" encoding="UTF-8"?>
        <ErrorResponse xmlns="https://sns.amazonaws.com/doc/2010-03-31/">
            <Error>
                <Type>Sender</Type>
                <Code>InvalidParameter</Code>
                <Message>Invalid phone number</Message>
            </Error>
            <RequestId>test-request-id</RequestId>
        </ErrorResponse>';

        Http::fake([
            'sns.*.amazonaws.com/*' => Http::response($errorResponse, 400),
        ]);

        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $result = $provider->send('invalid-phone', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_handles_network_errors(): void
    {
        Http::fake([
            'sns.*.amazonaws.com/*' => Http::response('Service Unavailable', 503),
        ]);

        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_handles_malformed_xml_response(): void
    {
        Http::fake([
            'sns.*.amazonaws.com/*' => Http::response('Invalid XML response', 200),
        ]);

        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_handles_empty_message_id_response(): void
    {
        $xmlResponse = '<?xml version="1.0" encoding="UTF-8"?>
        <PublishResponse xmlns="https://sns.amazonaws.com/doc/2010-03-31/">
            <PublishResult>
                <!-- Empty MessageId -->
            </PublishResult>
        </PublishResponse>';

        Http::fake([
            'sns.*.amazonaws.com/*' => Http::response($xmlResponse, 200),
        ]);

        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_validates_phone_numbers(): void
    {
        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
            'default_country_code' => 'US',
        ]);

        $this->assertTrue($provider->isValidPhoneNumber('+15551234567'));
        $this->assertTrue($provider->isValidPhoneNumber('5551234567'));
        $this->assertFalse($provider->isValidPhoneNumber('invalid'));
    }

    public function test_provider_formats_phone_numbers(): void
    {
        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
            'default_country_code' => 'US',
        ]);

        $formatted = $provider->formatPhoneNumber('(555) 123-4567');
        $this->assertEquals('+15551234567', $formatted);
    }

    public function test_provider_handles_message_too_long_error(): void
    {
        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
            'max_message_length' => 10,
        ]);

        $this->expectException(SmsProviderException::class);
        $this->expectExceptionMessage('Message length');

        $provider->send('+15551234567', 'This message is definitely too long for the limit');
    }

    public function test_provider_validates_configuration_before_sending(): void
    {
        $provider = new AwsSnsSmsProvider([
            'access_key_id' => '',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $this->expectException(SmsProviderException::class);
        $provider->send('+15551234567', 'Test message');
    }

    public function test_provider_masks_phone_number_in_logs(): void
    {
        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $reflection = new \ReflectionClass($provider);
        $method = $reflection->getMethod('maskPhoneNumber');
        $method->setAccessible(true);

        $this->assertEquals('+15******567', $method->invoke($provider, '+15551234567'));
        $this->assertEquals('****', $method->invoke($provider, '1234'));
        $this->assertEquals('***', $method->invoke($provider, '123'));
    }

    public function test_provider_creates_aws_signature(): void
    {
        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $reflection = new \ReflectionClass($provider);
        $method = $reflection->getMethod('createAwsSignature');
        $method->setAccessible(true);

        $signature = $method->invoke(
            $provider,
            'POST',
            '/',
            'Action=Publish&Message=test',
            'sns.us-east-1.amazonaws.com',
            '20231201T120000Z',
            '20231201'
        );

        $this->assertStringStartsWith('AWS4-HMAC-SHA256 Credential=', $signature);
        $this->assertStringContainsString('SignedHeaders=host;x-amz-date', $signature);
        $this->assertStringContainsString('Signature=', $signature);
    }

    public function test_provider_prepares_phone_numbers_correctly(): void
    {
        $xmlResponse = '<?xml version="1.0" encoding="UTF-8"?>
        <PublishResponse xmlns="https://sns.amazonaws.com/doc/2010-03-31/">
            <PublishResult>
                <MessageId>test-message-id</MessageId>
            </PublishResult>
        </PublishResponse>';

        Http::fake([
            'sns.*.amazonaws.com/*' => Http::response($xmlResponse, 200),
        ]);

        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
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
            $provider->send((string) $input, 'Test message');

            Http::assertSent(function ($request) use ($expected) {
                return $request['PhoneNumber'] === $expected;
            });
        }
    }

    public function test_provider_returns_null_for_spending_limit_when_sdk_unavailable(): void
    {
        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $spendingLimit = $provider->getSpendingLimit();

        $this->assertNull($spendingLimit);
    }

    public function test_provider_returns_false_for_set_spending_limit_when_sdk_unavailable(): void
    {
        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $result = $provider->setSpendingLimit(100.00);

        $this->assertFalse($result);
    }

    public function test_provider_handles_aws_signature_parameters_correctly(): void
    {
        $xmlResponse = '<?xml version="1.0" encoding="UTF-8"?>
        <PublishResponse xmlns="https://sns.amazonaws.com/doc/2010-03-31/">
            <PublishResult>
                <MessageId>test-message-id</MessageId>
            </PublishResult>
        </PublishResponse>';

        Http::fake([
            'sns.*.amazonaws.com/*' => Http::response($xmlResponse, 200),
        ]);

        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request->hasHeader('Authorization') &&
                   $request->hasHeader('X-Amz-Date') &&
                   str_contains($request->header('Authorization')[0], 'AWS4-HMAC-SHA256');
        });
    }

    public function test_provider_handles_message_with_special_characters(): void
    {
        $xmlResponse = '<?xml version="1.0" encoding="UTF-8"?>
        <PublishResponse xmlns="https://sns.amazonaws.com/doc/2010-03-31/">
            <PublishResult>
                <MessageId>test-message-id</MessageId>
            </PublishResult>
        </PublishResponse>';

        Http::fake([
            'sns.*.amazonaws.com/*' => Http::response($xmlResponse, 200),
        ]);

        $provider = new AwsSnsSmsProvider([
            'access_key_id' => 'test_access_key_id_for_testing_only',
            'secret_access_key' => 'test_secret_access_key_for_testing_only',
            'region' => 'us-east-1',
        ]);

        $specialMessage = 'Your código is: 123456 (válid for 5 mins)';
        $result = $provider->send('+15551234567', $specialMessage);

        $this->assertTrue($result);
        Http::assertSent(function ($request) use ($specialMessage) {
            return $request['Message'] === $specialMessage;
        });
    }
}