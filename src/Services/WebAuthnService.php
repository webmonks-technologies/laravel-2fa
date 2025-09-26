<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Ramsey\Uuid\Uuid;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialSource;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\PublicKeyCredentialLoader;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\Extension\ExtensionOutputCheckerHandler;
use Webauthn\AuthenticationExtensions\AuthenticationExtensionsClientInputs;
use Webauthn\TokenBinding\TokenBinding;
use Psr\Http\Message\ServerRequestInterface;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Bridge\Psr7Bridge;
use WebMonks\Laravel2FA\Contracts\WebAuthnProvider;
use WebMonks\Laravel2FA\Models\WebAuthnCredential;
use WebMonks\Laravel2FA\Models\WebAuthnChallenge;
use WebMonks\Laravel2FA\Exceptions\WebAuthnException;
use WebMonks\Laravel2FA\Exceptions\WebAuthnRegistrationException;
use WebMonks\Laravel2FA\Exceptions\WebAuthnAuthenticationException;
use WebMonks\Laravel2FA\Exceptions\WebAuthnConfigurationException;

/**
 * WebAuthn Service
 *
 * Core service for WebAuthn/FIDO2 operations including registration,
 * authentication, and credential management.
 */
class WebAuthnService implements WebAuthnProvider
{
    /**
     * @var array WebAuthn configuration
     */
    protected array $config;

    /**
     * @var PublicKeyCredentialLoader
     */
    protected PublicKeyCredentialLoader $publicKeyCredentialLoader;

    /**
     * @var AuthenticatorAttestationResponseValidator
     */
    protected AuthenticatorAttestationResponseValidator $attestationResponseValidator;

    /**
     * @var AuthenticatorAssertionResponseValidator
     */
    protected AuthenticatorAssertionResponseValidator $assertionResponseValidator;

    /**
     * @var AttestationStatementSupportManager
     */
    protected AttestationStatementSupportManager $attestationStatementSupportManager;

    /**
     * @var ExtensionOutputCheckerHandler
     */
    protected ExtensionOutputCheckerHandler $extensionOutputCheckerHandler;

    /**
     * Create a new WebAuthn service instance.
     */
    public function __construct(array $config = [])
    {
        $this->config = $config ?: config('two-factor.webauthn', []);
        $this->initializeComponents();
        $this->validateConfiguration();
    }

    /**
     * Initialize WebAuthn components.
     */
    protected function initializeComponents(): void
    {
        // Initialize attestation statement support manager
        $this->attestationStatementSupportManager = AttestationStatementSupportManager::create();
        $this->attestationStatementSupportManager->add(NoneAttestationStatementSupport::create());

        // Initialize extension output checker handler
        $this->extensionOutputCheckerHandler = ExtensionOutputCheckerHandler::create();

        // Initialize public key credential loader
        $this->publicKeyCredentialLoader = PublicKeyCredentialLoader::create($this->attestationStatementSupportManager);

        // Initialize validators
        $this->attestationResponseValidator = AuthenticatorAttestationResponseValidator::create(
            $this->attestationStatementSupportManager,
            null, // We'll implement our own credential source repository
            null, // Token binding handler - optional
            $this->extensionOutputCheckerHandler
        );

        $this->assertionResponseValidator = AuthenticatorAssertionResponseValidator::create(
            null, // We'll implement our own credential source repository
            null, // Token binding handler - optional
            $this->extensionOutputCheckerHandler,
            null  // Algorithm manager - will be set later if needed
        );
    }

    /**
     * Generate registration options for a new WebAuthn credential.
     */
    public function generateRegistrationOptions($user, array $options = []): PublicKeyCredentialCreationOptions
    {
        // Create relying party entity
        $relyingParty = PublicKeyCredentialRpEntity::create(
            $this->getRelyingPartyName(),
            $this->getRelyingPartyId(),
            $this->config['relying_party']['icon'] ?? null
        );

        // Create user entity
        $userEntity = PublicKeyCredentialUserEntity::create(
            (string) $user->getKey(),
            $user->email ?? (string) $user->getKey(),
            $user->name ?? 'User',
            $options['user_icon'] ?? null
        );

        // Generate challenge
        $challenge = random_bytes($this->config['challenge']['length'] ?? 32);

        // Get existing credentials to exclude
        $excludedCredentials = $this->getUserCredentials($user)
            ->filter(fn($credential) => $credential->isUsable())
            ->map(function ($credential) {
                return PublicKeyCredentialDescriptor::create(
                    PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                    base64url_decode($credential->credential_id),
                    $credential->transports ?? []
                );
            })
            ->values()
            ->toArray();

        // Create public key credential parameters
        $publicKeyCredentialParametersList = [];
        foreach ($this->config['public_key_credential_parameters'] ?? [-7, -257] as $algorithm) {
            $publicKeyCredentialParametersList[] = PublicKeyCredentialParameters::create(
                PublicKeyCredentialParameters::CREDENTIAL_TYPE_PUBLIC_KEY,
                $algorithm
            );
        }

        // Create authenticator selection criteria
        $authenticatorSelectionCriteria = AuthenticatorSelectionCriteria::create(
            $options['authenticator_attachment'] ?? $this->config['authenticator_attachment'] ?? null,
            $options['require_resident_key'] ?? false,
            $options['user_verification'] ?? $this->config['user_verification'] ?? AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_PREFERRED,
            $options['resident_key'] ?? $this->config['features']['resident_key'] ?? AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_PREFERRED
        );

        // Create extensions
        $extensions = AuthenticationExtensionsClientInputs::create($options['extensions'] ?? []);

        // Create public key credential creation options
        $publicKeyCredentialCreationOptions = PublicKeyCredentialCreationOptions::create(
            $relyingParty,
            $userEntity,
            $challenge,
            $publicKeyCredentialParametersList
        )
            ->setExcludeCredentials($excludedCredentials)
            ->setTimeout($options['timeout'] ?? $this->config['timeout'] ?? 60000)
            ->setAuthenticatorSelection($authenticatorSelectionCriteria)
            ->setAttestation($options['attestation'] ?? $this->config['attestation'] ?? PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE)
            ->setExtensions($extensions);

        // Store challenge for later verification
        $this->storeChallenge($user, $challenge, $publicKeyCredentialCreationOptions, 'registration');

        return $publicKeyCredentialCreationOptions;
    }

    /**
     * Verify and store a new WebAuthn credential after successful registration.
     */
    public function verifyAndStoreCredential(
        $user,
        AuthenticatorAttestationResponse $attestationResponse,
        string $credentialId,
        array $registrationOptions
    ): WebAuthnCredential {
        try {
            // Get the stored challenge
            $storedChallenge = $this->getStoredChallenge($user, 'registration');
            if (!$storedChallenge) {
                throw WebAuthnRegistrationException::invalidChallenge('No stored challenge found');
            }

            // Create PSR-7 request
            $request = $this->createPsr7Request();

            // Verify the attestation response
            $publicKeyCredentialSource = $this->attestationResponseValidator->check(
                $attestationResponse,
                $storedChallenge->getClientOptions(),
                $request
            );

            // Check if credential already exists
            if ($this->getUserCredential($user, $credentialId)) {
                throw WebAuthnRegistrationException::credentialAlreadyExists($credentialId);
            }

            // Create and store the credential
            $credential = $this->createCredentialFromSource($user, $publicKeyCredentialSource, $registrationOptions);

            // Mark challenge as used
            $storedChallenge->markAsUsed();

            // Log the registration
            $this->logEvent('registration_success', $user, [
                'credential_id' => $credentialId,
                'device_type' => $credential->device_type,
                'attestation_type' => $credential->attestation_type,
            ]);

            return $credential;

        } catch (WebAuthnException $e) {
            $this->logEvent('registration_failure', $user, [
                'error' => $e->getMessage(),
                'error_code' => $e->getErrorCode(),
                'credential_id' => $credentialId,
            ]);
            throw $e;
        } catch (\Throwable $e) {
            $this->logEvent('registration_failure', $user, [
                'error' => $e->getMessage(),
                'credential_id' => $credentialId,
            ]);
            throw WebAuthnRegistrationException::attestationVerificationFailed($e->getMessage());
        }
    }

    /**
     * Generate authentication options for WebAuthn login.
     */
    public function generateAuthenticationOptions($user = null, array $options = []): PublicKeyCredentialRequestOptions
    {
        // Generate challenge
        $challenge = random_bytes($this->config['challenge']['length'] ?? 32);

        // Get allowed credentials
        $allowedCredentials = [];
        if ($user) {
            $credentials = $this->getUserCredentials($user)->filter(fn($cred) => $cred->isUsable());
            $allowedCredentials = $credentials->map(function ($credential) {
                return PublicKeyCredentialDescriptor::create(
                    PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                    base64url_decode($credential->credential_id),
                    $credential->transports ?? []
                );
            })->values()->toArray();
        }

        // Create extensions
        $extensions = AuthenticationExtensionsClientInputs::create($options['extensions'] ?? []);

        // Create public key credential request options
        $publicKeyCredentialRequestOptions = PublicKeyCredentialRequestOptions::create($challenge)
            ->setAllowCredentials($allowedCredentials)
            ->setTimeout($options['timeout'] ?? $this->config['timeout'] ?? 60000)
            ->setUserVerification($options['user_verification'] ?? $this->config['user_verification'] ?? AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_PREFERRED)
            ->setExtensions($extensions)
            ->setRpId($this->getRelyingPartyId());

        // Store challenge for later verification
        if ($user) {
            $this->storeChallenge($user, $challenge, $publicKeyCredentialRequestOptions, 'authentication');
        } else {
            // For usernameless authentication, store in cache
            Cache::put(
                'webauthn_challenge_' . base64url_encode($challenge),
                [
                    'challenge' => base64url_encode($challenge),
                    'options' => $publicKeyCredentialRequestOptions,
                    'created_at' => now(),
                ],
                now()->addMinutes($this->config['challenge']['expire_minutes'] ?? 5)
            );
        }

        return $publicKeyCredentialRequestOptions;
    }

    /**
     * Verify an authentication assertion response.
     */
    public function verifyAuthentication(
        $user,
        AuthenticatorAssertionResponse $assertionResponse,
        string $credentialId,
        array $authenticationOptions
    ): bool {
        try {
            // Get the credential
            $credential = $this->getUserCredential($user, $credentialId);
            if (!$credential) {
                throw WebAuthnAuthenticationException::credentialNotFound($credentialId);
            }

            // Check if credential is usable
            if (!$credential->isUsable()) {
                if ($credential->isRevoked()) {
                    throw WebAuthnAuthenticationException::credentialRevoked($credentialId);
                }
                if ($credential->isExpired()) {
                    throw WebAuthnAuthenticationException::credentialExpired($credentialId);
                }
                if ($credential->isLocked()) {
                    throw WebAuthnAuthenticationException::credentialLocked($credentialId);
                }
            }

            // Get the stored challenge
            $storedChallenge = $this->getStoredChallenge($user, 'authentication');
            if (!$storedChallenge) {
                throw WebAuthnAuthenticationException::invalidChallenge('No stored challenge found');
            }

            // Create PSR-7 request
            $request = $this->createPsr7Request();

            // Get the credential source
            $credentialSource = $credential->getCredentialSource();

            // Verify the assertion response
            $this->assertionResponseValidator->check(
                $credentialSource,
                $assertionResponse,
                $storedChallenge->getClientOptions(),
                $request,
                $credential->user_handle ? base64url_decode($credential->user_handle) : null
            );

            // Update credential usage
            $credential->recordUsage(request()->ip(), request()->userAgent());
            $credential->updateCounter($assertionResponse->getAuthenticatorData()->getSignCounter());
            $credential->resetFailedAttempts();

            // Mark challenge as used
            $storedChallenge->markAsUsed();

            // Log successful authentication
            $this->logEvent('authentication_success', $user, [
                'credential_id' => $credentialId,
                'device_type' => $credential->device_type,
            ]);

            return true;

        } catch (WebAuthnException $e) {
            // Increment failed attempts for the credential
            if (isset($credential)) {
                $credential->incrementFailedAttempts();
            }

            $this->logEvent('authentication_failure', $user, [
                'error' => $e->getMessage(),
                'error_code' => $e->getErrorCode(),
                'credential_id' => $credentialId,
            ]);
            throw $e;
        } catch (\Throwable $e) {
            // Increment failed attempts for the credential
            if (isset($credential)) {
                $credential->incrementFailedAttempts();
            }

            $this->logEvent('authentication_failure', $user, [
                'error' => $e->getMessage(),
                'credential_id' => $credentialId,
            ]);
            throw WebAuthnAuthenticationException::assertionVerificationFailed($e->getMessage());
        }
    }

    /**
     * Get all WebAuthn credentials for a user.
     */
    public function getUserCredentials($user): Collection
    {
        return WebAuthnCredential::where('authenticatable_type', get_class($user))
            ->where('authenticatable_id', $user->getKey())
            ->orderBy('last_used_at', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Get a specific credential by ID for a user.
     */
    public function getUserCredential($user, string $credentialId): ?WebAuthnCredential
    {
        return WebAuthnCredential::where('authenticatable_type', get_class($user))
            ->where('authenticatable_id', $user->getKey())
            ->where('credential_id', $credentialId)
            ->first();
    }

    /**
     * Remove a WebAuthn credential.
     */
    public function removeCredential($user, string $credentialId): bool
    {
        $credential = $this->getUserCredential($user, $credentialId);
        if (!$credential) {
            return false;
        }

        $result = $credential->revoke('user_requested');

        $this->logEvent('credential_removed', $user, [
            'credential_id' => $credentialId,
            'device_type' => $credential->device_type,
        ]);

        return $result;
    }

    /**
     * Update credential metadata.
     */
    public function updateCredentialMetadata($user, string $credentialId, array $metadata): bool
    {
        $credential = $this->getUserCredential($user, $credentialId);
        if (!$credential) {
            return false;
        }

        // Update allowed metadata fields
        $allowedFields = ['name', 'device_name', 'device_type'];
        foreach ($allowedFields as $field) {
            if (isset($metadata[$field])) {
                $credential->$field = $metadata[$field];
            }
        }

        if (isset($metadata['metadata'])) {
            $credential->metadata = array_merge($credential->metadata ?? [], $metadata['metadata']);
        }

        return $credential->save();
    }

    /**
     * Check if WebAuthn is supported by the current browser/environment.
     */
    public function isSupportedBrowser(?string $userAgent = null): bool
    {
        if (!$userAgent) {
            $userAgent = request()->userAgent();
        }

        $minVersions = $this->getMinimumBrowserVersions();

        // Simple browser detection and version checking
        // This is a basic implementation - consider using a more robust solution
        if (preg_match('/Chrome\/(\d+)/', $userAgent, $matches)) {
            return (int) $matches[1] >= $minVersions['chrome'];
        }

        if (preg_match('/Firefox\/(\d+)/', $userAgent, $matches)) {
            return (int) $matches[1] >= $minVersions['firefox'];
        }

        if (preg_match('/Safari\/\d+.*Version\/(\d+)/', $userAgent, $matches)) {
            return (int) $matches[1] >= $minVersions['safari'];
        }

        if (preg_match('/Edge\/(\d+)/', $userAgent, $matches)) {
            return (int) $matches[1] >= $minVersions['edge'];
        }

        // Default to supported if we can't detect the browser
        return true;
    }

    /**
     * Get the minimum browser versions that support WebAuthn.
     */
    public function getMinimumBrowserVersions(): array
    {
        return $this->config['browser_support']['minimum_versions'] ?? [
            'chrome' => 67,
            'firefox' => 60,
            'safari' => 14,
            'edge' => 18,
        ];
    }

    /**
     * Validate the relying party configuration.
     */
    public function validateConfiguration(): bool
    {
        if (empty($this->config)) {
            throw WebAuthnConfigurationException::missingConfig('webauthn');
        }

        // Validate relying party ID
        $rpId = $this->getRelyingPartyId();
        if (empty($rpId)) {
            throw WebAuthnConfigurationException::invalidRelyingPartyId();
        }

        // Validate relying party name
        $rpName = $this->getRelyingPartyName();
        if (empty($rpName)) {
            throw WebAuthnConfigurationException::invalidRelyingPartyName();
        }

        // Validate timeout
        $timeout = $this->config['timeout'] ?? 60000;
        if ($timeout < 30000 || $timeout > 600000) {
            throw WebAuthnConfigurationException::invalidTimeout($timeout);
        }

        // Validate challenge length
        $challengeLength = $this->config['challenge']['length'] ?? 32;
        if ($challengeLength < 16) {
            throw WebAuthnConfigurationException::invalidChallengeLength($challengeLength);
        }

        // Validate user verification
        $userVerification = $this->config['user_verification'] ?? 'preferred';
        if (!in_array($userVerification, ['required', 'preferred', 'discouraged'])) {
            throw WebAuthnConfigurationException::invalidUserVerification($userVerification);
        }

        // Validate HTTPS requirement
        if ($this->config['security']['enforce_https'] ?? true) {
            if (!app()->environment('local', 'testing') && !request()->secure()) {
                throw WebAuthnConfigurationException::missingHttps();
            }
        }

        return true;
    }

    /**
     * Get the relying party identifier.
     */
    public function getRelyingPartyId(): string
    {
        $rpId = $this->config['relying_party']['id'] ?? null;

        if ($rpId) {
            return $rpId;
        }

        // Auto-detect from APP_URL
        $appUrl = config('app.url');
        if ($appUrl) {
            return parse_url($appUrl, PHP_URL_HOST) ?? 'localhost';
        }

        return 'localhost';
    }

    /**
     * Get the relying party name.
     */
    public function getRelyingPartyName(): string
    {
        return $this->config['relying_party']['name'] ?? config('app.name', 'Laravel');
    }

    /**
     * Cleanup expired challenges and sessions.
     */
    public function cleanupExpiredChallenges(): int
    {
        return WebAuthnChallenge::expired()->delete();
    }

    /**
     * Check if the provider is properly configured and ready to use.
     */
    public function isConfigured(): bool
    {
        try {
            $this->validateConfiguration();
            return true;
        } catch (WebAuthnConfigurationException $e) {
            return false;
        }
    }

    /**
     * Get the provider name for identification.
     */
    public function getName(): string
    {
        return 'webauthn';
    }

    /**
     * Get required configuration keys for this provider.
     */
    public function getRequiredConfig(): array
    {
        return [
            'relying_party.name',
            'relying_party.id',
        ];
    }

    /**
     * Validate origin for security purposes.
     */
    public function validateOrigin(string $origin): bool
    {
        if (!($this->config['security']['enforce_origin_validation'] ?? true)) {
            return true;
        }

        $allowedOrigins = $this->config['security']['allowed_origins'] ?? null;

        if ($allowedOrigins === null) {
            // Use APP_URL as allowed origin
            $appUrl = config('app.url');
            return $origin === $appUrl;
        }

        if (is_string($allowedOrigins)) {
            return $origin === $allowedOrigins;
        }

        if (is_array($allowedOrigins)) {
            return in_array($origin, $allowedOrigins);
        }

        return false;
    }

    /**
     * Convert a PublicKeyCredentialSource to a WebAuthnCredential model.
     */
    public function convertToCredentialModel(
        PublicKeyCredentialSource $credentialSource,
        $user,
        array $metadata = []
    ): WebAuthnCredential {
        return $this->createCredentialFromSource($user, $credentialSource, $metadata);
    }

    /**
     * Create challenge data for client-side JavaScript.
     */
    public function formatChallengeForClient(string $challenge, array $options = []): array
    {
        return [
            'challenge' => base64url_encode($challenge),
            'timeout' => $options['timeout'] ?? $this->config['timeout'] ?? 60000,
            'rpId' => $this->getRelyingPartyId(),
            'userVerification' => $options['user_verification'] ?? $this->config['user_verification'] ?? 'preferred',
        ];
    }

    /**
     * Log WebAuthn events for security monitoring.
     */
    public function logEvent(string $event, $user, array $context = []): void
    {
        if (!($this->config['logging']['log_' . str_replace(['_success', '_failure'], ['s', '_failures'], $event)] ?? true)) {
            return;
        }

        $logLevel = $this->config['logging']['log_level'] ?? 'info';
        $logContext = array_merge([
            'event' => $event,
            'user_id' => $user ? $user->getKey() : null,
            'user_type' => $user ? get_class($user) : null,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'timestamp' => now()->toISOString(),
        ], $context);

        Log::channel($this->config['logging']['channel'] ?? config('logging.default'))
            ->log($logLevel, "WebAuthn {$event}", $logContext);
    }

    /**
     * Store challenge for later verification.
     */
    protected function storeChallenge($user, string $challenge, $options, string $type): void
    {
        WebAuthnChallenge::create([
            'authenticatable_type' => get_class($user),
            'authenticatable_id' => $user->getKey(),
            'challenge' => base64url_encode($challenge),
            'challenge_type' => $type,
            'options' => $options,
            'session_id' => session()->getId(),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }

    /**
     * Get stored challenge for verification.
     */
    protected function getStoredChallenge($user, string $type): ?WebAuthnChallenge
    {
        return WebAuthnChallenge::where('authenticatable_type', get_class($user))
            ->where('authenticatable_id', $user->getKey())
            ->where('challenge_type', $type)
            ->valid()
            ->orderBy('created_at', 'desc')
            ->first();
    }

    /**
     * Create a WebAuthn credential from a PublicKeyCredentialSource.
     */
    protected function createCredentialFromSource($user, PublicKeyCredentialSource $credentialSource, array $metadata = []): WebAuthnCredential
    {
        return WebAuthnCredential::create([
            'authenticatable_type' => get_class($user),
            'authenticatable_id' => $user->getKey(),
            'credential_id' => base64url_encode($credentialSource->getPublicKeyCredentialId()),
            'credential_type' => 'public-key',
            'public_key_credential_source' => json_encode($credentialSource),
            'user_handle' => $credentialSource->getUserHandle() ? base64url_encode($credentialSource->getUserHandle()) : null,
            'relying_party_id' => $this->getRelyingPartyId(),
            'signature_counter' => $credentialSource->getCounter(),
            'name' => $metadata['name'] ?? null,
            'device_type' => $metadata['device_type'] ?? 'security_key',
            'device_name' => $metadata['device_name'] ?? null,
            'attestation_type' => $metadata['attestation_type'] ?? 'none',
            'transports' => $metadata['transports'] ?? [],
            'backup_eligible' => $metadata['backup_eligible'] ?? false,
            'backup_state' => $metadata['backup_state'] ?? false,
            'user_verified' => $metadata['user_verified'] ?? false,
            'is_discoverable' => $metadata['is_discoverable'] ?? false,
            'metadata' => $metadata['extra_metadata'] ?? [],
        ]);
    }

    /**
     * Create a PSR-7 request from the current Laravel request.
     */
    protected function createPsr7Request(): ServerRequestInterface
    {
        $psr17Factory = new Psr17Factory();
        return Psr7Bridge::createPsr7Request(request(), $psr17Factory, $psr17Factory, $psr17Factory, $psr17Factory);
    }
}

// Helper function for base64url encoding/decoding
if (!function_exists('base64url_encode')) {
    function base64url_encode($data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}

if (!function_exists('base64url_decode')) {
    function base64url_decode($data): string {
        return base64_decode(str_pad(strtr($data, '-_', '+/'), strlen($data) % 4, '=', STR_PAD_RIGHT));
    }
}