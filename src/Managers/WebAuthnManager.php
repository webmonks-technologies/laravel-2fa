<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Managers;

use Illuminate\Support\Manager;
use Illuminate\Contracts\Foundation\Application;
use WebMonks\Laravel2FA\Services\WebAuthnService;
use WebMonks\Laravel2FA\Contracts\WebAuthnProvider;

/**
 * WebAuthn Manager
 *
 * Manages WebAuthn provider instances and configurations for different guards.
 */
class WebAuthnManager extends Manager
{
    /**
     * The application instance.
     *
     * @var Application
     */
    protected $app;

    /**
     * The WebAuthn configuration.
     *
     * @var array
     */
    protected array $config;

    /**
     * Create a new WebAuthn manager instance.
     *
     * @param Application $app
     * @param array $config
     */
    public function __construct(Application $app, array $config = [])
    {
        parent::__construct($app);
        $this->app = $app;
        $this->config = $config;
    }

    /**
     * Get the default driver name.
     *
     * @return string
     */
    public function getDefaultDriver(): string
    {
        return 'webauthn';
    }

    /**
     * Create the default WebAuthn driver.
     *
     * @return WebAuthnProvider
     */
    public function createWebauthnDriver(): WebAuthnProvider
    {
        return new WebAuthnService($this->config);
    }

    /**
     * Create a WebAuthn driver for a specific guard.
     *
     * @param string $guard
     * @return WebAuthnProvider
     */
    public function createGuardDriver(string $guard): WebAuthnProvider
    {
        $guardConfig = config("two-factor.guards.{$guard}", []);
        $webauthnConfig = array_merge($this->config, $guardConfig['webauthn'] ?? []);

        return new WebAuthnService($webauthnConfig);
    }

    /**
     * Get a WebAuthn provider for a specific guard.
     *
     * @param string|null $guard
     * @return WebAuthnProvider
     */
    public function guard(?string $guard = null): WebAuthnProvider
    {
        if ($guard === null) {
            return $this->driver();
        }

        // Check if we have a cached instance for this guard
        $driverName = "guard_{$guard}";

        if (!isset($this->drivers[$driverName])) {
            $this->drivers[$driverName] = $this->createGuardDriver($guard);
        }

        return $this->drivers[$driverName];
    }

    /**
     * Get all available WebAuthn providers.
     *
     * @return array<string, WebAuthnProvider>
     */
    public function getAllProviders(): array
    {
        $providers = [];
        $guards = config('two-factor.guards', []);

        // Add default provider
        $providers['default'] = $this->driver();

        // Add guard-specific providers
        foreach ($guards as $guardName => $guardConfig) {
            if ($guardConfig['enabled'] ?? false) {
                $providers[$guardName] = $this->guard($guardName);
            }
        }

        return $providers;
    }

    /**
     * Check if WebAuthn is enabled for a specific guard.
     *
     * @param string $guard
     * @return bool
     */
    public function isEnabledForGuard(string $guard): bool
    {
        $guardConfig = config("two-factor.guards.{$guard}", []);
        $enabledMethods = config('two-factor.enabled_methods', []);

        return ($guardConfig['enabled'] ?? false) &&
               ($enabledMethods['webauthn'] ?? false) &&
               ($this->config['enabled'] ?? false);
    }

    /**
     * Get WebAuthn configuration for a specific guard.
     *
     * @param string $guard
     * @return array
     */
    public function getGuardConfig(string $guard): array
    {
        $guardConfig = config("two-factor.guards.{$guard}", []);
        return array_merge($this->config, $guardConfig['webauthn'] ?? []);
    }

    /**
     * Validate all WebAuthn configurations.
     *
     * @return array Array of validation results per guard
     */
    public function validateAllConfigurations(): array
    {
        $results = [];
        $guards = config('two-factor.guards', []);

        // Validate default configuration
        try {
            $this->driver()->validateConfiguration();
            $results['default'] = ['valid' => true, 'errors' => []];
        } catch (\Exception $e) {
            $results['default'] = ['valid' => false, 'errors' => [$e->getMessage()]];
        }

        // Validate guard-specific configurations
        foreach ($guards as $guardName => $guardConfig) {
            if ($guardConfig['enabled'] ?? false) {
                try {
                    $this->guard($guardName)->validateConfiguration();
                    $results[$guardName] = ['valid' => true, 'errors' => []];
                } catch (\Exception $e) {
                    $results[$guardName] = ['valid' => false, 'errors' => [$e->getMessage()]];
                }
            }
        }

        return $results;
    }

    /**
     * Get browser support information for all providers.
     *
     * @param string|null $userAgent
     * @return array
     */
    public function getBrowserSupportInfo(?string $userAgent = null): array
    {
        $providers = $this->getAllProviders();
        $supportInfo = [];

        foreach ($providers as $name => $provider) {
            $supportInfo[$name] = [
                'supported' => $provider->isSupportedBrowser($userAgent),
                'minimum_versions' => $provider->getMinimumBrowserVersions(),
            ];
        }

        return $supportInfo;
    }

    /**
     * Cleanup expired challenges for all providers.
     *
     * @return array Number of cleaned up challenges per provider
     */
    public function cleanupAllExpiredChallenges(): array
    {
        $providers = $this->getAllProviders();
        $results = [];

        foreach ($providers as $name => $provider) {
            $results[$name] = $provider->cleanupExpiredChallenges();
        }

        return $results;
    }

    /**
     * Get statistics for all WebAuthn providers.
     *
     * @return array
     */
    public function getStatistics(): array
    {
        $stats = [];
        $guards = config('two-factor.guards', []);

        foreach ($guards as $guardName => $guardConfig) {
            if (!$this->isEnabledForGuard($guardName)) {
                continue;
            }

            $modelClass = $guardConfig['model'] ?? null;
            if (!$modelClass || !class_exists($modelClass)) {
                continue;
            }

            // Get credential statistics
            $credentialStats = [
                'total_credentials' => \WebMonks\Laravel2FA\Models\WebAuthnCredential::where('guard_name', $guardName)->count(),
                'active_credentials' => \WebMonks\Laravel2FA\Models\WebAuthnCredential::where('guard_name', $guardName)->active()->count(),
                'users_with_webauthn' => \WebMonks\Laravel2FA\Models\WebAuthnCredential::where('guard_name', $guardName)
                    ->active()
                    ->distinct('authenticatable_id')
                    ->count(),
                'recent_usage' => \WebMonks\Laravel2FA\Models\WebAuthnCredential::where('guard_name', $guardName)
                    ->where('last_used_at', '>=', now()->subDays(30))
                    ->count(),
            ];

            // Get device type distribution
            $deviceTypes = \WebMonks\Laravel2FA\Models\WebAuthnCredential::where('guard_name', $guardName)
                ->active()
                ->selectRaw('device_type, COUNT(*) as count')
                ->groupBy('device_type')
                ->pluck('count', 'device_type')
                ->toArray();

            // Get challenge statistics
            $challengeStats = [
                'active_challenges' => \WebMonks\Laravel2FA\Models\WebAuthnChallenge::forGuard($guardName)->valid()->count(),
                'expired_challenges' => \WebMonks\Laravel2FA\Models\WebAuthnChallenge::forGuard($guardName)->expired()->count(),
            ];

            $stats[$guardName] = [
                'enabled' => true,
                'credentials' => $credentialStats,
                'device_types' => $deviceTypes,
                'challenges' => $challengeStats,
            ];
        }

        return $stats;
    }

    /**
     * Get health status for all WebAuthn providers.
     *
     * @return array
     */
    public function getHealthStatus(): array
    {
        $health = [];
        $providers = $this->getAllProviders();

        foreach ($providers as $name => $provider) {
            $isConfigured = $provider->isConfigured();
            $health[$name] = [
                'configured' => $isConfigured,
                'name' => $provider->getName(),
                'relying_party_id' => $isConfigured ? $provider->getRelyingPartyId() : null,
                'relying_party_name' => $isConfigured ? $provider->getRelyingPartyName() : null,
                'required_config' => $provider->getRequiredConfig(),
            ];
        }

        return $health;
    }

    /**
     * Create configuration for client-side JavaScript.
     *
     * @param string|null $guard
     * @return array
     */
    public function getClientConfig(?string $guard = null): array
    {
        $provider = $this->guard($guard);
        $config = $guard ? $this->getGuardConfig($guard) : $this->config;

        return [
            'enabled' => $config['enabled'] ?? false,
            'rpId' => $provider->getRelyingPartyId(),
            'rpName' => $provider->getRelyingPartyName(),
            'timeout' => $config['timeout'] ?? 60000,
            'userVerification' => $config['user_verification'] ?? 'preferred',
            'authenticatorAttachment' => $config['authenticator_attachment'] ?? null,
            'attestation' => $config['attestation'] ?? 'none',
            'residentKey' => $config['features']['resident_key'] ?? 'preferred',
            'conditionalUI' => $config['ui']['enable_conditional_ui'] ?? true,
            'registrationTimeout' => $config['ui']['registration_timeout'] ?? 300000,
            'authenticationTimeout' => $config['ui']['authentication_timeout'] ?? 120000,
            'showFallbackAfterTimeout' => $config['ui']['show_fallback_after_timeout'] ?? true,
            'fallbackMethods' => $config['browser_support']['fallback_methods'] ?? ['totp', 'email'],
            'minBrowserVersions' => $provider->getMinimumBrowserVersions(),
            'enablePolyfill' => $config['browser_support']['enable_polyfill'] ?? false,
        ];
    }

    /**
     * Create a test provider for unit testing.
     *
     * @param array $config
     * @return WebAuthnProvider
     */
    public function createTestProvider(array $config = []): WebAuthnProvider
    {
        $testConfig = array_merge([
            'enabled' => true,
            'testing' => [
                'enabled' => true,
                'mock_authenticator' => true,
                'bypass_origin_check' => true,
            ],
            'security' => [
                'enforce_origin_validation' => false,
                'enforce_https' => false,
            ],
        ], $config);

        return new WebAuthnService($testConfig);
    }
}