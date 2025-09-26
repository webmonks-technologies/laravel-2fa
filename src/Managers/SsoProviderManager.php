<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Managers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use WebMonks\Laravel2FA\Contracts\SsoProvider;
use WebMonks\Laravel2FA\Models\SsoSession;
use WebMonks\Laravel2FA\Exceptions\SsoException;
use WebMonks\Laravel2FA\Exceptions\SsoConfigurationException;
use WebMonks\Laravel2FA\Services\SsoAuditService;
use WebMonks\Laravel2FA\Providers\Sso\SamlServiceProvider;
use WebMonks\Laravel2FA\Providers\Sso\OidcProvider;
use WebMonks\Laravel2FA\Providers\Sso\ActiveDirectoryProvider;

/**
 * Multi-Provider SSO Manager with Enterprise Features
 *
 * This manager orchestrates multiple SSO providers with enterprise-grade
 * features including failover, health checking, load balancing, and
 * comprehensive security controls.
 *
 * Enterprise Features:
 * - Multi-provider support with priority ordering
 * - Automatic failover and fallback mechanisms
 * - Provider health monitoring and circuit breaking
 * - Load balancing across provider instances
 * - Comprehensive audit logging
 * - Dynamic configuration updates
 * - Provider-specific optimizations
 */
class SsoProviderManager
{
    private const HEALTH_CHECK_CACHE_TTL = 300; // 5 minutes
    private const CIRCUIT_BREAKER_THRESHOLD = 5; // failures before opening circuit
    private const CIRCUIT_BREAKER_TIMEOUT = 300; // 5 minutes before retry

    /** @var array<string, SsoProvider> */
    private array $providers = [];

    /** @var array<string, array> */
    private array $providerConfigs = [];

    /** @var array<string, int> */
    private array $providerPriorities = [];

    /** @var array<string, array> */
    private array $circuitBreakers = [];

    public function __construct(
        private readonly SsoAuditService $auditService
    ) {
        $this->registerDefaultProviders();
    }

    /**
     * Register an SSO provider
     *
     * @param string $name Provider name
     * @param SsoProvider $provider Provider instance
     * @param array<string, mixed> $config Provider configuration
     * @param int $priority Provider priority (lower = higher priority)
     */
    public function registerProvider(string $name, SsoProvider $provider, array $config, int $priority = 100): void
    {
        $this->providers[$name] = $provider;
        $this->providerConfigs[$name] = $config;
        $this->providerPriorities[$name] = $priority;

        // Sort providers by priority
        asort($this->providerPriorities);

        Log::info('SSO provider registered', [
            'provider' => $name,
            'priority' => $priority,
            'features' => $this->getProviderFeatures($provider),
        ]);
    }

    /**
     * Get SSO provider by name
     *
     * @param string $name Provider name
     * @return SsoProvider Provider instance
     * @throws SsoException If provider not found
     */
    public function getProvider(string $name): SsoProvider
    {
        if (!isset($this->providers[$name])) {
            throw new SsoException("SSO provider '{$name}' not found");
        }

        return $this->providers[$name];
    }

    /**
     * Get provider configuration
     *
     * @param string $name Provider name
     * @return array<string, mixed> Provider configuration
     * @throws SsoException If provider not found
     */
    public function getProviderConfig(string $name): array
    {
        if (!isset($this->providerConfigs[$name])) {
            throw new SsoException("Configuration for SSO provider '{$name}' not found");
        }

        return $this->providerConfigs[$name];
    }

    /**
     * Initiate SSO authentication with automatic provider selection
     *
     * @param string|null $providerName Specific provider name or null for auto-selection
     * @param array<string, mixed> $options Authentication options
     * @return array<string, mixed> Authentication initiation data
     * @throws SsoException If no suitable provider available
     */
    public function initiate(?string $providerName = null, array $options = []): array
    {
        if ($providerName) {
            // Use specific provider
            return $this->initiateWithProvider($providerName, $options);
        }

        // Auto-select provider based on priority and health
        $providers = $this->getHealthyProviders();
        if (empty($providers)) {
            throw new SsoException('No healthy SSO providers available');
        }

        // Try providers in priority order
        $lastException = null;
        foreach ($providers as $name => $priority) {
            try {
                return $this->initiateWithProvider($name, $options);
            } catch (SsoException $e) {
                $lastException = $e;
                $this->recordProviderFailure($name, 'initiation_failed', $e->getMessage());
                Log::warning('SSO initiation failed, trying next provider', [
                    'failed_provider' => $name,
                    'error' => $e->getMessage(),
                ]);
                continue;
            }
        }

        throw new SsoException(
            'All SSO providers failed during initiation',
            previous: $lastException
        );
    }

    /**
     * Handle SSO callback with provider detection
     *
     * @param Request $request Callback request
     * @param string|null $providerName Specific provider or auto-detect
     * @return SsoSession SSO session
     * @throws SsoException If callback handling fails
     */
    public function handleCallback(Request $request, ?string $providerName = null): SsoSession
    {
        if (!$providerName) {
            $providerName = $this->detectProviderFromRequest($request);
        }

        if (!$providerName) {
            throw new SsoException('Unable to determine SSO provider from request');
        }

        try {
            $provider = $this->getProvider($providerName);
            $config = $this->getProviderConfig($providerName);

            // Validate provider configuration
            if (!$provider->validateConfiguration($config)) {
                throw new SsoException("Invalid configuration for provider '{$providerName}'");
            }

            // Handle callback
            $session = $provider->handleCallback($request, $config);

            // Record successful authentication
            $this->recordProviderSuccess($providerName);

            $this->auditService->logSsoManagerEvent([
                'event' => 'callback_handled',
                'provider' => $providerName,
                'session_id' => $session->session_id,
                'external_id' => $session->external_id,
            ]);

            return $session;

        } catch (SsoException $e) {
            $this->recordProviderFailure($providerName, 'callback_failed', $e->getMessage());
            throw $e;
        } catch (\Exception $e) {
            $this->recordProviderFailure($providerName, 'callback_error', $e->getMessage());
            throw new SsoException(
                "SSO callback handling failed for provider '{$providerName}': " . $e->getMessage(),
                previous: $e
            );
        }
    }

    /**
     * Handle SSO logout with provider support
     *
     * @param Request $request Logout request
     * @param string $providerName Provider name
     * @param string|null $sessionId Session identifier
     * @return bool True if logout successful
     */
    public function handleLogout(Request $request, string $providerName, ?string $sessionId = null): bool
    {
        try {
            $provider = $this->getProvider($providerName);
            $config = $this->getProviderConfig($providerName);

            $success = $provider->handleLogout($request, $config);

            $this->auditService->logSsoManagerEvent([
                'event' => 'logout_handled',
                'provider' => $providerName,
                'session_id' => $sessionId,
                'success' => $success,
            ]);

            return $success;

        } catch (\Exception $e) {
            Log::error('SSO logout handling failed', [
                'provider' => $providerName,
                'session_id' => $sessionId,
                'error' => $e->getMessage(),
            ]);

            $this->auditService->logSsoManagerEvent([
                'event' => 'logout_failed',
                'provider' => $providerName,
                'session_id' => $sessionId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Generate logout URL for provider
     *
     * @param string $providerName Provider name
     * @param string|null $sessionId Session identifier
     * @return string|null Logout URL or null if not supported
     */
    public function generateLogoutUrl(string $providerName, ?string $sessionId = null): ?string
    {
        try {
            $provider = $this->getProvider($providerName);
            $config = $this->getProviderConfig($providerName);

            return $provider->generateLogoutUrl($config, $sessionId);

        } catch (\Exception $e) {
            Log::error('Failed to generate logout URL', [
                'provider' => $providerName,
                'session_id' => $sessionId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Get provider metadata
     *
     * @param string $providerName Provider name
     * @return array<string, mixed> Provider metadata
     * @throws SsoException If provider not found or metadata retrieval fails
     */
    public function getProviderMetadata(string $providerName): array
    {
        $provider = $this->getProvider($providerName);
        $config = $this->getProviderConfig($providerName);

        try {
            $metadata = $provider->getMetadata($config);

            // Add manager-specific metadata
            $metadata['_manager'] = [
                'provider_name' => $providerName,
                'priority' => $this->providerPriorities[$providerName] ?? 100,
                'health_status' => $this->getProviderHealthStatus($providerName),
                'features' => $this->getProviderFeatures($provider),
                'circuit_breaker' => $this->circuitBreakers[$providerName] ?? null,
            ];

            return $metadata;

        } catch (\Exception $e) {
            throw new SsoException(
                "Failed to get metadata for provider '{$providerName}': " . $e->getMessage(),
                previous: $e
            );
        }
    }

    /**
     * Get all registered providers with their status
     *
     * @return array<string, array> Providers with status information
     */
    public function getAllProviders(): array
    {
        $providers = [];

        foreach ($this->providers as $name => $provider) {
            $providers[$name] = [
                'name' => $name,
                'class' => get_class($provider),
                'priority' => $this->providerPriorities[$name] ?? 100,
                'health_status' => $this->getProviderHealthStatus($name),
                'features' => $this->getProviderFeatures($provider),
                'circuit_breaker' => $this->circuitBreakers[$name] ?? null,
            ];
        }

        return $providers;
    }

    /**
     * Perform health check on all providers
     *
     * @return array<string, array> Health check results
     */
    public function performHealthCheck(): array
    {
        $results = [];

        foreach ($this->providers as $name => $provider) {
            $results[$name] = $this->performProviderHealthCheck($name);
        }

        $this->auditService->logSsoManagerEvent([
            'event' => 'health_check_completed',
            'results' => $results,
            'healthy_count' => count(array_filter($results, fn($r) => $r['healthy'])),
            'total_count' => count($results),
        ]);

        return $results;
    }

    /**
     * Update provider configuration
     *
     * @param string $name Provider name
     * @param array<string, mixed> $config New configuration
     * @throws SsoException If provider not found or configuration invalid
     */
    public function updateProviderConfig(string $name, array $config): void
    {
        $provider = $this->getProvider($name);

        // Validate new configuration
        if (!$provider->validateConfiguration($config)) {
            throw new SsoConfigurationException("Invalid configuration for provider '{$name}'");
        }

        $this->providerConfigs[$name] = $config;

        // Reset circuit breaker on configuration update
        unset($this->circuitBreakers[$name]);

        Log::info('SSO provider configuration updated', [
            'provider' => $name,
        ]);

        $this->auditService->logSsoManagerEvent([
            'event' => 'provider_config_updated',
            'provider' => $name,
        ]);
    }

    /**
     * Initiate authentication with specific provider
     *
     * @param string $providerName Provider name
     * @param array<string, mixed> $options Authentication options
     * @return array<string, mixed> Authentication initiation data
     */
    private function initiateWithProvider(string $providerName, array $options): array
    {
        // Check circuit breaker
        if ($this->isCircuitBreakerOpen($providerName)) {
            throw new SsoException("Provider '{$providerName}' circuit breaker is open");
        }

        $provider = $this->getProvider($providerName);
        $config = $this->getProviderConfig($providerName);

        // Validate configuration
        if (!$provider->validateConfiguration($config)) {
            throw new SsoException("Invalid configuration for provider '{$providerName}'");
        }

        // Perform health check if needed
        $healthStatus = $this->getProviderHealthStatus($providerName);
        if ($healthStatus !== 'healthy') {
            throw new SsoException("Provider '{$providerName}' is not healthy: {$healthStatus}");
        }

        try {
            $result = $provider->initiate($config, $options);

            // Record successful initiation
            $this->recordProviderSuccess($providerName);

            $this->auditService->logSsoManagerEvent([
                'event' => 'initiation_successful',
                'provider' => $providerName,
                'options' => array_keys($options),
            ]);

            return array_merge($result, [
                '_provider' => $providerName,
                '_manager' => true,
            ]);

        } catch (\Exception $e) {
            $this->recordProviderFailure($providerName, 'initiation_failed', $e->getMessage());
            throw $e;
        }
    }

    /**
     * Detect SSO provider from request
     *
     * @param Request $request Request object
     * @return string|null Provider name or null if not detected
     */
    private function detectProviderFromRequest(Request $request): ?string
    {
        // Check for explicit provider parameter
        $provider = $request->input('provider') ?? $request->query('provider');
        if ($provider && isset($this->providers[$provider])) {
            return $provider;
        }

        // Check for SAML response
        if ($request->has('SAMLResponse') || $request->has('SAMLRequest')) {
            return 'saml2';
        }

        // Check for OAuth2 callback
        if ($request->has('code') && $request->has('state')) {
            return 'oidc';
        }

        // Check for Active Directory specific parameters
        if ($request->has('username') && $request->has('password')) {
            return 'active_directory';
        }

        // Check route patterns
        $routeName = $request->route()?->getName() ?? '';
        if (str_contains($routeName, 'saml')) {
            return 'saml2';
        }
        if (str_contains($routeName, 'oidc') || str_contains($routeName, 'oauth')) {
            return 'oidc';
        }
        if (str_contains($routeName, 'ad') || str_contains($routeName, 'ldap')) {
            return 'active_directory';
        }

        return null;
    }

    /**
     * Get healthy providers ordered by priority
     *
     * @return array<string, int> Provider names with their priorities
     */
    private function getHealthyProviders(): array
    {
        $healthyProviders = [];

        foreach ($this->providerPriorities as $name => $priority) {
            if ($this->getProviderHealthStatus($name) === 'healthy' &&
                !$this->isCircuitBreakerOpen($name)) {
                $healthyProviders[$name] = $priority;
            }
        }

        asort($healthyProviders);
        return $healthyProviders;
    }

    /**
     * Get provider health status
     *
     * @param string $providerName Provider name
     * @return string Health status (healthy|degraded|unhealthy)
     */
    private function getProviderHealthStatus(string $providerName): string
    {
        $cacheKey = "sso_health_{$providerName}";
        $status = Cache::get($cacheKey);

        if ($status !== null) {
            return $status;
        }

        // Perform health check
        $healthCheck = $this->performProviderHealthCheck($providerName);
        $status = $healthCheck['healthy'] ? 'healthy' : 'unhealthy';

        // Cache result
        Cache::put($cacheKey, $status, self::HEALTH_CHECK_CACHE_TTL);

        return $status;
    }

    /**
     * Perform health check on specific provider
     *
     * @param string $providerName Provider name
     * @return array<string, mixed> Health check result
     */
    private function performProviderHealthCheck(string $providerName): array
    {
        $start = microtime(true);
        $result = [
            'provider' => $providerName,
            'healthy' => false,
            'response_time' => 0,
            'checks' => [],
            'error' => null,
        ];

        try {
            $provider = $this->getProvider($providerName);
            $config = $this->getProviderConfig($providerName);

            // Configuration validation
            $result['checks']['configuration'] = $provider->validateConfiguration($config);

            // Provider-specific health checks
            if ($provider instanceof SamlServiceProvider) {
                $result['checks']['metadata'] = $this->checkSamlHealth($provider, $config);
            } elseif ($provider instanceof OidcProvider) {
                $result['checks']['discovery'] = $this->checkOidcHealth($provider, $config);
            } elseif ($provider instanceof ActiveDirectoryProvider) {
                $result['checks']['ldap_connection'] = $this->checkAdHealth($provider, $config);
            }

            $result['healthy'] = !in_array(false, $result['checks'], true);

        } catch (\Exception $e) {
            $result['error'] = $e->getMessage();
            $result['healthy'] = false;
        } finally {
            $result['response_time'] = round((microtime(true) - $start) * 1000, 2); // ms
        }

        return $result;
    }

    /**
     * Check SAML provider health
     */
    private function checkSamlHealth(SamlServiceProvider $provider, array $config): bool
    {
        try {
            // Try to generate metadata
            $metadata = $provider->getMetadata($config);
            return !empty($metadata['metadata_xml']);
        } catch (\Exception $e) {
            Log::warning('SAML health check failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Check OIDC provider health
     */
    private function checkOidcHealth(OidcProvider $provider, array $config): bool
    {
        try {
            // Try to fetch discovery document
            $metadata = $provider->getMetadata($config);
            return isset($metadata['authorization_endpoint']) && isset($metadata['token_endpoint']);
        } catch (\Exception $e) {
            Log::warning('OIDC health check failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Check Active Directory provider health
     */
    private function checkAdHealth(ActiveDirectoryProvider $provider, array $config): bool
    {
        try {
            // Basic configuration check - actual LDAP connection would be too expensive
            return $provider->validateConfiguration($config);
        } catch (\Exception $e) {
            Log::warning('AD health check failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Record provider success
     *
     * @param string $providerName Provider name
     */
    private function recordProviderSuccess(string $providerName): void
    {
        // Reset circuit breaker on success
        if (isset($this->circuitBreakers[$providerName])) {
            unset($this->circuitBreakers[$providerName]);
            Log::info('Circuit breaker reset for provider', ['provider' => $providerName]);
        }

        // Update health status cache
        $cacheKey = "sso_health_{$providerName}";
        Cache::put($cacheKey, 'healthy', self::HEALTH_CHECK_CACHE_TTL);
    }

    /**
     * Record provider failure
     *
     * @param string $providerName Provider name
     * @param string $failureType Type of failure
     * @param string $message Error message
     */
    private function recordProviderFailure(string $providerName, string $failureType, string $message): void
    {
        // Initialize circuit breaker if not exists
        if (!isset($this->circuitBreakers[$providerName])) {
            $this->circuitBreakers[$providerName] = [
                'failure_count' => 0,
                'last_failure_time' => 0,
                'state' => 'closed',
            ];
        }

        $breaker = &$this->circuitBreakers[$providerName];
        $breaker['failure_count']++;
        $breaker['last_failure_time'] = time();

        // Open circuit breaker if threshold reached
        if ($breaker['failure_count'] >= self::CIRCUIT_BREAKER_THRESHOLD) {
            $breaker['state'] = 'open';
            Log::warning('Circuit breaker opened for provider', [
                'provider' => $providerName,
                'failure_count' => $breaker['failure_count'],
            ]);
        }

        // Update health status cache
        $cacheKey = "sso_health_{$providerName}";
        Cache::put($cacheKey, 'unhealthy', self::HEALTH_CHECK_CACHE_TTL);

        $this->auditService->logSsoManagerEvent([
            'event' => 'provider_failure',
            'provider' => $providerName,
            'failure_type' => $failureType,
            'message' => $message,
            'failure_count' => $breaker['failure_count'],
            'circuit_breaker_state' => $breaker['state'],
        ]);
    }

    /**
     * Check if circuit breaker is open for provider
     *
     * @param string $providerName Provider name
     * @return bool True if circuit breaker is open
     */
    private function isCircuitBreakerOpen(string $providerName): bool
    {
        if (!isset($this->circuitBreakers[$providerName])) {
            return false;
        }

        $breaker = $this->circuitBreakers[$providerName];

        if ($breaker['state'] !== 'open') {
            return false;
        }

        // Check if timeout has passed (half-open state)
        if (time() - $breaker['last_failure_time'] > self::CIRCUIT_BREAKER_TIMEOUT) {
            $this->circuitBreakers[$providerName]['state'] = 'half-open';
            Log::info('Circuit breaker moved to half-open state', ['provider' => $providerName]);
            return false;
        }

        return true;
    }

    /**
     * Get provider features
     *
     * @param SsoProvider $provider Provider instance
     * @return array<string> Supported features
     */
    private function getProviderFeatures(SsoProvider $provider): array
    {
        $features = [];
        $possibleFeatures = [
            'slo', 'metadata', 'encryption', 'signing', 'token_refresh',
            'userinfo', 'introspection', 'pkce', 'ldap', 'ldaps',
            'groups', 'sync', 'kerberos', 'failover'
        ];

        foreach ($possibleFeatures as $feature) {
            if ($provider->supportsFeature($feature)) {
                $features[] = $feature;
            }
        }

        return $features;
    }

    /**
     * Register default SSO providers
     */
    private function registerDefaultProviders(): void
    {
        // Providers will be registered by the service provider based on configuration
    }
}