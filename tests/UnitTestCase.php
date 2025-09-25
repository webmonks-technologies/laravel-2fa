<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests;

use Illuminate\Foundation\Testing\Concerns\InteractsWithContainer;
use Illuminate\Foundation\Testing\Concerns\MakesHttpRequests;
use Illuminate\Foundation\Testing\Concerns\InteractsWithAuthentication;
use Illuminate\Support\Facades\Log;
use Mockery;
use Orchestra\Testbench\TestCase as Orchestra;
use WebMonks\Laravel2FA\Laravel2FAServiceProvider;

/**
 * Base test case for Unit tests that need Laravel application context
 * but don't need database functionality.
 */
abstract class UnitTestCase extends Orchestra
{
    use InteractsWithContainer;
    use MakesHttpRequests;
    use InteractsWithAuthentication;

    protected function setUp(): void
    {
        parent::setUp();

        // Mock Log facade to prevent logging during tests
        Log::shouldReceive('error')
            ->andReturn(null)
            ->byDefault();

        Log::shouldReceive('info')
            ->andReturn(null)
            ->byDefault();

        Log::shouldReceive('debug')
            ->andReturn(null)
            ->byDefault();

        Log::shouldReceive('warning')
            ->andReturn(null)
            ->byDefault();
    }

    protected function tearDown(): void
    {
        Mockery::close();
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
        // Minimal config for unit tests
        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

        // Set up basic 2FA config
        config()->set('two-factor.enabled_methods', [
            'email' => true,
            'sms' => true,
            'totp' => true,
            'recovery_codes' => true,
        ]);

        // Disable database for pure unit tests
        config()->set('database.default', 'array');
    }
}