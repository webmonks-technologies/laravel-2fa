<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Contracts;

use Illuminate\Http\Request;
use WebMonks\Laravel2FA\Models\SsoSession;

/**
 * Contract for SSO provider implementations
 *
 * This interface defines the standard methods that all SSO providers
 * must implement to ensure consistent behavior across different protocols
 * and identity providers.
 */
interface SsoProvider
{
    /**
     * Initiate the SSO authentication process
     *
     * @param array<string, mixed> $config Provider-specific configuration
     * @param array<string, mixed> $options Authentication options
     * @return array<string, mixed> Authentication redirect data
     * @throws \WebMonks\Laravel2FA\Exceptions\SsoException
     */
    public function initiate(array $config, array $options = []): array;

    /**
     * Handle the SSO callback/response
     *
     * @param \Illuminate\Http\Request $request Callback request
     * @param array<string, mixed> $config Provider configuration
     * @return \WebMonks\Laravel2FA\Models\SsoSession
     * @throws \WebMonks\Laravel2FA\Exceptions\SsoException
     */
    public function handleCallback(Request $request, array $config): SsoSession;

    /**
     * Validate the SSO response
     *
     * @param mixed $response Provider-specific response data
     * @param array<string, mixed> $config Provider configuration
     * @return bool True if response is valid
     * @throws \WebMonks\Laravel2FA\Exceptions\SsoException
     */
    public function validateResponse($response, array $config): bool;

    /**
     * Extract user attributes from SSO response
     *
     * @param mixed $response Provider-specific response data
     * @param array<string, mixed> $mapping Attribute mapping configuration
     * @return array<string, mixed> User attributes
     */
    public function extractUserAttributes($response, array $mapping = []): array;

    /**
     * Generate logout URL for single logout
     *
     * @param array<string, mixed> $config Provider configuration
     * @param string|null $sessionId Optional session identifier
     * @return string|null Logout URL or null if not supported
     */
    public function generateLogoutUrl(array $config, ?string $sessionId = null): ?string;

    /**
     * Handle single logout request
     *
     * @param \Illuminate\Http\Request $request Logout request
     * @param array<string, mixed> $config Provider configuration
     * @return bool True if logout was successful
     */
    public function handleLogout(Request $request, array $config): bool;

    /**
     * Get provider-specific metadata
     *
     * @param array<string, mixed> $config Provider configuration
     * @return array<string, mixed> Metadata information
     */
    public function getMetadata(array $config): array;

    /**
     * Validate provider configuration
     *
     * @param array<string, mixed> $config Provider configuration
     * @return bool True if configuration is valid
     * @throws \WebMonks\Laravel2FA\Exceptions\SsoConfigurationException
     */
    public function validateConfiguration(array $config): bool;

    /**
     * Get the provider name/identifier
     *
     * @return string Provider name
     */
    public function getName(): string;

    /**
     * Check if the provider supports specific features
     *
     * @param string $feature Feature name (e.g., 'slo', 'metadata', 'encryption')
     * @return bool True if feature is supported
     */
    public function supportsFeature(string $feature): bool;
}