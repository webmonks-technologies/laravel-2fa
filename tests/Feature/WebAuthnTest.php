<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\Models\User;
use WebMonks\Laravel2FA\Services\WebAuthnService;
use WebMonks\Laravel2FA\Managers\WebAuthnManager;
use WebMonks\Laravel2FA\Models\WebAuthnCredential;
use WebMonks\Laravel2FA\Models\WebAuthnChallenge;
use WebMonks\Laravel2FA\Exceptions\WebAuthnConfigurationException;

class WebAuthnTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Enable WebAuthn for testing
        Config::set('two-factor.enabled_methods.webauthn', true);
        Config::set('two-factor.webauthn.enabled', true);
        Config::set('two-factor.webauthn.testing.enabled', true);
        Config::set('two-factor.webauthn.testing.mock_authenticator', true);
        Config::set('two-factor.webauthn.testing.bypass_origin_check', true);
        Config::set('two-factor.webauthn.security.enforce_https', false);
        Config::set('two-factor.webauthn.security.enforce_origin_validation', false);
    }

    /** @test */
    public function webauthn_service_can_be_instantiated()
    {
        $service = new WebAuthnService();

        $this->assertInstanceOf(WebAuthnService::class, $service);
        $this->assertEquals('webauthn', $service->getName());
        $this->assertTrue($service->isConfigured());
    }

    /** @test */
    public function webauthn_manager_can_be_resolved_from_container()
    {
        $manager = $this->app->make(WebAuthnManager::class);

        $this->assertInstanceOf(WebAuthnManager::class, $manager);
    }

    /** @test */
    public function webauthn_provider_can_be_resolved_from_container()
    {
        $provider = $this->app->make(\WebMonks\Laravel2FA\Contracts\WebAuthnProvider::class);

        $this->assertInstanceOf(\WebMonks\Laravel2FA\Contracts\WebAuthnProvider::class, $provider);
    }

    /** @test */
    public function webauthn_configuration_validation_works()
    {
        $service = new WebAuthnService([
            'enabled' => true,
            'relying_party' => [
                'name' => 'Test App',
                'id' => 'localhost',
            ],
            'challenge' => [
                'length' => 32,
                'expire_minutes' => 5,
            ],
            'timeout' => 60000,
            'user_verification' => 'preferred',
            'security' => [
                'enforce_https' => false,
                'enforce_origin_validation' => false,
            ],
        ]);

        $this->assertTrue($service->validateConfiguration());
        $this->assertEquals('localhost', $service->getRelyingPartyId());
        $this->assertEquals('Test App', $service->getRelyingPartyName());
    }

    /** @test */
    public function invalid_webauthn_configuration_throws_exception()
    {
        $this->expectException(WebAuthnConfigurationException::class);

        new WebAuthnService([
            'enabled' => true,
            'relying_party' => [
                'name' => '', // Invalid empty name
                'id' => 'localhost',
            ],
        ]);
    }

    /** @test */
    public function webauthn_can_generate_registration_options()
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $service = new WebAuthnService();
        $options = $service->generateRegistrationOptions($user);

        $this->assertInstanceOf(\Webauthn\PublicKeyCredentialCreationOptions::class, $options);
        $this->assertEquals('localhost', $options->getRp()->getId());
        $this->assertEquals('Test App', $options->getRp()->getName());
        $this->assertNotNull($options->getChallenge());
    }

    /** @test */
    public function webauthn_can_generate_authentication_options()
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $service = new WebAuthnService();
        $options = $service->generateAuthenticationOptions($user);

        $this->assertInstanceOf(\Webauthn\PublicKeyCredentialRequestOptions::class, $options);
        $this->assertNotNull($options->getChallenge());
        $this->assertEquals('localhost', $options->getRpId());
    }

    /** @test */
    public function webauthn_credentials_can_be_retrieved_for_user()
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        // Create a test credential
        WebAuthnCredential::create([
            'authenticatable_type' => get_class($user),
            'authenticatable_id' => $user->getKey(),
            'credential_id' => 'test-credential-id',
            'credential_type' => 'public-key',
            'public_key_credential_source' => json_encode([
                'publicKeyCredentialId' => 'test-credential-id',
                'type' => 'public-key',
                'transports' => ['usb'],
                'attestationType' => 'none',
                'trustPath' => [],
                'aaguid' => '',
                'credentialPublicKey' => '',
                'userHandle' => '',
                'counter' => 0,
            ]),
            'relying_party_id' => 'localhost',
            'name' => 'Test Key',
            'device_type' => 'security_key',
        ]);

        $service = new WebAuthnService();
        $credentials = $service->getUserCredentials($user);

        $this->assertCount(1, $credentials);
        $this->assertEquals('Test Key', $credentials->first()->name);
    }

    /** @test */
    public function webauthn_credential_can_be_removed()
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $credential = WebAuthnCredential::create([
            'authenticatable_type' => get_class($user),
            'authenticatable_id' => $user->getKey(),
            'credential_id' => 'test-credential-id',
            'credential_type' => 'public-key',
            'public_key_credential_source' => json_encode([
                'publicKeyCredentialId' => 'test-credential-id',
                'type' => 'public-key',
                'transports' => ['usb'],
                'attestationType' => 'none',
                'trustPath' => [],
                'aaguid' => '',
                'credentialPublicKey' => '',
                'userHandle' => '',
                'counter' => 0,
            ]),
            'relying_party_id' => 'localhost',
            'name' => 'Test Key',
            'device_type' => 'security_key',
        ]);

        $service = new WebAuthnService();
        $result = $service->removeCredential($user, 'test-credential-id');

        $this->assertTrue($result);

        // Credential should be revoked, not deleted
        $credential->refresh();
        $this->assertNotNull($credential->revoked_at);
        $this->assertFalse($credential->is_active);
    }

    /** @test */
    public function webauthn_credential_metadata_can_be_updated()
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        WebAuthnCredential::create([
            'authenticatable_type' => get_class($user),
            'authenticatable_id' => $user->getKey(),
            'credential_id' => 'test-credential-id',
            'credential_type' => 'public-key',
            'public_key_credential_source' => json_encode([
                'publicKeyCredentialId' => 'test-credential-id',
                'type' => 'public-key',
                'transports' => ['usb'],
                'attestationType' => 'none',
                'trustPath' => [],
                'aaguid' => '',
                'credentialPublicKey' => '',
                'userHandle' => '',
                'counter' => 0,
            ]),
            'relying_party_id' => 'localhost',
            'name' => 'Test Key',
            'device_type' => 'security_key',
        ]);

        $service = new WebAuthnService();
        $result = $service->updateCredentialMetadata($user, 'test-credential-id', [
            'name' => 'Updated Key Name',
            'device_name' => 'YubiKey 5',
        ]);

        $this->assertTrue($result);

        $credential = WebAuthnCredential::where('credential_id', 'test-credential-id')->first();
        $this->assertEquals('Updated Key Name', $credential->name);
        $this->assertEquals('YubiKey 5', $credential->device_name);
    }

    /** @test */
    public function webauthn_challenges_are_created_and_cleaned_up()
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $service = new WebAuthnService();

        // Generate options should create a challenge
        $service->generateRegistrationOptions($user);

        $this->assertDatabaseHas('webauthn_challenges', [
            'authenticatable_type' => get_class($user),
            'authenticatable_id' => $user->getKey(),
            'challenge_type' => 'registration',
        ]);

        // Test cleanup
        $cleanedUp = $service->cleanupExpiredChallenges();
        $this->assertGreaterThanOrEqual(0, $cleanedUp);
    }

    /** @test */
    public function webauthn_credential_model_methods_work_correctly()
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $credential = WebAuthnCredential::create([
            'authenticatable_type' => get_class($user),
            'authenticatable_id' => $user->getKey(),
            'credential_id' => 'test-credential-id',
            'credential_type' => 'public-key',
            'public_key_credential_source' => json_encode([
                'publicKeyCredentialId' => 'test-credential-id',
                'type' => 'public-key',
                'transports' => ['usb'],
                'attestationType' => 'none',
                'trustPath' => [],
                'aaguid' => '',
                'credentialPublicKey' => '',
                'userHandle' => '',
                'counter' => 0,
            ]),
            'relying_party_id' => 'localhost',
            'name' => 'YubiKey',
            'device_type' => 'security_key',
            'transports' => ['usb', 'nfc'],
            'user_verified' => true,
            'backup_eligible' => false,
        ]);

        // Test model methods
        $this->assertTrue($credential->isUsable());
        $this->assertFalse($credential->isExpired());
        $this->assertFalse($credential->isRevoked());
        $this->assertFalse($credential->isLocked());

        $this->assertEquals('USB Security Key', $credential->getDeviceDescription());
        $this->assertEquals('high', $credential->getSecurityLevel());
        $this->assertContains('usb', $credential->getTransportIcons());

        // Test usage tracking
        $credential->recordUsage('127.0.0.1', 'Test User Agent');
        $this->assertNotNull($credential->last_used_at);
        $this->assertEquals(1, $credential->usage_count);
        $this->assertEquals('127.0.0.1', $credential->last_used_ip);
    }

    /** @test */
    public function webauthn_credential_scopes_work_correctly()
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        // Create active credential
        $activeCredential = WebAuthnCredential::create([
            'authenticatable_type' => get_class($user),
            'authenticatable_id' => $user->getKey(),
            'credential_id' => 'active-credential',
            'credential_type' => 'public-key',
            'public_key_credential_source' => '{}',
            'relying_party_id' => 'localhost',
            'name' => 'Active Key',
            'is_active' => true,
        ]);

        // Create inactive credential
        $inactiveCredential = WebAuthnCredential::create([
            'authenticatable_type' => get_class($user),
            'authenticatable_id' => $user->getKey(),
            'credential_id' => 'inactive-credential',
            'credential_type' => 'public-key',
            'public_key_credential_source' => '{}',
            'relying_party_id' => 'localhost',
            'name' => 'Inactive Key',
            'is_active' => false,
        ]);

        // Test scopes
        $activeCredentials = WebAuthnCredential::active()->get();
        $this->assertCount(1, $activeCredentials);
        $this->assertEquals('Active Key', $activeCredentials->first()->name);

        $webCredentials = WebAuthnCredential::forGuard('web')->get();
        $this->assertCount(2, $webCredentials);
    }

    /** @test */
    public function browser_support_detection_works()
    {
        $service = new WebAuthnService();

        // Test modern browsers
        $this->assertTrue($service->isSupportedBrowser('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/90.0.4430.93 Safari/537.36'));
        $this->assertTrue($service->isSupportedBrowser('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/14.1 Safari/605.1.15'));

        // Test minimum versions
        $minVersions = $service->getMinimumBrowserVersions();
        $this->assertIsArray($minVersions);
        $this->assertArrayHasKey('chrome', $minVersions);
        $this->assertArrayHasKey('firefox', $minVersions);
        $this->assertArrayHasKey('safari', $minVersions);
    }

    /** @test */
    public function webauthn_manager_provides_correct_configuration()
    {
        $manager = $this->app->make(WebAuthnManager::class);

        $config = $manager->getClientConfig();
        $this->assertIsArray($config);
        $this->assertArrayHasKey('enabled', $config);
        $this->assertArrayHasKey('rpId', $config);
        $this->assertArrayHasKey('rpName', $config);
        $this->assertArrayHasKey('timeout', $config);

        $healthStatus = $manager->getHealthStatus();
        $this->assertIsArray($healthStatus);
        $this->assertArrayHasKey('default', $healthStatus);
    }

    /** @test */
    public function webauthn_disabled_provider_works_correctly()
    {
        Config::set('two-factor.webauthn.enabled', false);

        // Create a new service instance with disabled config
        $service = new WebAuthnService(['enabled' => false]);

        $this->assertFalse($service->isConfigured());
        $this->assertEquals('null', $service->getName());
        $this->assertEmpty($service->getRequiredConfig());
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        // Set up WebAuthn specific test configuration
        $app['config']->set('two-factor.webauthn', [
            'enabled' => true,
            'relying_party' => [
                'name' => 'Test App',
                'id' => 'localhost',
            ],
            'challenge' => [
                'length' => 32,
                'expire_minutes' => 5,
            ],
            'timeout' => 60000,
            'user_verification' => 'preferred',
            'security' => [
                'enforce_https' => false,
                'enforce_origin_validation' => false,
            ],
            'testing' => [
                'enabled' => true,
                'mock_authenticator' => true,
                'bypass_origin_check' => true,
            ],
        ]);
    }
}