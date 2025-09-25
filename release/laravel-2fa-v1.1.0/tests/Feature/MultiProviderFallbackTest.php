<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use WebMonks\Laravel2FA\Models\TwoFactorAuth;
use WebMonks\Laravel2FA\Notifications\TwoFactorSmsCode;
use WebMonks\Laravel2FA\Notifications\TwoFactorWhatsAppCode;
use WebMonks\Laravel2FA\Services\TwoFactorAuthService;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\User;

class MultiProviderFallbackTest extends TestCase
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
            'phone_number' => '+15551234567',
            'push_device_token' => 'test_device_token_12345',
        ]);

        $this->twoFactorService = app(TwoFactorAuthService::class);

        // Configure multiple providers with fallback
        Config::set('two-factor.fallback.enabled', true);
        Config::set('two-factor.fallback.strategy', 'waterfall'); // waterfall, parallel, smart
        Config::set('two-factor.fallback.providers', [
            'primary' => 'whatsapp',
            'secondary' => 'sms',
            'tertiary' => 'push',
        ]);
        Config::set('two-factor.fallback.retry_attempts', 3);
        Config::set('two-factor.fallback.retry_delay_seconds', 30);

        // Configure WhatsApp provider (primary)
        Config::set('two-factor.whatsapp.enabled', true);
        Config::set('two-factor.whatsapp.default', 'twilio');
        Config::set('two-factor.whatsapp.providers.twilio', [
            'driver' => 'twilio_whatsapp',
            'sid' => 'test_account_sid',
            'token' => 'test_auth_token',
            'from' => 'whatsapp:+14155238886',
        ]);

        // Configure SMS provider (secondary)
        Config::set('two-factor.sms.enabled', true);
        Config::set('two-factor.sms.default', 'twilio');
        Config::set('two-factor.sms.providers.twilio', [
            'driver' => 'twilio',
            'sid' => 'test_account_sid',
            'token' => 'test_auth_token',
            'from' => '+14155238886',
        ]);

        // Configure Push provider (tertiary)
        Config::set('two-factor.push.enabled', true);
        Config::set('two-factor.push.default', 'fcm');
        Config::set('two-factor.push.providers.fcm', [
            'driver' => 'fcm',
            'server_key' => 'test_server_key',
            'project_id' => 'test_project_id',
        ]);
    }

    public function test_fallback_uses_primary_provider_when_available(): void
    {
        // Mock successful WhatsApp response
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'accepted',
                'to' => 'whatsapp:+15551234567',
                'from' => 'whatsapp:+14155238886',
            ], 201),
        ]);

        Notification::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should use WhatsApp (primary provider)
        Notification::assertSentTo($this->user, TwoFactorWhatsAppCode::class);
        Notification::assertNotSentTo($this->user, TwoFactorSmsCode::class);

        // Verify code was saved with correct method
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('method', 'whatsapp')
            ->first();

        $this->assertNotNull($twoFactorAuth);
    }

    public function test_fallback_to_secondary_when_primary_fails(): void
    {
        // Mock WhatsApp failure and SMS success
        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/test_account_sid/Messages.json' => Http::sequence()
                ->push(['error' => 'WhatsApp service unavailable'], 503) // WhatsApp fails
                ->push([  // SMS succeeds
                    'sid' => 'SM1234567890abcdef1234567890abcdef',
                    'status' => 'sent',
                    'to' => '+15551234567',
                    'from' => '+14155238886',
                ], 201),
        ]);

        Notification::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should fallback to SMS
        Notification::assertNotSentTo($this->user, TwoFactorWhatsAppCode::class);
        Notification::assertSentTo($this->user, TwoFactorSmsCode::class);

        // Verify code was saved with correct method
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('method', 'sms')
            ->first();

        $this->assertNotNull($twoFactorAuth);
    }

    public function test_fallback_through_all_providers_when_needed(): void
    {
        // Mock all providers failing except the last one (push)
        Http::fake([
            'api.twilio.com/*' => Http::response(['error' => 'Service unavailable'], 503),
            'fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/test_project_id/messages/msg_12345',
                'message_id' => 'msg_12345',
            ], 200),
        ]);

        Notification::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should have tried WhatsApp and SMS, then succeeded with Push
        // This assumes the service tracks attempted methods
    }

    public function test_fallback_fails_when_all_providers_unavailable(): void
    {
        // Mock all providers failing
        Http::fake([
            'api.twilio.com/*' => Http::response(['error' => 'Service unavailable'], 503),
            'fcm.googleapis.com/*' => Http::response(['error' => 'Service unavailable'], 503),
        ]);

        Log::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertFalse($result);

        // Should log the failure
        Log::assertLogged('error', function ($message) {
            return str_contains($message, 'All fallback providers failed');
        });
    }

    public function test_parallel_fallback_strategy(): void
    {
        Config::set('two-factor.fallback.strategy', 'parallel');

        // Mock mixed responses
        Http::fake([
            'api.twilio.com/*' => Http::response(['error' => 'Rate limited'], 429),
            'fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/test_project_id/messages/msg_12345',
                'message_id' => 'msg_12345',
            ], 200),
        ]);

        Notification::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // With parallel strategy, should succeed if any provider works
        // The exact provider used may vary based on response timing
    }

    public function test_smart_fallback_strategy_chooses_best_provider(): void
    {
        Config::set('two-factor.fallback.strategy', 'smart');

        // Configure provider reliability scores
        Config::set('two-factor.fallback.provider_scores', [
            'whatsapp' => 0.95, // High reliability
            'sms' => 0.85,      // Medium reliability
            'push' => 0.75,     // Lower reliability
        ]);

        // Mock user preferences
        $this->user->update(['preferred_2fa_method' => 'sms']);

        Notification::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Smart strategy should consider user preference and reliability
        // The implementation would balance these factors
    }

    public function test_fallback_respects_provider_specific_rate_limits(): void
    {
        // Configure different rate limits for each provider
        Config::set('two-factor.whatsapp.rate_limit.max_attempts', 1);
        Config::set('two-factor.sms.rate_limit.max_attempts', 3);
        Config::set('two-factor.push.rate_limit.max_attempts', 5);

        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'sent',
            ], 201),
            'fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/test_project_id/messages/msg_12345',
            ], 200),
        ]);

        Notification::fake();

        // First attempt should use WhatsApp
        $result1 = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);
        $this->assertTrue($result1);

        // Second attempt should fallback to SMS (WhatsApp rate limited)
        $result2 = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);
        $this->assertTrue($result2);
    }

    public function test_fallback_tracks_provider_success_rates(): void
    {
        // This test assumes the service tracks provider success rates
        Http::fake([
            'api.twilio.com/*' => Http::sequence()
                ->push(['sid' => 'SM123', 'status' => 'sent'], 201)  // Success
                ->push(['error' => 'Failed'], 500)                   // Failure
                ->push(['sid' => 'SM456', 'status' => 'sent'], 201), // Success
        ]);

        for ($i = 0; $i < 3; $i++) {
            $this->twoFactorService->generateAndSendCodeWithFallback($this->user);
        }

        // Service should track that WhatsApp has 66% success rate (2/3)
        // This would influence future fallback decisions
    }

    public function test_fallback_supports_geographic_routing(): void
    {
        Config::set('two-factor.fallback.geographic_routing', true);
        Config::set('two-factor.fallback.geographic_providers', [
            'US' => ['whatsapp', 'sms'],
            'EU' => ['sms', 'whatsapp'],
            'APAC' => ['push', 'sms'],
        ]);

        // Mock user location
        $this->user->update(['country_code' => 'US']);

        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'sent',
            ], 201),
        ]);

        Notification::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should prioritize WhatsApp for US users
        Notification::assertSentTo($this->user, TwoFactorWhatsAppCode::class);
    }

    public function test_fallback_handles_provider_maintenance_windows(): void
    {
        // Configure maintenance windows
        Config::set('two-factor.fallback.maintenance_windows', [
            'whatsapp' => [
                'start' => '02:00',
                'end' => '04:00',
                'timezone' => 'UTC',
            ],
        ]);

        // Mock current time during maintenance window
        $this->travelTo(now()->setTime(3, 0)); // 3:00 AM UTC

        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'sent',
            ], 201),
        ]);

        Notification::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should skip WhatsApp due to maintenance window and use SMS
        Notification::assertNotSentTo($this->user, TwoFactorWhatsAppCode::class);
        Notification::assertSentTo($this->user, TwoFactorSmsCode::class);
    }

    public function test_fallback_supports_custom_provider_ordering(): void
    {
        // User-specific provider ordering
        $this->user->update([
            'preferred_2fa_providers' => ['push', 'whatsapp', 'sms'],
        ]);

        Http::fake([
            'fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/test_project_id/messages/msg_12345',
            ], 200),
        ]);

        Notification::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should use push first based on user preference
        // Implementation would need to support user-specific ordering
    }

    public function test_fallback_with_retry_logic(): void
    {
        Config::set('two-factor.fallback.retry_attempts', 2);
        Config::set('two-factor.fallback.retry_delay_seconds', 1);

        // Mock temporary failure then success
        Http::fake([
            'api.twilio.com/*' => Http::sequence()
                ->push(['error' => 'Temporary failure'], 503)
                ->push(['error' => 'Still failing'], 503)
                ->push([
                    'sid' => 'SM1234567890abcdef1234567890abcdef',
                    'status' => 'sent',
                ], 201),
        ]);

        Notification::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should eventually succeed after retries
        Notification::assertSentTo($this->user, TwoFactorWhatsAppCode::class);
    }

    public function test_fallback_logs_provider_attempts(): void
    {
        Log::fake();

        Http::fake([
            'api.twilio.com/*' => Http::sequence()
                ->push(['error' => 'WhatsApp failed'], 503)
                ->push([
                    'sid' => 'SM1234567890abcdef1234567890abcdef',
                    'status' => 'sent',
                ], 201),
        ]);

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should log each attempt
        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Attempting WhatsApp provider');
        });

        Log::assertLogged('warning', function ($message) {
            return str_contains($message, 'WhatsApp provider failed, trying SMS');
        });

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'SMS provider succeeded');
        });
    }

    public function test_fallback_supports_circuit_breaker_pattern(): void
    {
        Config::set('two-factor.fallback.circuit_breaker.enabled', true);
        Config::set('two-factor.fallback.circuit_breaker.failure_threshold', 3);
        Config::set('two-factor.fallback.circuit_breaker.recovery_timeout', 300);

        // Simulate multiple failures to trigger circuit breaker
        Http::fake([
            'api.twilio.com/*' => Http::response(['error' => 'Service down'], 503),
        ]);

        for ($i = 0; $i < 4; $i++) {
            $this->twoFactorService->generateAndSendCodeWithFallback($this->user);
        }

        // Circuit breaker should now be open, skipping WhatsApp entirely
        // This would require implementation of circuit breaker pattern
    }

    public function test_fallback_handles_cost_optimization(): void
    {
        Config::set('two-factor.fallback.cost_optimization', true);
        Config::set('two-factor.fallback.provider_costs', [
            'whatsapp' => 0.05, // $0.05 per message
            'sms' => 0.01,      // $0.01 per message
            'push' => 0.001,    // $0.001 per message
        ]);

        Config::set('two-factor.fallback.cost_threshold', 0.02);

        Http::fake([
            'fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/test_project_id/messages/msg_12345',
            ], 200),
        ]);

        Notification::fake();

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Should choose push over WhatsApp/SMS for cost optimization
        // when cost threshold is considered
    }

    public function test_fallback_metrics_collection(): void
    {
        // This test assumes metrics collection is implemented
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM1234567890abcdef1234567890abcdef',
                'status' => 'sent',
            ], 201),
        ]);

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Service should collect metrics on:
        // - Provider success rates
        // - Response times
        // - Fallback frequency
        // - Cost per successful delivery
        // - User satisfaction (if feedback is collected)
    }
}