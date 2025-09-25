<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Providers\WhatsApp;

use Illuminate\Support\Facades\Http;
use Mockery;
use WebMonks\Laravel2FA\Tests\UnitTestCase;
use WebMonks\Laravel2FA\Exceptions\WhatsAppProviderException;
use WebMonks\Laravel2FA\Providers\WhatsApp\TwilioWhatsAppProvider;

class TwilioWhatsAppProviderTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Http::fake();
parent::tearDown();
    }

    public function test_provider_name_is_twilio_whatsapp(): void
    {
        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $this->assertEquals('twilio_whatsapp', $provider->getName());
    }

    public function test_provider_validates_configuration(): void
    {
        $this->expectException(WhatsAppProviderException::class);
        $this->expectExceptionMessage('missing required configuration');

        new TwilioWhatsAppProvider([]);
    }

    public function test_provider_validates_required_fields(): void
    {
        $incompleteConfigs = [
            ['sid' => 'test_account_sid_for_testing_only'],
            ['sid' => 'test_account_sid_for_testing_only', 'token' => 'test_auth_token_for_testing_only'],
        ];

        foreach ($incompleteConfigs as $config) {
            try {
                new TwilioWhatsAppProvider($config);
                $this->fail('Expected WhatsAppProviderException for incomplete config');
            } catch (WhatsAppProviderException $e) {
                $this->assertStringContainsString('missing required configuration', $e->getMessage());
            }
        }
    }

    public function test_provider_is_configured_when_valid(): void
    {
        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $this->assertTrue($provider->isConfigured());
    }

    public function test_provider_gets_required_config(): void
    {
        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $required = $provider->getRequiredConfig();
        $this->assertEquals(['sid', 'token', 'from'], $required);
    }

    public function test_provider_gets_max_message_length(): void
    {
        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $this->assertEquals(1600, $provider->getMaxMessageLength());
    }

    public function test_provider_gets_custom_max_message_length(): void
    {
        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
            'max_message_length' => 800,
        ]);

        $this->assertEquals(800, $provider->getMaxMessageLength());
    }

    public function test_provider_validates_phone_numbers(): void
    {
        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
            'default_country_code' => 'US',
        ]);

        $this->assertTrue($provider->isValidPhoneNumber('+15551234567'));
        $this->assertTrue($provider->isValidPhoneNumber('5551234567'));
        $this->assertFalse($provider->isValidPhoneNumber('invalid'));
    }

    public function test_provider_formats_phone_numbers(): void
    {
        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
            'default_country_code' => 'US',
        ]);

        $formatted = $provider->formatPhoneNumber('(555) 123-4567');
        $this->assertEquals('+15551234567', $formatted);
    }

    public function test_provider_detects_twilio_availability(): void
    {
        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        // Since we're testing without the actual Twilio SDK installed
        $this->assertFalse($provider->isTwilioAvailable());
    }

    public function test_provider_sends_via_http_api_when_sdk_unavailable(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'accepted',
                'to' => 'whatsapp:+15551234567',
                'from' => 'whatsapp:+14155238886',
                'body' => 'Your verification code is: 123456',
            ], 201),
        ]);

        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $result = $provider->send('+15551234567', 'Your verification code is: 123456');

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/test_account_sid_for_testing_only/Messages.json' &&
                   $request['To'] === 'whatsapp:+15551234567' &&
                   $request['From'] === 'whatsapp:+14155238886' &&
                   $request['Body'] === 'Your verification code is: 123456';
        });
    }

    public function test_provider_handles_http_api_errors(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'code' => 21211,
                'message' => 'The \'To\' number is not a valid phone number.',
            ], 400),
        ]);

        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $result = $provider->send('invalid-phone', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_sends_rich_message_via_http_api(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'queued',
                'to' => 'whatsapp:+15551234567',
                'from' => 'whatsapp:+14155238886',
                'body' => 'Check out this image!',
            ], 201),
        ]);

        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $media = ['https://example.com/image.jpg'];
        $result = $provider->sendRichMessage('+15551234567', 'Check out this image!', $media);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/test_account_sid_for_testing_only/Messages.json' &&
                   $request['To'] === 'whatsapp:+15551234567' &&
                   $request['From'] === 'whatsapp:+14155238886' &&
                   $request['Body'] === 'Check out this image!' &&
                   isset($request['MediaUrl0']) &&
                   $request['MediaUrl0'] === 'https://example.com/image.jpg';
        });
    }

    public function test_provider_falls_back_to_text_message_when_no_media(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'sent',
                'to' => 'whatsapp:+15551234567',
                'from' => 'whatsapp:+14155238886',
                'body' => 'Plain text message',
            ], 201),
        ]);

        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $result = $provider->sendRichMessage('+15551234567', 'Plain text message', []);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/test_account_sid_for_testing_only/Messages.json' &&
                   $request['To'] === 'whatsapp:+15551234567' &&
                   $request['Body'] === 'Plain text message' &&
                   !isset($request['MediaUrl0']);
        });
    }

    public function test_provider_handles_message_too_long_error(): void
    {
        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
            'max_message_length' => 10,
        ]);

        $this->expectException(WhatsAppProviderException::class);
        $this->expectExceptionMessage('Message length');

        $provider->send('+15551234567', 'This message is definitely too long for the limit');
    }

    public function test_provider_handles_status_callback_options(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'accepted',
            ], 201),
        ]);

        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $options = [
            'status_callback' => 'https://example.com/webhook',
            'status_callback_method' => 'POST',
        ];

        $result = $provider->send('+15551234567', 'Test message', $options);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/test_account_sid_for_testing_only/Messages.json' &&
                   $request['StatusCallback'] === 'https://example.com/webhook';
        });
    }

    public function test_provider_handles_different_message_statuses(): void
    {
        $successStatuses = ['accepted', 'queued', 'sending', 'sent'];
        $failureStatuses = ['failed', 'undelivered'];

        foreach ($successStatuses as $status) {
            Http::fake([
                'api.twilio.com/*' => Http::response([
                    'sid' => 'SM1234567890abcdef1234567890abcdef',
                    'status' => $status,
                ], 201),
            ]);

            $provider = new TwilioWhatsAppProvider([
                'sid' => 'test_account_sid_for_testing_only',
                'token' => 'test_auth_token_for_testing_only',
                'from' => 'whatsapp:+14155238886',
            ]);

            $result = $provider->send('+15551234567', 'Test message');
            $this->assertTrue($result, "Status {$status} should be considered successful");
        }

        foreach ($failureStatuses as $status) {
            Http::fake([
                'api.twilio.com/*' => Http::response([
                    'sid' => 'SM1234567890abcdef1234567890abcdef',
                    'status' => $status,
                ], 201),
            ]);

            $provider = new TwilioWhatsAppProvider([
                'sid' => 'test_account_sid_for_testing_only',
                'token' => 'test_auth_token_for_testing_only',
                'from' => 'whatsapp:+14155238886',
            ]);

            $result = $provider->send('+15551234567', 'Test message');
            $this->assertFalse($result, "Status {$status} should be considered failed");
        }
    }

    public function test_provider_handles_network_errors(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response('Network error', 500),
        ]);

        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_uses_custom_from_number(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'accepted',
            ], 201),
        ]);

        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+19876543210',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request['From'] === 'whatsapp:+19876543210';
        });
    }

    public function test_provider_handles_multiple_media_urls(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'accepted',
            ], 201),
        ]);

        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $media = [
            'https://example.com/image1.jpg',
            'https://example.com/image2.jpg',
            'https://example.com/document.pdf',
        ];

        $result = $provider->sendRichMessage('+15551234567', 'Multiple attachments', $media);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return isset($request['MediaUrl0']) &&
                   $request['MediaUrl0'] === 'https://example.com/image1.jpg' &&
                   isset($request['MediaUrl1']) &&
                   $request['MediaUrl1'] === 'https://example.com/image2.jpg' &&
                   isset($request['MediaUrl2']) &&
                   $request['MediaUrl2'] === 'https://example.com/document.pdf';
        });
    }

    public function test_provider_validates_configuration_before_sending(): void
    {
        $provider = new TwilioWhatsAppProvider([
            'sid' => '',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
        ]);

        $this->expectException(WhatsAppProviderException::class);
        $provider->send('+15551234567', 'Test message');
    }

    public function test_provider_prepares_phone_numbers_correctly(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'accepted',
            ], 201),
        ]);

        $provider = new TwilioWhatsAppProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => 'whatsapp:+14155238886',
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
                return $request['To'] === 'whatsapp:' . $expected;
            });
        }
    }
}