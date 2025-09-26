<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA;

use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\ServiceProvider;
use WebMonks\Laravel2FA\Commands\InstallCommand;
use WebMonks\Laravel2FA\Commands\TwoFactorDisableCommand;
use WebMonks\Laravel2FA\Commands\TwoFactorEnableCommand;
use WebMonks\Laravel2FA\Commands\TwoFactorStatusCommand;
use WebMonks\Laravel2FA\Commands\AnalyticsAggregateCommand;
use WebMonks\Laravel2FA\Contracts\SmsProvider;
use WebMonks\Laravel2FA\Contracts\WhatsAppProvider;
use WebMonks\Laravel2FA\Contracts\VoiceProvider;
use WebMonks\Laravel2FA\Contracts\PushProvider;
use WebMonks\Laravel2FA\Contracts\WebAuthnProvider;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticationProvider;
use WebMonks\Laravel2FA\Http\Middleware\RequiresTwoFactorAuthentication;
use WebMonks\Laravel2FA\Providers\Sms\TwilioSmsProvider;
use WebMonks\Laravel2FA\Providers\Sms\VonageSmsProvider;
use WebMonks\Laravel2FA\Providers\Sms\AwsSnsSmsProvider;
use WebMonks\Laravel2FA\Providers\WhatsApp\TwilioWhatsAppProvider;
use WebMonks\Laravel2FA\Providers\WhatsApp\WhatsAppBusinessProvider;
use WebMonks\Laravel2FA\Providers\Voice\TwilioVoiceProvider;
use WebMonks\Laravel2FA\Providers\Push\FCMPushProvider;
use WebMonks\Laravel2FA\Providers\Push\APNSPushProvider;
use WebMonks\Laravel2FA\Managers\SmsProviderManager;
use WebMonks\Laravel2FA\Managers\WhatsAppProviderManager;
use WebMonks\Laravel2FA\Managers\VoiceProviderManager;
use WebMonks\Laravel2FA\Managers\PushProviderManager;
use WebMonks\Laravel2FA\Managers\WebAuthnManager;
use WebMonks\Laravel2FA\Channels\SmsChannel;
use WebMonks\Laravel2FA\Channels\WhatsAppChannel;
use WebMonks\Laravel2FA\Channels\VoiceChannel;
use WebMonks\Laravel2FA\Channels\PushChannel;
use WebMonks\Laravel2FA\Services\TwoFactorAuthenticationService;
use WebMonks\Laravel2FA\Services\AnalyticsService;
use WebMonks\Laravel2FA\MultiTenant\MultiTenantServiceProvider;
use Illuminate\Support\Facades\Route;

class Laravel2FAServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../config/two-factor.php',
            'two-factor'
        );

        $this->mergeConfigFrom(
            __DIR__.'/../config/analytics.php',
            'analytics'
        );

        // Register provider managers
        $this->registerSmsProviderManager();
        $this->registerWhatsAppProviderManager();
        $this->registerVoiceProviderManager();
        $this->registerPushProviderManager();
        $this->registerWebAuthnManager();

        // Register individual providers for backward compatibility
        $this->registerSmsProvider();
        $this->registerWhatsAppProvider();
        $this->registerVoiceProvider();
        $this->registerPushProvider();
        $this->registerWebAuthnProvider();

        // Register main service
        $this->registerTwoFactorService();

        // Register analytics service
        $this->registerAnalyticsService();

        // Register notification channels
        $this->registerNotificationChannels();

        // Register multi-tenant services if enabled
        $this->registerMultiTenantServices();
    }

    /**
     * Register the SMS provider manager.
     */
    protected function registerSmsProviderManager(): void
    {
        $this->app->singleton(SmsProviderManager::class, function (Application $app) {
            $config = $app->make('config')->get('two-factor.sms', []);
            return new SmsProviderManager($app, $config);
        });
    }

    /**
     * Register the WhatsApp provider manager.
     */
    protected function registerWhatsAppProviderManager(): void
    {
        $this->app->singleton(WhatsAppProviderManager::class, function (Application $app) {
            $config = $app->make('config')->get('two-factor.whatsapp', []);
            return new WhatsAppProviderManager($app, $config);
        });
    }

    /**
     * Register the Voice provider manager.
     */
    protected function registerVoiceProviderManager(): void
    {
        $this->app->singleton(VoiceProviderManager::class, function (Application $app) {
            $config = $app->make('config')->get('two-factor.voice', []);
            return new VoiceProviderManager($app, $config);
        });
    }

    /**
     * Register the Push provider manager.
     */
    protected function registerPushProviderManager(): void
    {
        $this->app->singleton(PushProviderManager::class, function (Application $app) {
            $config = $app->make('config')->get('two-factor.push', []);
            return new PushProviderManager($app, $config);
        });
    }

    /**
     * Register the WebAuthn manager.
     */
    protected function registerWebAuthnManager(): void
    {
        $this->app->singleton(WebAuthnManager::class, function (Application $app) {
            $config = $app->make('config')->get('two-factor.webauthn', []);
            return new WebAuthnManager($app, $config);
        });
    }

    /**
     * Register the SMS provider.
     */
    protected function registerSmsProvider(): void
    {
        $this->app->singleton(SmsProvider::class, function (Application $app) {
            $config = $app->make('config')->get('two-factor.sms', []);

            if (!($config['enabled'] ?? false)) {
                return $this->createNullSmsProvider();
            }

            // Check if dependencies are available
            if (!$this->hasRequiredSmsDrivers()) {
                \Log::warning('No SMS drivers available, falling back to null provider');
                return $this->createNullSmsProvider();
            }

            // Use manager to create provider with fallback support
            $manager = $app->make(SmsProviderManager::class);
            return $manager->driver();
        });
    }

    /**
     * Register the WhatsApp provider.
     */
    protected function registerWhatsAppProvider(): void
    {
        $this->app->singleton(WhatsAppProvider::class, function (Application $app) {
            $config = $app->make('config')->get('two-factor.whatsapp', []);

            if (!($config['enabled'] ?? false)) {
                return $this->createNullWhatsAppProvider();
            }

            if (!$this->hasRequiredWhatsAppDrivers()) {
                \Log::warning('No WhatsApp drivers available, falling back to null provider');
                return $this->createNullWhatsAppProvider();
            }

            $manager = $app->make(WhatsAppProviderManager::class);
            return $manager->driver();
        });
    }

    /**
     * Register the Voice provider.
     */
    protected function registerVoiceProvider(): void
    {
        $this->app->singleton(VoiceProvider::class, function (Application $app) {
            $config = $app->make('config')->get('two-factor.voice', []);

            if (!($config['enabled'] ?? false)) {
                return $this->createNullVoiceProvider();
            }

            if (!$this->hasRequiredVoiceDrivers()) {
                \Log::warning('No Voice drivers available, falling back to null provider');
                return $this->createNullVoiceProvider();
            }

            $manager = $app->make(VoiceProviderManager::class);
            return $manager->driver();
        });
    }

    /**
     * Register the Push provider.
     */
    protected function registerPushProvider(): void
    {
        $this->app->singleton(PushProvider::class, function (Application $app) {
            $config = $app->make('config')->get('two-factor.push', []);

            if (!($config['enabled'] ?? false)) {
                return $this->createNullPushProvider();
            }

            if (!$this->hasRequiredPushDrivers()) {
                \Log::warning('No Push drivers available, falling back to null provider');
                return $this->createNullPushProvider();
            }

            $manager = $app->make(PushProviderManager::class);
            return $manager->driver();
        });
    }

    /**
     * Register notification channels.
     */
    protected function registerNotificationChannels(): void
    {
        $this->app->singleton('two-factor.sms.channel', function (Application $app) {
            $manager = $app->make(SmsProviderManager::class);
            $config = $app->make('config')->get('two-factor.sms', []);
            return new SmsChannel($manager, $config);
        });

        $this->app->singleton('two-factor.whatsapp.channel', function (Application $app) {
            $manager = $app->make(WhatsAppProviderManager::class);
            $config = $app->make('config')->get('two-factor.whatsapp', []);
            return new WhatsAppChannel($manager, $config);
        });

        $this->app->singleton('two-factor.voice.channel', function (Application $app) {
            $manager = $app->make(VoiceProviderManager::class);
            $config = $app->make('config')->get('two-factor.voice', []);
            return new VoiceChannel($manager, $config);
        });

        $this->app->singleton('two-factor.push.channel', function (Application $app) {
            $manager = $app->make(PushProviderManager::class);
            $config = $app->make('config')->get('two-factor.push', []);
            return new PushChannel($manager, $config);
        });
    }

    /**
     * Register the two-factor authentication service.
     */
    protected function registerTwoFactorService(): void
    {
        $this->app->singleton(TwoFactorAuthenticationProvider::class, function (Application $app) {
            $providers = [];

            // Collect all available providers
            $enabledMethods = config('two-factor.enabled_methods', []);

            // SMS Provider
            if (($enabledMethods['sms'] ?? false) && config('two-factor.sms.enabled', false)) {
                try {
                    $providers['sms'] = $app->make(SmsProvider::class);
                } catch (\Throwable $e) {
                    \Log::warning('Failed to initialize SMS provider', [
                        'error' => $e->getMessage(),
                        'driver' => config('two-factor.sms.driver', 'unknown'),
                    ]);
                }
            }

            // WhatsApp Provider
            if (($enabledMethods['whatsapp'] ?? false) && config('two-factor.whatsapp.enabled', false)) {
                try {
                    $providers['whatsapp'] = $app->make(WhatsAppProvider::class);
                } catch (\Throwable $e) {
                    \Log::warning('Failed to initialize WhatsApp provider', [
                        'error' => $e->getMessage(),
                        'driver' => config('two-factor.whatsapp.driver', 'unknown'),
                    ]);
                }
            }

            // Voice Provider
            if (($enabledMethods['voice'] ?? false) && config('two-factor.voice.enabled', false)) {
                try {
                    $providers['voice'] = $app->make(VoiceProvider::class);
                } catch (\Throwable $e) {
                    \Log::warning('Failed to initialize Voice provider', [
                        'error' => $e->getMessage(),
                        'driver' => config('two-factor.voice.driver', 'unknown'),
                    ]);
                }
            }

            // Push Provider
            if (($enabledMethods['push'] ?? false) && config('two-factor.push.enabled', false)) {
                try {
                    $providers['push'] = $app->make(PushProvider::class);
                } catch (\Throwable $e) {
                    \Log::warning('Failed to initialize Push provider', [
                        'error' => $e->getMessage(),
                        'driver' => config('two-factor.push.driver', 'unknown'),
                    ]);
                }
            }

            // WebAuthn Provider
            if (($enabledMethods['webauthn'] ?? false) && config('two-factor.webauthn.enabled', false)) {
                try {
                    $providers['webauthn'] = $app->make(WebAuthnProvider::class);
                } catch (\Throwable $e) {
                    \Log::warning('Failed to initialize WebAuthn provider', [
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return new TwoFactorAuthenticationService(
                $app->make(AuthManager::class),
                $app->make('config')->get('two-factor', []),
                $providers['sms'] ?? null, // Backward compatibility - SMS as primary provider
                $providers
            );
        });

        $this->app->alias(TwoFactorAuthenticationProvider::class, 'two-factor');
    }

    /**
     * Register the analytics service.
     */
    protected function registerAnalyticsService(): void
    {
        $this->app->singleton(AnalyticsService::class, function (Application $app) {
            return new AnalyticsService();
        });

        $this->app->alias(AnalyticsService::class, 'two-factor.analytics');
    }

    /**
     * Check if required SMS drivers are available.
     */
    protected function hasRequiredSmsDrivers(): bool
    {
        return class_exists(TwilioSmsProvider::class) ||
               class_exists(VonageSmsProvider::class) ||
               class_exists(AwsSnsSmsProvider::class);
    }

    /**
     * Check if required WhatsApp drivers are available.
     */
    protected function hasRequiredWhatsAppDrivers(): bool
    {
        return class_exists(TwilioWhatsAppProvider::class) ||
               class_exists(WhatsAppBusinessProvider::class);
    }

    /**
     * Check if required Voice drivers are available.
     */
    protected function hasRequiredVoiceDrivers(): bool
    {
        return class_exists(TwilioVoiceProvider::class);
    }

    /**
     * Check if required Push drivers are available.
     */
    protected function hasRequiredPushDrivers(): bool
    {
        return class_exists(FCMPushProvider::class) ||
               class_exists(APNSPushProvider::class);
    }

    /**
     * Create a null SMS provider for when SMS is disabled.
     */
    protected function createNullSmsProvider(): SmsProvider
    {
        return new class implements SmsProvider {
            public function send(string $to, string $message, array $options = []): bool
            {
                return false;
            }

            public function isValidPhoneNumber(string $phoneNumber): bool
            {
                return false;
            }

            public function formatPhoneNumber(string $phoneNumber, ?string $defaultCountryCode = null): string
            {
                return $phoneNumber;
            }

            public function isConfigured(): bool
            {
                return false;
            }

            public function getName(): string
            {
                return 'null';
            }

            public function getMaxMessageLength(): int
            {
                return 160;
            }

            public function getRequiredConfig(): array
            {
                return [];
            }
        };
    }

    /**
     * Create a null WhatsApp provider for when WhatsApp is disabled.
     */
    protected function createNullWhatsAppProvider(): WhatsAppProvider
    {
        return new class implements WhatsAppProvider {
            public function send(string $to, string $message, array $options = []): bool
            {
                return false;
            }

            public function isValidPhoneNumber(string $phoneNumber): bool
            {
                return false;
            }

            public function formatPhoneNumber(string $phoneNumber, ?string $defaultCountryCode = null): string
            {
                return $phoneNumber;
            }

            public function isConfigured(): bool
            {
                return false;
            }

            public function getName(): string
            {
                return 'null';
            }

            public function getMaxMessageLength(): int
            {
                return 1000;
            }

            public function getRequiredConfig(): array
            {
                return [];
            }
        };
    }

    /**
     * Create a null Voice provider for when Voice is disabled.
     */
    protected function createNullVoiceProvider(): VoiceProvider
    {
        return new class implements VoiceProvider {
            public function send(string $to, string $message, array $options = []): bool
            {
                return false;
            }

            public function isValidPhoneNumber(string $phoneNumber): bool
            {
                return false;
            }

            public function formatPhoneNumber(string $phoneNumber, ?string $defaultCountryCode = null): string
            {
                return $phoneNumber;
            }

            public function isConfigured(): bool
            {
                return false;
            }

            public function getName(): string
            {
                return 'null';
            }

            public function getMaxMessageLength(): int
            {
                return 500;
            }

            public function getRequiredConfig(): array
            {
                return [];
            }
        };
    }

    /**
     * Create a null Push provider for when Push is disabled.
     */
    protected function createNullPushProvider(): PushProvider
    {
        return new class implements PushProvider {
            public function send(string $deviceToken, string $title, string $body, array $data = [], array $options = []): bool
            {
                return false;
            }

            public function sendMultiple(array $deviceTokens, string $title, string $body, array $data = [], array $options = []): array
            {
                return array_fill_keys($deviceTokens, ['success' => false, 'error' => 'Push notifications disabled']);
            }

            public function sendToTopic(string $topic, string $title, string $body, array $data = [], array $options = []): bool
            {
                return false;
            }

            public function isValidDeviceToken(string $deviceToken): bool
            {
                return false;
            }

            public function isConfigured(): bool
            {
                return false;
            }

            public function getName(): string
            {
                return 'null';
            }

            public function getMaxPayloadSize(): int
            {
                return 0;
            }

            public function getSupportedPlatforms(): array
            {
                return [];
            }

            public function verifyCredentials(): bool
            {
                return false;
            }

            public function getDeliveryStatus(string $notificationId): ?array
            {
                return null;
            }

            public function subscribeToTopic(string $deviceToken, string $topic): bool
            {
                return false;
            }

            public function unsubscribeFromTopic(string $deviceToken, string $topic): bool
            {
                return false;
            }

            public function getRequiredConfig(): array
            {
                return [];
            }
        };
    }

    /**
     * Register the WebAuthn provider.
     */
    protected function registerWebAuthnProvider(): void
    {
        $this->app->singleton(WebAuthnProvider::class, function (Application $app) {
            $config = $app->make('config')->get('two-factor.webauthn', []);

            if (!($config['enabled'] ?? false)) {
                return $this->createNullWebAuthnProvider();
            }

            if (!$this->hasRequiredWebAuthnDrivers()) {
                \Log::warning('WebAuthn dependencies not available, falling back to null provider');
                return $this->createNullWebAuthnProvider();
            }

            $manager = $app->make(WebAuthnManager::class);
            return $manager->driver();
        });
    }

    /**
     * Create a null WebAuthn provider for when WebAuthn is disabled.
     */
    protected function createNullWebAuthnProvider(): WebAuthnProvider
    {
        return new class implements WebAuthnProvider {
            public function generateRegistrationOptions($user, array $options = [])
            {
                throw new \WebMonks\Laravel2FA\Exceptions\WebAuthnConfigurationException('WebAuthn is not enabled');
            }

            public function verifyAndStoreCredential($user, $attestationResponse, string $credentialId, array $registrationOptions)
            {
                throw new \WebMonks\Laravel2FA\Exceptions\WebAuthnConfigurationException('WebAuthn is not enabled');
            }

            public function generateAuthenticationOptions($user = null, array $options = [])
            {
                throw new \WebMonks\Laravel2FA\Exceptions\WebAuthnConfigurationException('WebAuthn is not enabled');
            }

            public function verifyAuthentication($user, $assertionResponse, string $credentialId, array $authenticationOptions): bool
            {
                return false;
            }

            public function getUserCredentials($user)
            {
                return collect();
            }

            public function getUserCredential($user, string $credentialId)
            {
                return null;
            }

            public function removeCredential($user, string $credentialId): bool
            {
                return false;
            }

            public function updateCredentialMetadata($user, string $credentialId, array $metadata): bool
            {
                return false;
            }

            public function isSupportedBrowser(?string $userAgent = null): bool
            {
                return false;
            }

            public function getMinimumBrowserVersions(): array
            {
                return [];
            }

            public function validateConfiguration(): bool
            {
                return false;
            }

            public function getRelyingPartyId(): string
            {
                return 'localhost';
            }

            public function getRelyingPartyName(): string
            {
                return 'Disabled';
            }

            public function cleanupExpiredChallenges(): int
            {
                return 0;
            }

            public function isConfigured(): bool
            {
                return false;
            }

            public function getName(): string
            {
                return 'null';
            }

            public function getRequiredConfig(): array
            {
                return [];
            }

            public function validateOrigin(string $origin): bool
            {
                return false;
            }

            public function convertToCredentialModel($credentialSource, $user, array $metadata = [])
            {
                throw new \WebMonks\Laravel2FA\Exceptions\WebAuthnConfigurationException('WebAuthn is not enabled');
            }

            public function formatChallengeForClient(string $challenge, array $options = []): array
            {
                return [];
            }

            public function logEvent(string $event, $user, array $context = []): void
            {
                // No-op
            }
        };
    }

    /**
     * Check if required WebAuthn drivers are available.
     */
    protected function hasRequiredWebAuthnDrivers(): bool
    {
        return class_exists(\Webauthn\PublicKeyCredentialCreationOptions::class) &&
               class_exists(\WebMonks\Laravel2FA\Services\WebAuthnService::class);
    }

    /**
     * Register multi-tenant services if enabled.
     */
    protected function registerMultiTenantServices(): void
    {
        if (config('multi-tenant.enabled', false)) {
            $this->app->register(MultiTenantServiceProvider::class);
        }
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->registerPublishing();
        $this->registerCommands();
        $this->registerMiddleware();
        $this->registerMigrations();
        $this->registerViews();
        $this->registerTranslations();
        $this->registerRoutes();
        $this->registerNotificationChannelsWithLaravel();
    }

    /**
     * Register the package's publishable resources.
     */
    protected function registerPublishing(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/two-factor.php' => config_path('two-factor.php'),
            ], 'two-factor-config');

            $this->publishes([
                __DIR__.'/../config/analytics.php' => config_path('analytics.php'),
            ], 'two-factor-analytics-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'two-factor-migrations');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/two-factor'),
            ], 'two-factor-views');

            $this->publishes([
                __DIR__.'/../resources/lang' => $this->app->langPath('vendor/two-factor'),
            ], 'two-factor-translations');
        }
    }

    /**
     * Register the package's Artisan commands.
     */
    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallCommand::class,
                TwoFactorEnableCommand::class,
                TwoFactorDisableCommand::class,
                TwoFactorStatusCommand::class,
                AnalyticsAggregateCommand::class,
            ]);
        }
    }

    /**
     * Register the package's middleware.
     */
    protected function registerMiddleware(): void
    {
        $router = $this->app['router'];

        $router->aliasMiddleware('2fa', RequiresTwoFactorAuthentication::class);
    }

    /**
     * Register the package's migrations.
     */
    protected function registerMigrations(): void
    {
        if (config('two-factor.load_migrations', true)) {
            $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        }
    }

    /**
     * Register the package's views.
     */
    protected function registerViews(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'two-factor');
    }

    /**
     * Register the package's translations.
     */
    protected function registerTranslations(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'two-factor');
    }

    /**
     * Register the package's routes.
     */
    protected function registerRoutes(): void
    {
        if (config('two-factor.routes.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }

        // Load analytics routes
        if (config('analytics.dashboard.enabled', true)) {
            Route::prefix(config('analytics.dashboard.route_prefix', '2fa/analytics'))
                ->middleware(config('analytics.dashboard.middleware', ['web', 'auth']))
                ->group(__DIR__.'/../routes/analytics.php');
        }
    }

    /**
     * Register notification channels with Laravel's notification system.
     */
    protected function registerNotificationChannelsWithLaravel(): void
    {
        $this->app->make(ChannelManager::class)->extend('sms', function ($app) {
            return $app->make('two-factor.sms.channel');
        });

        $this->app->make(ChannelManager::class)->extend('whatsapp', function ($app) {
            return $app->make('two-factor.whatsapp.channel');
        });

        $this->app->make(ChannelManager::class)->extend('voice', function ($app) {
            return $app->make('two-factor.voice.channel');
        });

        $this->app->make(ChannelManager::class)->extend('push', function ($app) {
            return $app->make('two-factor.push.channel');
        });

        $this->app->make(ChannelManager::class)->extend('two-factor-sms', function ($app) {
            return $app->make('two-factor.sms.channel');
        });

        $this->app->make(ChannelManager::class)->extend('two-factor-whatsapp', function ($app) {
            return $app->make('two-factor.whatsapp.channel');
        });

        $this->app->make(ChannelManager::class)->extend('two-factor-voice', function ($app) {
            return $app->make('two-factor.voice.channel');
        });

        $this->app->make(ChannelManager::class)->extend('two-factor-push', function ($app) {
            return $app->make('two-factor.push.channel');
        });
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [
            // Main service
            TwoFactorAuthenticationProvider::class,
            'two-factor',

            // Provider managers
            SmsProviderManager::class,
            WhatsAppProviderManager::class,
            VoiceProviderManager::class,
            PushProviderManager::class,
            WebAuthnManager::class,

            // Individual providers (for backward compatibility)
            SmsProvider::class,
            WhatsAppProvider::class,
            VoiceProvider::class,
            PushProvider::class,
            WebAuthnProvider::class,

            // Notification channels
            'two-factor.sms.channel',
            'two-factor.whatsapp.channel',
            'two-factor.voice.channel',
            'two-factor.push.channel',
        ];
    }
}