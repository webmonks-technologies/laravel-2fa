<?php

declare(strict_types=1);

namespace WebMonks\LaravelTwoFA\Tests\WebAuthn;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\CoversClass;
use WebMonks\LaravelTwoFA\Models\User;
use WebMonks\LaravelTwoFA\Models\WebAuthnCredential;
use WebMonks\LaravelTwoFA\Services\WebAuthnService;
use WebMonks\LaravelTwoFA\Tests\TestCase;

/**
 * Base test case for WebAuthn testing with hardware key simulation
 */
abstract class WebAuthnTestCase extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected WebAuthnService $webAuthnService;
    protected User $testUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->webAuthnService = app(WebAuthnService::class);
        $this->testUser = User::factory()->create();

        $this->configureWebAuthn();
        $this->setupBrowserMocks();
    }

    /**
     * Configure WebAuthn testing environment
     */
    protected function configureWebAuthn(): void
    {
        Config::set([
            'two-factor-auth.webauthn.enabled' => true,
            'two-factor-auth.webauthn.timeout' => 60000,
            'two-factor-auth.webauthn.relying_party_id' => 'localhost',
            'two-factor-auth.webauthn.relying_party_name' => 'Laravel 2FA Test',
            'two-factor-auth.webauthn.user_verification' => 'preferred',
            'two-factor-auth.webauthn.resident_key' => 'preferred',
            'two-factor-auth.webauthn.attestation' => 'none',
            'two-factor-auth.webauthn.algorithms' => [-7, -257],
            'two-factor-auth.webauthn.transports' => ['usb', 'nfc', 'ble', 'internal'],
        ]);
    }

    /**
     * Set up browser WebAuthn API mocks
     */
    protected function setupBrowserMocks(): void
    {
        // Mock browser environment headers
        $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
    }

    /**
     * Create a mock WebAuthn registration challenge
     */
    protected function createRegistrationChallenge(?User $user = null): array
    {
        $user = $user ?? $this->testUser;

        return [
            'challenge' => base64_encode(random_bytes(32)),
            'rp' => [
                'id' => 'localhost',
                'name' => 'Laravel 2FA Test'
            ],
            'user' => [
                'id' => base64_encode($user->getKey()),
                'name' => $user->email,
                'displayName' => $user->name ?? $user->email
            ],
            'pubKeyCredParams' => [
                ['type' => 'public-key', 'alg' => -7],
                ['type' => 'public-key', 'alg' => -257]
            ],
            'timeout' => 60000,
            'attestation' => 'none',
            'authenticatorSelection' => [
                'authenticatorAttachment' => 'platform',
                'userVerification' => 'preferred',
                'residentKey' => 'preferred'
            ],
            'excludeCredentials' => []
        ];
    }

    /**
     * Create a mock WebAuthn authentication challenge
     */
    protected function createAuthenticationChallenge(array $allowedCredentials = []): array
    {
        return [
            'challenge' => base64_encode(random_bytes(32)),
            'timeout' => 60000,
            'rpId' => 'localhost',
            'allowCredentials' => $allowedCredentials,
            'userVerification' => 'preferred'
        ];
    }

    /**
     * Simulate hardware security key registration response
     */
    protected function simulateRegistrationResponse(array $challenge): array
    {
        $credentialId = base64_encode(random_bytes(32));

        return [
            'id' => $credentialId,
            'rawId' => $credentialId,
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => base64_encode(json_encode([
                    'type' => 'webauthn.create',
                    'challenge' => $challenge['challenge'],
                    'origin' => 'http://localhost',
                    'crossOrigin' => false
                ])),
                'attestationObject' => base64_encode($this->generateMockAttestationObject())
            ],
            'clientExtensionResults' => []
        ];
    }

    /**
     * Simulate hardware security key authentication response
     */
    protected function simulateAuthenticationResponse(array $challenge, string $credentialId): array
    {
        return [
            'id' => $credentialId,
            'rawId' => $credentialId,
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => base64_encode(json_encode([
                    'type' => 'webauthn.get',
                    'challenge' => $challenge['challenge'],
                    'origin' => 'http://localhost',
                    'crossOrigin' => false
                ])),
                'authenticatorData' => base64_encode(random_bytes(37)),
                'signature' => base64_encode(random_bytes(64)),
                'userHandle' => base64_encode($this->testUser->getKey())
            ],
            'clientExtensionResults' => []
        ];
    }

    /**
     * Generate a mock attestation object for testing
     */
    protected function generateMockAttestationObject(): string
    {
        // Simplified CBOR-encoded attestation object for testing
        // In production, this would be properly encoded with real cryptographic data
        return random_bytes(200);
    }

    /**
     * Create a WebAuthn credential for testing
     */
    protected function createWebAuthnCredential(?User $user = null, array $attributes = []): WebAuthnCredential
    {
        $user = $user ?? $this->testUser;

        return WebAuthnCredential::factory()
            ->for($user)
            ->create(array_merge([
                'credential_id' => base64_encode(random_bytes(32)),
                'public_key' => base64_encode(random_bytes(65)),
                'counter' => 0,
                'aaguid' => $this->faker->uuid,
                'transports' => ['usb'],
                'attestation_type' => 'none',
                'trust_path' => [],
                'is_active' => true,
            ], $attributes));
    }

    /**
     * Simulate platform authenticator (Touch ID, Face ID, Windows Hello)
     */
    protected function simulatePlatformAuthenticator(): array
    {
        return [
            'authenticatorAttachment' => 'platform',
            'transport' => 'internal',
            'aaguid' => '00000000-0000-0000-0000-000000000000',
            'userVerification' => true,
            'residentKey' => true
        ];
    }

    /**
     * Simulate cross-platform authenticator (USB security key)
     */
    protected function simulateCrossPlatformAuthenticator(): array
    {
        return [
            'authenticatorAttachment' => 'cross-platform',
            'transport' => 'usb',
            'aaguid' => 'f8a011f3-8c0a-4d15-8006-17111f9edc7d', // YubiKey 5 Series
            'userVerification' => false,
            'residentKey' => false
        ];
    }

    /**
     * Assert WebAuthn credential structure
     */
    protected function assertWebAuthnCredential(array $credential): void
    {
        $this->assertArrayHasKey('id', $credential);
        $this->assertArrayHasKey('type', $credential);
        $this->assertArrayHasKey('response', $credential);
        $this->assertEquals('public-key', $credential['type']);

        $response = $credential['response'];
        $this->assertArrayHasKey('clientDataJSON', $response);
        $this->assertArrayHasKey('attestationObject', $response);
    }

    /**
     * Assert WebAuthn authentication assertion structure
     */
    protected function assertWebAuthnAssertion(array $assertion): void
    {
        $this->assertArrayHasKey('id', $assertion);
        $this->assertArrayHasKey('type', $assertion);
        $this->assertArrayHasKey('response', $assertion);
        $this->assertEquals('public-key', $assertion['type']);

        $response = $assertion['response'];
        $this->assertArrayHasKey('clientDataJSON', $response);
        $this->assertArrayHasKey('authenticatorData', $response);
        $this->assertArrayHasKey('signature', $response);
    }

    /**
     * Mock WebAuthn browser support
     */
    protected function mockWebAuthnSupport(bool $supported = true): void
    {
        if ($supported) {
            $this->withHeaders(['X-WebAuthn-Support' => 'true']);
        } else {
            $this->withHeaders(['X-WebAuthn-Support' => 'false']);
        }
    }

    /**
     * Simulate network latency for realistic testing
     */
    protected function simulateNetworkLatency(int $milliseconds = 100): void
    {
        usleep($milliseconds * 1000);
    }
}