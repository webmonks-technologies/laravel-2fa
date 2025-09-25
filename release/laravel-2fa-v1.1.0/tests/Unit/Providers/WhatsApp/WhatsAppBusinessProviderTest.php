<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Providers\WhatsApp;

use Illuminate\Support\Facades\Http;
use WebMonks\Laravel2FA\Tests\UnitTestCase;
use WebMonks\Laravel2FA\Exceptions\WhatsAppProviderException;
use WebMonks\Laravel2FA\Providers\WhatsApp\WhatsAppBusinessProvider;

class WhatsAppBusinessProviderTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Http::fake();
        parent::tearDown();
    }

    public function test_provider_name_is_whatsapp_business(): void
    {
        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $this->assertEquals('whatsapp_business', $provider->getName());
    }

    public function test_provider_validates_configuration(): void
    {
        $this->expectException(WhatsAppProviderException::class);
        $this->expectExceptionMessage('missing required configuration');

        new WhatsAppBusinessProvider([]);
    }

    public function test_provider_validates_required_fields(): void
    {
        $incompleteConfigs = [
            ['access_token' => 'test_access_token_for_testing_only'],
            ['phone_number_id' => '123456789012345'],
        ];

        foreach ($incompleteConfigs as $config) {
            try {
                new WhatsAppBusinessProvider($config);
                $this->fail('Expected WhatsAppProviderException for incomplete config');
            } catch (WhatsAppProviderException $e) {
                $this->assertStringContainsString('missing required configuration', $e->getMessage());
            }
        }
    }

    public function test_provider_is_configured_when_valid(): void
    {
        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $this->assertTrue($provider->isConfigured());
    }

    public function test_provider_gets_required_config(): void
    {
        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $required = $provider->getRequiredConfig();
        $this->assertEquals(['access_token', 'phone_number_id'], $required);
    }

    public function test_provider_gets_max_message_length(): void
    {
        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $this->assertEquals(4096, $provider->getMaxMessageLength());
    }

    public function test_provider_gets_custom_max_message_length(): void
    {
        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
            'max_message_length' => 2000,
        ]);

        $this->assertEquals(2000, $provider->getMaxMessageLength());
    }

    public function test_provider_sends_text_message_successfully(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'contacts' => [
                    [
                        'input' => '15551234567',
                        'wa_id' => '15551234567',
                    ],
                ],
                'messages' => [
                    [
                        'id' => 'wamid.HBgLMTU1MTIzNDU2NzgVAgASGBQzQTdGNEE4NzY3NDRFQTc5RTEwOAA=',
                    ],
                ],
            ], 200),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $result = $provider->send('+15551234567', 'Your verification code is: 123456');

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://graph.facebook.com/v18.0/123456789012345/messages' &&
                   $request->header('Authorization') === ['Bearer test_access_token_for_testing_only'] &&
                   $request->header('Content-Type') === ['application/json'] &&
                   $request['messaging_product'] === 'whatsapp' &&
                   $request['to'] === '15551234567' &&
                   $request['type'] === 'text' &&
                   $request['text']['body'] === 'Your verification code is: 123456';
        });
    }

    public function test_provider_handles_phone_number_formatting(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'test_message_id']],
            ], 200),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
            'default_country_code' => 'US',
        ]);

        $phoneNumbers = [
            '+15551234567' => '15551234567',
            '5551234567' => '15551234567',
            '(555) 123-4567' => '15551234567',
        ];

        foreach ($phoneNumbers as $input => $expected) {
            $provider->send($input, 'Test message');

            Http::assertSent(function ($request) use ($expected) {
                return $request['to'] === $expected;
            });
        }
    }

    public function test_provider_sends_template_message_successfully(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'test_template_message_id']],
            ], 200),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $result = $provider->sendTemplate('+15551234567', 'verification_code', ['123456']);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://graph.facebook.com/v18.0/123456789012345/messages' &&
                   $request['type'] === 'template' &&
                   $request['template']['name'] === 'verification_code' &&
                   $request['template']['language']['code'] === 'en_US' &&
                   $request['template']['components'][0]['type'] === 'body' &&
                   $request['template']['components'][0]['parameters'][0]['type'] === 'text' &&
                   $request['template']['components'][0]['parameters'][0]['text'] === '123456';
        });
    }

    public function test_provider_sends_template_message_with_custom_language(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'test_template_message_id']],
            ], 200),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $result = $provider->sendTemplate('+15551234567', 'verification_code', ['123456'], [
            'language' => 'es_ES',
        ]);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request['template']['language']['code'] === 'es_ES';
        });
    }

    public function test_provider_sends_template_message_without_parameters(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'test_template_message_id']],
            ], 200),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $result = $provider->sendTemplate('+15551234567', 'simple_template');

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request['template']['name'] === 'simple_template' &&
                   !isset($request['template']['components']);
        });
    }

    public function test_provider_sends_media_message_successfully(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'test_media_message_id']],
            ], 200),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $media = ['https://example.com/image.jpg'];
        $result = $provider->sendRichMessage('+15551234567', 'Check out this image!', $media);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request['type'] === 'image' &&
                   $request['image']['link'] === 'https://example.com/image.jpg' &&
                   $request['image']['caption'] === 'Check out this image!';
        });
    }

    public function test_provider_guesses_media_types_correctly(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'test_media_message_id']],
            ], 200),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $mediaTypes = [
            'https://example.com/image.jpg' => 'image',
            'https://example.com/video.mp4' => 'video',
            'https://example.com/audio.mp3' => 'audio',
            'https://example.com/document.pdf' => 'document',
            'https://example.com/unknown.xyz' => 'document',
        ];

        foreach ($mediaTypes as $mediaUrl => $expectedType) {
            $provider->sendRichMessage('+15551234567', 'Media message', [$mediaUrl]);

            Http::assertSent(function ($request) use ($expectedType) {
                return $request['type'] === $expectedType;
            });
        }
    }

    public function test_provider_handles_custom_media_type(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'test_media_message_id']],
            ], 200),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $media = ['https://example.com/file.unknown'];
        $options = ['media_type' => 'video'];

        $result = $provider->sendRichMessage('+15551234567', 'Custom type', $media, $options);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request['type'] === 'video' &&
                   $request['video']['link'] === 'https://example.com/file.unknown';
        });
    }

    public function test_provider_falls_back_to_text_when_no_media(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'test_text_message_id']],
            ], 200),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $result = $provider->sendRichMessage('+15551234567', 'Just text', []);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request['type'] === 'text' &&
                   $request['text']['body'] === 'Just text';
        });
    }

    public function test_provider_handles_api_errors(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => [
                    'message' => 'Invalid phone number format',
                    'type' => 'OAuthException',
                    'code' => 100,
                ],
            ], 400),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $result = $provider->send('invalid-phone', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_handles_network_errors(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response('Server Error', 500),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_uses_custom_api_version(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'test_message_id']],
            ], 200),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
            'version' => 'v19.0',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/v19.0/');
        });
    }

    public function test_provider_handles_message_too_long_error(): void
    {
        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
            'max_message_length' => 10,
        ]);

        $this->expectException(WhatsAppProviderException::class);
        $this->expectExceptionMessage('Message length');

        $provider->send('+15551234567', 'This message is definitely too long for the limit');
    }

    public function test_provider_validates_phone_numbers(): void
    {
        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
            'default_country_code' => 'US',
        ]);

        $this->assertTrue($provider->isValidPhoneNumber('+15551234567'));
        $this->assertTrue($provider->isValidPhoneNumber('5551234567'));
        $this->assertFalse($provider->isValidPhoneNumber('invalid'));
    }

    public function test_provider_formats_phone_numbers(): void
    {
        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
            'default_country_code' => 'US',
        ]);

        $formatted = $provider->formatPhoneNumber('(555) 123-4567');
        $this->assertEquals('+15551234567', $formatted);
    }

    public function test_provider_validates_configuration_before_sending(): void
    {
        $provider = new WhatsAppBusinessProvider([
            'access_token' => '',
            'phone_number_id' => '123456789012345',
        ]);

        $this->expectException(WhatsAppProviderException::class);
        $provider->send('+15551234567', 'Test message');
    }

    public function test_provider_returns_false_when_message_id_missing(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [
                    // No id field
                ],
            ], 200),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $result = $provider->send('+15551234567', 'Test message');

        $this->assertFalse($result);
    }

    public function test_provider_handles_empty_media_array(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'test_message_id']],
            ], 200),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $result = $provider->sendRichMessage('+15551234567', 'No media message', []);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request['type'] === 'text';
        });
    }

    public function test_provider_sends_media_without_caption(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'test_media_message_id']],
            ], 200),
        ]);

        $provider = new WhatsAppBusinessProvider([
            'access_token' => 'test_access_token_for_testing_only',
            'phone_number_id' => '123456789012345',
        ]);

        $media = ['https://example.com/image.jpg'];
        $result = $provider->sendRichMessage('+15551234567', '', $media);

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request['type'] === 'image' &&
                   $request['image']['link'] === 'https://example.com/image.jpg' &&
                   !isset($request['image']['caption']);
        });
    }
}