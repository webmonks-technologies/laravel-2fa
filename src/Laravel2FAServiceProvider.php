<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA;

use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use WebMonks\Laravel2FA\Commands\InstallCommand;
use WebMonks\Laravel2FA\Commands\TwoFactorDisableCommand;
use WebMonks\Laravel2FA\Commands\TwoFactorEnableCommand;
use WebMonks\Laravel2FA\Commands\TwoFactorStatusCommand;
use WebMonks\Laravel2FA\Contracts\SmsProvider;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticationProvider;
use WebMonks\Laravel2FA\Http\Middleware\RequiresTwoFactorAuthentication;
use WebMonks\Laravel2FA\Providers\Sms\TwilioSmsProvider;
use WebMonks\Laravel2FA\Services\TwoFactorAuthenticationService;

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

        $this->registerSmsProvider();
        $this->registerTwoFactorService();
    }

    /**
     * Register the SMS provider.
     */
    protected function registerSmsProvider(): void
    {
        $this->app->singleton(SmsProvider::class, function (Application $app) {
            $config = $app->make('config')->get('two-factor.sms', []);
            $driver = $config['driver'] ?? 'twilio';

            if (!($config['enabled'] ?? false)) {
                return $this->createNullSmsProvider();
            }

            return $this->createSmsProvider($driver, $config);
        });
    }

    /**
     * Register the two-factor authentication service.
     */
    protected function registerTwoFactorService(): void
    {
        $this->app->singleton(TwoFactorAuthenticationProvider::class, function (Application $app) {
            $smsProvider = null;

            // Only inject SMS provider if SMS is enabled
            if (config('two-factor.sms.enabled', false)) {
                try {
                    $smsProvider = $app->make(SmsProvider::class);
                } catch (\Throwable $e) {
                    // Log the error but don't fail - graceful degradation
                    \Log::warning('Failed to initialize SMS provider', [
                        'error' => $e->getMessage(),
                        'driver' => config('two-factor.sms.driver', 'unknown'),
                    ]);
                }
            }

            return new TwoFactorAuthenticationService(
                $app->make(AuthManager::class),
                $app->make('config')->get('two-factor', []),
                $smsProvider
            );
        });

        $this->app->alias(TwoFactorAuthenticationProvider::class, 'two-factor');
    }

    /**
     * Create an SMS provider based on the driver configuration.
     */
    protected function createSmsProvider(string $driver, array $config): SmsProvider
    {
        $driverConfig = $config['drivers'][$driver] ?? [];

        return match ($driver) {
            'twilio' => new TwilioSmsProvider($driverConfig),
            default => throw new \InvalidArgumentException("Unsupported SMS driver: {$driver}")
        };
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
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [
            TwoFactorAuthenticationProvider::class,
            SmsProvider::class,
            'two-factor',
        ];
    }
}