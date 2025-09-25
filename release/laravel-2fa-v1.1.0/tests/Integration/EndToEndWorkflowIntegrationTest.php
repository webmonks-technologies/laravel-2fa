<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Session;
use WebMonks\Laravel2FA\Events\TwoFactorCodeGenerated;
use WebMonks\Laravel2FA\Events\TwoFactorCodeSent;
use WebMonks\Laravel2FA\Events\TwoFactorCodeVerified;
use WebMonks\Laravel2FA\Events\TwoFactorDeviceTrusted;
use WebMonks\Laravel2FA\Events\TwoFactorDisabled;
use WebMonks\Laravel2FA\Events\TwoFactorEnabled;
use WebMonks\Laravel2FA\Events\TwoFactorMethodChanged;
use WebMonks\Laravel2FA\Facades\TwoFactor;
use WebMonks\Laravel2FA\Models\TwoFactorAuth;
use WebMonks\Laravel2FA\Models\TwoFactorDevice;
use WebMonks\Laravel2FA\Models\TwoFactorRecoveryCode;
use WebMonks\Laravel2FA\Services\TwoFactorAuthenticationService;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\User;

class EndToEndWorkflowIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected TwoFactorAuthenticationService $twoFactorService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'E2E Test User',
            'email' => 'e2e@example.com',
            'password' => bcrypt('password'),
            'phone_number' => '+15551234567',
            'push_device_token' => 'e2e_device_token_12345',
            'whatsapp_number' => '+15551234567',
        ]);

        $this->twoFactorService = app(TwoFactorAuthenticationService::class);
        $this->configureE2EEnvironment();
    }

    protected function configureE2EEnvironment(): void
    {
        // Enable all features for E2E testing
        Config::set('two-factor.enabled', true);
        Config::set('two-factor.methods', ['email', 'sms', 'whatsapp', 'voice', 'push', 'totp']);
        Config::set('two-factor.recovery_codes.enabled', true);
        Config::set('two-factor.device_trust.enabled', true);
        Config::set('two-factor.rate_limiting.enabled', true);
        Config::set('two-factor.audit_logging.enabled', true);
        Config::set('two-factor.events.enabled', true);

        // Configure providers
        Config::set('two-factor.sms.enabled', true);
        Config::set('two-factor.sms.default', 'twilio');
        Config::set('two-factor.whatsapp.enabled', true);
        Config::set('two-factor.whatsapp.default', 'twilio_whatsapp');
        Config::set('two-factor.voice.enabled', true);
        Config::set('two-factor.voice.default', 'twilio_voice');
        Config::set('two-factor.push.enabled', true);
        Config::set('two-factor.push.default', 'fcm');

        // Configure fallback
        Config::set('two-factor.fallback.enabled', true);
        Config::set('two-factor.fallback.strategy', 'waterfall');
        Config::set('two-factor.fallback.chain', ['sms', 'email', 'push']);

        // Configure session and device management
        Config::set('two-factor.session.remember_device_duration', 30 * 24 * 60); // 30 days
        Config::set('two-factor.session.require_2fa_for_sensitive_actions', true);
        Config::set('two-factor.device_fingerprinting.enabled', true);
    }

    // ========== COMPLETE USER REGISTRATION AND SETUP WORKFLOW ==========

    public function test_complete_user_registration_with_2fa_setup(): void
    {
        Event::fake();
        Http::fake([
            'api.twilio.com/*' => Http::response(['sid' => 'SMS123', 'status' => 'sent'], 201),
        ]);

        // Step 1: User registers and logs in
        $this->actingAs($this->user);

        // Step 2: Enable 2FA
        $result = TwoFactor::enable($this->user, 'sms');
        $this->assertTrue($result);

        Event::assertDispatched(TwoFactorEnabled::class, function ($event) {
            return $event->user->id === $this->user->id && $event->method === 'sms';
        });

        // Step 3: Generate recovery codes
        $recoveryCodes = TwoFactor::generateRecoveryCodes($this->user);
        $this->assertCount(8, $recoveryCodes);

        // Verify recovery codes are stored
        $this->assertCount(8, TwoFactorRecoveryCode::where('user_id', $this->user->id)->get());

        // Step 4: Send initial verification code
        $codeResult = TwoFactor::sendCode($this->user, 'sms');
        $this->assertTrue($codeResult);

        Event::assertDispatched(TwoFactorCodeGenerated::class);
        Event::assertDispatched(TwoFactorCodeSent::class);

        // Step 5: Verify the code
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)->first();
        $verifyResult = TwoFactor::verify($this->user, $twoFactorAuth->code);
        $this->assertTrue($verifyResult);

        Event::assertDispatched(TwoFactorCodeVerified::class);

        // Step 6: Trust the device
        $deviceResult = TwoFactor::trustDevice($this->user, 'test-device-fingerprint');
        $this->assertTrue($deviceResult);

        Event::assertDispatched(TwoFactorDeviceTrusted::class);

        // Verify complete setup
        $this->assertTrue($this->user->fresh()->hasTwoFactorEnabled());
        $this->assertCount(1, TwoFactorDevice::where('user_id', $this->user->id)->get());
    }

    // ========== MULTI-METHOD WORKFLOW TESTS ==========

    public function test_user_switches_between_multiple_2fa_methods(): void
    {
        Event::fake();
        Http::fake([
            'api.twilio.com/*' => Http::response(['sid' => 'TEST123', 'status' => 'sent'], 201),
            'fcm.googleapis.com/*' => Http::response(['success' => 1, 'message_id' => 'FCM123'], 200),
        ]);

        $this->actingAs($this->user);

        // Enable SMS initially
        TwoFactor::enable($this->user, 'sms');

        // Add WhatsApp as secondary method
        $whatsappResult = TwoFactor::addMethod($this->user, 'whatsapp');
        $this->assertTrue($whatsappResult);

        Event::assertDispatched(TwoFactorMethodChanged::class);

        // Add Push as tertiary method
        $pushResult = TwoFactor::addMethod($this->user, 'push');
        $this->assertTrue($pushResult);

        // Test sending codes through different methods
        foreach (['sms', 'whatsapp', 'push'] as $method) {
            $sendResult = TwoFactor::sendCode($this->user, $method);
            $this->assertTrue($sendResult, "Failed to send code via {$method}");

            // Verify code in database
            $this->assertDatabaseHas('two_factor_auth', [
                'authenticatable_id' => $this->user->id,
                'method' => $method,
            ]);
        }

        // Change primary method
        $primaryResult = TwoFactor::setPrimaryMethod($this->user, 'push');
        $this->assertTrue($primaryResult);

        // Verify user has all methods enabled
        $enabledMethods = TwoFactor::getEnabledMethods($this->user);
        $this->assertContains('sms', $enabledMethods);
        $this->assertContains('whatsapp', $enabledMethods);
        $this->assertContains('push', $enabledMethods);
        $this->assertEquals('push', TwoFactor::getPrimaryMethod($this->user));
    }

    public function test_totp_setup_and_verification_workflow(): void
    {
        Event::fake();
        $this->actingAs($this->user);

        // Step 1: Generate TOTP secret
        $totpSetup = TwoFactor::generateTotpSecret($this->user);

        $this->assertArrayHasKey('secret', $totpSetup);
        $this->assertArrayHasKey('qr_code', $totpSetup);
        $this->assertArrayHasKey('manual_entry_key', $totpSetup);

        // Step 2: Enable TOTP
        $enableResult = TwoFactor::enable($this->user, 'totp', [
            'secret' => $totpSetup['secret'],
        ]);
        $this->assertTrue($enableResult);

        // Step 3: Generate a TOTP code (simulate authenticator app)
        $totp = app('two-factor.totp-generator');
        $currentCode = $totp->getCurrentCode($totpSetup['secret']);

        // Step 4: Verify TOTP code
        $verifyResult = TwoFactor::verify($this->user, $currentCode, 'totp');
        $this->assertTrue($verifyResult);

        Event::assertDispatched(TwoFactorEnabled::class);
        Event::assertDispatched(TwoFactorCodeVerified::class);

        // Verify TOTP is set up correctly
        $this->assertTrue($this->user->fresh()->hasTotpEnabled());
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $this->user->id,
            'method' => 'totp',
        ]);
    }

    // ========== LOGIN WORKFLOW WITH 2FA TESTS ==========

    public function test_complete_login_workflow_with_2fa_challenge(): void
    {
        Event::fake();
        Http::fake([
            'api.twilio.com/*' => Http::response(['sid' => 'SMS123', 'status' => 'sent'], 201),
        ]);

        // Setup: Enable 2FA for user
        TwoFactor::enable($this->user, 'sms');

        // Step 1: Initial login (password authentication)
        $loginResponse = $this->post('/login', [
            'email' => $this->user->email,
            'password' => 'password',
        ]);

        // Should redirect to 2FA challenge page
        $loginResponse->assertRedirect('/2fa/challenge');

        // Step 2: User is prompted for 2FA
        $challengeResponse = $this->get('/2fa/challenge');
        $challengeResponse->assertOk();
        $challengeResponse->assertSee('Two-Factor Authentication');

        // Step 3: System sends 2FA code
        $codeResult = TwoFactor::sendCode($this->user, 'sms');
        $this->assertTrue($codeResult);

        // Step 4: User submits 2FA code
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)->first();

        $verifyResponse = $this->post('/2fa/verify', [
            'code' => $twoFactorAuth->code,
            'method' => 'sms',
        ]);

        $verifyResponse->assertRedirect('/dashboard');

        // Step 5: User is fully authenticated
        $this->assertTrue(Auth::check());
        $this->assertTrue(Session::has('2fa_verified'));

        Event::assertDispatched(TwoFactorCodeSent::class);
        Event::assertDispatched(TwoFactorCodeVerified::class);
    }

    public function test_trusted_device_bypass_workflow(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        // Setup: Enable 2FA and trust a device
        TwoFactor::enable($this->user, 'sms');
        TwoFactor::trustDevice($this->user, 'trusted-device-123');

        // Step 1: Login from trusted device
        Session::put('device_fingerprint', 'trusted-device-123');

        $loginResponse = $this->post('/login', [
            'email' => $this->user->email,
            'password' => 'password',
        ]);

        // Should bypass 2FA and go directly to dashboard
        $loginResponse->assertRedirect('/dashboard');

        // Verify user is authenticated without 2FA challenge
        $this->assertTrue(Auth::check());
        $this->assertTrue(Session::has('trusted_device_bypass'));

        // Step 2: Login from untrusted device
        Session::flush();
        Auth::logout();
        Session::put('device_fingerprint', 'untrusted-device-456');

        $untrustedLoginResponse = $this->post('/login', [
            'email' => $this->user->email,
            'password' => 'password',
        ]);

        // Should require 2FA challenge
        $untrustedLoginResponse->assertRedirect('/2fa/challenge');
    }

    // ========== RECOVERY WORKFLOW TESTS ==========

    public function test_recovery_code_usage_workflow(): void
    {
        Event::fake();
        $this->actingAs($this->user);

        // Setup: Enable 2FA and generate recovery codes
        TwoFactor::enable($this->user, 'sms');
        $recoveryCodes = TwoFactor::generateRecoveryCodes($this->user);

        // Simulate user losing access to primary 2FA method
        Http::fake(['*' => Http::response(['error' => 'Service unavailable'], 503)]);

        // Step 1: User attempts normal 2FA but fails
        $codeResult = TwoFactor::sendCode($this->user, 'sms');
        $this->assertFalse($codeResult);

        // Step 2: User chooses to use recovery code
        $recoveryResponse = $this->get('/2fa/recovery');
        $recoveryResponse->assertOk();
        $recoveryResponse->assertSee('Recovery Code');

        // Step 3: User submits valid recovery code
        $validRecoveryCode = $recoveryCodes[0];

        $verifyRecoveryResponse = $this->post('/2fa/recovery/verify', [
            'recovery_code' => $validRecoveryCode,
        ]);

        $verifyRecoveryResponse->assertRedirect('/dashboard');

        // Step 4: Recovery code is consumed
        $this->assertDatabaseMissing('two_factor_recovery_codes', [
            'user_id' => $this->user->id,
            'code' => hash('sha256', $validRecoveryCode),
        ]);

        Event::assertDispatched(TwoFactorCodeVerified::class, function ($event) {
            return $event->method === 'recovery_code';
        });

        // User should be prompted to generate new recovery codes
        $this->assertTrue(Session::has('recovery_code_used'));
    }

    public function test_account_recovery_with_new_device_setup(): void
    {
        Event::fake();

        // Setup: User has 2FA enabled
        TwoFactor::enable($this->user, 'sms');

        // Simulate user getting new phone/device
        $this->user->update([
            'phone_number' => '+15559876543', // New phone number
            'push_device_token' => 'new_device_token_67890',
        ]);

        Http::fake(['*' => Http::response(['sid' => 'NEW123', 'status' => 'sent'], 201)]);

        $this->actingAs($this->user);

        // Step 1: User updates phone number in profile
        $updateResponse = $this->put('/profile/phone', [
            'phone_number' => '+15559876543',
        ]);

        $updateResponse->assertOk();

        // Step 2: System requires re-verification for security
        $this->assertTrue(Session::has('phone_verification_required'));

        // Step 3: User requests new verification
        $verificationResponse = $this->post('/2fa/reverify-phone');
        $verificationResponse->assertOk();

        // Step 4: User enters verification code
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)->latest()->first();

        $confirmResponse = $this->post('/2fa/confirm-phone', [
            'code' => $twoFactorAuth->code,
        ]);

        $confirmResponse->assertOk();

        // Step 5: User can add new device token
        $addDeviceResponse = $this->post('/2fa/add-device', [
            'device_token' => 'new_device_token_67890',
            'device_type' => 'mobile',
        ]);

        $addDeviceResponse->assertOk();

        Event::assertDispatched(TwoFactorMethodChanged::class);

        // Verify new device is trusted
        $this->assertDatabaseHas('two_factor_devices', [
            'user_id' => $this->user->id,
            'device_token' => 'new_device_token_67890',
        ]);
    }

    // ========== FALLBACK WORKFLOW TESTS ==========

    public function test_complete_fallback_chain_workflow(): void
    {
        Event::fake();
        Log::fake();

        // Setup user with multiple methods
        TwoFactor::enable($this->user, 'whatsapp');
        TwoFactor::addMethod($this->user, 'sms');
        TwoFactor::addMethod($this->user, 'push');

        // Mock progressive failures then success
        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/*/Messages.json' => Http::sequence()
                ->push(['error' => 'WhatsApp service down'], 503)      // WhatsApp fails
                ->push(['error' => 'SMS service down'], 503)           // SMS fails
                ->push(['success' => 1, 'message_id' => 'PUSH123'], 200), // Push succeeds
            'fcm.googleapis.com/*' => Http::response(['success' => 1], 200),
        ]);

        $this->actingAs($this->user);

        // Step 1: User requests 2FA code (primary method fails)
        $result = TwoFactor::sendCodeWithFallback($this->user);

        $this->assertTrue($result);

        // Step 2: Verify fallback chain was followed
        Log::assertLogged('warning', function ($message) {
            return str_contains($message, 'whatsapp provider failed');
        });

        Log::assertLogged('warning', function ($message) {
            return str_contains($message, 'sms provider failed');
        });

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Fallback successful: push');
        });

        // Step 3: User can verify with the code from successful provider
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)
            ->where('method', 'push')
            ->first();

        $this->assertNotNull($twoFactorAuth);

        $verifyResult = TwoFactor::verify($this->user, $twoFactorAuth->code);
        $this->assertTrue($verifyResult);

        Event::assertDispatched(TwoFactorCodeSent::class, function ($event) {
            return $event->method === 'push';
        });
    }

    // ========== ADMIN WORKFLOW TESTS ==========

    public function test_admin_manages_user_2fa_workflow(): void
    {
        Event::fake();

        // Create admin user
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
            'is_admin' => true,
        ]);

        $this->actingAs($admin);

        // Step 1: Admin views user 2FA status
        $statusResponse = $this->get("/admin/users/{$this->user->id}/2fa");
        $statusResponse->assertOk();

        // Step 2: Admin enables 2FA for user
        $enableResponse = $this->post("/admin/users/{$this->user->id}/2fa/enable", [
            'method' => 'sms',
            'force' => true,
        ]);

        $enableResponse->assertOk();

        Event::assertDispatched(TwoFactorEnabled::class);

        // Step 3: Admin generates backup recovery codes
        $codesResponse = $this->post("/admin/users/{$this->user->id}/2fa/recovery-codes");
        $codesResponse->assertOk();

        $recoveryCodes = $codesResponse->json('recovery_codes');
        $this->assertCount(8, $recoveryCodes);

        // Step 4: Admin can disable 2FA if needed
        $disableResponse = $this->delete("/admin/users/{$this->user->id}/2fa");
        $disableResponse->assertOk();

        Event::assertDispatched(TwoFactorDisabled::class);

        // Step 5: Admin views audit log
        $auditResponse = $this->get("/admin/users/{$this->user->id}/2fa/audit");
        $auditResponse->assertOk();
        $auditResponse->assertJsonStructure(['audit_entries']);
    }

    // ========== SECURITY WORKFLOW TESTS ==========

    public function test_rate_limiting_workflow(): void
    {
        Config::set('two-factor.rate_limiting.max_attempts', 3);
        Config::set('two-factor.rate_limiting.decay_minutes', 1);

        Http::fake(['*' => Http::response(['success' => true], 200)]);

        TwoFactor::enable($this->user, 'sms');
        $this->actingAs($this->user);

        // Step 1: User makes multiple rapid requests
        for ($i = 0; $i < 3; $i++) {
            $result = TwoFactor::sendCode($this->user, 'sms');
            $this->assertTrue($result);
        }

        // Step 2: Fourth request should be rate limited
        $rateLimitedResult = TwoFactor::sendCode($this->user, 'sms');
        $this->assertFalse($rateLimitedResult);

        // Step 3: User should see rate limit message
        $challengeResponse = $this->get('/2fa/challenge');
        $challengeResponse->assertSee('rate limit');

        // Step 4: After decay period, requests should work again
        $this->travel(2)->minutes();

        $afterDecayResult = TwoFactor::sendCode($this->user, 'sms');
        $this->assertTrue($afterDecayResult);
    }

    public function test_suspicious_activity_workflow(): void
    {
        Event::fake();
        Log::fake();

        TwoFactor::enable($this->user, 'sms');

        // Simulate suspicious activity (multiple failures)
        for ($i = 0; $i < 5; $i++) {
            TwoFactor::verify($this->user, 'wrong-code');
        }

        // Step 1: System should detect suspicious activity
        Log::assertLogged('warning', function ($message) {
            return str_contains($message, 'Suspicious 2FA activity detected');
        });

        // Step 2: Additional security measures should be triggered
        $this->assertTrue(Session::has('suspicious_activity_detected'));

        // Step 3: User should be required to verify identity
        $verifyIdentityResponse = $this->get('/security/verify-identity');
        $verifyIdentityResponse->assertOk();

        // Step 4: System should notify user via email about suspicious activity
        Notification::fake();
        Event::dispatch('two-factor.suspicious-activity', [$this->user]);

        Notification::assertSentTo($this->user, function ($notification) {
            return str_contains($notification->toMail($this->user)->subject, 'Suspicious Activity');
        });
    }

    // ========== DEVICE MANAGEMENT WORKFLOW ==========

    public function test_device_management_workflow(): void
    {
        Event::fake();
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        TwoFactor::enable($this->user, 'push');
        $this->actingAs($this->user);

        // Step 1: User registers multiple devices
        $devices = [
            ['token' => 'ios_device_123', 'type' => 'ios', 'name' => 'iPhone 12'],
            ['token' => 'android_device_456', 'type' => 'android', 'name' => 'Samsung Galaxy'],
            ['token' => 'web_device_789', 'type' => 'web', 'name' => 'Chrome Browser'],
        ];

        foreach ($devices as $device) {
            $registerResponse = $this->post('/2fa/devices/register', $device);
            $registerResponse->assertOk();
        }

        // Step 2: User views all registered devices
        $devicesResponse = $this->get('/2fa/devices');
        $devicesResponse->assertOk();
        $devicesResponse->assertJsonCount(3, 'devices');

        // Step 3: User trusts a specific device
        $trustResponse = $this->post('/2fa/devices/trust', [
            'device_token' => 'ios_device_123',
        ]);
        $trustResponse->assertOk();

        Event::assertDispatched(TwoFactorDeviceTrusted::class);

        // Step 4: User revokes a device
        $revokeResponse = $this->delete('/2fa/devices/ios_device_123');
        $revokeResponse->assertOk();

        // Step 5: Verify device is removed
        $updatedDevicesResponse = $this->get('/2fa/devices');
        $updatedDevicesResponse->assertJsonCount(2, 'devices');

        // Step 6: User sets device preferences
        $preferencesResponse = $this->put('/2fa/devices/preferences', [
            'auto_trust_duration' => 30,
            'require_approval_for_new_devices' => true,
        ]);
        $preferencesResponse->assertOk();
    }

    // ========== COMPREHENSIVE INTEGRATION SCENARIO ==========

    public function test_complete_enterprise_workflow_scenario(): void
    {
        Event::fake();
        Queue::fake();
        Log::fake();
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        // Scenario: Large enterprise user with multiple devices and methods
        $enterpriseUser = User::create([
            'name' => 'Enterprise User',
            'email' => 'enterprise@company.com',
            'password' => bcrypt('password'),
            'phone_number' => '+15551234567',
            'department' => 'IT',
            'security_clearance' => 'high',
        ]);

        $this->actingAs($enterpriseUser);

        // Phase 1: Initial setup with multiple methods
        TwoFactor::enable($enterpriseUser, 'totp');
        TwoFactor::addMethod($enterpriseUser, 'sms');
        TwoFactor::addMethod($enterpriseUser, 'push');
        $recoveryCodes = TwoFactor::generateRecoveryCodes($enterpriseUser);

        // Phase 2: Daily work workflow
        for ($day = 1; $day <= 5; $day++) {
            $this->travel($day)->days();

            // Morning login
            $loginResult = TwoFactor::sendCode($enterpriseUser, 'push');
            $this->assertTrue($loginResult);

            // Midday sensitive action
            $sensitiveResult = TwoFactor::requiresVerificationForSensitiveAction($enterpriseUser, 'financial_report_access');
            $this->assertTrue($sensitiveResult);

            // Evening logout
            TwoFactor::clearTrustedDevice($enterpriseUser, 'work-laptop-456');
        }

        // Phase 3: Emergency scenario
        Http::fake(['*' => Http::response(['error' => 'Service down'], 503)]); // All services down

        $emergencyResult = TwoFactor::verify($enterpriseUser, $recoveryCodes[0], 'recovery_code');
        $this->assertTrue($emergencyResult);

        // Phase 4: Security audit and compliance
        $auditData = TwoFactor::generateAuditReport($enterpriseUser, 30); // Last 30 days

        $this->assertArrayHasKey('total_authentications', $auditData);
        $this->assertArrayHasKey('methods_used', $auditData);
        $this->assertArrayHasKey('device_access_patterns', $auditData);
        $this->assertArrayHasKey('security_incidents', $auditData);

        // Phase 5: Administrator oversight
        $admin = User::create(['name' => 'IT Admin', 'email' => 'admin@company.com', 'password' => bcrypt('password'), 'is_admin' => true]);
        $this->actingAs($admin);

        $complianceReport = TwoFactor::generateComplianceReport([
            'users' => [$enterpriseUser->id],
            'period' => '30_days',
            'include_device_trust' => true,
            'include_fallback_usage' => true,
        ]);

        $this->assertArrayHasKey('compliance_score', $complianceReport);
        $this->assertArrayHasKey('security_recommendations', $complianceReport);

        // Verify comprehensive event logging
        Event::assertDispatched(TwoFactorEnabled::class);
        Event::assertDispatched(TwoFactorCodeSent::class);
        Event::assertDispatched(TwoFactorCodeVerified::class);
        Event::assertDispatched(TwoFactorDeviceTrusted::class);

        // Verify audit logging
        Log::assertLogged('info', function ($message) {
            return str_contains($message, '2FA authentication successful');
        });

        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'Recovery code used');
        });
    }

    protected function tearDown(): void
    {
        Http::assertNothingPending();
        parent::tearDown();
    }
}