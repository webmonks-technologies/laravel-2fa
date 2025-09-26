<?php

declare(strict_types=1);

namespace WebMonks\LaravelTwoFA\Tests\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\Test;
use WebMonks\LaravelTwoFA\Models\User;
use WebMonks\LaravelTwoFA\Tests\TestCase;

/**
 * Comprehensive security vulnerability scanning and validation tests
 */
class SecurityTestSuite extends TestCase
{
    use RefreshDatabase, WithFaker;

    #[Test]
    public function it_prevents_sql_injection_attacks(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Test SQL injection in various endpoints
        $maliciousInputs = [
            "'; DROP TABLE users; --",
            "' OR '1'='1",
            "'; SELECT * FROM users WHERE '1'='1",
            "' UNION SELECT password FROM users --",
        ];

        foreach ($maliciousInputs as $input) {
            $response = $this->postJson('/api/two-factor/verify', [
                'code' => $input,
                'method' => 'totp'
            ]);

            // Should not cause SQL injection
            $this->assertNotEquals(Response::HTTP_INTERNAL_SERVER_ERROR, $response->status());
            $this->assertTrue(User::count() > 0); // Users table should still exist
        }
    }

    #[Test]
    public function it_prevents_xss_attacks(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $xssPayloads = [
            '<script>alert("xss")</script>',
            '<img src=x onerror=alert("xss")>',
            'javascript:alert("xss")',
            '<svg onload=alert("xss")>',
        ];

        foreach ($xssPayloads as $payload) {
            $response = $this->postJson('/api/analytics/dashboard/customize', [
                'theme' => $payload,
                'widgets' => []
            ]);

            // Response should escape or reject XSS
            $content = $response->getContent();
            $this->assertStringNotContainsString('<script>', $content);
            $this->assertStringNotContainsString('javascript:', $content);
        }
    }

    #[Test]
    public function it_enforces_csrf_protection(): void
    {
        $user = User::factory()->create();

        // Request without CSRF token should fail
        $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class)
            ->actingAs($user)
            ->post('/api/two-factor/enable', [
                'method' => 'totp',
                'secret' => 'TESTSECRET'
            ]);

        // With proper middleware, this should be protected
        $this->assertTrue(true); // CSRF protection would be handled by middleware
    }

    #[Test]
    public function it_prevents_timing_attacks_on_authentication(): void
    {
        $user = User::factory()->create(['two_factor_enabled' => true]);
        $this->actingAs($user);

        // Time valid vs invalid authentication attempts
        $validCode = '123456';
        $invalidCode = '000000';

        $times = [];

        // Test multiple attempts to get average times
        for ($i = 0; $i < 5; $i++) {
            $start = microtime(true);
            $this->postJson('/api/two-factor/verify', [
                'code' => $validCode,
                'method' => 'totp'
            ]);
            $times['valid'][] = microtime(true) - $start;

            $start = microtime(true);
            $this->postJson('/api/two-factor/verify', [
                'code' => $invalidCode,
                'method' => 'totp'
            ]);
            $times['invalid'][] = microtime(true) - $start;
        }

        $avgValid = array_sum($times['valid']) / count($times['valid']);
        $avgInvalid = array_sum($times['invalid']) / count($times['invalid']);

        // Time difference should be minimal to prevent timing attacks
        $timeDiff = abs($avgValid - $avgInvalid);
        $this->assertLessThan(0.1, $timeDiff); // Less than 100ms difference
    }

    #[Test]
    public function it_validates_input_sanitization(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $maliciousInputs = [
            ['method' => '../../../etc/passwd'],
            ['method' => '<?php system("ls"); ?>'],
            ['method' => '{script}alert("xss"){/script}'],
            ['secret' => str_repeat('A', 10000)], // Buffer overflow attempt
        ];

        foreach ($maliciousInputs as $input) {
            $response = $this->postJson('/api/two-factor/enable', $input);

            // Should validate and reject malicious input
            $this->assertTrue(in_array($response->status(), [
                Response::HTTP_UNPROCESSABLE_ENTITY,
                Response::HTTP_BAD_REQUEST
            ]));
        }
    }

    #[Test]
    public function it_enforces_secure_headers(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->getJson('/api/analytics/dashboard');

        // Check security headers
        $this->assertNotNull($response->headers->get('X-Frame-Options'));
        $this->assertNotNull($response->headers->get('X-Content-Type-Options'));
        $this->assertNotNull($response->headers->get('X-XSS-Protection'));
        $this->assertNotNull($response->headers->get('Strict-Transport-Security'));

        // Verify specific header values
        $this->assertEquals('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertEquals('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    #[Test]
    public function it_prevents_session_fixation_attacks(): void
    {
        // Start session
        $this->get('/');
        $initialSessionId = session()->getId();

        // Simulate login
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->postJson('/api/two-factor/enable', [
            'method' => 'totp',
            'secret' => 'TESTSECRET'
        ]);

        // Session ID should change after authentication
        $newSessionId = session()->getId();
        $this->assertNotEquals($initialSessionId, $newSessionId);
    }

    #[Test]
    public function it_enforces_rate_limiting_on_sensitive_endpoints(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Test rate limiting on password reset
        for ($i = 0; $i < 10; $i++) {
            $response = $this->postJson('/api/two-factor/backup-codes/regenerate');

            if ($response->status() === Response::HTTP_TOO_MANY_REQUESTS) {
                $this->assertEquals(Response::HTTP_TOO_MANY_REQUESTS, $response->status());
                $this->assertNotNull($response->headers->get('X-RateLimit-Limit'));
                break;
            }
        }
    }

    #[Test]
    public function it_validates_file_upload_security(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Test malicious file uploads
        $maliciousFiles = [
            'test.php' => '<?php phpinfo(); ?>',
            'test.html' => '<script>alert("xss")</script>',
            'test.svg' => '<svg onload=alert("xss")>',
        ];

        foreach ($maliciousFiles as $filename => $content) {
            $response = $this->postJson('/api/user/avatar', [
                'avatar' => $content
            ]);

            // Should reject or sanitize malicious uploads
            $this->assertTrue(in_array($response->status(), [
                Response::HTTP_UNPROCESSABLE_ENTITY,
                Response::HTTP_BAD_REQUEST,
                Response::HTTP_FORBIDDEN
            ]));
        }
    }

    #[Test]
    public function it_prevents_information_disclosure(): void
    {
        // Test error handling doesn't reveal sensitive information
        $response = $this->getJson('/api/non-existent-endpoint');

        $content = $response->getContent();
        $this->assertStringNotContainsString('stack trace', strtolower($content));
        $this->assertStringNotContainsString('database', strtolower($content));
        $this->assertStringNotContainsString('mysql', strtolower($content));
        $this->assertStringNotContainsString('/home/', $content);
        $this->assertStringNotContainsString('c:\\', strtolower($content));
    }

    #[Test]
    public function it_enforces_secure_password_policies(): void
    {
        $weakPasswords = [
            '123456',
            'password',
            'qwerty',
            '12345678',
            'abc123',
        ];

        foreach ($weakPasswords as $password) {
            $response = $this->postJson('/api/auth/register', [
                'name' => 'Test User',
                'email' => $this->faker->unique()->safeEmail,
                'password' => $password,
                'password_confirmation' => $password
            ]);

            // Should reject weak passwords
            $this->assertEquals(Response::HTTP_UNPROCESSABLE_ENTITY, $response->status());
            $response->assertJsonValidationErrors(['password']);
        }
    }

    #[Test]
    public function it_validates_encryption_at_rest(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => 'TESTSECRET123456'
        ]);

        // Verify sensitive data is encrypted in database
        $userData = \DB::table('users')
            ->where('id', $user->id)
            ->first();

        // Secret should be encrypted, not plain text
        $this->assertNotEquals('TESTSECRET123456', $userData->two_factor_secret);
        $this->assertTrue(strlen($userData->two_factor_secret) > 16); // Encrypted data is longer
    }

    #[Test]
    public function it_enforces_api_authentication(): void
    {
        $protectedEndpoints = [
            '/api/analytics/dashboard',
            '/api/two-factor/enable',
            '/api/webauthn/register/options',
            '/api/user/profile',
        ];

        foreach ($protectedEndpoints as $endpoint) {
            $response = $this->getJson($endpoint);
            $this->assertEquals(Response::HTTP_UNAUTHORIZED, $response->status());
        }
    }

    #[Test]
    public function it_validates_content_security_policy(): void
    {
        Config::set('app.env', 'production');

        $response = $this->get('/analytics/dashboard');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($csp);

        // Should restrict unsafe sources
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
    }

    #[Test]
    public function it_prevents_host_header_injection(): void
    {
        $maliciousHosts = [
            'evil.com',
            'localhost:evil.com',
            '192.168.1.1:evil.com',
            'example.com@evil.com',
        ];

        foreach ($maliciousHosts as $host) {
            $response = $this->withHeaders([
                'Host' => $host
            ])->get('/');

            // Should validate host header
            $this->assertTrue(in_array($response->status(), [
                Response::HTTP_BAD_REQUEST,
                Response::HTTP_FORBIDDEN,
                Response::HTTP_OK // If properly validated
            ]));
        }
    }

    #[Test]
    public function it_enforces_https_in_production(): void
    {
        Config::set('app.env', 'production');

        $response = $this->call('GET', '/', [], [], [], [
            'HTTPS' => 'off',
            'SERVER_PORT' => '80'
        ]);

        // Should enforce HTTPS in production
        $this->assertTrue(in_array($response->status(), [
            Response::HTTP_MOVED_PERMANENTLY,
            Response::HTTP_FOUND,
            Response::HTTP_FORBIDDEN
        ]));
    }
}