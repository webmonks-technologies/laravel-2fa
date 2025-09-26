<?php

declare(strict_types=1);

namespace WebMonks\LaravelTwoFA\Tests\WebAuthn\Feature;

use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use WebMonks\LaravelTwoFA\Events\WebAuthnAuthenticationFailed;
use WebMonks\LaravelTwoFA\Events\WebAuthnAuthenticationSuccessful;
use WebMonks\LaravelTwoFA\Models\WebAuthnCredential;
use WebMonks\LaravelTwoFA\Tests\WebAuthn\WebAuthnTestCase;

/**
 * Feature tests for WebAuthn authentication flow
 */
class WebAuthnAuthenticationTest extends WebAuthnTestCase
{
    use WithFaker;

    #[Test]
    public function it_can_initiate_webauthn_authentication(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser);

        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/authenticate/options');

        $response->assertStatus(Response::HTTP_OK);
        $response->assertJsonStructure([
            'challenge',
            'timeout',
            'rpId',
            'allowCredentials' => [
                '*' => ['type', 'id', 'transports']
            ],
            'userVerification'
        ]);

        // Verify challenge is stored in session
        $this->assertNotNull(session('webauthn.authentication_challenge'));
    }

    #[Test]
    public function it_returns_empty_credentials_for_user_without_webauthn(): void
    {
        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/authenticate/options');

        $response->assertStatus(Response::HTTP_OK);
        $response->assertJson([
            'allowCredentials' => []
        ]);
    }

    #[Test]
    public function it_can_complete_webauthn_authentication(): void
    {
        Event::fake([
            WebAuthnAuthenticationSuccessful::class,
        ]);

        $credential = $this->createWebAuthnCredential($this->testUser);

        $this->actingAs($this->testUser);

        // Get authentication options
        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        // Simulate authentication response
        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse
        ]);

        $response->assertStatus(Response::HTTP_OK);
        $response->assertJson([
            'success' => true,
            'message' => 'WebAuthn authentication successful'
        ]);

        Event::assertDispatched(WebAuthnAuthenticationSuccessful::class);

        // Verify credential counter was incremented
        $credential->refresh();
        $this->assertGreaterThan(0, $credential->counter);
        $this->assertNotNull($credential->last_used_at);
    }

    #[Test]
    public function it_fails_authentication_with_invalid_credential(): void
    {
        Event::fake([
            WebAuthnAuthenticationFailed::class,
        ]);

        $this->createWebAuthnCredential($this->testUser);

        $this->actingAs($this->testUser);

        // Get authentication options
        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        // Use wrong credential ID
        $authResponse = $this->simulateAuthenticationResponse($challenge, 'wrong-credential-id');

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse
        ]);

        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
        $response->assertJson([
            'error' => 'Authentication failed'
        ]);

        Event::assertDispatched(WebAuthnAuthenticationFailed::class);
    }

    #[Test]
    public function it_rejects_authentication_without_active_challenge(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser);

        $this->actingAs($this->testUser);

        // Don't initiate authentication options first
        $authResponse = $this->simulateAuthenticationResponse([
            'challenge' => base64_encode(random_bytes(32))
        ], $credential->credential_id);

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse
        ]);

        $response->assertStatus(Response::HTTP_BAD_REQUEST);
        $response->assertJson([
            'error' => 'No active authentication challenge'
        ]);
    }

    #[Test]
    public function it_prevents_replay_attacks(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser, ['counter' => 5]);

        $this->actingAs($this->testUser);

        // Get authentication options
        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        // First authentication should succeed
        $response1 = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse
        ]);

        $response1->assertStatus(Response::HTTP_OK);

        // Get new challenge for second attempt
        $optionsResponse2 = $this->postJson('/api/webauthn/authenticate/options');

        // Second authentication with same response should fail
        $response2 = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse
        ]);

        $response2->assertStatus(Response::HTTP_UNAUTHORIZED);
        $response2->assertJson([
            'error' => 'Replay attack detected'
        ]);
    }

    #[Test]
    public function it_handles_revoked_credentials(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser, [
            'is_active' => false,
            'revoked_at' => now()
        ]);

        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/authenticate/options');

        $response->assertStatus(Response::HTTP_OK);
        $response->assertJson([
            'allowCredentials' => []
        ]);
    }

    #[Test]
    public function it_validates_authentication_response_structure(): void
    {
        $this->createWebAuthnCredential($this->testUser);

        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => ['invalid' => 'structure']
        ]);

        $response->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY);
        $response->assertJsonValidationErrors(['credential']);
    }

    #[Test]
    public function it_requires_authentication_for_webauthn_authentication(): void
    {
        $response = $this->postJson('/api/webauthn/authenticate/options');

        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
    }

    #[Test]
    public function it_handles_expired_challenges(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser);

        $this->actingAs($this->testUser);

        // Get authentication options
        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        // Simulate time passage beyond timeout
        $this->travel(65)->seconds();

        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse
        ]);

        $response->assertStatus(Response::HTTP_BAD_REQUEST);
        $response->assertJson([
            'error' => 'Challenge expired'
        ]);
    }

    #[Test]
    public function it_supports_usernameless_authentication(): void
    {
        // Create resident key credential
        $credential = $this->createWebAuthnCredential($this->testUser, [
            'resident_key' => true
        ]);

        // Don't authenticate user first (usernameless flow)
        $response = $this->postJson('/api/webauthn/authenticate/usernameless/options');

        $response->assertStatus(Response::HTTP_OK);
        $response->assertJsonStructure([
            'challenge',
            'timeout',
            'rpId',
            'userVerification'
        ]);

        // Should not include allowCredentials for usernameless
        $this->assertArrayNotHasKey('allowCredentials', $response->json());
    }

    #[Test]
    public function it_completes_usernameless_authentication(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser, [
            'resident_key' => true
        ]);

        // Get usernameless options
        $optionsResponse = $this->postJson('/api/webauthn/authenticate/usernameless/options');
        $challenge = $optionsResponse->json();

        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);
        $authResponse['response']['userHandle'] = base64_encode($this->testUser->getKey());

        $response = $this->postJson('/api/webauthn/authenticate/usernameless/verify', [
            'credential' => $authResponse
        ]);

        $response->assertStatus(Response::HTTP_OK);
        $response->assertJson([
            'success' => true,
            'message' => 'Usernameless authentication successful'
        ]);

        // User should be authenticated
        $this->assertAuthenticatedAs($this->testUser);
    }

    #[Test]
    public function it_handles_multiple_credentials_per_user(): void
    {
        $credential1 = $this->createWebAuthnCredential($this->testUser, ['name' => 'Key 1']);
        $credential2 = $this->createWebAuthnCredential($this->testUser, ['name' => 'Key 2']);

        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/authenticate/options');

        $response->assertStatus(Response::HTTP_OK);

        $allowedCredentials = $response->json('allowCredentials');
        $this->assertCount(2, $allowedCredentials);

        $credentialIds = array_column($allowedCredentials, 'id');
        $this->assertContains($credential1->credential_id, $credentialIds);
        $this->assertContains($credential2->credential_id, $credentialIds);
    }

    #[Test]
    public function it_validates_origin_in_authentication(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser);

        $this->actingAs($this->testUser);

        // Get authentication options
        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        // Modify client data with different origin
        $clientData = json_decode(base64_decode($authResponse['response']['clientDataJSON']), true);
        $clientData['origin'] = 'https://evil.com';
        $authResponse['response']['clientDataJSON'] = base64_encode(json_encode($clientData));

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse
        ]);

        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
        $response->assertJson([
            'error' => 'Invalid origin'
        ]);
    }

    #[Test]
    public function it_enforces_user_verification_when_required(): void
    {
        config(['two-factor-auth.webauthn.user_verification' => 'required']);

        $credential = $this->createWebAuthnCredential($this->testUser);

        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/authenticate/options');

        $response->assertStatus(Response::HTTP_OK);
        $response->assertJson([
            'userVerification' => 'required'
        ]);
    }

    #[Test]
    public function it_records_authentication_attempts(): void
    {
        $credential = $this->createWebAuthnCredential($this->testUser);

        $this->actingAs($this->testUser);

        // Get authentication options
        $optionsResponse = $this->postJson('/api/webauthn/authenticate/options');
        $challenge = $optionsResponse->json();

        $authResponse = $this->simulateAuthenticationResponse($challenge, $credential->credential_id);

        $response = $this->postJson('/api/webauthn/authenticate/verify', [
            'credential' => $authResponse
        ]);

        $response->assertStatus(Response::HTTP_OK);

        // Verify last used timestamp and counter were updated
        $credential->refresh();
        $this->assertNotNull($credential->last_used_at);
        $this->assertGreaterThan(0, $credential->counter);
    }

    #[Test]
    public function it_handles_different_transport_types(): void
    {
        $usbCredential = $this->createWebAuthnCredential($this->testUser, [
            'transports' => ['usb'],
            'name' => 'USB Key'
        ]);

        $nfcCredential = $this->createWebAuthnCredential($this->testUser, [
            'transports' => ['nfc'],
            'name' => 'NFC Key'
        ]);

        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/authenticate/options');

        $response->assertStatus(Response::HTTP_OK);

        $allowedCredentials = $response->json('allowCredentials');
        $this->assertCount(2, $allowedCredentials);

        foreach ($allowedCredentials as $credential) {
            $this->assertArrayHasKey('transports', $credential);
            $this->assertContains($credential['transports'][0], ['usb', 'nfc']);
        }
    }

    #[Test]
    public function it_generates_unique_challenges_for_each_authentication(): void
    {
        $this->createWebAuthnCredential($this->testUser);

        $this->actingAs($this->testUser);

        $response1 = $this->postJson('/api/webauthn/authenticate/options');
        $response2 = $this->postJson('/api/webauthn/authenticate/options');

        $challenge1 = $response1->json('challenge');
        $challenge2 = $response2->json('challenge');

        $this->assertNotEquals($challenge1, $challenge2);
    }
}