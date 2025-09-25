<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase as Orchestra;
use WebMonks\Laravel2FA\Laravel2FAServiceProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'WebMonks\\Laravel2FA\\Database\\Factories\\'.class_basename($modelName).'Factory'
        );
    }

    protected function tearDown(): void
    {
        // Clean up any leftover data
        \WebMonks\Laravel2FA\Models\TwoFactorAuth::query()->delete();

        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [
            Laravel2FAServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        config()->set('database.default', 'testing');
        config()->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        config()->set('two-factor.database.connection', 'testing');

        config()->set('two-factor.enabled_methods', [
            'email' => true,
            'sms' => true,
            'totp' => true,
            'recovery_codes' => true,
        ]);

        config()->set('two-factor.guards.web', [
            'enabled' => true,
            'model' => User::class,
            'routes' => [
                'challenge' => '/two-factor/challenge',
                'verify' => '/two-factor/verify',
                'setup' => '/two-factor/setup',
                'recovery' => '/two-factor/recovery',
            ],
        ]);

        config()->set('mail.default', 'array');
        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->loadMigrationsFrom(__DIR__ . '/database/migrations');
    }
}