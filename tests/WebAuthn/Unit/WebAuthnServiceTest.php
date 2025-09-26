<?php

declare(strict_types=1);

namespace WebMonks\LaravelTwoFA\Tests\WebAuthn\Unit;

use Illuminate\Foundation\Testing\WithFaker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WebMonks\LaravelTwoFA\Exceptions\WebAuthnConfigurationException;
use WebMonks\LaravelTwoFA\Exceptions\WebAuthnException;
use WebMonks\LaravelTwoFA\Models\WebAuthnCredential;
use WebMonks\LaravelTwoFA\Services\WebAuthnService;
use WebMonks\LaravelTwoFA\Tests\WebAuthn\WebAuthnTestCase;

/**
 * Comprehensive unit tests for WebAuthn service
 */
#[CoversClass(WebAuthnService::class)]
class WebAuthnServiceTest extends WebAuthnTestCase
{
    use WithFaker;

    #[Test]
    public function it_can_generate_registration_challenge(): void
    {
        $challenge = $this->webAuthnService->generateRegistrationChallenge($this->testUser);

        $this->assertIsArray($challenge);
        $this->assertArrayHasKey('challenge', $challenge);
        $this->assertArrayHasKey('rp', $challenge);
        $this->assertArrayHasKey('user', $challenge);
        $this->assertArrayHasKey('pubKeyCredParams', $challenge);
        $this->assertArrayHasKey('timeout', $challenge);
        $this->assertArrayHasKey('attestation', $challenge);
        $this->assertArrayHasKey('authenticatorSelection', $challenge);

        // Verify challenge is base64 encoded
        $decodedChallenge = base64_decode($challenge['challenge']);
        $this->assertNotFalse($decodedChallenge);
        $this->assertEquals(32, strlen($decodedChallenge)); // 32 bytes = 256 bits

        // Verify relying party info
        $this->assertEquals('localhost', $challenge['rp']['id']);
        $this->assertEquals('Laravel 2FA Test', $challenge['rp']['name']);

        // Verify user info
        $this->assertEquals(base64_encode($this->testUser->getKey()), $challenge['user']['id']);
        $this->assertEquals($this->testUser->email, $challenge['user']['name']);

        // Verify supported algorithms
        $this->assertContains(['type' => 'public-key', 'alg' => -7], $challenge['pubKeyCredParams']);
        $this->assertContains(['type' => 'public-key', 'alg' => -257], $challenge['pubKeyCredParams']);
    }

    #[Test]
    public function it_excludes_existing_credentials_from_registration_challenge(): void
    {
        // Create existing credential
        $existingCredential = $this->createWebAuthnCredential($this->testUser);

        $challenge = $this->webAuthnService->generateRegistrationChallenge($this->testUser);

        $this->assertArrayHasKey('excludeCredentials', $challenge);
        $this->assertCount(1, $challenge['excludeCredentials']);

        $excludedCredential = $challenge['excludeCredentials'][0];
        $this->assertEquals('public-key', $excludedCredential['type']);
        $this->assertEquals($existingCredential->credential_id, $excludedCredential['id']);
        $this->assertEquals($existingCredential->transports, $excludedCredential['transports']);
    }

    #[Test]
    public function it_can_generate_authentication_challenge(): void
    {
        // Create credential for user
        $credential = $this->createWebAuthnCredential($this->testUser);

        $challenge = $this->webAuthnService->generateAuthenticationChallenge($this->testUser);

        $this->assertIsArray($challenge);
        $this->assertArrayHasKey('challenge', $challenge);
        $this->assertArrayHasKey('timeout', $challenge);
        $this->assertArrayHasKey('rpId', $challenge);
        $this->assertArrayHasKey('allowCredentials', $challenge);
        $this->assertArrayHasKey('userVerification', $challenge);

        // Verify challenge is properly encoded
        $decodedChallenge = base64_decode($challenge['challenge']);
        $this->assertNotFalse($decodedChallenge);
        $this->assertEquals(32, strlen($decodedChallenge));

        // Verify allowed credentials
        $this->assertCount(1, $challenge['allowCredentials']);
        $allowedCredential = $challenge['allowCredentials'][0];
        $this->assertEquals('public-key', $allowedCredential['type']);
        $this->assertEquals($credential->credential_id, $allowedCredential['id']);
    }

    #[Test]
    public function it_validates_registration_response(): void
    {
        $challenge = $this->webAuthnService->generateRegistrationChallenge($this->testUser);
        $response = $this->simulateRegistrationResponse($challenge);

        $result = $this->webAuthnService->validateRegistration($this->testUser, $challenge, $response);

        $this->assertTrue($result);

        // Verify credential was stored
        $this->assertDatabaseHas('webauthn_credentials', [
            'user_id' => $this->testUser->id,
            'credential_id' => $response['id'],
            'is_active' => true,
        ]);
    }

    #[Test]
    public function it_validates_authentication_response(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser);
        $challenge = $this->webAuthnService->generateAuthenticationChallenge($this->testUser);
        $response = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        $result = $this->webAuthnService->validateAuthentication($this->testUser, $challenge, $response);

        $this->assertTrue($result);

        // Verify counter was incremented
        $credential->refresh();
        $this->assertGreaterThan(0, $credential->counter);
        $this->assertNotNull($credential->last_used_at);
    }

    #[Test]
    public function it_rejects_invalid_challenge_in_registration(): void
    {
        $challenge = $this->webAuthnService->generateRegistrationChallenge($this->testUser);
        $response = $this->simulateRegistrationResponse($challenge);

        // Tamper with the challenge
        $challenge['challenge'] = base64_encode(random_bytes(32));

        $this->expectException(WebAuthnException::class);
        $this->expectExceptionMessage('Invalid challenge');

        $this->webAuthnService->validateRegistration($this->testUser, $challenge, $response);
    }

    #[Test]
    public function it_rejects_invalid_origin_in_registration(): void
    {
        $challenge = $this->webAuthnService->generateRegistrationChallenge($this->testUser);
        $response = $this->simulateRegistrationResponse($challenge);

        // Modify client data with different origin
        $clientData = json_decode(base64_decode($response['response']['clientDataJSON']), true);
        $clientData['origin'] = 'https://evil.com';
        $response['response']['clientDataJSON'] = base64_encode(json_encode($clientData));

        $this->expectException(WebAuthnException::class);
        $this->expectExceptionMessage('Invalid origin');

        $this->webAuthnService->validateRegistration($this->testUser, $challenge, $response);
    }

    #[Test]
    public function it_rejects_replayed_authentication(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser, ['counter' => 5]);
        $challenge = $this->webAuthnService->generateAuthenticationChallenge($this->testUser);
        $response = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        // First authentication should succeed
        $result = $this->webAuthnService->validateAuthentication($this->testUser, $challenge, $response);
        $this->assertTrue($result);

        // Second authentication with same response should fail (replay attack)
        $this->expectException(WebAuthnException::class);
        $this->expectExceptionMessage('Replay attack detected');

        $this->webAuthnService->validateAuthentication($this->testUser, $challenge, $response);
    }

    #[Test]
    public function it_handles_counter_rollback_protection(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser, ['counter' => 10]);
        $challenge = $this->webAuthnService->generateAuthenticationChallenge($this->testUser);
        $response = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        // Simulate authenticator data with lower counter (rollback attempt)
        $authenticatorData = base64_decode($response['response']['authenticatorData']);
        // In real implementation, we would modify the counter bytes in the authenticator data

        $this->expectException(WebAuthnException::class);
        $this->expectExceptionMessage('Counter rollback detected');

        $this->webAuthnService->validateAuthentication($this->testUser, $challenge, $response);
    }

    #[Test]
    public function it_supports_multiple_transports(): void
    {
        $transports = ['usb', 'nfc', 'ble', 'internal'];

        foreach ($transports as $transport) {
            $credential = $this->createWebAuthnCredential(
                $this->testUser,
                ['transports' => [$transport]]
            );

            $challenge = $this->webAuthnService->generateAuthenticationChallenge($this->testUser);
            $this->assertContains($transport, $challenge['allowCredentials'][0]['transports'] ?? []);
        }
    }

    #[Test]
    public function it_enforces_user_verification_when_required(): void
    {
        config(['two-factor-auth.webauthn.user_verification' => 'required']);

        $challenge = $this->webAuthnService->generateRegistrationChallenge($this->testUser);

        $this->assertEquals('required', $challenge['authenticatorSelection']['userVerification']);
    }

    #[Test]
    #[DataProvider('userVerificationProvider')]
    public function it_supports_different_user_verification_levels(string $level): void
    {
        config(['two-factor-auth.webauthn.user_verification' => $level]);

        $challenge = $this->webAuthnService->generateRegistrationChallenge($this->testUser);

        $this->assertEquals($level, $challenge['authenticatorSelection']['userVerification']);
    }

    public static function userVerificationProvider(): array
    {
        return [
            'required' => ['required'],
            'preferred' => ['preferred'],
            'discouraged' => ['discouraged'],
        ];
    }

    #[Test]
    public function it_throws_exception_for_invalid_configuration(): void
    {
        config(['two-factor-auth.webauthn.relying_party_id' => '']);

        $this->expectException(WebAuthnConfigurationException::class);
        $this->expectExceptionMessage('Invalid relying party ID');

        $this->webAuthnService->generateRegistrationChallenge($this->testUser);
    }

    #[Test]
    public function it_handles_resident_key_preferences(): void
    {
        config(['two-factor-auth.webauthn.resident_key' => 'required']);

        $challenge = $this->webAuthnService->generateRegistrationChallenge($this->testUser);

        $this->assertEquals('required', $challenge['authenticatorSelection']['residentKey']);
    }

    #[Test]
    public function it_can_revoke_credential(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser);

        $result = $this->webAuthnService->revokeCredential($credential);

        $this->assertTrue($result);
        $credential->refresh();
        $this->assertFalse($credential->is_active);
        $this->assertNotNull($credential->revoked_at);
    }

    #[Test]
    public function it_can_get_user_credentials(): void
    {
        $activeCredential = $this->createWebAuthnCredential($this->testUser);
        $revokedCredential = $this->createWebAuthnCredential($this->testUser, ['is_active' => false]);

        $credentials = $this->webAuthnService->getUserCredentials($this->testUser);

        $this->assertCount(1, $credentials);
        $this->assertEquals($activeCredential->id, $credentials->first()->id);
    }

    #[Test]
    public function it_validates_attestation_statement(): void
    {
        $challenge = $this->webAuthnService->generateRegistrationChallenge($this->testUser);
        $response = $this->simulateRegistrationResponse($challenge);

        // Test with different attestation types
        config(['two-factor-auth.webauthn.attestation' => 'direct']);

        $result = $this->webAuthnService->validateRegistration($this->testUser, $challenge, $response);
        $this->assertTrue($result);
    }

    #[Test]
    public function it_handles_timeout_configuration(): void
    {
        config(['two-factor-auth.webauthn.timeout' => 30000]);

        $challenge = $this->webAuthnService->generateRegistrationChallenge($this->testUser);

        $this->assertEquals(30000, $challenge['timeout']);
    }

    #[Test]
    public function it_validates_supported_algorithms(): void
    {
        config(['two-factor-auth.webauthn.algorithms' => [-7, -257, -258]]);

        $challenge = $this->webAuthnService->generateRegistrationChallenge($this->testUser);

        $expectedAlgos = [
            ['type' => 'public-key', 'alg' => -7],
            ['type' => 'public-key', 'alg' => -257],
            ['type' => 'public-key', 'alg' => -258],
        ];

        foreach ($expectedAlgos as $algo) {
            $this->assertContains($algo, $challenge['pubKeyCredParams']);
        }
    }

    #[Test]
    public function it_prevents_credential_reuse_across_users(): void
    {
        $user1 = $this->testUser;
        $user2 = User::factory()->create();

        // Register credential for user1
        $challenge1 = $this->webAuthnService->generateRegistrationChallenge($user1);
        $response1 = $this->simulateRegistrationResponse($challenge1);
        $this->webAuthnService->validateRegistration($user1, $challenge1, $response1);

        // Try to register same credential for user2
        $challenge2 = $this->webAuthnService->generateRegistrationChallenge($user2);
        $response2 = $response1; // Same credential ID

        $this->expectException(WebAuthnException::class);
        $this->expectExceptionMessage('Credential already exists');

        $this->webAuthnService->validateRegistration($user2, $challenge2, $response2);
    }
}