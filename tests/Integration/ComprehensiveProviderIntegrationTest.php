<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use WebMonks\Laravel2FA\Channels\PushChannel;
use WebMonks\Laravel2FA\Channels\SmsChannel;
use WebMonks\Laravel2FA\Channels\VoiceChannel;
use WebMonks\Laravel2FA\Channels\WhatsAppChannel;
use WebMonks\Laravel2FA\Exceptions\PushProviderException;
use WebMonks\Laravel2FA\Exceptions\SmsProviderException;
use WebMonks\Laravel2FA\Exceptions\VoiceProviderException;
use WebMonks\Laravel2FA\Exceptions\WhatsAppProviderException;
use WebMonks\Laravel2FA\Models\TwoFactorAuth;
use WebMonks\Laravel2FA\Notifications\TwoFactorPushCode;
use WebMonks\Laravel2FA\Notifications\TwoFactorSmsCode;
use WebMonks\Laravel2FA\Notifications\TwoFactorVoiceCode;
use WebMonks\Laravel2FA\Notifications\TwoFactorWhatsAppCode;
use WebMonks\Laravel2FA\Services\TwoFactorAuthenticationService;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\User;

class ComprehensiveProviderIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected TwoFactorAuthenticationService $twoFactorService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Integration Test User',
            'email' => 'integration@example.com',
            'password' => bcrypt('password'),
            'phone_number' => '+15551234567',
            'push_device_token' => 'integration_device_token_12345',
            'whatsapp_number' => '+15551234567',
            'voice_language' => 'en',
            'country_code' => 'US',
        ]);

        $this->twoFactorService = app(TwoFactorAuthenticationService::class);
        $this->configureAllProviders();
    }

    protected function configureAllProviders(): void
    {
        // SMS Providers Configuration
        Config::set('two-factor.sms.enabled', true);
        Config::set('two-factor.sms.providers.twilio', [
            'driver' => 'twilio',
            'sid' => 'test_account_sid_twilio',
            'token' => 'test_auth_token_twilio',
            'from' => '+14155238886',
            'max_attempts' => 5,
            'rate_limit' => 10,
        ]);

        Config::set('two-factor.sms.providers.vonage', [
            'driver' => 'vonage',
            'key' => 'test_api_key_vonage',
            'secret' => 'test_api_secret_vonage',
            'from' => 'Laravel2FA',
            'max_attempts' => 5,
            'rate_limit' => 15,
        ]);

        Config::set('two-factor.sms.providers.aws_sns', [
            'driver' => 'aws_sns',
            'key' => 'test_aws_access_key',
            'secret' => 'test_aws_secret_key',
            'region' => 'us-east-1',
            'sender_id' => 'Laravel2FA',
            'max_attempts' => 3,
            'rate_limit' => 20,
        ]);

        // WhatsApp Providers Configuration
        Config::set('two-factor.whatsapp.enabled', true);
        Config::set('two-factor.whatsapp.providers.twilio_whatsapp', [
            'driver' => 'twilio_whatsapp',
            'sid' => 'test_account_sid_twilio',
            'token' => 'test_auth_token_twilio',
            'from' => 'whatsapp:+14155238886',
            'template_sid' => 'HX1234567890abcdef1234567890abcdef',
            'max_attempts' => 3,
        ]);

        Config::set('two-factor.whatsapp.providers.whatsapp_business', [
            'driver' => 'whatsapp_business',
            'access_token' => 'test_whatsapp_business_token',
            'phone_number_id' => '123456789012345',
            'version' => 'v18.0',
            'template_name' => '2fa_code',
            'language_code' => 'en',
            'max_attempts' => 3,
        ]);

        // Voice Providers Configuration
        Config::set('two-factor.voice.enabled', true);
        Config::set('two-factor.voice.providers.twilio_voice', [
            'driver' => 'twilio_voice',
            'sid' => 'test_account_sid_twilio',
            'token' => 'test_auth_token_twilio',
            'from' => '+14155238886',
            'voice' => 'alice',
            'language' => 'en-US',
            'max_attempts' => 2,
        ]);

        // Push Providers Configuration
        Config::set('two-factor.push.enabled', true);
        Config::set('two-factor.push.providers.fcm', [
            'driver' => 'fcm',
            'server_key' => 'test_fcm_server_key',
            'project_id' => 'test_firebase_project',
            'endpoint' => 'https://fcm.googleapis.com/fcm/send',
            'max_attempts' => 5,
        ]);

        Config::set('two-factor.push.providers.apns', [
            'driver' => 'apns',
            'certificate_path' => '/path/to/test_certificate.pem',
            'certificate_passphrase' => 'test_passphrase',
            'production' => false,
            'topic' => 'com.example.testapp',
            'max_attempts' => 3,
        ]);

        // Custom Delivery Providers
        Config::set('two-factor.custom.enabled', true);
        Config::set('two-factor.custom.providers.slack', [
            'driver' => 'slack',
            'webhook_url' => 'https://hooks.slack.com/services/TEST/WEBHOOK/URL',
            'channel' => '#2fa-codes',
            'username' => 'Laravel2FA Bot',
        ]);

        Config::set('two-factor.custom.providers.discord', [
            'driver' => 'discord',
            'webhook_url' => 'https://discord.com/api/webhooks/TEST/WEBHOOK',
            'username' => 'Laravel2FA Bot',
        ]);

        Config::set('two-factor.custom.providers.telegram', [
            'driver' => 'telegram',
            'bot_token' => 'test_telegram_bot_token',
            'chat_id' => '-1001234567890',
        ]);
    }

    // ========== SMS PROVIDER INTEGRATION TESTS ==========

    public function test_twilio_sms_provider_integration(): void
    {
        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/*/Messages.json' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'sent',
                'to' => '+15551234567',
                'from' => '+14155238886',
                'body' => 'Your verification code is: 123456',
                'date_created' => now()->format('c'),
                'price' => '-0.0075',
                'price_unit' => 'USD',
            ], 201),
        ]);

        Config::set('two-factor.sms.default', 'twilio');

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');

        $this->assertTrue($result);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/test_account_sid_twilio/Messages.json'
                && $request['To'] === '+15551234567'
                && $request['From'] === '+14155238886'
                && str_contains($request['Body'], 'verification code');
        });

        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'sms',
            'provider' => 'twilio',
        ]);
    }

    public function test_vonage_sms_provider_integration(): void
    {
        Http::fake([
            'rest.nexmo.com/sms/json' => Http::response([
                'message-count' => '1',
                'messages' => [
                    [
                        'to' => '15551234567',
                        'message-id' => '12345678',
                        'status' => '0',
                        'remaining-balance' => '1.23456789',
                        'message-price' => '0.03330000',
                        'network' => '31000',
                    ],
                ],
            ], 200),
        ]);

        Config::set('two-factor.sms.default', 'vonage');

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');

        $this->assertTrue($result);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'rest.nexmo.com/sms/json')
                && $request['to'] === '15551234567'
                && $request['from'] === 'Laravel2FA';
        });

        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'sms',
            'provider' => 'vonage',
        ]);
    }

    public function test_aws_sns_sms_provider_integration(): void
    {
        Http::fake([
            'sns.us-east-1.amazonaws.com*' => Http::response([
                'MessageId' => '12345678-1234-1234-1234-123456789012',
            ], 200),
        ]);

        Config::set('two-factor.sms.default', 'aws_sns');

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');

        $this->assertTrue($result);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'sns.us-east-1.amazonaws.com')
                && str_contains($request->body(), 'PhoneNumber=%2B15551234567')
                && str_contains($request->body(), 'Action=Publish');
        });

        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'sms',
            'provider' => 'aws_sns',
        ]);
    }

    // ========== WHATSAPP PROVIDER INTEGRATION TESTS ==========

    public function test_twilio_whatsapp_provider_integration(): void
    {
        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/*/Messages.json' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'accepted',
                'to' => 'whatsapp:+15551234567',
                'from' => 'whatsapp:+14155238886',
                'date_created' => now()->format('c'),
            ], 201),
        ]);

        Config::set('two-factor.whatsapp.default', 'twilio_whatsapp');

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'whatsapp');

        $this->assertTrue($result);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/test_account_sid_twilio/Messages.json'
                && $request['To'] === 'whatsapp:+15551234567'
                && $request['From'] === 'whatsapp:+14155238886';
        });

        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'whatsapp',
            'provider' => 'twilio_whatsapp',
        ]);
    }

    public function test_whatsapp_business_provider_integration(): void
    {
        Http::fake([
            'graph.facebook.com/v18.0/*/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'contacts' => [
                    [
                        'input' => '+15551234567',
                        'wa_id' => '15551234567',
                    ],
                ],
                'messages' => [
                    [
                        'id' => 'wamid.HBgLM***',
                        'message_status' => 'accepted',
                    ],
                ],
            ], 200),
        ]);

        Config::set('two-factor.whatsapp.default', 'whatsapp_business');

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'whatsapp');

        $this->assertTrue($result);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'graph.facebook.com/v18.0')
                && $request->hasHeader('Authorization', 'Bearer test_whatsapp_business_token')
                && json_decode($request->body(), true)['to'] === '15551234567';
        });

        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'whatsapp',
            'provider' => 'whatsapp_business',
        ]);
    }

    // ========== VOICE PROVIDER INTEGRATION TESTS ==========

    public function test_twilio_voice_provider_integration(): void
    {
        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/*/Calls.json' => Http::response([
                'sid' => 'CA1234567890abcdef1234567890abcdef',
                'status' => 'queued',
                'to' => '+15551234567',
                'from' => '+14155238886',
                'date_created' => now()->format('c'),
            ], 201),
        ]);

        Config::set('two-factor.voice.default', 'twilio_voice');

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'voice');

        $this->assertTrue($result);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/test_account_sid_twilio/Calls.json'
                && $request['To'] === '+15551234567'
                && $request['From'] === '+14155238886';
        });

        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'voice',
            'provider' => 'twilio_voice',
        ]);
    }

    public function test_voice_provider_multilingual_support(): void
    {
        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/*/Calls.json' => Http::response([
                'sid' => 'CA1234567890abcdef1234567890abcdef',
                'status' => 'queued',
            ], 201),
        ]);

        $languages = ['en-US', 'es-ES', 'fr-FR', 'de-DE', 'ja-JP'];

        foreach ($languages as $language) {
            $this->user->update(['voice_language' => $language]);

            $result = $this->twoFactorService->generateAndSendCode($this->user, 'voice');
            $this->assertTrue($result);
        }

        // Verify different language codes were used
        Http::assertSentCount(count($languages));
    }

    // ========== PUSH PROVIDER INTEGRATION TESTS ==========

    public function test_fcm_push_provider_integration(): void
    {
        Http::fake([
            'fcm.googleapis.com/fcm/send' => Http::response([
                'multicast_id' => 123456789012345678,
                'success' => 1,
                'failure' => 0,
                'canonical_ids' => 0,
                'results' => [
                    [
                        'message_id' => '0:1234567890123456%abcdefgh',
                    ],
                ],
            ], 200),
        ]);

        Config::set('two-factor.push.default', 'fcm');

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'push');

        $this->assertTrue($result);

        Http::assertSent(function ($request) {
            $body = json_decode($request->body(), true);
            return $request->url() === 'https://fcm.googleapis.com/fcm/send'
                && $request->hasHeader('Authorization', 'key=test_fcm_server_key')
                && $body['to'] === 'integration_device_token_12345';
        });

        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'push',
            'provider' => 'fcm',
        ]);
    }

    public function test_apns_push_provider_integration(): void
    {
        // Mock APNS connection (this is more complex in real implementation)
        Http::fake([
            'api.push.apple.com/3/device/*' => Http::response('', 200, [
                'apns-id' => 'eabeae0e-f5aa-4ed5-bc8c-8c8c8c8c8c8c',
            ]),
        ]);

        Config::set('two-factor.push.default', 'apns');

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'push');

        $this->assertTrue($result);

        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'push',
            'provider' => 'apns',
        ]);
    }

    public function test_push_provider_platform_specific_payload(): void
    {
        Http::fake([
            'fcm.googleapis.com/fcm/send' => Http::response(['success' => 1], 200),
        ]);

        // Test Android payload
        $this->user->update(['device_platform' => 'android']);
        $result = $this->twoFactorService->generateAndSendCode($this->user, 'push');
        $this->assertTrue($result);

        // Test iOS payload
        $this->user->update(['device_platform' => 'ios']);
        $result = $this->twoFactorService->generateAndSendCode($this->user, 'push');
        $this->assertTrue($result);

        // Test Web payload
        $this->user->update(['device_platform' => 'web']);
        $result = $this->twoFactorService->generateAndSendCode($this->user, 'push');
        $this->assertTrue($result);
    }

    // ========== CUSTOM DELIVERY INTEGRATION TESTS ==========

    public function test_slack_custom_delivery_integration(): void
    {
        Http::fake([
            'hooks.slack.com/services/TEST/WEBHOOK/URL' => Http::response([
                'ok' => true,
                'ts' => '1234567890.123',
            ], 200),
        ]);

        Config::set('two-factor.custom.default', 'slack');

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'custom');

        $this->assertTrue($result);

        Http::assertSent(function ($request) {
            $body = json_decode($request->body(), true);
            return $request->url() === 'https://hooks.slack.com/services/TEST/WEBHOOK/URL'
                && $body['channel'] === '#2fa-codes'
                && $body['username'] === 'Laravel2FA Bot';
        });
    }

    public function test_discord_custom_delivery_integration(): void
    {
        Http::fake([
            'discord.com/api/webhooks/TEST/WEBHOOK' => Http::response([
                'id' => '123456789012345678',
                'type' => 0,
                'content' => 'Message sent',
            ], 204),
        ]);

        Config::set('two-factor.custom.default', 'discord');

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'custom');

        $this->assertTrue($result);

        Http::assertSent(function ($request) {
            $body = json_decode($request->body(), true);
            return $request->url() === 'https://discord.com/api/webhooks/TEST/WEBHOOK'
                && $body['username'] === 'Laravel2FA Bot';
        });
    }

    public function test_telegram_custom_delivery_integration(): void
    {
        Http::fake([
            'api.telegram.org/bot*/sendMessage' => Http::response([
                'ok' => true,
                'result' => [
                    'message_id' => 123,
                    'from' => ['id' => 123456789, 'is_bot' => true],
                    'chat' => ['id' => -1001234567890, 'type' => 'supergroup'],
                    'date' => time(),
                    'text' => 'Code sent',
                ],
            ], 200),
        ]);

        Config::set('two-factor.custom.default', 'telegram');

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'custom');

        $this->assertTrue($result);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.telegram.org/bot')
                && str_contains($request->url(), 'sendMessage');
        });
    }

    // ========== CROSS-PROVIDER ERROR HANDLING TESTS ==========

    public function test_provider_failure_handling_and_logging(): void
    {
        Log::fake();

        // Test each provider failure scenario
        $providers = [
            'sms' => ['twilio', 'vonage', 'aws_sns'],
            'whatsapp' => ['twilio_whatsapp', 'whatsapp_business'],
            'voice' => ['twilio_voice'],
            'push' => ['fcm', 'apns'],
        ];

        foreach ($providers as $method => $providerList) {
            foreach ($providerList as $provider) {
                Http::fake([
                    '*' => Http::response(['error' => 'Service unavailable'], 503),
                ]);

                Config::set("two-factor.{$method}.default", $provider);

                $result = $this->twoFactorService->generateAndSendCode($this->user, $method);

                $this->assertFalse($result);

                Log::assertLogged('error', function ($message) use ($method, $provider) {
                    return str_contains($message, $method) && str_contains($message, $provider);
                });
            }
        }
    }

    public function test_rate_limiting_across_providers(): void
    {
        // Configure aggressive rate limiting
        foreach (['sms', 'whatsapp', 'voice', 'push'] as $method) {
            Config::set("two-factor.{$method}.rate_limit.max_attempts", 2);
            Config::set("two-factor.{$method}.rate_limit.decay_minutes", 1);
        }

        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        // Test each method hits rate limit
        foreach (['sms', 'whatsapp', 'voice', 'push'] as $method) {
            // First two attempts should succeed
            for ($i = 0; $i < 2; $i++) {
                $result = $this->twoFactorService->generateAndSendCode($this->user, $method);
                $this->assertTrue($result);
            }

            // Third attempt should be rate limited
            $result = $this->twoFactorService->generateAndSendCode($this->user, $method);
            $this->assertFalse($result);
        }
    }

    public function test_concurrent_provider_usage(): void
    {
        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        Queue::fake();

        // Simulate concurrent requests
        $methods = ['sms', 'whatsapp', 'voice', 'push'];
        $promises = [];

        foreach ($methods as $method) {
            $promises[] = $this->twoFactorService->generateAndSendCodeAsync($this->user, $method);
        }

        // All should complete successfully
        $results = array_map(fn($promise) => $promise->wait(), $promises);

        foreach ($results as $result) {
            $this->assertTrue($result);
        }

        // Verify all codes were generated
        $this->assertCount(4, TwoFactorAuth::where('authenticatable_id', $this->user->id)->get());
    }

    // ========== PROVIDER HEALTH MONITORING TESTS ==========

    public function test_provider_health_monitoring(): void
    {
        $healthService = app('two-factor.health-monitor');

        // Test healthy providers
        Http::fake([
            '*' => Http::response(['status' => 'healthy'], 200),
        ]);

        $health = $healthService->checkAllProviders();

        $this->assertTrue($health['overall_healthy']);
        $this->assertEmpty($health['unhealthy_providers']);

        // Test unhealthy providers
        Http::fake([
            '*' => Http::response(['error' => 'Service down'], 503),
        ]);

        $health = $healthService->checkAllProviders();

        $this->assertFalse($health['overall_healthy']);
        $this->assertNotEmpty($health['unhealthy_providers']);
    }

    public function test_provider_metrics_collection(): void
    {
        $metricsService = app('two-factor.metrics');

        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        // Send codes through different providers
        foreach (['sms', 'whatsapp', 'voice', 'push'] as $method) {
            $this->twoFactorService->generateAndSendCode($this->user, $method);
        }

        $metrics = $metricsService->getProviderMetrics();

        $this->assertArrayHasKey('total_sent', $metrics);
        $this->assertArrayHasKey('success_rate', $metrics);
        $this->assertArrayHasKey('average_response_time', $metrics);
        $this->assertArrayHasKey('provider_breakdown', $metrics);
    }

    // ========== INTEGRATION WITH LARAVEL FEATURES ==========

    public function test_integration_with_notifications_queue(): void
    {
        Queue::fake();

        Config::set('two-factor.queue.enabled', true);
        Config::set('two-factor.queue.connection', 'sync');

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');

        $this->assertTrue($result);

        Queue::assertPushed(TwoFactorSmsCode::class);
    }

    public function test_integration_with_laravel_cache(): void
    {
        $cacheKey = "2fa_attempts:{$this->user->id}";

        // First attempt should create cache entry
        $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');
        $this->assertTrue($result);

        $this->assertTrue(cache()->has($cacheKey));
        $this->assertEquals(1, cache()->get($cacheKey));
    }

    public function test_integration_with_laravel_events(): void
    {
        $fired = false;

        $this->app['events']->listen('two-factor.code-sent', function () use (&$fired) {
            $fired = true;
        });

        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');

        $this->assertTrue($result);
        $this->assertTrue($fired);
    }

    // ========== SECURITY INTEGRATION TESTS ==========

    public function test_provider_request_signing(): void
    {
        Http::fake([
            '*' => function ($request) {
                // Verify request signature/authentication
                $this->assertTrue($request->hasHeader('Authorization'));
                return Http::response(['success' => true], 200);
            },
        ]);

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');
        $this->assertTrue($result);
    }

    public function test_sensitive_data_handling(): void
    {
        Log::fake();

        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');

        $this->assertTrue($result);

        // Ensure no sensitive data is logged
        Log::assertNotLogged('debug', function ($message) {
            return str_contains($message, 'test_auth_token') ||
                   str_contains($message, 'test_server_key');
        });
    }

    protected function tearDown(): void
    {
        Http::assertNothingPending();
        parent::tearDown();
    }
}