<?php

declare(strict_types=1);

namespace WebMonks\LaravelTwoFA\Tests\WebAuthn\Integration;

use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use WebMonks\LaravelTwoFA\Events\WebAuthnSecurityViolation;
use WebMonks\LaravelTwoFA\Models\WebAuthnCredential;
use WebMonks\LaravelTwoFA\Tests\WebAuthn\WebAuthnTestCase;

/**
 * Integration tests for WebAuthn security features and attack prevention
 */
class WebAuthnSecurityTest extends WebAuthnTestCase
{
    use WithFaker;

    #[Test]
    public function it_prevents_cross_origin_attacks(): void
    {
        Event::fake([WebAuthnSecurityViolation::class]);

        $credential = $this->createWebAuthnCredential($this->testUser);
        $this->actingAs($this->testUser);

        // Get authentication options
        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        // Simulate attack from different origin
        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);
        $clientData = json_decode(base64_decode($authResponse['response']['clientDataJSON']), true);
        $clientData['origin'] = 'https://attacker.com';
        $authResponse['response']['clientDataJSON'] = base64_encode(json_encode($clientData));

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse
        ]);

        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
        Event::assertDispatched(WebAuthnSecurityViolation::class, function ($event) {
            return $event->type === 'cross_origin_attack';
        });
    }

    #[Test]
    public function it_detects_and_prevents_replay_attacks(): void
    {
        Event::fake([WebAuthnSecurityViolation::class]);

        $credential = $this->createWebAuthnCredential($this->testUser, ['counter' => 10]);
        $this->actingAs($this->testUser);

        // First authentication
        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();
        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        $this->postJson('/api/webauthn/authenticate/verify', ['credential' => $authResponse])
            ->assertStatus(Response::HTTP_OK);

        // Second authentication with same response (replay attack)
        $optionsResponse2 = $this->postJson('/api/webauthn/authenticate/options');

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse
        ]);

        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
        Event::assertDispatched(WebAuthnSecurityViolation::class, function ($event) {
            return $event->type === 'replay_attack';
        });
    }

    #[Test]
    public function it_enforces_counter_rollback_protection(): void
    {
        Event::fake([WebAuthnSecurityViolation::class]);

        $credential = $this->createWebAuthnCredential($this->testUser, ['counter' => 100]);
        $this->actingAs($this->testUser);

        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        // Simulate response with rolled back counter
        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        // Mock authenticator data with lower counter (would be extracted from real data)
        // This simulates a cloned authenticator with rolled back counter

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse,
            '_test_counter' => 50 // Simulate lower counter for testing
        ]);

        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
        Event::assertDispatched(WebAuthnSecurityViolation::class, function ($event) {
            return $event->type === 'counter_rollback';
        });
    }

    #[Test]
    public function it_validates_relying_party_id_hash(): void
    {
        Event::fake([WebAuthnSecurityViolation::class]);

        $credential = $this->createWebAuthnCredential($this->testUser);
        $this->actingAs($this->testUser);

        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        // Simulate authenticator data with wrong RP ID hash
        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse,
            '_test_rpid_hash' => 'invalid_hash' // Simulate wrong RP ID hash
        ]);

        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
        Event::assertDispatched(WebAuthnSecurityViolation::class, function ($event) {
            return $event->type === 'invalid_rpid';
        });
    }

    #[Test]
    public function it_enforces_user_presence_flag(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser);
        $this->actingAs($this->testUser);

        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        // Simulate response without user presence flag
        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse,
            '_test_user_present' => false // Simulate missing user presence
        ]);

        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
        $response->assertJson(['error' => 'User presence required']);
    }

    #[Test]
    public function it_enforces_user_verification_when_required(): void
    {
        Config::set('two-factor-auth.webauthn.user_verification', 'required');

        $credential = $this->createWebAuthnCredential($this->testUser);
        $this->actingAs($this->testUser);

        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        // Simulate response without user verification
        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse,
            '_test_user_verified' => false // Simulate missing user verification
        ]);

        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
        $response->assertJson(['error' => 'User verification required']);
    }

    #[Test]
    public function it_prevents_credential_stuffing_attacks(): void
    {
        $this->actingAs($this->testUser);

        // Attempt multiple registrations with random credential IDs
        for ($i = 0; $i < 10; $i++) {
            $optionsResponse = $this->postJson('/api/webauthn/register/options');
            $challenge = $optionsResponse->json();

            $registrationResponse = $this->simulateRegistrationResponse($challenge);
            $registrationResponse['id'] = base64_encode(random_bytes(32)); // Random credential ID

            $response = $this->postJson('/api/webauthn/register/verify', [
                'credential' => $registrationResponse,
                'name' => "Attack Key {$i}"
            ]);

            if ($i >= 3) { // Rate limiting should kick in
                $response->assertStatus(Response::HTTP_TOO_MANY_REQUESTS);
                break;
            }
        }
    }

    #[Test]
    public function it_validates_attestation_statement_integrity(): void
    {
        Config::set('two-factor-auth.webauthn.attestation', 'direct');

        $this->actingAs($this->testUser);

        $optionsResponse = $this->postJson('/api/webauthn/register/options');
        $challenge = $optionsResponse->json();

        // Simulate registration with tampered attestation
        $registrationResponse = $this->simulateRegistrationResponse($challenge);

        // Corrupt the attestation object
        $attestationObject = base64_decode($registrationResponse['response']['attestationObject']);
        $corruptedAttestation = substr_replace($attestationObject, 'X', 10, 1);
        $registrationResponse['response']['attestationObject'] = base64_encode($corruptedAttestation);

        $response = $this->postJson('/api/webauthn/register/verify', [
            'credential' => $registrationResponse,
            'name' => 'Tampered Key'
        ]);

        $response->assertStatus(Response::HTTP_BAD_REQUEST);
        $response->assertJson(['error' => 'Invalid attestation statement']);
    }

    #[Test]
    public function it_enforces_timeout_constraints(): void
    {
        Config::set('two-factor-auth.webauthn.timeout', 5000); // 5 second timeout

        $credential = $this->createWebAuthnCredential($this->testUser);
        $this->actingAs($this->testUser);

        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        // Simulate time passage beyond timeout
        $this->travel(10)->seconds();

        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse
        ]);

        $response->assertStatus(Response::HTTP_BAD_REQUEST);
        $response->assertJson(['error' => 'Challenge expired']);
    }

    #[Test]
    public function it_prevents_cross_user_credential_attacks(): void
    {
        $user1 = $this->testUser;
        $user2 = User::factory()->create();

        // User 1 registers a credential
        $credential1 = $this->createWebAuthnCredential($user1);

        // User 2 tries to authenticate with User 1's credential
        $this->actingAs($user2);

        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential1->credential_id);

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse
        ]);

        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
        $response->assertJson(['error' => 'Credential not found']);
    }

    #[Test]
    public function it_enforces_https_in_production(): void
    {
        Config::set('app.env', 'production');

        $this->actingAs($this->testUser);

        // Simulate non-HTTPS request in production
        $response = $this->call('POST', '/api/webauthn/register/options', [], [], [], [
            'HTTPS' => 'off',
            'SERVER_PORT' => '80'
        ]);

        $response->assertStatus(Response::HTTP_FORBIDDEN);
        $response->assertJson(['error' => 'HTTPS required for WebAuthn in production']);
    }

    #[Test]
    public function it_validates_client_data_type(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser);
        $this->actingAs($this->testUser);

        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        // Tamper with client data type
        $clientData = json_decode(base64_decode($authResponse['response']['clientDataJSON']), true);
        $clientData['type'] = 'webauthn.create'; // Wrong type for authentication
        $authResponse['response']['clientDataJSON'] = base64_encode(json_encode($clientData));

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse
        ]);

        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
        $response->assertJson(['error' => 'Invalid client data type']);
    }

    #[Test]
    public function it_logs_security_violations(): void
    {
        Log::shouldReceive('warning')
            ->once()
            ->with('WebAuthn security violation detected', \Mockery::type('array'));

        $credential = $this->createWebAuthnCredential($this->testUser);
        $this->actingAs($this->testUser);

        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        // Simulate cross-origin attack
        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);
        $clientData = json_decode(base64_decode($authResponse['response']['clientDataJSON']), true);
        $clientData['origin'] = 'https://attacker.com';
        $authResponse['response']['clientDataJSON'] = base64_encode(json_encode($clientData));

        $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse
        ]);
    }

    #[Test]
    public function it_disables_compromised_credentials(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser);
        $this->actingAs($this->testUser);

        // Simulate multiple failed authentication attempts with same credential
        for ($i = 0; $i < 5; $i++) {
            $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
            $challenge = $optionsResponse->json();

            $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

            // Corrupt the signature to cause failure
            $authResponse['response']['signature'] = base64_encode(random_bytes(64));

            $this->postJson('/api/webauthn/authenticate/verify', [
                'credential' => $authResponse
            ]);
        }

        // Credential should be automatically disabled
        $credential->refresh();
        $this->assertFalse($credential->is_active);
        $this->assertNotNull($credential->revoked_at);
    }

    #[Test]
    public function it_enforces_allowed_credential_algorithms(): void
    {
        Config::set('two-factor-auth.webauthn.algorithms', [-7]); // Only ES256

        $this->actingAs($this->testUser);

        $optionsResponse = $this->postJson('/api/webauthn/register/options');
        $challenge = $optionsResponse->json();

        // Verify only allowed algorithm is present
        $this->assertCount(1, $challenge['pubKeyCredParams']);
        $this->assertEquals(-7, $challenge['pubKeyCredParams'][0]['alg']);

        $registrationResponse = $this->simulateRegistrationResponse($challenge);

        // Simulate response with unsupported algorithm
        $response = $this->postJson('/api/webauthn/register/verify', [
            'credential' => $registrationResponse,
            'name' => 'Unsupported Algorithm Key',
            '_test_algorithm' => -257 // RS256 (not allowed)
        ]);

        $response->assertStatus(Response::HTTP_BAD_REQUEST);
        $response->assertJson(['error' => 'Unsupported algorithm']);
    }

    #[Test]
    public function it_validates_challenge_entropy(): void
    {
        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/register/options');
        $challenge = base64_decode($response->json('challenge'));

        // Verify challenge has sufficient entropy (256 bits)
        $this->assertEquals(32, strlen($challenge));

        // Verify challenge is truly random (basic entropy test)
        $entropy = strlen(count_chars($challenge, 3));
        $this->assertGreaterThan(20, $entropy); // Should have good character distribution
    }

    #[Test]
    public function it_prevents_timing_attacks_on_credential_lookup(): void
    {
        $validCredential = $this->createWebAuthnCredential($this->testUser);
        $this->actingAs($this->testUser);

        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        // Time authentication with valid credential
        $start1 = microtime(true);
        $authResponse1 = $this->simulateAuthenticationResponse($challenge, $validCredential->credential_id);
        $this->postJson('/api/webauthn/authenticate/verify', ['credential' => $authResponse1]);
        $time1 = microtime(true) - $start1;

        // Get new challenge
        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        // Time authentication with invalid credential
        $start2 = microtime(true);
        $authResponse2 = $this->simulateAuthenticationResponse($challenge, 'invalid-credential-id');
        $this->postJson('/api/webauthn/authenticate/verify', ['credential' => $authResponse2]);
        $time2 = microtime(true) - $start2;

        // Response times should be similar to prevent timing attacks
        $timeDifference = abs($time1 - $time2);
        $this->assertLessThan(0.1, $timeDifference); // Less than 100ms difference
    }
}