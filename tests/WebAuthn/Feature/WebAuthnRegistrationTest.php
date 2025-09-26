<?php

declare(strict_types=1);

namespace WebMonks\LaravelTwoFA\Tests\WebAuthn\Feature;

use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Response;
use PHPUnit\Framework\Attributes\Test;
use WebMonks\LaravelTwoFA\Events\WebAuthnCredentialRegistered;
use WebMonks\LaravelTwoFA\Models\WebAuthnCredential;
use WebMonks\LaravelTwoFA\Tests\WebAuthn\WebAuthnTestCase;

/**
 * Feature tests for WebAuthn credential registration flow
 */
class WebAuthnRegistrationTest extends WebAuthnTestCase
{
    use WithFaker;

    #[Test]
    public function it_can_initiate_webauthn_registration(): void
    {
        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/register/options');

        $response->assertStatus(Response::HTTP_OK);
        $response->assertJsonStructure([
            'challenge',
            'rp' => ['id', 'name'],
            'user' => ['id', 'name', 'displayName'],
            'pubKeyCredParams',
            'timeout',
            'attestation',
            'authenticatorSelection' => [
                'authenticatorAttachment',
                'userVerification',
                'residentKey'
            ],
            'excludeCredentials'
        ]);

        // Verify challenge is stored in session
        $this->assertNotNull(session('webauthn.registration_challenge'));
    }

    #[Test]
    public function it_excludes_existing_credentials_from_registration_options(): void
    {
        $existingCredential = $this->createWebAuthnCredential($this->testUser);

        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/register/options');

        $response->assertStatus(Response::HTTP_OK);

        $excludeCredentials = $response->json('excludeCredentials');
        $this->assertCount(1, $excludeCredentials);
        $this->assertEquals($existingCredential->credential_id, $excludeCredentials[0]['id']);
    }

    #[Test]
    public function it_can_complete_webauthn_registration(): void
    {
        $this->expectsEvents([WebAuthnCredentialRegistered::class]);

        $this->actingAs($this->testUser);

        // Get registration options
        $optionsResponse = $this->postJson('/api/webauthn/register/options');
        $challenge = $optionsResponse->json();

        // Simulate registration response
        $registrationResponse = $this->simulateRegistrationResponse($challenge);

        $response = $this->postJson('/api/webauthn/register/verify', [
            'credential' => $registrationResponse,
            'name' => 'My Security Key'
        ]);

        $response->assertStatus(Response::HTTP_CREATED);
        $response->assertJson([
            'success' => true,
            'message' => 'WebAuthn credential registered successfully'
        ]);

        // Verify credential was stored
        $this->assertDatabaseHas('webauthn_credentials', [
            'user_id' => $this->testUser->id,
            'credential_id' => $registrationResponse['id'],
            'name' => 'My Security Key',
            'is_active' => true
        ]);
    }

    #[Test]
    public function it_validates_registration_response_structure(): void
    {
        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/register/verify', [
            'credential' => ['invalid' => 'structure']
        ]);

        $response->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY);
        $response->assertJsonValidationErrors(['credential']);
    }

    #[Test]
    public function it_rejects_registration_without_active_challenge(): void
    {
        $this->actingAs($this->testUser);

        // Don't initiate registration options first
        $response = $this->postJson('/api/webauthn/register/verify', [
            'credential' => $this->simulateRegistrationResponse([
                'challenge' => base64_encode(random_bytes(32))
            ]),
            'name' => 'Test Key'
        ]);

        $response->assertStatus(Response::HTTP_BAD_REQUEST);
        $response->assertJson([
            'error' => 'No active registration challenge'
        ]);
    }

    #[Test]
    public function it_prevents_duplicate_credential_registration(): void
    {
        $existingCredential = $this->createWebAuthnCredential($this->testUser);

        $this->actingAs($this->testUser);

        // Get registration options
        $optionsResponse = $this->postJson('/api/webauthn/register/options');
        $challenge = $optionsResponse->json();

        // Try to register existing credential
        $registrationResponse = $this->simulateRegistrationResponse($challenge);
        $registrationResponse['id'] = $existingCredential->credential_id;

        $response = $this->postJson('/api/webauthn/register/verify', [
            'credential' => $registrationResponse,
            'name' => 'Duplicate Key'
        ]);

        $response->assertStatus(Response::HTTP_CONFLICT);
        $response->assertJson([
            'error' => 'Credential already exists'
        ]);
    }

    #[Test]
    public function it_requires_authentication_for_registration(): void
    {
        $response = $this->postJson('/api/webauthn/register/options');

        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
    }

    #[Test]
    public function it_validates_credential_name_requirements(): void
    {
        $this->actingAs($this->testUser);

        // Get registration options
        $optionsResponse = $this->postJson('/api/webauthn/register/options');
        $challenge = $optionsResponse->json();
        $registrationResponse = $this->simulateRegistrationResponse($challenge);

        // Test missing name
        $response = $this->postJson('/api/webauthn/register/verify', [
            'credential' => $registrationResponse
        ]);

        $response->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY);
        $response->assertJsonValidationErrors(['name']);

        // Test name too long
        $response = $this->postJson('/api/webauthn/register/verify', [
            'credential' => $registrationResponse,
            'name' => str_repeat('a', 256)
        ]);

        $response->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY);
        $response->assertJsonValidationErrors(['name']);
    }

    #[Test]
    public function it_handles_platform_authenticator_registration(): void
    {
        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/register/options', [
            'authenticatorType' => 'platform'
        ]);

        $response->assertStatus(Response::HTTP_OK);

        $authenticatorSelection = $response->json('authenticatorSelection');
        $this->assertEquals('platform', $authenticatorSelection['authenticatorAttachment']);
    }

    #[Test]
    public function it_handles_cross_platform_authenticator_registration(): void
    {
        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/register/options', [
            'authenticatorType' => 'cross-platform'
        ]);

        $response->assertStatus(Response::HTTP_OK);

        $authenticatorSelection = $response->json('authenticatorSelection');
        $this->assertEquals('cross-platform', $authenticatorSelection['authenticatorAttachment']);
    }

    #[Test]
    public function it_enforces_maximum_credentials_per_user(): void
    {
        config(['two-factor-auth.webauthn.max_credentials_per_user' => 2]);

        // Create maximum number of credentials
        $this->createWebAuthnCredential($this->testUser);
        $this->createWebAuthnCredential($this->testUser);

        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/register/options');

        $response->assertStatus(Response::HTTP_FORBIDDEN);
        $response->assertJson([
            'error' => 'Maximum number of credentials reached'
        ]);
    }

    #[Test]
    public function it_stores_transport_methods_correctly(): void
    {
        $this->actingAs($this->testUser);

        // Get registration options
        $optionsResponse = $this->postJson('/api/webauthn/register/options');
        $challenge = $optionsResponse->json();

        // Create registration response with specific transports
        $registrationResponse = $this->simulateRegistrationResponse($challenge);
        $registrationResponse['response']['transports'] = ['usb', 'nfc'];

        $response = $this->postJson('/api/webauthn/register/verify', [
            'credential' => $registrationResponse,
            'name' => 'Multi-transport Key'
        ]);

        $response->assertStatus(Response::HTTP_CREATED);

        // Verify transports were stored
        $credential = WebAuthnCredential::where('credential_id', $registrationResponse['id'])->first();
        $this->assertEquals(['usb', 'nfc'], $credential->transports);
    }

    #[Test]
    public function it_generates_unique_challenges_for_each_request(): void
    {
        $this->actingAs($this->testUser);

        $response1 = $this->postJson('/api/webauthn/register/options');
        $response2 = $this->postJson('/api/webauthn/register/options');

        $challenge1 = $response1->json('challenge');
        $challenge2 = $response2->json('challenge');

        $this->assertNotEquals($challenge1, $challenge2);
    }

    #[Test]
    public function it_cleans_up_expired_challenges(): void
    {
        $this->actingAs($this->testUser);

        // Create challenge
        $this->postJson('/api/webauthn/register/options');

        // Simulate time passage beyond timeout
        $this->travel(65)->seconds();

        // New challenge should not see old one
        $response = $this->postJson('/api/webauthn/register/options');
        $response->assertStatus(Response::HTTP_OK);

        // Old challenge should be invalid
        $oldChallenge = session('webauthn.registration_challenge');
        $this->assertNull($oldChallenge);
    }

    #[Test]
    public function it_records_registration_metadata(): void
    {
        $this->actingAs($this->testUser);

        // Get registration options
        $optionsResponse = $this->postJson('/api/webauthn/register/options');
        $challenge = $optionsResponse->json();
        $registrationResponse = $this->simulateRegistrationResponse($challenge);

        $response = $this->postJson('/api/webauthn/register/verify', [
            'credential' => $registrationResponse,
            'name' => 'Test Key'
        ]);

        $response->assertStatus(Response::HTTP_CREATED);

        $credential = WebAuthnCredential::where('credential_id', $registrationResponse['id'])->first();

        $this->assertNotNull($credential->created_at);
        $this->assertNotNull($credential->user_agent);
        $this->assertNotNull($credential->ip_address);
        $this->assertEquals(0, $credential->counter);
        $this->assertTrue($credential->is_active);
    }

    #[Test]
    public function it_handles_attestation_validation(): void
    {
        config(['two-factor-auth.webauthn.attestation' => 'direct']);

        $this->actingAs($this->testUser);

        // Get registration options
        $optionsResponse = $this->postJson('/api/webauthn/register/options');
        $challenge = $optionsResponse->json();

        $this->assertEquals('direct', $challenge['attestation']);

        $registrationResponse = $this->simulateRegistrationResponse($challenge);

        $response = $this->postJson('/api/webauthn/register/verify', [
            'credential' => $registrationResponse,
            'name' => 'Attested Key'
        ]);

        $response->assertStatus(Response::HTTP_CREATED);

        $credential = WebAuthnCredential::where('credential_id', $registrationResponse['id'])->first();
        $this->assertEquals('none', $credential->attestation_type); // Mock always returns 'none'
    }

    #[Test]
    public function it_supports_resident_key_registration(): void
    {
        config(['two-factor-auth.webauthn.resident_key' => 'required']);

        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/register/options');

        $response->assertStatus(Response::HTTP_OK);

        $authenticatorSelection = $response->json('authenticatorSelection');
        $this->assertEquals('required', $authenticatorSelection['residentKey']);
    }

    #[Test]
    public function it_validates_user_verification_requirements(): void
    {
        config(['two-factor-auth.webauthn.user_verification' => 'required']);

        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/webauthn/register/options');

        $response->assertStatus(Response::HTTP_OK);

        $authenticatorSelection = $response->json('authenticatorSelection');
        $this->assertEquals('required', $authenticatorSelection['userVerification']);
    }
}