<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use WebMonks\Laravel2FA\Models\TwoFactorAuth;
use WebMonks\Laravel2FA\Models\TwoFactorAuditLog;
use WebMonks\Laravel2FA\Models\TwoFactorDevice;
use WebMonks\Laravel2FA\Services\TwoFactorAuthenticationService;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\User;

class SecurityIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected TwoFactorAuthenticationService $twoFactorService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Security Test User',
            'email' => 'security@example.com',
            'password' => bcrypt('secure_password_123'),
            'phone_number' => '+15551234567',
            'push_device_token' => 'secure_device_token_12345',
        ]);

        $this->twoFactorService = app(TwoFactorAuthenticationService::class);
        $this->configureSecurityEnvironment();
    }

    protected function configureSecurityEnvironment(): void
    {
        // Enable all security features
        Config::set('two-factor.security.encryption.enabled', true);
        Config::set('two-factor.security.rate_limiting.enabled', true);
        Config::set('two-factor.security.audit_logging.enabled', true);
        Config::set('two-factor.security.device_fingerprinting.enabled', true);
        Config::set('two-factor.security.suspicious_activity_detection.enabled', true);
        Config::set('two-factor.security.code_entropy.min_bits', 128);

        // Rate limiting configuration
        Config::set('two-factor.security.rate_limiting.max_attempts', 5);
        Config::set('two-factor.security.rate_limiting.decay_minutes', 15);
        Config::set('two-factor.security.rate_limiting.lockout_duration', 60);

        // Code security settings
        Config::set('two-factor.security.code.length', 6);
        Config::set('two-factor.security.code.expiry_minutes', 5);
        Config::set('two-factor.security.code.max_attempts', 3);
        Config::set('two-factor.security.code.prevent_reuse', true);

        // Device trust security
        Config::set('two-factor.security.device_trust.max_devices', 5);
        Config::set('two-factor.security.device_trust.trust_duration_days', 30);
        Config::set('two-factor.security.device_trust.require_verification', true);

        // Provider security settings
        Config::set('two-factor.security.providers.require_encryption', true);
        Config::set('two-factor.security.providers.verify_ssl', true);
        Config::set('two-factor.security.providers.timeout_seconds', 30);
    }

    // ========== ENCRYPTION AND DATA PROTECTION TESTS ==========

    public function test_two_factor_codes_are_encrypted_in_database(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');
        $this->assertTrue($result);

        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)->first();

        // Verify code is encrypted in database
        $this->assertNotEquals('123456', $twoFactorAuth->code);
        $this->assertTrue($this->isEncryptedString($twoFactorAuth->code));

        // Verify code can be decrypted correctly
        $decryptedCode = Crypt::decryptString($twoFactorAuth->code);
        $this->assertIsNumeric($decryptedCode);
        $this->assertEquals(6, strlen($decryptedCode));
    }

    public function test_sensitive_user_data_encryption(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        // Test phone number encryption
        $twoFactorAuth = new TwoFactorAuth([
            'authenticatable_id' => $this->user->id,
            'authenticatable_type' => User::class,
            'method' => 'sms',
            'code' => '123456',
            'phone_number' => '+15551234567',
            'expires_at' => now()->addMinutes(5),
        ]);

        $twoFactorAuth->save();

        // Verify phone number is encrypted
        $rawData = \DB::table('two_factor_auth')
            ->where('id', $twoFactorAuth->id)
            ->first();

        $this->assertTrue($this->isEncryptedString($rawData->phone_number));

        // Verify decryption works
        $this->assertEquals('+15551234567', $twoFactorAuth->fresh()->phone_number);
    }

    public function test_device_token_encryption(): void
    {
        $device = TwoFactorDevice::create([
            'user_id' => $this->user->id,
            'device_token' => 'sensitive_device_token_123',
            'device_type' => 'mobile',
            'device_name' => 'iPhone 12',
            'is_trusted' => false,
            'last_used_at' => now(),
        ]);

        // Verify device token is encrypted in database
        $rawData = \DB::table('two_factor_devices')
            ->where('id', $device->id)
            ->first();

        $this->assertTrue($this->isEncryptedString($rawData->device_token));

        // Verify decryption works
        $this->assertEquals('sensitive_device_token_123', $device->fresh()->device_token);
    }

    // ========== RATE LIMITING SECURITY TESTS ==========

    public function test_rate_limiting_prevents_brute_force_attacks(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        Config::set('two-factor.security.rate_limiting.max_attempts', 3);
        Config::set('two-factor.security.rate_limiting.decay_minutes', 1);

        Log::fake();

        // First 3 attempts should succeed
        for ($i = 0; $i < 3; $i++) {
            $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');
            $this->assertTrue($result);
        }

        // 4th attempt should be rate limited
        $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');
        $this->assertFalse($result);

        // Verify security logging
        Log::assertLogged('warning', function ($message) {
            return str_contains($message, 'Rate limit exceeded') &&
                   str_contains($message, $this->user->email);
        });

        // Verify rate limiter key is user-specific
        $rateLimitKey = "2fa_send:{$this->user->id}";
        $this->assertTrue(RateLimiter::tooManyAttempts($rateLimitKey, 3));
    }

    public function test_verification_attempt_rate_limiting(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $this->twoFactorService->generateAndSendCode($this->user, 'sms');
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)->first();

        Log::fake();

        // Multiple failed verification attempts
        for ($i = 0; $i < 5; $i++) {
            $result = $this->twoFactorService->verifyCode($this->user, 'wrong_code');
            $this->assertFalse($result);
        }

        // Next attempt should be rate limited
        $result = $this->twoFactorService->verifyCode($this->user, 'wrong_code');
        $this->assertFalse($result);

        Log::assertLogged('warning', function ($message) {
            return str_contains($message, 'Too many verification attempts');
        });
    }

    public function test_ip_based_rate_limiting(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $suspiciousIP = '192.168.1.100';

        Config::set('two-factor.security.rate_limiting.per_ip.enabled', true);
        Config::set('two-factor.security.rate_limiting.per_ip.max_attempts', 10);

        // Simulate requests from suspicious IP
        for ($i = 0; $i < 12; $i++) {
            $user = User::factory()->create(['phone_number' => "+1555123{$i}"]);

            request()->merge(['ip' => $suspiciousIP]);
            $result = $this->twoFactorService->generateAndSendCode($user, 'sms');

            if ($i < 10) {
                $this->assertTrue($result);
            } else {
                $this->assertFalse($result, "Request {$i} should have been rate limited");
            }
        }

        // Verify IP-based rate limiting
        $ipRateLimitKey = "2fa_ip:{$suspiciousIP}";
        $this->assertTrue(RateLimiter::tooManyAttempts($ipRateLimitKey, 10));
    }

    // ========== CODE SECURITY TESTS ==========

    public function test_codes_have_sufficient_entropy(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $codes = [];
        for ($i = 0; $i < 100; $i++) {
            $this->twoFactorService->generateAndSendCode($this->user, 'sms');
            $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)->latest()->first();
            $codes[] = Crypt::decryptString($twoFactorAuth->code);

            // Clean up for next iteration
            $twoFactorAuth->delete();
        }

        // Calculate entropy
        $entropy = $this->calculateEntropy($codes);
        $this->assertGreaterThan(15, $entropy, 'Generated codes have insufficient entropy');

        // Verify no duplicate codes
        $uniqueCodes = array_unique($codes);
        $this->assertEquals(100, count($uniqueCodes), 'Duplicate codes generated');

        // Verify code format
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^\d{6}$/', $code, 'Invalid code format');
        }
    }

    public function test_code_expiration_security(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        Config::set('two-factor.security.code.expiry_minutes', 5);

        $this->twoFactorService->generateAndSendCode($this->user, 'sms');
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)->first();
        $code = Crypt::decryptString($twoFactorAuth->code);

        // Code should be valid initially
        $result = $this->twoFactorService->verifyCode($this->user, $code);
        $this->assertTrue($result);

        // Generate new code
        $this->twoFactorService->generateAndSendCode($this->user, 'sms');
        $twoFactorAuth2 = TwoFactorAuth::where('authenticatable_id', $this->user->id)->latest()->first();

        // Travel forward in time past expiration
        $this->travel(6)->minutes();

        $expiredCode = Crypt::decryptString($twoFactorAuth2->code);
        $result = $this->twoFactorService->verifyCode($this->user, $expiredCode);
        $this->assertFalse($result, 'Expired code should not be valid');
    }

    public function test_code_reuse_prevention(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        Config::set('two-factor.security.code.prevent_reuse', true);

        $this->twoFactorService->generateAndSendCode($this->user, 'sms');
        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)->first();
        $code = Crypt::decryptString($twoFactorAuth->code);

        // First verification should succeed
        $result = $this->twoFactorService->verifyCode($this->user, $code);
        $this->assertTrue($result);

        // Second verification with same code should fail
        $result = $this->twoFactorService->verifyCode($this->user, $code);
        $this->assertFalse($result, 'Code reuse should be prevented');
    }

    // ========== DEVICE SECURITY TESTS ==========

    public function test_device_fingerprinting_security(): void
    {
        Config::set('two-factor.security.device_fingerprinting.enabled', true);

        $device1Fingerprint = 'device_1_secure_fingerprint_hash';
        $device2Fingerprint = 'device_2_secure_fingerprint_hash';

        // Trust first device
        $result = $this->twoFactorService->trustDevice($this->user, $device1Fingerprint);
        $this->assertTrue($result);

        // Verify device is trusted
        $this->assertTrue($this->twoFactorService->isDeviceTrusted($this->user, $device1Fingerprint));

        // Verify different device is not trusted
        $this->assertFalse($this->twoFactorService->isDeviceTrusted($this->user, $device2Fingerprint));

        // Verify fingerprint is hashed in database
        $device = TwoFactorDevice::where('user_id', $this->user->id)->first();
        $this->assertNotEquals($device1Fingerprint, $device->device_fingerprint);
        $this->assertEquals(64, strlen($device->device_fingerprint)); // SHA-256 hash length
    }

    public function test_device_trust_expiration(): void
    {
        Config::set('two-factor.security.device_trust.trust_duration_days', 1);

        $deviceFingerprint = 'expiring_device_fingerprint';

        // Trust device
        $this->twoFactorService->trustDevice($this->user, $deviceFingerprint);
        $this->assertTrue($this->twoFactorService->isDeviceTrusted($this->user, $deviceFingerprint));

        // Travel forward past expiration
        $this->travel(2)->days();

        // Device should no longer be trusted
        $this->assertFalse($this->twoFactorService->isDeviceTrusted($this->user, $deviceFingerprint));

        // Verify device is marked as expired in database
        $device = TwoFactorDevice::where('user_id', $this->user->id)->first();
        $this->assertTrue($device->expires_at->isPast());
    }

    public function test_max_trusted_devices_limit(): void
    {
        Config::set('two-factor.security.device_trust.max_devices', 3);

        Log::fake();

        // Trust maximum number of devices
        for ($i = 1; $i <= 3; $i++) {
            $result = $this->twoFactorService->trustDevice($this->user, "device_{$i}_fingerprint");
            $this->assertTrue($result);
        }

        // Attempting to trust 4th device should fail
        $result = $this->twoFactorService->trustDevice($this->user, 'device_4_fingerprint');
        $this->assertFalse($result);

        // Verify security logging
        Log::assertLogged('warning', function ($message) {
            return str_contains($message, 'Maximum trusted devices limit exceeded');
        });

        // Verify only 3 devices in database
        $deviceCount = TwoFactorDevice::where('user_id', $this->user->id)->count();
        $this->assertEquals(3, $deviceCount);
    }

    // ========== AUDIT LOGGING SECURITY TESTS ==========

    public function test_comprehensive_audit_logging(): void
    {
        Config::set('two-factor.security.audit_logging.enabled', true);

        Http::fake(['*' => Http::response(['success' => true], 200)]);

        // Perform various 2FA actions
        $this->twoFactorService->generateAndSendCode($this->user, 'sms');

        $twoFactorAuth = TwoFactorAuth::where('authenticatable_id', $this->user->id)->first();
        $code = Crypt::decryptString($twoFactorAuth->code);

        $this->twoFactorService->verifyCode($this->user, $code);
        $this->twoFactorService->trustDevice($this->user, 'audit_test_device');

        // Verify audit log entries
        $auditLogs = TwoFactorAuditLog::where('user_id', $this->user->id)->get();

        $this->assertGreaterThanOrEqual(3, $auditLogs->count());

        // Verify specific audit events
        $events = $auditLogs->pluck('event')->toArray();
        $this->assertContains('code_generated', $events);
        $this->assertContains('code_verified', $events);
        $this->assertContains('device_trusted', $events);

        // Verify audit log contains security metadata
        foreach ($auditLogs as $log) {
            $this->assertArrayHasKey('ip_address', $log->metadata);
            $this->assertArrayHasKey('user_agent', $log->metadata);
            $this->assertArrayHasKey('timestamp', $log->metadata);
        }
    }

    public function test_security_incident_audit_logging(): void
    {
        Config::set('two-factor.security.audit_logging.enabled', true);

        Http::fake(['*' => Http::response(['success' => true], 200)]);

        Log::fake();

        // Generate multiple failed verification attempts (security incident)
        $this->twoFactorService->generateAndSendCode($this->user, 'sms');

        for ($i = 0; $i < 6; $i++) {
            $this->twoFactorService->verifyCode($this->user, 'wrong_code');
        }

        // Verify security incident is logged
        $auditLogs = TwoFactorAuditLog::where('user_id', $this->user->id)
            ->where('event', 'security_incident')
            ->get();

        $this->assertGreaterThan(0, $auditLogs->count());

        // Verify incident details
        $incident = $auditLogs->first();
        $this->assertEquals('multiple_failed_verifications', $incident->metadata['incident_type']);
        $this->assertGreaterThan(5, $incident->metadata['attempt_count']);
    }

    // ========== PROVIDER SECURITY TESTS ==========

    public function test_provider_request_authentication(): void
    {
        Http::fake([
            'api.twilio.com/*' => function ($request) {
                // Verify authentication header is present
                $this->assertTrue($request->hasHeader('Authorization'));

                // Verify request is over HTTPS
                $this->assertTrue(str_starts_with($request->url(), 'https://'));

                return Http::response(['success' => true], 200);
            }
        ]);

        Config::set('two-factor.sms.default', 'twilio');

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');
        $this->assertTrue($result);
    }

    public function test_provider_ssl_certificate_verification(): void
    {
        Config::set('two-factor.security.providers.verify_ssl', true);

        // Mock SSL certificate validation
        Http::fake([
            'api.twilio.com/*' => function ($request) {
                // In real implementation, this would verify SSL certificate
                $sslOptions = $request->options['verify'] ?? false;
                $this->assertTrue($sslOptions, 'SSL verification should be enabled');

                return Http::response(['success' => true], 200);
            }
        ]);

        $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');
        $this->assertTrue($result);
    }

    public function test_provider_request_timeout_security(): void
    {
        Config::set('two-factor.security.providers.timeout_seconds', 5);

        // Mock slow provider response
        Http::fake([
            'api.twilio.com/*' => Http::response(['success' => true], 200)->delay(6000), // 6 second delay
        ]);

        $startTime = microtime(true);
        $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');
        $duration = microtime(true) - $startTime;

        // Request should timeout and fail
        $this->assertFalse($result);
        $this->assertLessThan(6, $duration, 'Request should have timed out before 6 seconds');
    }

    // ========== SUSPICIOUS ACTIVITY DETECTION TESTS ==========

    public function test_suspicious_activity_detection(): void
    {
        Config::set('two-factor.security.suspicious_activity_detection.enabled', true);
        Config::set('two-factor.security.suspicious_activity_detection.threshold_score', 75);

        Log::fake();

        // Simulate suspicious activities
        $activities = [
            'multiple_rapid_requests' => 10,  // Score: 30
            'failed_verifications' => 8,      // Score: 40
            'unusual_location' => 1,          // Score: 20
        ];

        foreach ($activities as $activity => $count) {
            for ($i = 0; $i < $count; $i++) {
                $this->twoFactorService->recordSuspiciousActivity($this->user, $activity);
            }
        }

        $suspiciousScore = $this->twoFactorService->calculateSuspiciousScore($this->user);

        // Should exceed threshold and trigger security measures
        $this->assertGreaterThan(75, $suspiciousScore);

        // Verify security incident logging
        Log::assertLogged('warning', function ($message) {
            return str_contains($message, 'Suspicious activity threshold exceeded') &&
                   str_contains($message, $this->user->email);
        });
    }

    public function test_geolocation_based_security(): void
    {
        Config::set('two-factor.security.geolocation.enabled', true);
        Config::set('two-factor.security.geolocation.require_verification_for_new_locations', true);

        // Simulate request from known location
        $knownLocation = ['country' => 'US', 'region' => 'CA', 'city' => 'San Francisco'];
        $this->twoFactorService->recordUserLocation($this->user, $knownLocation);

        // Request from known location should succeed normally
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        $result = $this->twoFactorService->generateAndSendCode($this->user, 'sms');
        $this->assertTrue($result);

        // Simulate request from new/unusual location
        $unusualLocation = ['country' => 'RU', 'region' => 'Moscow', 'city' => 'Moscow'];
        request()->merge(['location' => $unusualLocation]);

        Log::fake();

        // Should require additional verification
        $requiresVerification = $this->twoFactorService->requiresLocationVerification($this->user, $unusualLocation);
        $this->assertTrue($requiresVerification);

        // Verify security logging
        Log::assertLogged('info', function ($message) {
            return str_contains($message, 'New location detected') &&
                   str_contains($message, 'Moscow');
        });
    }

    // ========== SECURITY COMPLIANCE TESTS ==========

    public function test_pci_dss_compliance_measures(): void
    {
        // Test encryption of sensitive data
        $this->test_two_factor_codes_are_encrypted_in_database();

        // Test access logging
        $this->test_comprehensive_audit_logging();

        // Test secure transmission
        $this->test_provider_ssl_certificate_verification();

        // Verify no sensitive data in logs
        Log::fake();

        Http::fake(['*' => Http::response(['success' => true], 200)]);
        $this->twoFactorService->generateAndSendCode($this->user, 'sms');

        // Check that codes are not logged in plain text
        $logEntries = Log::getEntries();
        foreach ($logEntries as $entry) {
            $this->assertNotMatchesRegularExpression('/\d{6}/', $entry['message'], 'Plain text code found in logs');
        }
    }

    public function test_gdpr_compliance_measures(): void
    {
        // Test data encryption
        $this->test_sensitive_user_data_encryption();

        // Test right to deletion
        $twoFactorAuth = TwoFactorAuth::create([
            'authenticatable_id' => $this->user->id,
            'authenticatable_type' => User::class,
            'method' => 'sms',
            'code' => Crypt::encryptString('123456'),
            'expires_at' => now()->addMinutes(5),
        ]);

        $device = TwoFactorDevice::create([
            'user_id' => $this->user->id,
            'device_token' => 'gdpr_test_token',
            'device_type' => 'mobile',
        ]);

        // Delete user's 2FA data
        $this->twoFactorService->deleteUserData($this->user);

        // Verify data is deleted
        $this->assertDatabaseMissing('two_factor_auth', ['authenticatable_id' => $this->user->id]);
        $this->assertDatabaseMissing('two_factor_devices', ['user_id' => $this->user->id]);
    }

    // ========== HELPER METHODS ==========

    protected function isEncryptedString(string $value): bool
    {
        try {
            Crypt::decryptString($value);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    protected function calculateEntropy(array $codes): float
    {
        $frequencies = array_count_values($codes);
        $entropy = 0;
        $total = count($codes);

        foreach ($frequencies as $frequency) {
            $probability = $frequency / $total;
            $entropy -= $probability * log($probability, 2);
        }

        return $entropy;
    }

    protected function tearDown(): void
    {
        Http::assertNothingPending();
        parent::tearDown();
    }
}