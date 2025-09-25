<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Managers;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;

/**
 * Base class for performant provider managers with caching and circuit breaker patterns.
 */
abstract class PerformantProviderManager
{
    protected Application $app;
    protected array $config;
    protected array $providers = [];
    protected Cache $cache;
    protected array $circuitBreakerState = [];

    // Performance configuration
    protected int $circuitBreakerThreshold = 5;
    protected int $circuitBreakerTimeout = 300; // 5 minutes
    protected int $configCacheTime = 300; // 5 minutes
    protected int $providerHealthCheckInterval = 60; // 1 minute

    public function __construct(Application $app, array $config, ?Cache $cache = null)
    {
        $this->app = $app;
        $this->config = $config;
        $this->cache = $cache ?? $app->make('cache.store');
    }

    /**
     * Get a provider with caching and circuit breaker protection.
     */
    public function driver(?string $name = null): mixed
    {
        $name = $name ?: $this->getDefaultDriver();

        // Check circuit breaker
        if ($this->isCircuitBreakerOpen($name)) {
            throw new \RuntimeException("Circuit breaker is open for provider: {$name}");
        }

        if (!isset($this->providers[$name])) {
            $this->providers[$name] = $this->createDriverWithCache($name);
        }

        return $this->providers[$name];
    }

    /**
     * Optimized fallback chain with parallel health checking and circuit breaker.
     */
    public function sendWithFallback(string $method, array $args): bool
    {
        $drivers = $this->getOptimizedDriverChain();
        $exceptions = [];

        foreach ($drivers as $driverName) {
            try {
                // Skip if circuit breaker is open
                if ($this->isCircuitBreakerOpen($driverName)) {
                    continue;
                }

                $driver = $this->driver($driverName);

                // Use cached configuration status
                if (!$this->isProviderConfigured($driverName)) {
                    continue;
                }

                // Execute the method dynamically
                if (method_exists($driver, $method)) {
                    $result = call_user_func_array([$driver, $method], $args);

                    if ($result === true) {
                        $this->recordProviderSuccess($driverName);
                        return true;
                    }
                }

            } catch (\Throwable $e) {
                $this->recordProviderFailure($driverName, $e);
                $exceptions[$driverName] = $e;
                continue;
            }
        }

        // Log all failures for debugging
        $this->logFallbackFailures($method, $exceptions);
        return false;
    }

    /**
     * Get optimized driver chain with health-based ordering.
     */
    protected function getOptimizedDriverChain(): array
    {
        $cacheKey = $this->getCacheKey('driver_chain');

        return $this->cache->remember($cacheKey, 60, function () {
            $drivers = array_merge(
                [$this->getDefaultDriver()],
                $this->getFallbackDrivers()
            );

            // Remove duplicates and sort by health score
            $drivers = array_unique($drivers);

            // Sort by provider health (successful providers first)
            usort($drivers, [$this, 'compareProviderHealth']);

            return $drivers;
        });
    }

    /**
     * Check if provider is configured with caching.
     */
    protected function isProviderConfigured(string $name): bool
    {
        $cacheKey = $this->getCacheKey("configured_{$name}");

        return $this->cache->remember($cacheKey, $this->configCacheTime, function () use ($name) {
            try {
                $driver = $this->createDriver($name);
                return $driver->isConfigured();
            } catch (\Throwable) {
                return false;
            }
        });
    }

    /**
     * Create driver with configuration caching.
     */
    protected function createDriverWithCache(string $name): mixed
    {
        $driver = $this->createDriver($name);

        // Warm up the configuration cache
        $this->isProviderConfigured($name);

        return $driver;
    }

    /**
     * Circuit breaker implementation.
     */
    protected function isCircuitBreakerOpen(string $providerName): bool
    {
        $cacheKey = $this->getCacheKey("circuit_breaker_{$providerName}");
        $state = $this->cache->get($cacheKey, ['failures' => 0, 'last_failure' => null, 'state' => 'closed']);

        // Circuit is open if we've exceeded threshold and timeout hasn't passed
        if ($state['state'] === 'open') {
            if (time() - $state['last_failure'] > $this->circuitBreakerTimeout) {
                // Reset circuit breaker after timeout
                $this->cache->put($cacheKey, ['failures' => 0, 'last_failure' => null, 'state' => 'half-open'], 3600);
                return false; // Allow one attempt
            }
            return true; // Circuit is still open
        }

        return false; // Circuit is closed or half-open
    }

    /**
     * Record provider success for circuit breaker.
     */
    protected function recordProviderSuccess(string $providerName): void
    {
        $cacheKey = $this->getCacheKey("circuit_breaker_{$providerName}");
        $this->cache->put($cacheKey, ['failures' => 0, 'last_failure' => null, 'state' => 'closed'], 3600);

        // Update health score
        $healthKey = $this->getCacheKey("health_{$providerName}");
        $health = $this->cache->get($healthKey, 100);
        $this->cache->put($healthKey, min(100, $health + 5), 3600);
    }

    /**
     * Record provider failure for circuit breaker.
     */
    protected function recordProviderFailure(string $providerName, \Throwable $e): void
    {
        $cacheKey = $this->getCacheKey("circuit_breaker_{$providerName}");
        $state = $this->cache->get($cacheKey, ['failures' => 0, 'last_failure' => null, 'state' => 'closed']);

        $failures = $state['failures'] + 1;
        $newState = $failures >= $this->circuitBreakerThreshold ? 'open' : 'closed';

        $this->cache->put($cacheKey, [
            'failures' => $failures,
            'last_failure' => time(),
            'state' => $newState
        ], 3600);

        // Update health score
        $healthKey = $this->getCacheKey("health_{$providerName}");
        $health = $this->cache->get($healthKey, 100);
        $this->cache->put($healthKey, max(0, $health - 10), 3600);

        // Log circuit breaker state change
        if ($newState === 'open') {
            Log::warning("Circuit breaker opened for provider: {$providerName}", [
                'failures' => $failures,
                'threshold' => $this->circuitBreakerThreshold,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Compare providers by health score for optimal ordering.
     */
    protected function compareProviderHealth(string $a, string $b): int
    {
        $healthA = $this->cache->get($this->getCacheKey("health_{$a}"), 100);
        $healthB = $this->cache->get($this->getCacheKey("health_{$b}"), 100);

        return $healthB <=> $healthA; // Higher health first
    }

    /**
     * Get cache key with prefix.
     */
    protected function getCacheKey(string $key): string
    {
        return "laravel_2fa:" . static::class . ":{$key}";
    }

    /**
     * Log fallback chain failures for debugging.
     */
    protected function logFallbackFailures(string $method, array $exceptions): void
    {
        if (empty($exceptions)) {
            return;
        }

        $errorSummary = [];
        foreach ($exceptions as $driver => $exception) {
            $errorSummary[$driver] = [
                'error' => $exception->getMessage(),
                'type' => get_class($exception)
            ];
        }

        Log::warning("All providers failed in fallback chain", [
            'method' => $method,
            'provider_type' => static::class,
            'failures' => $errorSummary,
            'attempted_drivers' => array_keys($exceptions)
        ]);
    }

    /**
     * Get available drivers with caching.
     */
    public function getAvailableDrivers(): array
    {
        $cacheKey = $this->getCacheKey('available_drivers');

        return $this->cache->remember($cacheKey, $this->configCacheTime, function () {
            $drivers = [];
            $allDrivers = array_keys($this->config['drivers'] ?? []);

            foreach ($allDrivers as $name) {
                if ($this->isProviderConfigured($name) && !$this->isCircuitBreakerOpen($name)) {
                    $drivers[] = $name;
                }
            }

            return $drivers;
        });
    }

    /**
     * Clear all caches for this manager.
     */
    public function clearCache(): void
    {
        $tags = [$this->getCacheKey('*')];
        if (method_exists($this->cache, 'tags')) {
            $this->cache->tags($tags)->flush();
        } else {
            // Fallback for cache stores that don't support tags
            $pattern = str_replace('*', '', $this->getCacheKey(''));
            $keys = $this->cache->get($this->getCacheKey('all_keys'), []);
            foreach ($keys as $key) {
                if (strpos($key, $pattern) === 0) {
                    $this->cache->forget($key);
                }
            }
        }
    }

    /**
     * Get provider health statistics.
     */
    public function getHealthStats(): array
    {
        $stats = [];
        $allDrivers = array_keys($this->config['drivers'] ?? []);

        foreach ($allDrivers as $driver) {
            $healthKey = $this->getCacheKey("health_{$driver}");
            $circuitKey = $this->getCacheKey("circuit_breaker_{$driver}");

            $stats[$driver] = [
                'health_score' => $this->cache->get($healthKey, 100),
                'circuit_state' => $this->cache->get($circuitKey, ['state' => 'closed'])['state'],
                'is_configured' => $this->isProviderConfigured($driver),
                'is_available' => !$this->isCircuitBreakerOpen($driver)
            ];
        }

        return $stats;
    }

    // Abstract methods to be implemented by concrete managers
    abstract protected function createDriver(string $name): mixed;
    abstract protected function getDefaultDriver(): string;
    abstract protected function getFallbackDrivers(): array;
}