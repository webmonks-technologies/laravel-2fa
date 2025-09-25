# WebAuthn/FIDO2 Technical Specification
## Laravel 2FA v1.2 Enterprise

## Overview

WebAuthn (Web Authentication) is a W3C standard that enables strong, attested, scoped public key-based authentication for web applications. This specification details the complete implementation of WebAuthn/FIDO2 support in Laravel 2FA v1.2, enabling enterprise-grade passwordless and hardware security key authentication.

## WebAuthn Architecture

### Core Components

```mermaid
graph TB
    A[Client Browser] --> B[WebAuthn JavaScript API]
    B --> C[WebAuthn Controller]
    C --> D[WebAuthn Service]
    D --> E[Authenticator Repository]
    D --> F[Challenge Manager]
    D --> G[Attestation Validator]
    E --> H[(Authenticator Database)]
    F --> I[(Challenge Cache)]
    G --> J[Trust Path Validator]
```

### Component Responsibilities

- **WebAuthn Service**: Main business logic for registration and authentication
- **Authenticator Repository**: Manages stored authenticators and credentials
- **Challenge Manager**: Handles challenge generation, storage, and validation
- **Attestation Validator**: Validates authenticator attestations and trust paths
- **Trust Path Validator**: Verifies authenticator trust chains and metadata

## Database Schema

### WebAuthn Authenticators Table
```sql
CREATE TABLE webauthn_authenticators (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    authenticatable_type VARCHAR(255) NOT NULL,
    authenticatable_id BIGINT UNSIGNED NOT NULL,

    -- Credential Information
    credential_id VARCHAR(255) UNIQUE NOT NULL,
    public_key TEXT NOT NULL,
    sign_count BIGINT UNSIGNED DEFAULT 0,

    -- Attestation Information
    attestation_format VARCHAR(50) NULL,
    trust_path JSON NULL,
    aaguid CHAR(36) NULL,

    -- Device Information
    device_name VARCHAR(255) NULL,
    device_type ENUM('security_key', 'platform', 'hybrid') DEFAULT 'security_key',
    transport JSON NULL, -- ['usb', 'nfc', 'ble', 'internal']

    -- Usage Information
    last_used_at TIMESTAMP NULL,
    registered_at TIMESTAMP NOT NULL,

    -- Capabilities
    resident_key BOOLEAN DEFAULT FALSE,
    user_verification ENUM('required', 'preferred', 'discouraged') DEFAULT 'preferred',

    -- Metadata
    metadata JSON NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    -- Foreign Keys
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,

    -- Indexes
    INDEX idx_tenant_authenticatable (tenant_id, authenticatable_type, authenticatable_id),
    INDEX idx_last_used (last_used_at),
    INDEX idx_device_type (device_type),
    INDEX idx_aaguid (aaguid)
);
```

### WebAuthn Challenges Table
```sql
CREATE TABLE webauthn_challenges (
    id CHAR(36) PRIMARY KEY, -- UUID
    tenant_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,

    -- Challenge Information
    challenge VARCHAR(255) NOT NULL,
    type ENUM('registration', 'authentication') NOT NULL,

    -- Request Options (stored for validation)
    options JSON NOT NULL,

    -- Status
    expires_at TIMESTAMP NOT NULL,
    used_at TIMESTAMP NULL,
    successful BOOLEAN NULL,

    -- Context
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    -- Foreign Keys
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,

    -- Indexes
    INDEX idx_tenant_user (tenant_id, user_id),
    INDEX idx_expires (expires_at),
    INDEX idx_challenge_type (type)
);
```

### WebAuthn Metadata Table (Optional - for FIDO Alliance MDS)
```sql
CREATE TABLE webauthn_authenticator_metadata (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aaguid CHAR(36) UNIQUE NOT NULL,

    -- Metadata
    description VARCHAR(500) NOT NULL,
    icon VARCHAR(500) NULL,

    -- Capabilities
    supported_transports JSON NOT NULL,
    user_verification_methods JSON NOT NULL,
    key_protection JSON NOT NULL,
    matcher_protection JSON NOT NULL,

    -- Trust Information
    attestation_root_certificates JSON NOT NULL,
    trust_status ENUM('trusted', 'untrusted', 'revoked') DEFAULT 'trusted',

    -- Metadata Statement
    metadata_statement JSON NOT NULL,

    -- Sync Information
    last_updated TIMESTAMP NOT NULL,
    mds_version VARCHAR(50) NOT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_trust_status (trust_status)
);
```

## Core Service Implementation

### WebAuthn Service
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services;

use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Repositories\WebAuthnAuthenticatorRepository;
use WebMonks\Laravel2FA\Services\WebAuthn\ChallengeManager;
use WebMonks\Laravel2FA\Services\WebAuthn\AttestationValidator;
use WebMonks\Laravel2FA\Services\WebAuthn\AssertionValidator;
use WebMonks\Laravel2FA\Exceptions\WebAuthnException;

class WebAuthnService
{
    public function __construct(
        protected WebAuthnAuthenticatorRepository $authenticatorRepository,
        protected ChallengeManager $challengeManager,
        protected AttestationValidator $attestationValidator,
        protected AssertionValidator $assertionValidator,
        protected array $config
    ) {}

    /**
     * Generate registration options for WebAuthn credential creation.
     */
    public function generateRegistrationOptions(
        TwoFactorAuthenticatable $user,
        array $options = []
    ): array {
        $challenge = $this->challengeManager->generateChallenge(
            $user,
            'registration',
            $options['timeout'] ?? $this->config['timeout'] ?? 300000
        );

        $publicKeyCredentialCreationOptions = [
            'challenge' => base64url_encode($challenge->challenge),
            'rp' => [
                'name' => $this->config['rp']['name'],
                'id' => $this->config['rp']['id'] ?? parse_url(config('app.url'), PHP_URL_HOST),
            ],
            'user' => [
                'id' => base64url_encode((string) $user->getTwoFactorAuthenticatableId()),
                'name' => $user->getTwoFactorEmail(),
                'displayName' => $user->getTwoFactorDisplayName(),
            ],
            'pubKeyCredParams' => [
                ['alg' => -7, 'type' => 'public-key'],  // ES256
                ['alg' => -257, 'type' => 'public-key'], // RS256
                ['alg' => -37, 'type' => 'public-key'],  // PS256
            ],
            'timeout' => $options['timeout'] ?? $this->config['timeout'] ?? 300000,
            'excludeCredentials' => $this->getExistingCredentials($user),
            'authenticatorSelection' => [
                'authenticatorAttachment' => $options['authenticatorAttachment'] ??
                    $this->config['authenticator_attachment'] ?? null,
                'requireResidentKey' => $options['requireResidentKey'] ??
                    $this->config['resident_key'] === 'required',
                'residentKey' => $options['residentKey'] ??
                    $this->config['resident_key'] ?? 'preferred',
                'userVerification' => $options['userVerification'] ??
                    $this->config['user_verification'] ?? 'preferred',
            ],
            'attestation' => $options['attestation'] ??
                $this->config['attestation'] ?? 'none',
        ];

        // Store challenge options for later validation
        $this->challengeManager->storeChallengeOptions($challenge, $publicKeyCredentialCreationOptions);

        Log::info('WebAuthn registration options generated', [
            'user_id' => $user->getTwoFactorAuthenticatableId(),
            'challenge_id' => $challenge->id,
            'timeout' => $publicKeyCredentialCreationOptions['timeout'],
        ]);

        return $publicKeyCredentialCreationOptions;
    }

    /**
     * Verify and store WebAuthn registration credential.
     */
    public function verifyRegistration(
        TwoFactorAuthenticatable $user,
        array $credential,
        array $context = []
    ): bool {
        try {
            $challenge = $this->challengeManager->getActiveChallenge($user, 'registration');

            if (!$challenge) {
                throw new WebAuthnException('No active registration challenge found');
            }

            // Validate the attestation response
            $validatedCredential = $this->attestationValidator->validate(
                $credential,
                $challenge->options,
                $context
            );

            // Check for duplicate credential
            if ($this->authenticatorRepository->credentialExists($validatedCredential['credentialId'])) {
                throw new WebAuthnException('Credential already exists');
            }

            // Store the authenticator
            $authenticator = $this->authenticatorRepository->create([
                'tenant_id' => $user->tenant->id,
                'authenticatable_type' => get_class($user),
                'authenticatable_id' => $user->getTwoFactorAuthenticatableId(),
                'credential_id' => $validatedCredential['credentialId'],
                'public_key' => $validatedCredential['publicKey'],
                'sign_count' => $validatedCredential['signCount'],
                'attestation_format' => $validatedCredential['attestationFormat'],
                'trust_path' => $validatedCredential['trustPath'],
                'aaguid' => $validatedCredential['aaguid'],
                'device_name' => $context['deviceName'] ?? 'Security Key',
                'device_type' => $this->determineDeviceType($validatedCredential),
                'transport' => $validatedCredential['transports'] ?? [],
                'resident_key' => $validatedCredential['residentKey'] ?? false,
                'user_verification' => $context['userVerification'] ?? 'preferred',
                'registered_at' => now(),
                'metadata' => [
                    'ip_address' => $context['ip'] ?? null,
                    'user_agent' => $context['userAgent'] ?? null,
                    'registration_context' => $context,
                ],
            ]);

            // Mark challenge as used
            $this->challengeManager->markChallengeUsed($challenge, true);

            Log::info('WebAuthn registration successful', [
                'user_id' => $user->getTwoFactorAuthenticatableId(),
                'authenticator_id' => $authenticator->id,
                'device_type' => $authenticator->device_type,
                'aaguid' => $authenticator->aaguid,
            ]);

            return true;

        } catch (\Exception $e) {
            if (isset($challenge)) {
                $this->challengeManager->markChallengeUsed($challenge, false);
            }

            Log::error('WebAuthn registration failed', [
                'user_id' => $user->getTwoFactorAuthenticatableId(),
                'error' => $e->getMessage(),
                'context' => $context,
            ]);

            throw new WebAuthnException('Registration failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Generate authentication options for WebAuthn assertion.
     */
    public function generateAuthenticationOptions(
        TwoFactorAuthenticatable $user,
        array $options = []
    ): array {
        $challenge = $this->challengeManager->generateChallenge(
            $user,
            'authentication',
            $options['timeout'] ?? $this->config['timeout'] ?? 300000
        );

        $allowCredentials = $this->getUserCredentials($user);

        if (empty($allowCredentials) && !($options['allowEmptyCredentials'] ?? false)) {
            throw new WebAuthnException('No registered authenticators found for user');
        }

        $publicKeyCredentialRequestOptions = [
            'challenge' => base64url_encode($challenge->challenge),
            'timeout' => $options['timeout'] ?? $this->config['timeout'] ?? 300000,
            'rpId' => $this->config['rp']['id'] ?? parse_url(config('app.url'), PHP_URL_HOST),
            'allowCredentials' => $allowCredentials,
            'userVerification' => $options['userVerification'] ??
                $this->config['user_verification'] ?? 'preferred',
        ];

        // Store challenge options for later validation
        $this->challengeManager->storeChallengeOptions($challenge, $publicKeyCredentialRequestOptions);

        Log::info('WebAuthn authentication options generated', [
            'user_id' => $user->getTwoFactorAuthenticatableId(),
            'challenge_id' => $challenge->id,
            'allowed_credentials_count' => count($allowCredentials),
        ]);

        return $publicKeyCredentialRequestOptions;
    }

    /**
     * Verify WebAuthn authentication assertion.
     */
    public function verifyAuthentication(
        TwoFactorAuthenticatable $user,
        array $assertion,
        array $context = []
    ): bool {
        try {
            $challenge = $this->challengeManager->getActiveChallenge($user, 'authentication');

            if (!$challenge) {
                throw new WebAuthnException('No active authentication challenge found');
            }

            // Get the authenticator
            $credentialId = $assertion['id'] ?? $assertion['rawId'] ?? null;
            if (!$credentialId) {
                throw new WebAuthnException('Missing credential ID in assertion');
            }

            $authenticator = $this->authenticatorRepository->findByCredentialId($credentialId);
            if (!$authenticator) {
                throw new WebAuthnException('Unknown authenticator');
            }

            // Verify that authenticator belongs to the user
            if ($authenticator->authenticatable_id !== $user->getTwoFactorAuthenticatableId() ||
                $authenticator->authenticatable_type !== get_class($user)) {
                throw new WebAuthnException('Authenticator does not belong to user');
            }

            // Validate the assertion
            $validationResult = $this->assertionValidator->validate(
                $assertion,
                $challenge->options,
                $authenticator,
                $context
            );

            // Update authenticator sign count and last used time
            $this->authenticatorRepository->updateUsage(
                $authenticator,
                $validationResult['signCount'],
                now()
            );

            // Mark challenge as used
            $this->challengeManager->markChallengeUsed($challenge, true);

            Log::info('WebAuthn authentication successful', [
                'user_id' => $user->getTwoFactorAuthenticatableId(),
                'authenticator_id' => $authenticator->id,
                'device_type' => $authenticator->device_type,
                'sign_count' => $validationResult['signCount'],
            ]);

            return true;

        } catch (\Exception $e) {
            if (isset($challenge)) {
                $this->challengeManager->markChallengeUsed($challenge, false);
            }

            Log::error('WebAuthn authentication failed', [
                'user_id' => $user->getTwoFactorAuthenticatableId(),
                'error' => $e->getMessage(),
                'context' => $context,
            ]);

            return false;
        }
    }

    /**
     * Get list of user's registered authenticators.
     */
    public function listAuthenticators(TwoFactorAuthenticatable $user): array
    {
        return $this->authenticatorRepository
            ->findByUser($user)
            ->map(function ($authenticator) {
                return [
                    'id' => $authenticator->id,
                    'device_name' => $authenticator->device_name,
                    'device_type' => $authenticator->device_type,
                    'transport' => $authenticator->transport,
                    'last_used_at' => $authenticator->last_used_at?->toISOString(),
                    'registered_at' => $authenticator->registered_at?->toISOString(),
                    'resident_key' => $authenticator->resident_key,
                    'user_verification' => $authenticator->user_verification,
                ];
            })
            ->toArray();
    }

    /**
     * Remove an authenticator.
     */
    public function removeAuthenticator(TwoFactorAuthenticatable $user, int $authenticatorId): bool
    {
        $authenticator = $this->authenticatorRepository->find($authenticatorId);

        if (!$authenticator ||
            $authenticator->authenticatable_id !== $user->getTwoFactorAuthenticatableId() ||
            $authenticator->authenticatable_type !== get_class($user)) {
            return false;
        }

        return $this->authenticatorRepository->delete($authenticator);
    }

    /**
     * Get existing credentials for excludeCredentials in registration.
     */
    protected function getExistingCredentials(TwoFactorAuthenticatable $user): array
    {
        return $this->authenticatorRepository
            ->findByUser($user)
            ->map(function ($authenticator) {
                return [
                    'id' => $authenticator->credential_id,
                    'type' => 'public-key',
                    'transports' => $authenticator->transport ?? [],
                ];
            })
            ->toArray();
    }

    /**
     * Get user credentials for allowCredentials in authentication.
     */
    protected function getUserCredentials(TwoFactorAuthenticatable $user): array
    {
        return $this->authenticatorRepository
            ->findByUser($user)
            ->map(function ($authenticator) {
                return [
                    'id' => $authenticator->credential_id,
                    'type' => 'public-key',
                    'transports' => $authenticator->transport ?? [],
                ];
            })
            ->toArray();
    }

    /**
     * Determine device type from authenticator data.
     */
    protected function determineDeviceType(array $validatedCredential): string
    {
        // Check AAGUID for known platform authenticators
        if (isset($validatedCredential['aaguid'])) {
            $platformAAGUIDs = [
                '08987058-cadc-4b81-b6e1-30de50dcbe96', // Windows Hello
                '9ddd1817-af5a-4672-a2b9-3e3dd95000a9', // Windows Hello
                '6028b017-b1d4-4c02-b4b3-afcdafc96bb2', // Windows Hello Hardware
                '08b2a2d7-7594-4bc9-8e6e-2c4e8c3e7d4a', // Touch ID
                '417ee3fe-cd97-4af9-b35d-71e9e4b9c6c2', // Face ID
            ];

            if (in_array($validatedCredential['aaguid'], $platformAAGUIDs)) {
                return 'platform';
            }
        }

        // Check transport methods
        $transports = $validatedCredential['transports'] ?? [];
        if (in_array('internal', $transports)) {
            return 'platform';
        }

        if (array_intersect(['usb', 'nfc', 'ble'], $transports)) {
            return 'security_key';
        }

        // Check attestation format for hints
        $format = $validatedCredential['attestationFormat'] ?? '';
        if (in_array($format, ['tpm', 'android-safetynet', 'android-key'])) {
            return 'platform';
        }

        // Default to security key
        return 'security_key';
    }
}
```

### Challenge Manager
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services\WebAuthn;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Models\WebAuthnChallenge;

class ChallengeManager
{
    public function __construct(
        protected int $defaultTimeout = 300000 // 5 minutes in milliseconds
    ) {}

    /**
     * Generate a new WebAuthn challenge.
     */
    public function generateChallenge(
        TwoFactorAuthenticatable $user,
        string $type,
        int $timeout = null
    ): WebAuthnChallenge {
        $timeout = $timeout ?? $this->defaultTimeout;

        // Generate cryptographically secure challenge
        $challenge = random_bytes(32);

        // Clean up any existing challenges for this user and type
        $this->cleanupExpiredChallenges($user, $type);

        return WebAuthnChallenge::create([
            'id' => Str::uuid(),
            'tenant_id' => $user->tenant->id,
            'user_id' => $user->getTwoFactorAuthenticatableId(),
            'challenge' => base64_encode($challenge),
            'type' => $type,
            'expires_at' => now()->addMilliseconds($timeout),
            'options' => [],
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }

    /**
     * Store challenge options for later validation.
     */
    public function storeChallengeOptions(WebAuthnChallenge $challenge, array $options): void
    {
        $challenge->update(['options' => $options]);

        // Also cache for faster access
        $cacheKey = "webauthn:challenge:{$challenge->id}";
        Cache::put($cacheKey, $challenge->toArray(), now()->addMinutes(10));
    }

    /**
     * Get active challenge for user and type.
     */
    public function getActiveChallenge(TwoFactorAuthenticatable $user, string $type): ?WebAuthnChallenge
    {
        return WebAuthnChallenge::where('tenant_id', $user->tenant->id)
            ->where('user_id', $user->getTwoFactorAuthenticatableId())
            ->where('type', $type)
            ->where('expires_at', '>', now())
            ->whereNull('used_at')
            ->latest('created_at')
            ->first();
    }

    /**
     * Mark challenge as used.
     */
    public function markChallengeUsed(WebAuthnChallenge $challenge, bool $successful): void
    {
        $challenge->update([
            'used_at' => now(),
            'successful' => $successful,
        ]);

        // Remove from cache
        $cacheKey = "webauthn:challenge:{$challenge->id}";
        Cache::forget($cacheKey);
    }

    /**
     * Clean up expired challenges.
     */
    public function cleanupExpiredChallenges(TwoFactorAuthenticatable $user, string $type = null): void
    {
        $query = WebAuthnChallenge::where('tenant_id', $user->tenant->id)
            ->where('user_id', $user->getTwoFactorAuthenticatableId())
            ->where(function ($query) {
                $query->where('expires_at', '<', now())
                      ->orWhereNotNull('used_at');
            });

        if ($type) {
            $query->where('type', $type);
        }

        $query->delete();
    }

    /**
     * Validate challenge timing and usage.
     */
    public function validateChallenge(WebAuthnChallenge $challenge, string $responseChallenge): bool
    {
        // Check if challenge is expired
        if ($challenge->expires_at->isPast()) {
            return false;
        }

        // Check if challenge has been used
        if ($challenge->used_at !== null) {
            return false;
        }

        // Verify challenge matches
        return hash_equals(
            base64url_decode($responseChallenge),
            base64_decode($challenge->challenge)
        );
    }
}
```

### Attestation Validator
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services\WebAuthn;

use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Exceptions\WebAuthnException;
use WebMonks\Laravel2FA\Services\WebAuthn\Attestation\AttestationFormatValidator;
use WebMonks\Laravel2FA\Services\WebAuthn\Attestation\TrustPathValidator;

class AttestationValidator
{
    public function __construct(
        protected AttestationFormatValidator $formatValidator,
        protected TrustPathValidator $trustPathValidator,
        protected array $config
    ) {}

    /**
     * Validate attestation response from WebAuthn registration.
     */
    public function validate(array $credential, array $options, array $context = []): array
    {
        try {
            // Decode the attestation response
            $attestationResponse = $this->decodeAttestationResponse($credential);

            // Verify challenge
            $this->verifyChallenge($attestationResponse['clientDataJSON'], $options['challenge']);

            // Verify origin
            $this->verifyOrigin($attestationResponse['clientDataJSON']);

            // Parse authenticator data
            $authenticatorData = $this->parseAuthenticatorData($attestationResponse['attestationObject']);

            // Verify RP ID hash
            $this->verifyRpIdHash($authenticatorData, $options['rp']['id']);

            // Check user presence and verification
            $this->verifyUserFlags($authenticatorData, $options);

            // Extract credential data
            $credentialData = $this->extractCredentialData($authenticatorData);

            // Validate attestation format
            $attestationResult = $this->formatValidator->validate(
                $attestationResponse['attestationObject'],
                $authenticatorData,
                $attestationResponse['clientDataJSON']
            );

            // Validate trust path if required
            $trustPath = null;
            if ($this->config['verify_trust_path'] ?? false) {
                $trustPath = $this->trustPathValidator->validate($attestationResult);
            }

            Log::info('WebAuthn attestation validation successful', [
                'credential_id' => base64url_encode($credentialData['credentialId']),
                'attestation_format' => $attestationResult['format'],
                'aaguid' => $credentialData['aaguid'],
            ]);

            return [
                'credentialId' => base64url_encode($credentialData['credentialId']),
                'publicKey' => base64_encode($credentialData['publicKey']),
                'signCount' => $authenticatorData['signCount'],
                'attestationFormat' => $attestationResult['format'],
                'trustPath' => $trustPath,
                'aaguid' => $credentialData['aaguid'],
                'transports' => $credential['response']['transports'] ?? [],
                'residentKey' => ($authenticatorData['flags'] & 0x08) !== 0, // RK flag
                'userVerification' => ($authenticatorData['flags'] & 0x04) !== 0, // UV flag
            ];

        } catch (\Exception $e) {
            Log::error('WebAuthn attestation validation failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw new WebAuthnException('Attestation validation failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Decode attestation response from client.
     */
    protected function decodeAttestationResponse(array $credential): array
    {
        if (!isset($credential['response']['attestationObject'])) {
            throw new WebAuthnException('Missing attestation object');
        }

        if (!isset($credential['response']['clientDataJSON'])) {
            throw new WebAuthnException('Missing client data JSON');
        }

        return [
            'id' => $credential['id'],
            'rawId' => $credential['rawId'] ?? $credential['id'],
            'attestationObject' => base64url_decode($credential['response']['attestationObject']),
            'clientDataJSON' => base64url_decode($credential['response']['clientDataJSON']),
            'transports' => $credential['response']['transports'] ?? [],
        ];
    }

    /**
     * Verify challenge in client data.
     */
    protected function verifyChallenge(string $clientDataJSON, string $expectedChallenge): void
    {
        $clientData = json_decode($clientDataJSON, true);

        if (!$clientData) {
            throw new WebAuthnException('Invalid client data JSON');
        }

        if ($clientData['type'] !== 'webauthn.create') {
            throw new WebAuthnException('Invalid ceremony type');
        }

        if (!hash_equals($clientData['challenge'], $expectedChallenge)) {
            throw new WebAuthnException('Challenge mismatch');
        }
    }

    /**
     * Verify origin in client data.
     */
    protected function verifyOrigin(string $clientDataJSON): void
    {
        $clientData = json_decode($clientDataJSON, true);
        $origin = $clientData['origin'];

        $allowedOrigins = $this->config['rp']['origins'] ?? [config('app.url')];

        if (!in_array($origin, $allowedOrigins)) {
            throw new WebAuthnException('Invalid origin: ' . $origin);
        }
    }

    /**
     * Parse authenticator data from attestation object.
     */
    protected function parseAuthenticatorData(string $attestationObject): array
    {
        $cbor = cbor_decode($attestationObject);

        if (!isset($cbor['authData'])) {
            throw new WebAuthnException('Missing authenticator data');
        }

        $authData = $cbor['authData'];

        // Parse fixed-length fields
        $rpIdHash = substr($authData, 0, 32);
        $flags = ord($authData[32]);
        $signCount = unpack('N', substr($authData, 33, 4))[1];

        $result = [
            'rpIdHash' => $rpIdHash,
            'flags' => $flags,
            'signCount' => $signCount,
            'attestedCredentialData' => null,
            'extensions' => null,
        ];

        // Parse variable-length fields if present
        $offset = 37;

        // Attested credential data (if AT flag is set)
        if ($flags & 0x40) {
            $result['attestedCredentialData'] = $this->parseAttestedCredentialData($authData, $offset);
            $offset += $result['attestedCredentialData']['length'];
        }

        // Extensions (if ED flag is set)
        if ($flags & 0x80) {
            $extensionsBytes = substr($authData, $offset);
            $result['extensions'] = cbor_decode($extensionsBytes);
        }

        return $result;
    }

    /**
     * Parse attested credential data.
     */
    protected function parseAttestedCredentialData(string $authData, int $offset): array
    {
        // AAGUID (16 bytes)
        $aaguid = substr($authData, $offset, 16);
        $offset += 16;

        // Credential ID length (2 bytes, big-endian)
        $credentialIdLength = unpack('n', substr($authData, $offset, 2))[1];
        $offset += 2;

        // Credential ID
        $credentialId = substr($authData, $offset, $credentialIdLength);
        $offset += $credentialIdLength;

        // Credential public key (CBOR-encoded)
        $publicKeyBytes = substr($authData, $offset);
        $publicKey = cbor_decode($publicKeyBytes);

        return [
            'aaguid' => bin2hex($aaguid),
            'credentialId' => $credentialId,
            'publicKey' => $publicKey,
            'length' => 16 + 2 + $credentialIdLength + strlen($publicKeyBytes),
        ];
    }

    /**
     * Verify RP ID hash.
     */
    protected function verifyRpIdHash(array $authenticatorData, string $rpId): void
    {
        $expectedHash = hash('sha256', $rpId, true);

        if (!hash_equals($authenticatorData['rpIdHash'], $expectedHash)) {
            throw new WebAuthnException('RP ID hash mismatch');
        }
    }

    /**
     * Verify user presence and verification flags.
     */
    protected function verifyUserFlags(array $authenticatorData, array $options): void
    {
        $flags = $authenticatorData['flags'];

        // User present (UP) flag must be set
        if (($flags & 0x01) === 0) {
            throw new WebAuthnException('User present flag not set');
        }

        // Check user verification if required
        $userVerification = $options['authenticatorSelection']['userVerification'] ?? 'preferred';
        if ($userVerification === 'required' && ($flags & 0x04) === 0) {
            throw new WebAuthnException('User verification required but not performed');
        }
    }

    /**
     * Extract credential data from authenticator data.
     */
    protected function extractCredentialData(array $authenticatorData): array
    {
        if (!isset($authenticatorData['attestedCredentialData'])) {
            throw new WebAuthnException('No attested credential data found');
        }

        $credData = $authenticatorData['attestedCredentialData'];

        return [
            'aaguid' => $this->formatAaguid($credData['aaguid']),
            'credentialId' => $credData['credentialId'],
            'publicKey' => cbor_encode($credData['publicKey']),
        ];
    }

    /**
     * Format AAGUID as standard UUID string.
     */
    protected function formatAaguid(string $aaguidHex): string
    {
        if (strlen($aaguidHex) !== 32) {
            return $aaguidHex;
        }

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($aaguidHex, 0, 8),
            substr($aaguidHex, 8, 4),
            substr($aaguidHex, 12, 4),
            substr($aaguidHex, 16, 4),
            substr($aaguidHex, 20, 12)
        );
    }
}
```

## Controller Implementation

### WebAuthn Controller
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use WebMonks\Laravel2FA\Services\WebAuthnService;
use WebMonks\Laravel2FA\Exceptions\WebAuthnException;

class WebAuthnController extends Controller
{
    public function __construct(
        protected WebAuthnService $webAuthnService
    ) {}

    /**
     * Get registration options for WebAuthn credential creation.
     */
    public function getRegistrationOptions(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'error' => 'User not authenticated',
                ], 401);
            }

            $options = $this->webAuthnService->generateRegistrationOptions($user, [
                'timeout' => $request->input('timeout'),
                'authenticatorAttachment' => $request->input('authenticatorAttachment'),
                'userVerification' => $request->input('userVerification'),
                'attestation' => $request->input('attestation'),
            ]);

            return response()->json([
                'success' => true,
                'data' => $options,
            ]);

        } catch (WebAuthnException $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 400);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Internal server error',
            ], 500);
        }
    }

    /**
     * Verify WebAuthn registration credential.
     */
    public function verifyRegistration(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'error' => 'User not authenticated',
                ], 401);
            }

            $validated = $request->validate([
                'id' => 'required|string',
                'rawId' => 'required|string',
                'type' => 'required|string|in:public-key',
                'response' => 'required|array',
                'response.attestationObject' => 'required|string',
                'response.clientDataJSON' => 'required|string',
                'response.transports' => 'sometimes|array',
                'deviceName' => 'sometimes|string|max:255',
            ]);

            $success = $this->webAuthnService->verifyRegistration($user, $validated, [
                'deviceName' => $validated['deviceName'] ?? 'Security Key',
                'ip' => $request->ip(),
                'userAgent' => $request->userAgent(),
            ]);

            if ($success) {
                return response()->json([
                    'success' => true,
                    'message' => 'WebAuthn registration successful',
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Registration verification failed',
            ], 400);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'error' => 'Validation failed',
                'details' => $e->errors(),
            ], 422);
        } catch (WebAuthnException $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 400);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Internal server error',
            ], 500);
        }
    }

    /**
     * Get authentication options for WebAuthn assertion.
     */
    public function getAuthenticationOptions(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'error' => 'User not authenticated',
                ], 401);
            }

            $options = $this->webAuthnService->generateAuthenticationOptions($user, [
                'timeout' => $request->input('timeout'),
                'userVerification' => $request->input('userVerification'),
            ]);

            return response()->json([
                'success' => true,
                'data' => $options,
            ]);

        } catch (WebAuthnException $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 400);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Internal server error',
            ], 500);
        }
    }

    /**
     * Verify WebAuthn authentication assertion.
     */
    public function verifyAuthentication(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'error' => 'User not authenticated',
                ], 401);
            }

            $validated = $request->validate([
                'id' => 'required|string',
                'rawId' => 'required|string',
                'type' => 'required|string|in:public-key',
                'response' => 'required|array',
                'response.authenticatorData' => 'required|string',
                'response.clientDataJSON' => 'required|string',
                'response.signature' => 'required|string',
                'response.userHandle' => 'sometimes|string|nullable',
            ]);

            $success = $this->webAuthnService->verifyAuthentication($user, $validated, [
                'ip' => $request->ip(),
                'userAgent' => $request->userAgent(),
            ]);

            if ($success) {
                return response()->json([
                    'success' => true,
                    'message' => 'WebAuthn authentication successful',
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Authentication verification failed',
            ], 400);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'error' => 'Validation failed',
                'details' => $e->errors(),
            ], 422);
        } catch (WebAuthnException $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 400);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Internal server error',
            ], 500);
        }
    }

    /**
     * List user's registered authenticators.
     */
    public function listAuthenticators(): JsonResponse
    {
        try {
            $user = Auth::user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'error' => 'User not authenticated',
                ], 401);
            }

            $authenticators = $this->webAuthnService->listAuthenticators($user);

            return response()->json([
                'success' => true,
                'data' => $authenticators,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Internal server error',
            ], 500);
        }
    }

    /**
     * Remove an authenticator.
     */
    public function removeAuthenticator(Request $request, int $authenticatorId): JsonResponse
    {
        try {
            $user = Auth::user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'error' => 'User not authenticated',
                ], 401);
            }

            $success = $this->webAuthnService->removeAuthenticator($user, $authenticatorId);

            if ($success) {
                return response()->json([
                    'success' => true,
                    'message' => 'Authenticator removed successfully',
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Authenticator not found or cannot be removed',
            ], 404);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Internal server error',
            ], 500);
        }
    }
}
```

## JavaScript Client Library

### WebAuthn Client
```javascript
/**
 * Laravel 2FA WebAuthn Client Library
 * Provides easy-to-use WebAuthn registration and authentication
 */
class WebAuthnClient {
    constructor(options = {}) {
        this.baseUrl = options.baseUrl || '';
        this.apiPrefix = options.apiPrefix || '/api/v2/webauthn';
        this.csrfToken = options.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content;
        this.headers = {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(this.csrfToken && { 'X-CSRF-TOKEN': this.csrfToken }),
            ...options.headers
        };
    }

    /**
     * Check if WebAuthn is supported in current browser
     */
    isSupported() {
        return !!(window.PublicKeyCredential &&
                 navigator.credentials &&
                 navigator.credentials.create &&
                 navigator.credentials.get &&
                 window.PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable &&
                 window.PublicKeyCredential.isConditionalMediationAvailable);
    }

    /**
     * Register a new WebAuthn credential
     */
    async register(options = {}) {
        try {
            if (!this.isSupported()) {
                throw new Error('WebAuthn is not supported in this browser');
            }

            // Get registration options from server
            const registrationOptions = await this._fetchRegistrationOptions(options);

            // Prepare credential creation options
            const createOptions = this._prepareCredentialCreationOptions(registrationOptions);

            // Create credential
            const credential = await navigator.credentials.create({
                publicKey: createOptions
            });

            if (!credential) {
                throw new Error('Failed to create credential');
            }

            // Send credential to server for verification
            const result = await this._verifyRegistration(credential, options.deviceName);

            return {
                success: true,
                credential: {
                    id: credential.id,
                    type: credential.type,
                    deviceName: options.deviceName || 'Security Key'
                }
            };

        } catch (error) {
            console.error('WebAuthn registration failed:', error);
            return {
                success: false,
                error: error.message || 'Registration failed'
            };
        }
    }

    /**
     * Authenticate using WebAuthn
     */
    async authenticate(options = {}) {
        try {
            if (!this.isSupported()) {
                throw new Error('WebAuthn is not supported in this browser');
            }

            // Get authentication options from server
            const authOptions = await this._fetchAuthenticationOptions(options);

            // Prepare credential request options
            const getOptions = this._prepareCredentialRequestOptions(authOptions);

            // Get credential
            const credential = await navigator.credentials.get({
                publicKey: getOptions,
                mediation: options.mediation || 'optional'
            });

            if (!credential) {
                throw new Error('Failed to get credential');
            }

            // Send assertion to server for verification
            const result = await this._verifyAuthentication(credential);

            return {
                success: true,
                credential: {
                    id: credential.id,
                    type: credential.type
                }
            };

        } catch (error) {
            console.error('WebAuthn authentication failed:', error);
            return {
                success: false,
                error: error.message || 'Authentication failed'
            };
        }
    }

    /**
     * List user's registered authenticators
     */
    async listAuthenticators() {
        try {
            const response = await fetch(`${this.baseUrl}${this.apiPrefix}/authenticators`, {
                method: 'GET',
                headers: this.headers
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }

            const data = await response.json();
            return data;

        } catch (error) {
            console.error('Failed to list authenticators:', error);
            return {
                success: false,
                error: error.message
            };
        }
    }

    /**
     * Remove an authenticator
     */
    async removeAuthenticator(authenticatorId) {
        try {
            const response = await fetch(`${this.baseUrl}${this.apiPrefix}/authenticators/${authenticatorId}`, {
                method: 'DELETE',
                headers: this.headers
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }

            const data = await response.json();
            return data;

        } catch (error) {
            console.error('Failed to remove authenticator:', error);
            return {
                success: false,
                error: error.message
            };
        }
    }

    /**
     * Check platform authenticator availability
     */
    async isPlatformAuthenticatorAvailable() {
        if (!this.isSupported()) {
            return false;
        }

        try {
            return await PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable();
        } catch (error) {
            console.error('Failed to check platform authenticator availability:', error);
            return false;
        }
    }

    /**
     * Check conditional mediation availability (for autofill)
     */
    async isConditionalMediationAvailable() {
        if (!this.isSupported()) {
            return false;
        }

        try {
            return await PublicKeyCredential.isConditionalMediationAvailable();
        } catch (error) {
            console.error('Failed to check conditional mediation availability:', error);
            return false;
        }
    }

    // Private methods

    async _fetchRegistrationOptions(options) {
        const response = await fetch(`${this.baseUrl}${this.apiPrefix}/register/options`, {
            method: 'POST',
            headers: this.headers,
            body: JSON.stringify({
                timeout: options.timeout,
                authenticatorAttachment: options.authenticatorAttachment,
                userVerification: options.userVerification,
                attestation: options.attestation
            })
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }

        const data = await response.json();
        if (!data.success) {
            throw new Error(data.error || 'Failed to get registration options');
        }

        return data.data;
    }

    async _fetchAuthenticationOptions(options) {
        const response = await fetch(`${this.baseUrl}${this.apiPrefix}/authenticate/options`, {
            method: 'POST',
            headers: this.headers,
            body: JSON.stringify({
                timeout: options.timeout,
                userVerification: options.userVerification
            })
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }

        const data = await response.json();
        if (!data.success) {
            throw new Error(data.error || 'Failed to get authentication options');
        }

        return data.data;
    }

    _prepareCredentialCreationOptions(options) {
        return {
            ...options,
            challenge: this._base64urlDecode(options.challenge),
            user: {
                ...options.user,
                id: this._base64urlDecode(options.user.id)
            },
            excludeCredentials: options.excludeCredentials.map(cred => ({
                ...cred,
                id: this._base64urlDecode(cred.id)
            }))
        };
    }

    _prepareCredentialRequestOptions(options) {
        return {
            ...options,
            challenge: this._base64urlDecode(options.challenge),
            allowCredentials: options.allowCredentials.map(cred => ({
                ...cred,
                id: this._base64urlDecode(cred.id)
            }))
        };
    }

    async _verifyRegistration(credential, deviceName) {
        const credentialData = {
            id: credential.id,
            rawId: this._base64urlEncode(credential.rawId),
            type: credential.type,
            response: {
                attestationObject: this._base64urlEncode(credential.response.attestationObject),
                clientDataJSON: this._base64urlEncode(credential.response.clientDataJSON),
                transports: credential.response.getTransports ? credential.response.getTransports() : []
            },
            deviceName: deviceName
        };

        const response = await fetch(`${this.baseUrl}${this.apiPrefix}/register/verify`, {
            method: 'POST',
            headers: this.headers,
            body: JSON.stringify(credentialData)
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }

        const data = await response.json();
        if (!data.success) {
            throw new Error(data.error || 'Registration verification failed');
        }

        return data;
    }

    async _verifyAuthentication(credential) {
        const credentialData = {
            id: credential.id,
            rawId: this._base64urlEncode(credential.rawId),
            type: credential.type,
            response: {
                authenticatorData: this._base64urlEncode(credential.response.authenticatorData),
                clientDataJSON: this._base64urlEncode(credential.response.clientDataJSON),
                signature: this._base64urlEncode(credential.response.signature),
                userHandle: credential.response.userHandle ?
                    this._base64urlEncode(credential.response.userHandle) : null
            }
        };

        const response = await fetch(`${this.baseUrl}${this.apiPrefix}/authenticate/verify`, {
            method: 'POST',
            headers: this.headers,
            body: JSON.stringify(credentialData)
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }

        const data = await response.json();
        if (!data.success) {
            throw new Error(data.error || 'Authentication verification failed');
        }

        return data;
    }

    // Utility methods for base64url encoding/decoding

    _base64urlDecode(base64url) {
        const base64 = base64url.replace(/-/g, '+').replace(/_/g, '/');
        const padded = base64.padEnd(base64.length + (4 - base64.length % 4) % 4, '=');
        return Uint8Array.from(atob(padded), c => c.charCodeAt(0));
    }

    _base64urlEncode(buffer) {
        const base64 = btoa(String.fromCharCode(...new Uint8Array(buffer)));
        return base64.replace(/\+/g, '-').replace(/\//g, '_').replace(/=/g, '');
    }
}

// Export for use in different environments
if (typeof module !== 'undefined' && module.exports) {
    module.exports = WebAuthnClient;
} else if (typeof window !== 'undefined') {
    window.WebAuthnClient = WebAuthnClient;
}
```

## Configuration

### WebAuthn Configuration
```php
// config/two-factor.php - WebAuthn section
'webauthn' => [
    'enabled' => env('TWO_FACTOR_WEBAUTHN_ENABLED', false),

    // Relying Party Configuration
    'rp' => [
        'name' => env('WEBAUTHN_RP_NAME', env('APP_NAME')),
        'id' => env('WEBAUTHN_RP_ID'), // yourdomain.com (without https://)
        'origins' => array_filter(explode(',', env('WEBAUTHN_ORIGINS', config('app.url')))),
    ],

    // Challenge Configuration
    'challenge_length' => env('WEBAUTHN_CHALLENGE_LENGTH', 32),
    'timeout' => env('WEBAUTHN_TIMEOUT', 300000), // 5 minutes in milliseconds

    // Authenticator Requirements
    'attestation' => env('WEBAUTHN_ATTESTATION', 'none'), // none|indirect|direct
    'user_verification' => env('WEBAUTHN_USER_VERIFICATION', 'preferred'), // required|preferred|discouraged
    'authenticator_attachment' => env('WEBAUTHN_AUTHENTICATOR_ATTACHMENT'), // platform|cross-platform
    'resident_key' => env('WEBAUTHN_RESIDENT_KEY', 'preferred'), // required|preferred|discouraged

    // Trust Path Validation
    'verify_trust_path' => env('WEBAUTHN_VERIFY_TRUST_PATH', false),
    'trusted_attestation_cert_uuids' => array_filter(explode(',', env('WEBAUTHN_TRUSTED_CERT_UUIDS', ''))),

    // Metadata Service
    'fido_metadata_service' => [
        'enabled' => env('WEBAUTHN_MDS_ENABLED', false),
        'endpoint' => env('WEBAUTHN_MDS_ENDPOINT', 'https://mds3.fidoalliance.org/'),
        'access_token' => env('WEBAUTHN_MDS_ACCESS_TOKEN'),
        'cache_ttl' => env('WEBAUTHN_MDS_CACHE_TTL', 86400), // 24 hours
    ],

    // Rate Limiting
    'rate_limiting' => [
        'enabled' => env('WEBAUTHN_RATE_LIMITING_ENABLED', true),
        'registration' => [
            'max_attempts' => env('WEBAUTHN_REGISTRATION_MAX_ATTEMPTS', 5),
            'decay_minutes' => env('WEBAUTHN_REGISTRATION_DECAY_MINUTES', 60),
        ],
        'authentication' => [
            'max_attempts' => env('WEBAUTHN_AUTHENTICATION_MAX_ATTEMPTS', 10),
            'decay_minutes' => env('WEBAUTHN_AUTHENTICATION_DECAY_MINUTES', 15),
        ],
    ],

    // Security
    'max_authenticators_per_user' => env('WEBAUTHN_MAX_AUTHENTICATORS_PER_USER', 10),
    'allow_credential_reuse' => env('WEBAUTHN_ALLOW_CREDENTIAL_REUSE', false),

    // Cleanup
    'challenge_cleanup_enabled' => env('WEBAUTHN_CHALLENGE_CLEANUP_ENABLED', true),
    'challenge_cleanup_interval' => env('WEBAUTHN_CHALLENGE_CLEANUP_INTERVAL', 3600), // 1 hour
    'old_authenticator_cleanup_days' => env('WEBAUTHN_OLD_AUTHENTICATOR_CLEANUP_DAYS', 365),
],
```

## Testing Strategy

### Unit Tests
```php
<?php

namespace WebMonks\Laravel2FA\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WebMonks\Laravel2FA\Services\WebAuthnService;
use WebMonks\Laravel2FA\Tests\Fixtures\TestUser;

class WebAuthnServiceTest extends TestCase
{
    protected WebAuthnService $webAuthnService;
    protected TestUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->webAuthnService = new WebAuthnService(
            $this->createMock(WebAuthnAuthenticatorRepository::class),
            $this->createMock(ChallengeManager::class),
            $this->createMock(AttestationValidator::class),
            $this->createMock(AssertionValidator::class),
            $this->getTestConfig()
        );

        $this->user = new TestUser();
    }

    public function test_generate_registration_options()
    {
        $options = $this->webAuthnService->generateRegistrationOptions($this->user);

        $this->assertArrayHasKey('challenge', $options);
        $this->assertArrayHasKey('rp', $options);
        $this->assertArrayHasKey('user', $options);
        $this->assertArrayHasKey('pubKeyCredParams', $options);
        $this->assertArrayHasKey('timeout', $options);
        $this->assertArrayHasKey('excludeCredentials', $options);
        $this->assertArrayHasKey('authenticatorSelection', $options);
        $this->assertArrayHasKey('attestation', $options);
    }

    public function test_generate_authentication_options()
    {
        $options = $this->webAuthnService->generateAuthenticationOptions($this->user);

        $this->assertArrayHasKey('challenge', $options);
        $this->assertArrayHasKey('timeout', $options);
        $this->assertArrayHasKey('rpId', $options);
        $this->assertArrayHasKey('allowCredentials', $options);
        $this->assertArrayHasKey('userVerification', $options);
    }

    private function getTestConfig(): array
    {
        return [
            'rp' => [
                'name' => 'Test Application',
                'id' => 'localhost',
            ],
            'timeout' => 300000,
            'user_verification' => 'preferred',
            'attestation' => 'none',
        ];
    }
}
```

### Integration Tests
```php
<?php

namespace WebMonks\Laravel2FA\Tests\Integration;

use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\Fixtures\TestUser;

class WebAuthnControllerTest extends TestCase
{
    protected TestUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = TestUser::factory()->create();
    }

    public function test_get_registration_options()
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/v2/webauthn/register/options');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'challenge',
                    'rp',
                    'user',
                    'pubKeyCredParams',
                    'timeout',
                    'excludeCredentials',
                    'authenticatorSelection',
                    'attestation',
                ]
            ]);
    }

    public function test_registration_flow()
    {
        // Get registration options
        $optionsResponse = $this->actingAs($this->user)
            ->postJson('/api/v2/webauthn/register/options');

        $options = $optionsResponse->json('data');

        // Mock credential creation response
        $credential = $this->createMockCredential($options);

        // Verify registration
        $verifyResponse = $this->actingAs($this->user)
            ->postJson('/api/v2/webauthn/register/verify', $credential);

        $verifyResponse->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    private function createMockCredential(array $options): array
    {
        // Create a mock WebAuthn credential response
        // This would typically be generated by the WebAuthn API
        return [
            'id' => 'mock-credential-id',
            'rawId' => base64url_encode('mock-credential-id'),
            'type' => 'public-key',
            'response' => [
                'attestationObject' => $this->createMockAttestationObject(),
                'clientDataJSON' => $this->createMockClientDataJSON($options['challenge']),
                'transports' => ['usb'],
            ],
            'deviceName' => 'Test Security Key',
        ];
    }
}
```

## Security Considerations

### Attestation Validation
1. **Trust Path Verification**: Validate authenticator certificates against known roots
2. **Metadata Service Integration**: Use FIDO Alliance MDS for authenticator verification
3. **Self-Attestation Handling**: Properly handle self-attestation scenarios
4. **Revocation Checking**: Check for revoked authenticators

### Challenge Management
1. **Cryptographically Secure**: Use crypto-strong random challenge generation
2. **Single Use**: Ensure challenges can only be used once
3. **Time Bounds**: Implement appropriate challenge expiration
4. **Storage Security**: Secure challenge storage and cleanup

### Rate Limiting
1. **Registration Limits**: Prevent authenticator flooding
2. **Authentication Limits**: Prevent brute force attempts
3. **Global Limits**: Tenant-level rate limiting
4. **IP-based Limits**: Additional IP-based protection

### Data Protection
1. **Credential Storage**: Secure storage of public keys and metadata
2. **Challenge Cleanup**: Automatic cleanup of expired challenges
3. **Audit Logging**: Comprehensive logging for security events
4. **Tenant Isolation**: Ensure complete tenant data separation

## Browser Compatibility

### Supported Browsers
- **Chrome**: 67+ (full support)
- **Firefox**: 60+ (full support)
- **Safari**: 14+ (full support)
- **Edge**: 18+ (full support)

### Platform Authenticators
- **Windows Hello**: Windows 10 1903+
- **Touch ID**: macOS 10.15+, iOS 14+
- **Face ID**: iOS 14+
- **Android Biometric**: Android 9+

### Fallback Strategies
1. **Progressive Enhancement**: Graceful degradation for unsupported browsers
2. **Feature Detection**: Runtime capability detection
3. **Alternative Methods**: Fallback to TOTP/SMS for unsupported environments
4. **User Guidance**: Clear messaging about browser requirements

## Conclusion

This WebAuthn/FIDO2 specification provides a comprehensive foundation for implementing hardware security key and biometric authentication in Laravel 2FA v1.2. The architecture emphasizes security, scalability, and user experience while maintaining compatibility with existing authentication flows.

Key implementation highlights:
- Complete WebAuthn Registration and Authentication flows
- Multi-tenant architecture with proper data isolation
- Comprehensive attestation and assertion validation
- JavaScript client library for easy integration
- Extensive testing and security considerations
- Browser compatibility with fallback strategies

The modular design allows for independent development and testing while ensuring seamless integration with the existing Laravel 2FA ecosystem.