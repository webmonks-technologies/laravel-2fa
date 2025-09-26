<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Contracts;

use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialSource;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAssertionResponse;
use WebMonks\Laravel2FA\Models\WebAuthnCredential;

/**
 * WebAuthn Provider Contract
 *
 * Defines the interface for WebAuthn/FIDO2 authentication operations including
 * registration, authentication, and credential management.
 */
interface WebAuthnProvider
{
    /**
     * Generate registration options for a new WebAuthn credential.
     *
     * @param mixed $user The authenticatable user
     * @param array $options Additional options for credential creation
     * @return PublicKeyCredentialCreationOptions
     */
    public function generateRegistrationOptions($user, array $options = []): PublicKeyCredentialCreationOptions;

    /**
     * Verify and store a new WebAuthn credential after successful registration.
     *
     * @param mixed $user The authenticatable user
     * @param AuthenticatorAttestationResponse $attestationResponse The attestation response from the authenticator
     * @param string $credentialId The credential ID (base64url encoded)
     * @param array $registrationOptions The original registration options
     * @return WebAuthnCredential The stored credential
     *
     * @throws \WebMonks\Laravel2FA\Exceptions\WebAuthnRegistrationException
     */
    public function verifyAndStoreCredential(
        $user,
        AuthenticatorAttestationResponse $attestationResponse,
        string $credentialId,
        array $registrationOptions
    ): WebAuthnCredential;

    /**
     * Generate authentication options for WebAuthn login.
     *
     * @param mixed|null $user The authenticatable user (null for usernameless authentication)
     * @param array $options Additional options for authentication
     * @return PublicKeyCredentialRequestOptions
     */
    public function generateAuthenticationOptions($user = null, array $options = []): PublicKeyCredentialRequestOptions;

    /**
     * Verify an authentication assertion response.
     *
     * @param mixed $user The authenticatable user
     * @param AuthenticatorAssertionResponse $assertionResponse The assertion response from the authenticator
     * @param string $credentialId The credential ID used for authentication
     * @param array $authenticationOptions The original authentication options
     * @return bool True if authentication is valid
     *
     * @throws \WebMonks\Laravel2FA\Exceptions\WebAuthnAuthenticationException
     */
    public function verifyAuthentication(
        $user,
        AuthenticatorAssertionResponse $assertionResponse,
        string $credentialId,
        array $authenticationOptions
    ): bool;

    /**
     * Get all WebAuthn credentials for a user.
     *
     * @param mixed $user The authenticatable user
     * @return \Illuminate\Support\Collection<WebAuthnCredential>
     */
    public function getUserCredentials($user);

    /**
     * Get a specific credential by ID for a user.
     *
     * @param mixed $user The authenticatable user
     * @param string $credentialId The credential ID (base64url encoded)
     * @return WebAuthnCredential|null
     */
    public function getUserCredential($user, string $credentialId): ?WebAuthnCredential;

    /**
     * Remove a WebAuthn credential.
     *
     * @param mixed $user The authenticatable user
     * @param string $credentialId The credential ID to remove
     * @return bool True if credential was removed successfully
     */
    public function removeCredential($user, string $credentialId): bool;

    /**
     * Update credential metadata (name, last used, etc.).
     *
     * @param mixed $user The authenticatable user
     * @param string $credentialId The credential ID to update
     * @param array $metadata Metadata to update
     * @return bool True if update was successful
     */
    public function updateCredentialMetadata($user, string $credentialId, array $metadata): bool;

    /**
     * Check if WebAuthn is supported by the current browser/environment.
     *
     * @param string|null $userAgent Optional user agent string
     * @return bool True if WebAuthn is supported
     */
    public function isSupportedBrowser(?string $userAgent = null): bool;

    /**
     * Get the minimum browser versions that support WebAuthn.
     *
     * @return array Array of browser => version pairs
     */
    public function getMinimumBrowserVersions(): array;

    /**
     * Validate the relying party configuration.
     *
     * @return bool True if configuration is valid
     *
     * @throws \WebMonks\Laravel2FA\Exceptions\WebAuthnConfigurationException
     */
    public function validateConfiguration(): bool;

    /**
     * Get the relying party identifier.
     *
     * @return string The RP ID (usually domain name)
     */
    public function getRelyingPartyId(): string;

    /**
     * Get the relying party name.
     *
     * @return string The RP name (human readable)
     */
    public function getRelyingPartyName(): string;

    /**
     * Cleanup expired challenges and sessions.
     *
     * @return int Number of expired entries cleaned up
     */
    public function cleanupExpiredChallenges(): int;

    /**
     * Check if the provider is properly configured and ready to use.
     *
     * @return bool True if properly configured
     */
    public function isConfigured(): bool;

    /**
     * Get the provider name for identification.
     *
     * @return string Provider name (e.g., 'webauthn')
     */
    public function getName(): string;

    /**
     * Get required configuration keys for this provider.
     *
     * @return array List of required configuration keys
     */
    public function getRequiredConfig(): array;

    /**
     * Validate origin for security purposes.
     *
     * @param string $origin The origin to validate
     * @return bool True if origin is valid
     */
    public function validateOrigin(string $origin): bool;

    /**
     * Convert a PublicKeyCredentialSource to a WebAuthnCredential model.
     *
     * @param PublicKeyCredentialSource $credentialSource The credential source
     * @param mixed $user The authenticatable user
     * @param array $metadata Additional metadata
     * @return WebAuthnCredential
     */
    public function convertToCredentialModel(
        PublicKeyCredentialSource $credentialSource,
        $user,
        array $metadata = []
    ): WebAuthnCredential;

    /**
     * Create challenge data for client-side JavaScript.
     *
     * @param string $challenge The challenge string
     * @param array $options Additional options
     * @return array Challenge data formatted for JavaScript
     */
    public function formatChallengeForClient(string $challenge, array $options = []): array;

    /**
     * Log WebAuthn events for security monitoring.
     *
     * @param string $event Event type (registration, authentication, failure, etc.)
     * @param mixed $user The authenticatable user
     * @param array $context Additional context data
     * @return void
     */
    public function logEvent(string $event, $user, array $context = []): void;
}