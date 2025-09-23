<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Providers\Sms;

use Mockery;
use PHPUnit\Framework\TestCase;
use WebMonks\Laravel2FA\Exceptions\SmsProviderException;
use WebMonks\Laravel2FA\Providers\Sms\TwilioSmsProvider;

class TwilioSmsProviderTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_provider_name_is_twilio(): void
    {
        $provider = new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        $this->assertEquals('twilio', $provider->getName());
    }

    public function test_provider_validates_configuration(): void
    {
        $this->expectException(SmsProviderException::class);
        $this->expectExceptionMessage('missing required configuration');

        new TwilioSmsProvider([]);
    }

    public function test_provider_validates_sid_format(): void
    {
        // Test that strict validation is enabled when explicitly set
        $this->expectException(SmsProviderException::class);
        $this->expectExceptionMessage('Invalid Twilio Account SID format');

        new TwilioSmsProvider([
            'sid' => 'invalid-sid',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
            'strict_validation' => true,
        ]);
    }

    public function test_provider_validates_token_format(): void
    {
        $this->expectException(SmsProviderException::class);
        $this->expectExceptionMessage('Invalid Twilio Auth Token format');

        new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only', // Valid SID (AC + 32 hex chars)
            'token' => 'short-token',
            'from' => '+15551234567',
            'strict_validation' => true,
        ]);
    }

    public function test_provider_validates_from_phone_number(): void
    {
        $this->expectException(SmsProviderException::class);
        $this->expectExceptionMessage('Invalid Twilio from phone number format');

        new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only', // Valid SID (AC + 32 hex chars)
            'token' => 'test_auth_token_for_testing_only', // Valid token (32 chars)
            'from' => '+111111111111111111111', // Invalid phone number format starting with + but too long
            'strict_validation' => true,
        ]);
    }

    public function test_provider_accepts_alpha_sender(): void
    {
        $provider = new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'MyApp',
        ]);

        $this->assertTrue($provider->isConfigured());
    }

    public function test_provider_rejects_long_alpha_sender(): void
    {
        $this->expectException(SmsProviderException::class);
        $this->expectExceptionMessage('Twilio alpha sender ID cannot exceed 11 characters');

        new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only', // Valid SID (AC + 32 hex chars)
            'token' => 'test_auth_token_for_testing_only', // Valid token (32 chars)
            'from' => 'VeryLongAlphaSender',
            'strict_validation' => true,
        ]);
    }

    public function test_provider_is_configured_when_valid(): void
    {
        $provider = new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        $this->assertTrue($provider->isConfigured());
    }

    public function test_provider_gets_required_config(): void
    {
        $provider = new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        $required = $provider->getRequiredConfig();
        $this->assertEquals(['sid', 'token', 'from'], $required);
    }

    public function test_provider_gets_max_message_length(): void
    {
        $provider = new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        $this->assertEquals(1600, $provider->getMaxMessageLength());
    }

    public function test_provider_gets_custom_max_message_length(): void
    {
        $provider = new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
            'max_message_length' => 800,
        ]);

        $this->assertEquals(800, $provider->getMaxMessageLength());
    }

    public function test_provider_validates_phone_numbers(): void
    {
        $provider = new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
            'default_country_code' => 'US',
        ]);

        $this->assertTrue($provider->isValidPhoneNumber('+15551234567'));
        $this->assertTrue($provider->isValidPhoneNumber('5551234567'));
        $this->assertFalse($provider->isValidPhoneNumber('invalid'));
    }

    public function test_provider_formats_phone_numbers(): void
    {
        $provider = new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
            'default_country_code' => 'US',
        ]);

        $formatted = $provider->formatPhoneNumber('(555) 123-4567');
        $this->assertEquals('+15551234567', $formatted);
    }

    public function test_provider_detects_twilio_availability(): void
    {
        $provider = new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        // Since we're testing without the actual Twilio SDK installed
        $this->assertFalse($provider->isTwilioAvailable());
    }

    public function test_provider_gets_available_regions(): void
    {
        $provider = new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        $regions = $provider->getAvailableRegions();
        $this->assertIsArray($regions);
        $this->assertArrayHasKey('us1', $regions);
        $this->assertArrayHasKey('dublin', $regions);
    }

    public function test_provider_fails_to_send_when_twilio_not_available(): void
    {
        $provider = new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        $this->expectException(SmsProviderException::class);
        $this->expectExceptionMessage('Twilio SDK is not installed');

        $provider->send('+15551234567', 'Test message');
    }

    public function test_provider_handles_long_messages(): void
    {
        $provider = new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
            'max_message_length' => 10,
        ]);

        $this->expectException(SmsProviderException::class);
        $this->expectExceptionMessage('Message length');

        $provider->send('+15551234567', 'This message is too long');
    }

    public function test_provider_validates_configuration_keys(): void
    {
        $missingConfigs = [
            [],
            ['sid' => 'test_account_sid_for_testing_only'],
            ['sid' => 'test_account_sid_for_testing_only', 'token' => 'test_auth_token_for_testing_only'],
        ];

        foreach ($missingConfigs as $config) {
            try {
                new TwilioSmsProvider($config);
                $this->fail('Expected SmsProviderException for incomplete config');
            } catch (SmsProviderException $e) {
                $this->assertStringContainsString('missing required configuration', $e->getMessage());
            }
        }
    }

    public function test_provider_prepares_twilio_options(): void
    {
        $provider = new TwilioSmsProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        $reflection = new \ReflectionClass($provider);
        $method = $reflection->getMethod('prepareTwilioOptions');
        $method->setAccessible(true);

        $options = [
            'callback_url' => 'https://example.com/webhook',
            'callback_events' => ['delivered'],
            'validity_period' => 600,
            'smart_encoding' => true,
        ];

        $result = $method->invoke($provider, $options);

        $this->assertEquals('https://example.com/webhook', $result['statusCallback']);
        $this->assertEquals(['delivered'], $result['statusCallbackEvent']);
        $this->assertEquals(600, $result['validityPeriod']);
        $this->assertTrue($result['smartEncoded']);
    }
}