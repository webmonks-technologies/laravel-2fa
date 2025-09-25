<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use WebMonks\Laravel2FA\Models\TwoFactorAuth;
use WebMonks\Laravel2FA\Services\TwoFactorAuthenticationService;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\User;

class CrossProviderFallbackIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected TwoFactorAuthenticationService $twoFactorService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Fallback Test User',
            'email' => 'fallback@example.com',
            'password' => bcrypt('password'),
            'phone_number' => '+15551234567',
            'push_device_token' => 'fallback_device_token_12345',
            'country_code' => 'US',
            'timezone' => 'America/New_York',
        ]);

        $this->twoFactorService = app(TwoFactorAuthenticationService::class);
        $this->configureFallbackStrategies();
    }

    protected function configureFallbackStrategies(): void
    {
        // Global Fallback Configuration
        Config::set('two-factor.fallback.enabled', true);
        Config::set('two-factor.fallback.max_retry_attempts', 3);
        Config::set('two-factor.fallback.retry_delay_seconds', 2);
        Config::set('two-factor.fallback.circuit_breaker.enabled', true);
        Config::set('two-factor.fallback.circuit_breaker.failure_threshold', 5);
        Config::set('two-factor.fallback.circuit_breaker.recovery_timeout', 300);

        // Provider Chain Configurations
        Config::set('two-factor.fallback.chains', [
            'primary' => ['whatsapp', 'sms', 'push'],
            'cost_optimized' => ['push', 'sms', 'whatsapp'],
            'reliability_first' => ['sms', 'whatsapp', 'voice', 'push'],
            'global_reach' => ['sms', 'push', 'whatsapp', 'voice'],
        ]);

        // Geographic Routing
        Config::set('two-factor.fallback.geographic_routing.enabled', true);
        Config::set('two-factor.fallback.geographic_routing.chains', [
            'US' => ['whatsapp', 'sms', 'push', 'voice'],
            'EU' => ['sms', 'whatsapp', 'push', 'voice'],
            'APAC' => ['push', 'sms', 'whatsapp', 'voice'],
            'LATAM' => ['whatsapp', 'push', 'sms', 'voice'],
            'Africa' => ['sms', 'push', 'whatsapp', 'voice'],
        ]);

        // Time-based Routing
        Config::set('two-factor.fallback.time_based_routing.enabled', true);
        Config::set('two-factor.fallback.time_based_routing.business_hours', [
            'start' => '09:00',
            'end' => '17:00',
            'timezone' => 'America/New_York',
        ]);

        Config::set('two-factor.fallback.time_based_routing.chains', [
            'business_hours' => ['whatsapp', 'voice', 'sms', 'push'],
            'off_hours' => ['push', 'sms', 'whatsapp'],
        ]);

        // Provider Health Monitoring
        Config::set('two-factor.fallback.health_monitoring.enabled', true);
        Config::set('two-factor.fallback.health_monitoring.check_interval', 60);
        Config::set('two-factor.fallback.health_monitoring.failure_threshold', 0.8);

        $this->configureAllProviders();
    }

    protected function configureAllProviders(): void
    {
        // SMS Providers
        Config::set('two-factor.sms.enabled', true);
        Config::set('two-factor.sms.default', 'twilio');
        Config::set('two-factor.sms.providers.twilio.driver', 'twilio');
        Config::set('two-factor.sms.providers.vonage.driver', 'vonage');
        Config::set('two-factor.sms.providers.aws_sns.driver', 'aws_sns');

        // WhatsApp Providers
        Config::set('two-factor.whatsapp.enabled', true);
        Config::set('two-factor.whatsapp.default', 'twilio_whatsapp');
        Config::set('two-factor.whatsapp.providers.twilio_whatsapp.driver', 'twilio_whatsapp');
        Config::set('two-factor.whatsapp.providers.whatsapp_business.driver', 'whatsapp_business');

        // Voice Providers
        Config::set('two-factor.voice.enabled', true);
        Config::set('two-factor.voice.default', 'twilio_voice');
        Config::set('two-factor.voice.providers.twilio_voice.driver', 'twilio_voice');

        // Push Providers
        Config::set('two-factor.push.enabled', true);
        Config::set('two-factor.push.default', 'fcm');
        Config::set('two-factor.push.providers.fcm.driver', 'fcm');
        Config::set('two-factor.push.providers.apns.driver', 'apns');
    }

    // ========== WATERFALL FALLBACK STRATEGY TESTS ==========

    public function test_waterfall_fallback_success_on_first_provider(): void
    {
        Config::set('two-factor.fallback.strategy', 'waterfall');
        Config::set('two-factor.fallback.chain', 'primary');

        // Mock successful WhatsApp response
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'accepted',
            ], 201),
        ]);

        Log::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should use WhatsApp (first in chain)
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'whatsapp',
        ]);

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Fallback successful on first provider: whatsapp');
        });
    }

    public function test_waterfall_fallback_through_complete_chain(): void
    {
        Config::set('two-factor.fallback.strategy', 'waterfall');
        Config::set('two-factor.fallback.chain', 'primary');

        // Mock sequential failures then success
        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/*/Messages.json' => Http::sequence()
                ->push(['error' => 'WhatsApp service unavailable'], 503) // WhatsApp fails
                ->push(['error' => 'SMS service unavailable'], 503)     // SMS fails
                ->push(['success' => true, 'message_id' => 'push_123'], 200), // Push succeeds
            'fcm.googleapis.com/*' => Http::response([
                'success' => 1,
                'message_id' => 'fcm_message_123',
            ], 200),
        ]);

        Log::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should eventually use Push (last in chain)
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'push',
        ]);

        // Verify all attempts were logged
        Log::assertLogged('warning', function ($message) {
            return str_contains($message, 'whatsapp provider failed, trying next in chain');
        });

        Log::assertLogged('warning', function ($message) {
            return str_contains($message, 'sms provider failed, trying next in chain');
        });

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Fallback successful on provider: push');
        });
    }

    public function test_waterfall_fallback_complete_failure(): void
    {
        Config::set('two-factor.fallback.strategy', 'waterfall');
        Config::set('two-factor.fallback.chain', 'primary');

        // Mock all providers failing
        Http::fake([
            '*' => Http::response(['error' => 'Service unavailable'], 503),
        ]);

        Log::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertFalse($result);

        Log::assertLogged('error', function ($message) {
            return str_contains($message, 'All fallback providers failed for chain: primary');
        });

        // Should not create any database records for failed attempts
        $this->assertDatabaseMissing('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
        ]);
    }

    // ========== PARALLEL FALLBACK STRATEGY TESTS ==========

    public function test_parallel_fallback_fastest_wins(): void
    {
        Config::set('two-factor.fallback.strategy', 'parallel');
        Config::set('two-factor.fallback.chain', 'primary');
        Config::set('two-factor.fallback.parallel.timeout_seconds', 10);

        // Mock different response times
        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/*/Messages.json' => Http::response([
                'sid' => 'whatsapp_123',
                'status' => 'accepted',
            ], 201)->delay(3000), // 3 second delay

            'fcm.googleapis.com/*' => Http::response([
                'success' => 1,
                'message_id' => 'push_123',
            ], 200)->delay(1000), // 1 second delay (fastest)
        ]);

        Queue::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Push should win due to faster response
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'push',
        ]);
    }

    public function test_parallel_fallback_partial_failures(): void
    {
        Config::set('two-factor.fallback.strategy', 'parallel');
        Config::set('two-factor.fallback.chain', 'primary');

        // Mock mixed responses
        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/*/Messages.json' => Http::sequence()
                ->push(['error' => 'WhatsApp failed'], 503)
                ->push(['sid' => 'sms_123', 'status' => 'sent'], 201),
            'fcm.googleapis.com/*' => Http::response(['error' => 'FCM failed'], 503),
        ]);

        Log::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // SMS should succeed
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'sms',
        ]);

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Parallel fallback successful with provider: sms');
        });
    }

    // ========== SMART FALLBACK STRATEGY TESTS ==========

    public function test_smart_fallback_considers_success_rates(): void
    {
        Config::set('two-factor.fallback.strategy', 'smart');
        Config::set('two-factor.fallback.smart.learning_enabled', true);

        // Simulate historical success rates
        Cache::put('2fa_provider_success_rates', [
            'whatsapp' => 0.65, // 65% success rate
            'sms' => 0.95,      // 95% success rate
            'push' => 0.80,     // 80% success rate
        ]);

        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/*/Messages.json' => Http::response([
                'sid' => 'sms_123',
                'status' => 'sent',
            ], 201),
        ]);

        Log::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should choose SMS first due to highest success rate
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'sms',
        ]);

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Smart fallback selected provider: sms based on success rate');
        });
    }

    public function test_smart_fallback_considers_user_preferences(): void
    {
        Config::set('two-factor.fallback.strategy', 'smart');
        Config::set('two-factor.fallback.smart.consider_user_preference', true);

        $this->user->update(['preferred_2fa_method' => 'push']);

        Http::fake([
            'fcm.googleapis.com/*' => Http::response([
                'success' => 1,
                'message_id' => 'push_123',
            ], 200),
        ]);

        Log::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should honor user preference
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'push',
        ]);

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Smart fallback honored user preference: push');
        });
    }

    public function test_smart_fallback_considers_cost_optimization(): void
    {
        Config::set('two-factor.fallback.strategy', 'smart');
        Config::set('two-factor.fallback.smart.cost_optimization.enabled', true);
        Config::set('two-factor.fallback.smart.cost_optimization.weight', 0.3);

        Config::set('two-factor.fallback.provider_costs', [
            'whatsapp' => 0.05, // $0.05 per message
            'sms' => 0.01,      // $0.01 per message
            'push' => 0.001,    // $0.001 per message (cheapest)
        ]);

        Http::fake([
            'fcm.googleapis.com/*' => Http::response([
                'success' => 1,
                'message_id' => 'push_123',
            ], 200),
        ]);

        Log::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should choose push for cost optimization
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'push',
        ]);

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Smart fallback optimized for cost: push');
        });
    }

    // ========== GEOGRAPHIC ROUTING TESTS ==========

    public function test_geographic_routing_us_users(): void
    {
        Config::set('two-factor.fallback.strategy', 'geographic');
        $this->user->update(['country_code' => 'US']);

        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'whatsapp_123',
                'status' => 'accepted',
            ], 201),
        ]);

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // US users should get WhatsApp first
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'whatsapp',
        ]);
    }

    public function test_geographic_routing_eu_users(): void
    {
        Config::set('two-factor.fallback.strategy', 'geographic');
        $this->user->update(['country_code' => 'DE']);

        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'sms_123',
                'status' => 'sent',
            ], 201),
        ]);

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // EU users should get SMS first
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'sms',
        ]);
    }

    public function test_geographic_routing_apac_users(): void
    {
        Config::set('two-factor.fallback.strategy', 'geographic');
        $this->user->update(['country_code' => 'JP']);

        Http::fake([
            'fcm.googleapis.com/*' => Http::response([
                'success' => 1,
                'message_id' => 'push_123',
            ], 200),
        ]);

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // APAC users should get Push first
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'push',
        ]);
    }

    // ========== TIME-BASED ROUTING TESTS ==========

    public function test_time_based_routing_business_hours(): void
    {
        Config::set('two-factor.fallback.strategy', 'time_based');

        // Set time to 2 PM EST (business hours)
        $this->travelTo(now()->setTime(14, 0)->setTimezone('America/New_York'));

        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'whatsapp_123',
                'status' => 'accepted',
            ], 201),
        ]);

        Log::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Business hours should prioritize WhatsApp
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'whatsapp',
        ]);

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Time-based routing: business_hours chain selected');
        });
    }

    public function test_time_based_routing_off_hours(): void
    {
        Config::set('two-factor.fallback.strategy', 'time_based');

        // Set time to 11 PM EST (off hours)
        $this->travelTo(now()->setTime(23, 0)->setTimezone('America/New_York'));

        Http::fake([
            'fcm.googleapis.com/*' => Http::response([
                'success' => 1,
                'message_id' => 'push_123',
            ], 200),
        ]);

        Log::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Off hours should prioritize Push
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'push',
        ]);

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Time-based routing: off_hours chain selected');
        });
    }

    // ========== CIRCUIT BREAKER TESTS ==========

    public function test_circuit_breaker_opens_after_failures(): void
    {
        Config::set('two-factor.fallback.circuit_breaker.enabled', true);
        Config::set('two-factor.fallback.circuit_breaker.failure_threshold', 3);

        // Simulate multiple failures for WhatsApp
        Http::fake([
            'api.twilio.com/*' => Http::response(['error' => 'Service down'], 503),
            'fcm.googleapis.com/*' => Http::response(['success' => 1], 200),
        ]);

        Log::fake();

        // Generate enough failures to trigger circuit breaker
        for ($i = 0; $i < 4; $i++) {
            $this->twoFactorService->generateAndSendCodeWithFallback($this->user);
        }

        Log::assertLogged('warning', function ($message) {
            return str_contains($message, 'Circuit breaker opened for provider: whatsapp');
        });

        // Next attempt should skip WhatsApp entirely
        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);
        $this->assertTrue($result);

        // Should use fallback provider (push)
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'push',
        ]);

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Skipping whatsapp due to open circuit breaker');
        });
    }

    public function test_circuit_breaker_recovery_after_timeout(): void
    {
        Config::set('two-factor.fallback.circuit_breaker.enabled', true);
        Config::set('two-factor.fallback.circuit_breaker.failure_threshold', 2);
        Config::set('two-factor.fallback.circuit_breaker.recovery_timeout', 60);

        // Trip circuit breaker
        Http::fake(['*' => Http::response(['error' => 'Service down'], 503)]);

        for ($i = 0; $i < 3; $i++) {
            $this->twoFactorService->generateAndSendCodeWithFallback($this->user);
        }

        // Fast forward past recovery timeout
        $this->travel(65)->seconds();

        // Mock successful response for recovery test
        Http::fake([
            'api.twilio.com/*' => Http::response(['sid' => 'test_123', 'status' => 'sent'], 201),
        ]);

        Log::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);
        $this->assertTrue($result);

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Circuit breaker recovery test successful for provider: whatsapp');
        });
    }

    // ========== PROVIDER HEALTH MONITORING TESTS ==========

    public function test_health_monitoring_marks_unhealthy_providers(): void
    {
        $healthService = app('two-factor.health-monitor');

        // Mock health check failures
        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/test_account_sid_twilio.json' => Http::response(['error' => 'Unauthorized'], 401),
            'rest.nexmo.com/account/get-balance' => Http::response(['error' => 'Service unavailable'], 503),
            'fcm.googleapis.com/fcm/send' => Http::response(['success' => 1], 200),
        ]);

        $healthService->performHealthChecks();

        // Test fallback respects health status
        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);
        $this->assertTrue($result);

        // Should skip unhealthy providers and use healthy one
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'push', // Only healthy provider
        ]);
    }

    // ========== RETRY LOGIC TESTS ==========

    public function test_retry_logic_with_exponential_backoff(): void
    {
        Config::set('two-factor.fallback.retry.enabled', true);
        Config::set('two-factor.fallback.retry.max_attempts', 3);
        Config::set('two-factor.fallback.retry.backoff_strategy', 'exponential');
        Config::set('two-factor.fallback.retry.base_delay_ms', 100);

        // Mock temporary failures then success
        Http::fake([
            'api.twilio.com/*' => Http::sequence()
                ->push(['error' => 'Rate limited'], 429)
                ->push(['error' => 'Temporary failure'], 503)
                ->push(['sid' => 'success_123', 'status' => 'sent'], 201),
        ]);

        Log::fake();
        $start = microtime(true);

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $duration = microtime(true) - $start;
        $this->assertTrue($result);

        // Should have taken time due to exponential backoff
        $this->assertGreaterThan(0.3, $duration); // At least 300ms for backoffs

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Retry attempt') && str_contains($message, 'exponential backoff');
        });
    }

    // ========== COMPREHENSIVE INTEGRATION TESTS ==========

    public function test_complete_fallback_integration_scenario(): void
    {
        // Configure complex scenario
        Config::set('two-factor.fallback.strategy', 'smart');
        Config::set('two-factor.fallback.geographic_routing.enabled', true);
        Config::set('two-factor.fallback.time_based_routing.enabled', true);
        Config::set('two-factor.fallback.circuit_breaker.enabled', true);
        Config::set('two-factor.fallback.health_monitoring.enabled', true);

        $this->user->update([
            'country_code' => 'US',
            'preferred_2fa_method' => 'whatsapp',
        ]);

        // Set business hours
        $this->travelTo(now()->setTime(14, 0)->setTimezone('America/New_York'));

        // Mock scenario: WhatsApp fails, SMS succeeds
        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/*/Messages.json' => Http::sequence()
                ->push(['error' => 'WhatsApp template failed'], 400) // WhatsApp fails
                ->push(['sid' => 'sms_success_123', 'status' => 'sent'], 201), // SMS succeeds
        ]);

        Log::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should fallback to SMS
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'sms',
        ]);

        // Comprehensive logging verification
        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Geographic routing: US selected chain');
        });

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Time-based routing: business_hours');
        });

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Smart fallback considering user preference: whatsapp');
        });

        Log::assertLogged('warning', function ($message) {
            return str_contains($message, 'whatsapp provider failed, attempting fallback to sms');
        });

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Fallback successful: sms provider delivered code');
        });
    }

    public function test_fallback_metrics_and_analytics_collection(): void
    {
        $metricsCollector = app('two-factor.metrics-collector');

        // Simulate various fallback scenarios
        Http::fake([
            'api.twilio.com/*' => Http::sequence()
                ->push(['error' => 'Failed'], 503)   // Failure
                ->push(['sid' => 'success_1'], 201)  // Success
                ->push(['error' => 'Failed'], 503)   // Failure
                ->push(['sid' => 'success_2'], 201), // Success
        ]);

        // Generate multiple requests
        for ($i = 0; $i < 4; $i++) {
            $this->twoFactorService->generateAndSendCodeWithFallback($this->user);
        }

        $metrics = $metricsCollector->getFallbackMetrics();

        $this->assertArrayHasKey('total_fallback_attempts', $metrics);
        $this->assertArrayHasKey('fallback_success_rate', $metrics);
        $this->assertArrayHasKey('provider_usage_distribution', $metrics);
        $this->assertArrayHasKey('average_fallback_time', $metrics);
        $this->assertArrayHasKey('geographic_distribution', $metrics);
        $this->assertArrayHasKey('time_based_distribution', $metrics);

        $this->assertEquals(4, $metrics['total_fallback_attempts']);
        $this->assertGreaterThan(0, $metrics['fallback_success_rate']);
    }

    protected function tearDown(): void
    {
        Http::assertNothingPending();
        parent::tearDown();
    }
}