<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers;

use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use WebMonks\Laravel2FA\Contracts\SmsProvider;
use WebMonks\Laravel2FA\Contracts\WhatsAppProvider;
use WebMonks\Laravel2FA\Contracts\VoiceProvider;
use WebMonks\Laravel2FA\Contracts\PushProvider;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticationProvider;
use WebMonks\Laravel2FA\Managers\SmsProviderManager;
use WebMonks\Laravel2FA\Managers\WhatsAppProviderManager;
use WebMonks\Laravel2FA\Managers\VoiceProviderManager;
use WebMonks\Laravel2FA\Managers\PushProviderManager;

/**
 * Deferred service provider for performance optimization.
 * Only loads services when they are actually requested.
 */
class PerformanceDeferredServiceProvider extends ServiceProvider implements DeferrableProvider
{
    /**
     * All of the container singletons that should be registered.
     */
    protected array $singletons = [
        SmsProviderManager::class => SmsProviderManager::class,
        WhatsAppProviderManager::class => WhatsAppProviderManager::class,
        VoiceProviderManager::class => VoiceProviderManager::class,
        PushProviderManager::class => PushProviderManager::class,
    ];

    /**
     * Register services only when requested.
     */
    public function register(): void
    {
        // Configuration caching
        $this->registerConfigurationCache();

        // Provider managers with lazy initialization
        $this->registerProviderManagers();

        // Individual providers for backward compatibility
        $this->registerIndividualProviders();

        // Main service with lazy dependencies
        $this->registerTwoFactorService();
    }

    /**
     * Register configuration caching for performance.
     */
    protected function registerConfigurationCache(): void
    {
        $this->app->singleton('two-factor.config', function ($app) {
            $config = $app->make('config')->get('two-factor', []);

            // Cache configuration in memory for the request
            return once(function () use ($config) {
                return $config;
            });
        });
    }

    /**
     * Register provider managers with performance optimizations.
     */
    protected function registerProviderManagers(): void
    {
        $this->app->singleton(SmsProviderManager::class, function ($app) {
            $config = $app->make('two-factor.config')['sms'] ?? [];
            $cache = $app->make('cache.store');
            return new SmsProviderManager($app, $config, $cache);
        });

        $this->app->singleton(WhatsAppProviderManager::class, function ($app) {
            $config = $app->make('two-factor.config')['whatsapp'] ?? [];
            $cache = $app->make('cache.store');
            return new WhatsAppProviderManager($app, $config, $cache);
        });

        $this->app->singleton(VoiceProviderManager::class, function ($app) {
            $config = $app->make('two-factor.config')['voice'] ?? [];
            $cache = $app->make('cache.store');
            return new VoiceProviderManager($app, $config, $cache);
        });

        $this->app->singleton(PushProviderManager::class, function ($app) {
            $config = $app->make('two-factor.config')['push'] ?? [];
            $cache = $app->make('cache.store');
            return new PushProviderManager($app, $config, $cache);
        });
    }

    /**
     * Register individual providers with lazy loading.
     */
    protected function registerIndividualProviders(): void
    {
        // SMS Provider - only load if SMS is enabled
        $this->app->singleton(SmsProvider::class, function ($app) {
            $config = $app->make('two-factor.config')['sms'] ?? [];

            if (!($config['enabled'] ?? false)) {
                return $this->createNullSmsProvider();
            }

            return $app->make(SmsProviderManager::class)->driver();
        });

        // WhatsApp Provider - only load if WhatsApp is enabled
        $this->app->singleton(WhatsAppProvider::class, function ($app) {
            $config = $app->make('two-factor.config')['whatsapp'] ?? [];

            if (!($config['enabled'] ?? false)) {
                return $this->createNullWhatsAppProvider();
            }

            return $app->make(WhatsAppProviderManager::class)->driver();
        });

        // Voice Provider - only load if Voice is enabled
        $this->app->singleton(VoiceProvider::class, function ($app) {
            $config = $app->make('two-factor.config')['voice'] ?? [];

            if (!($config['enabled'] ?? false)) {
                return $this->createNullVoiceProvider();
            }

            return $app->make(VoiceProviderManager::class)->driver();
        });

        // Push Provider - only load if Push is enabled
        $this->app->singleton(PushProvider::class, function ($app) {
            $config = $app->make('two-factor.config')['push'] ?? [];

            if (!($config['enabled'] ?? false)) {
                return $this->createNullPushProvider();
            }

            return $app->make(PushProviderManager::class)->driver();
        });
    }

    /**
     * Register the main two-factor service with optimized dependencies.
     */
    protected function registerTwoFactorService(): void
    {
        $this->app->singleton(TwoFactorAuthenticationProvider::class, function ($app) {
            $config = $app->make('two-factor.config');
            $enabledMethods = $config['enabled_methods'] ?? [];
            $providers = [];

            // Only instantiate enabled providers
            if ($enabledMethods['sms'] ?? false) {
                $providers['sms'] = $app->make(SmsProvider::class);
            }

            if ($enabledMethods['whatsapp'] ?? false) {
                $providers['whatsapp'] = $app->make(WhatsAppProvider::class);
            }

            if ($enabledMethods['voice'] ?? false) {
                $providers['voice'] = $app->make(VoiceProvider::class);
            }

            if ($enabledMethods['push'] ?? false) {
                $providers['push'] = $app->make(PushProvider::class);
            }

            return new \WebMonks\Laravel2FA\Services\TwoFactorAuthenticationService(
                $app->make('auth'),
                $config,
                $providers['sms'] ?? null,
                $providers
            );
        });

        $this->app->alias(TwoFactorAuthenticationProvider::class, 'two-factor');
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [
            // Configuration cache
            'two-factor.config',

            // Provider managers
            SmsProviderManager::class,
            WhatsAppProviderManager::class,
            VoiceProviderManager::class,
            PushProviderManager::class,

            // Individual providers
            SmsProvider::class,
            WhatsAppProvider::class,
            VoiceProvider::class,
            PushProvider::class,

            // Main service
            TwoFactorAuthenticationProvider::class,
            'two-factor',
        ];
    }

    // Null provider implementations for disabled services
    protected function createNullSmsProvider(): SmsProvider
    {
        return new class implements SmsProvider {
            public function send(string $to, string $message, array $options = []): bool { return false; }
            public function isValidPhoneNumber(string $phoneNumber): bool { return false; }
            public function formatPhoneNumber(string $phoneNumber, ?string $defaultCountryCode = null): string { return $phoneNumber; }
            public function isConfigured(): bool { return false; }
            public function getName(): string { return 'null'; }
            public function getMaxMessageLength(): int { return 160; }
            public function getRequiredConfig(): array { return []; }
        };
    }

    protected function createNullWhatsAppProvider(): WhatsAppProvider
    {
        return new class implements WhatsAppProvider {
            public function send(string $to, string $message, array $options = []): bool { return false; }
            public function isValidPhoneNumber(string $phoneNumber): bool { return false; }
            public function formatPhoneNumber(string $phoneNumber, ?string $defaultCountryCode = null): string { return $phoneNumber; }
            public function isConfigured(): bool { return false; }
            public function getName(): string { return 'null'; }
            public function getMaxMessageLength(): int { return 1000; }
            public function getRequiredConfig(): array { return []; }
        };
    }

    protected function createNullVoiceProvider(): VoiceProvider
    {
        return new class implements VoiceProvider {
            public function send(string $to, string $message, array $options = []): bool { return false; }
            public function isValidPhoneNumber(string $phoneNumber): bool { return false; }
            public function formatPhoneNumber(string $phoneNumber, ?string $defaultCountryCode = null): string { return $phoneNumber; }
            public function isConfigured(): bool { return false; }
            public function getName(): string { return 'null'; }
            public function getMaxMessageLength(): int { return 500; }
            public function getRequiredConfig(): array { return []; }
        };
    }

    protected function createNullPushProvider(): PushProvider
    {
        return new class implements PushProvider {
            public function send(string $deviceToken, string $title, string $body, array $data = [], array $options = []): bool { return false; }
            public function sendMultiple(array $deviceTokens, string $title, string $body, array $data = [], array $options = []): array {
                return array_fill_keys($deviceTokens, ['success' => false, 'error' => 'Push notifications disabled']);
            }
            public function sendToTopic(string $topic, string $title, string $body, array $data = [], array $options = []): bool { return false; }
            public function isValidDeviceToken(string $deviceToken): bool { return false; }
            public function isConfigured(): bool { return false; }
            public function getName(): string { return 'null'; }
            public function getMaxPayloadSize(): int { return 0; }
            public function getSupportedPlatforms(): array { return []; }
            public function verifyCredentials(): bool { return false; }
            public function getDeliveryStatus(string $notificationId): ?array { return null; }
            public function subscribeToTopic(string $deviceToken, string $topic): bool { return false; }
            public function unsubscribeFromTopic(string $deviceToken, string $topic): bool { return false; }
            public function getRequiredConfig(): array { return []; }
        };
    }
}