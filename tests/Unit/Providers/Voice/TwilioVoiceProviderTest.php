<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Providers\Voice;

use Illuminate\Support\Facades\Http;
use Mockery;
use WebMonks\Laravel2FA\Tests\UnitTestCase;
use WebMonks\Laravel2FA\Exceptions\VoiceProviderException;
use WebMonks\Laravel2FA\Providers\Voice\TwilioVoiceProvider;

class TwilioVoiceProviderTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Http::fake();
parent::tearDown();
    }

    public function test_provider_name_is_twilio_voice(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        $this->assertEquals('twilio_voice', $provider->getName());
    }

    public function test_provider_validates_configuration(): void
    {
        $this->expectException(VoiceProviderException::class);
        $this->expectExceptionMessage('missing required configuration');

        new TwilioVoiceProvider([]);
    }

    public function test_provider_validates_required_fields(): void
    {
        $incompleteConfigs = [
            ['sid' => 'test_account_sid_for_testing_only'],
            ['sid' => 'test_account_sid_for_testing_only', 'token' => 'test_auth_token_for_testing_only'],
        ];

        foreach ($incompleteConfigs as $config) {
            try {
                new TwilioVoiceProvider($config);
                $this->fail('Expected VoiceProviderException for incomplete config');
            } catch (VoiceProviderException $e) {
                $this->assertStringContainsString('missing required configuration', $e->getMessage());
            }
        }
    }

    public function test_provider_is_configured_when_valid(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        $this->assertTrue($provider->isConfigured());
    }

    public function test_provider_gets_required_config(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        $required = $provider->getRequiredConfig();
        $this->assertEquals(['sid', 'token', 'from'], $required);
    }

    public function test_provider_gets_max_message_length(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        $this->assertEquals(4000, $provider->getMaxMessageLength());
    }

    public function test_provider_gets_custom_max_message_length(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
            'max_message_length' => 2000,
        ]);

        $this->assertEquals(2000, $provider->getMaxMessageLength());
    }

    public function test_provider_gets_supported_languages(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        $languages = $provider->getSupportedLanguages();

        $this->assertIsArray($languages);
        $this->assertArrayHasKey('en-US', $languages);
        $this->assertArrayHasKey('es-ES', $languages);
        $this->assertEquals('English (US)', $languages['en-US']);
        $this->assertEquals('Spanish (Spain)', $languages['es-ES']);
    }

    public function test_provider_gets_supported_voices(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        $voices = $provider->getSupportedVoices();

        $this->assertIsArray($voices);
        $this->assertArrayHasKey('woman', $voices);
        $this->assertArrayHasKey('man', $voices);
        $this->assertArrayHasKey('alice', $voices);
        $this->assertEquals('Woman (Polly.Joanna)', $voices['woman']);
        $this->assertEquals('Man (Polly.Matthew)', $voices['man']);
        $this->assertEquals('Alice (Enhanced TTS)', $voices['alice']);
    }

    public function test_provider_detects_twilio_availability(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551234567',
        ]);

        // Since we're testing without the actual Twilio SDK installed
        $this->assertFalse($provider->isTwilioAvailable());
    }

    public function test_provider_makes_call_via_http_api_when_sdk_unavailable(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'CA1234567890abcdef1234567890abcdef',
                'status' => 'queued',
                'to' => '+15551234567',
                'from' => '+15551111111',
                'direction' => 'outbound-api',
            ], 201),
        ]);

        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $result = $provider->call('+15551234567', 'Your verification code is one two three four five six');

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/test_account_sid_for_testing_only/Calls.json' &&
                   $request['To'] === '+15551234567' &&
                   $request['From'] === '+15551111111' &&
                   str_contains($request['Twiml'], '<Say voice="Polly.Joanna" language="en-US">') &&
                   str_contains($request['Twiml'], 'Your verification code is one two three four five six');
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

        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $result = $provider->call('invalid-phone', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_creates_correct_twiml(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $reflection = new \ReflectionClass($provider);
        $method = $reflection->getMethod('createTwiML');
        $method->setAccessible(true);

        $voiceSettings = [
            'voice' => 'woman',
            'language' => 'en-US',
            'repeat_count' => 1,
        ];

        $twiml = $method->invoke($provider, 'Your code is one two three', $voiceSettings);

        $this->assertStringContainsString('<?xml version="1.0" encoding="UTF-8"?>', $twiml);
        $this->assertStringContainsString('<Response>', $twiml);
        $this->assertStringContainsString('<Say voice="Polly.Joanna" language="en-US">', $twiml);
        $this->assertStringContainsString('Your code is one two three', $twiml);
        $this->assertStringContainsString('</Say>', $twiml);
        $this->assertStringContainsString('</Response>', $twiml);
    }

    public function test_provider_creates_twiml_with_repeat(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $reflection = new \ReflectionClass($provider);
        $method = $reflection->getMethod('createTwiML');
        $method->setAccessible(true);

        $voiceSettings = [
            'voice' => 'man',
            'language' => 'es-ES',
            'repeat_count' => 2,
        ];

        $twiml = $method->invoke($provider, 'Your code is one two three', $voiceSettings);

        $this->assertStringContainsString('<Say voice="Polly.Matthew" language="es-ES">', $twiml);
        $this->assertStringContainsString('<Pause length="1"/>', $twiml);
        $this->assertStringContainsString('Again, Your code is one two three', $twiml);
    }

    public function test_provider_maps_voices_to_twilio(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $reflection = new \ReflectionClass($provider);
        $method = $reflection->getMethod('mapVoiceToTwilio');
        $method->setAccessible(true);

        $this->assertEquals('Polly.Joanna', $method->invoke($provider, 'woman'));
        $this->assertEquals('Polly.Matthew', $method->invoke($provider, 'man'));
        $this->assertEquals('alice', $method->invoke($provider, 'alice'));
        $this->assertEquals('Polly.Joanna', $method->invoke($provider, 'unknown')); // fallback
    }

    public function test_provider_handles_call_status_options(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'CA1234567890abcdef1234567890abcdef',
                'status' => 'ringing',
            ], 201),
        ]);

        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $options = [
            'status_callback' => 'https://example.com/webhook',
            'machine_detection' => 'Enable',
            'timeout' => 45,
        ];

        $result = $provider->call('+15551234567', 'Test message', $options);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request['StatusCallback'] === 'https://example.com/webhook' &&
                   $request['MachineDetection'] === 'Enable' &&
                   $request['Timeout'] === 45 &&
                   $request['StatusCallbackEvent'] === 'answered completed';
        });
    }

    public function test_provider_handles_different_call_statuses(): void
    {
        $successStatuses = ['queued', 'ringing', 'in-progress'];
        $failureStatuses = ['failed', 'busy', 'no-answer', 'canceled', 'completed'];

        foreach ($successStatuses as $status) {
            Http::fake([
                'api.twilio.com/*' => Http::response([
                    'sid' => 'CA1234567890abcdef1234567890abcdef',
                    'status' => $status,
                ], 201),
            ]);

            $provider = new TwilioVoiceProvider([
                'sid' => 'test_account_sid_for_testing_only',
                'token' => 'test_auth_token_for_testing_only',
                'from' => '+15551111111',
            ]);

            $result = $provider->call('+15551234567', 'Test message');
            $this->assertTrue($result, "Status {$status} should be considered successful");
        }

        foreach ($failureStatuses as $status) {
            Http::fake([
                'api.twilio.com/*' => Http::response([
                    'sid' => 'CA1234567890abcdef1234567890abcdef',
                    'status' => $status,
                ], 201),
            ]);

            $provider = new TwilioVoiceProvider([
                'sid' => 'test_account_sid_for_testing_only',
                'token' => 'test_auth_token_for_testing_only',
                'from' => '+15551111111',
            ]);

            $result = $provider->call('+15551234567', 'Test message');
            $this->assertFalse($result, "Status {$status} should be considered failed");
        }
    }

    public function test_provider_gets_call_status_via_http_api(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'CA1234567890abcdef1234567890abcdef',
                'status' => 'completed',
                'direction' => 'outbound-api',
                'duration' => '45',
                'price' => '-0.02',
                'price_unit' => 'USD',
                'start_time' => 'Wed, 01 Dec 2023 12:00:00 +0000',
                'end_time' => 'Wed, 01 Dec 2023 12:00:45 +0000',
            ], 200),
        ]);

        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $status = $provider->getCallStatus('CA1234567890abcdef1234567890abcdef');

        $this->assertNotNull($status);
        $this->assertEquals('CA1234567890abcdef1234567890abcdef', $status['sid']);
        $this->assertEquals('completed', $status['status']);
        $this->assertEquals('outbound-api', $status['direction']);
        $this->assertEquals('45', $status['duration']);
        $this->assertEquals('-0.02', $status['price']);
        $this->assertEquals('USD', $status['price_unit']);
    }

    public function test_provider_handles_call_status_not_found(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response('Not Found', 404),
        ]);

        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $status = $provider->getCallStatus('invalid-call-id');

        $this->assertNull($status);
    }

    public function test_provider_validates_phone_numbers(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
            'default_country_code' => 'US',
        ]);

        $this->assertTrue($provider->isValidPhoneNumber('+15551234567'));
        $this->assertTrue($provider->isValidPhoneNumber('5551234567'));
        $this->assertFalse($provider->isValidPhoneNumber('invalid'));
    }

    public function test_provider_formats_phone_numbers(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
            'default_country_code' => 'US',
        ]);

        $formatted = $provider->formatPhoneNumber('(555) 123-4567');
        $this->assertEquals('+15551234567', $formatted);
    }

    public function test_provider_handles_message_too_long_error(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
            'max_message_length' => 10,
        ]);

        $this->expectException(VoiceProviderException::class);
        $this->expectExceptionMessage('Message length');

        $provider->call('+15551234567', 'This message is definitely too long for the limit');
    }

    public function test_provider_validates_configuration_before_calling(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => '',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $this->expectException(VoiceProviderException::class);
        $provider->call('+15551234567', 'Test message');
    }

    public function test_provider_handles_network_errors(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response('Server Error', 500),
        ]);

        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $result = $provider->call('+15551234567', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_prepares_phone_numbers_correctly(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'CA1234567890abcdef1234567890abcdef',
                'status' => 'queued',
            ], 201),
        ]);

        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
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
            $provider->call($input, 'Test message');

            Http::assertSent(function ($request) use ($expected) {
                return $request['To'] === $expected;
            });
        }
    }

    public function test_provider_gets_available_voices_for_language(): void
    {
        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $usVoices = $provider->getAvailableVoicesForLanguage('en-US');
        $this->assertContains('Polly.Joanna', $usVoices);
        $this->assertContains('Polly.Matthew', $usVoices);
        $this->assertContains('alice', $usVoices);

        $ukVoices = $provider->getAvailableVoicesForLanguage('en-GB');
        $this->assertContains('Polly.Emma', $ukVoices);
        $this->assertContains('Polly.Brian', $ukVoices);

        $unknownVoices = $provider->getAvailableVoicesForLanguage('unknown');
        $this->assertEquals(['Polly.Joanna'], $unknownVoices);
    }

    public function test_provider_handles_voice_settings_options(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'CA1234567890abcdef1234567890abcdef',
                'status' => 'queued',
            ], 201),
        ]);

        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $options = [
            'language' => 'es-ES',
            'voice' => 'man',
            'repeat_count' => 2,
        ];

        $result = $provider->call('+15551234567', 'Test message', $options);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return str_contains($request['Twiml'], 'voice="Polly.Matthew"') &&
                   str_contains($request['Twiml'], 'language="es-ES"') &&
                   str_contains($request['Twiml'], 'Again, Test message');
        });
    }

    public function test_provider_escapes_xml_characters_in_twiml(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'CA1234567890abcdef1234567890abcdef',
                'status' => 'queued',
            ], 201),
        ]);

        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $message = 'Your code is: <test> & "special" characters';
        $result = $provider->call('+15551234567', $message);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return str_contains($request['Twiml'], '&lt;test&gt; &amp; &quot;special&quot; characters');
        });
    }

    public function test_provider_handles_missing_call_sid_in_response(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'status' => 'queued',
                // Missing 'sid'
            ], 201),
        ]);

        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $result = $provider->call('+15551234567', 'Test message');

        $this->assertTrue($result); // Should still return true if status is success
    }

    public function test_provider_handles_malformed_json_response(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response('Invalid JSON response', 200),
        ]);

        $provider = new TwilioVoiceProvider([
            'sid' => 'test_account_sid_for_testing_only',
            'token' => 'test_auth_token_for_testing_only',
            'from' => '+15551111111',
        ]);

        $result = $provider->call('+15551234567', 'Test message');

        $this->assertFalse($result);
    }
}