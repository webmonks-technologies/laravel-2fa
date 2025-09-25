<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Managers;

use Illuminate\Contracts\Foundation\Application;
use WebMonks\Laravel2FA\Contracts\PushProvider;
use WebMonks\Laravel2FA\Providers\Push\FCMPushProvider;
use WebMonks\Laravel2FA\Providers\Push\APNSPushProvider;

class PushProviderManager
{
    protected Application $app;
    protected array $config;
    protected array $providers = [];

    public function __construct(Application $app, array $config)
    {
        $this->app = $app;
        $this->config = $config;
    }

    public function driver(?string $name = null): PushProvider
    {
        $name = $name ?: $this->getDefaultDriver();

        if (!isset($this->providers[$name])) {
            $this->providers[$name] = $this->createDriver($name);
        }

        return $this->providers[$name];
    }

    public function getDefaultDriver(): string
    {
        return $this->config['driver'] ?? 'fcm';
    }

    public function sendWithFallback(string $deviceToken, string $title, string $body, array $data = [], array $options = []): bool
    {
        $drivers = [$this->getDefaultDriver()];

        // Add other available drivers as fallback
        $availableDrivers = $this->getAvailableDrivers();
        foreach ($availableDrivers as $driverName) {
            if ($driverName !== $this->getDefaultDriver()) {
                $drivers[] = $driverName;
            }
        }

        foreach ($drivers as $driverName) {
            try {
                $driver = $this->driver($driverName);

                if (!$driver->isConfigured()) {
                    continue;
                }

                if ($driver->send($deviceToken, $title, $body, $data, $options)) {
                    return true;
                }
            } catch (\Throwable $e) {
                \Log::warning("Push provider {$driverName} failed", [
                    'driver' => $driverName,
                    'error' => $e->getMessage(),
                    'device_token' => substr($deviceToken, 0, 10) . '...',
                ]);
                continue;
            }
        }

        return false;
    }

    public function sendToMultiple(array $deviceTokens, string $title, string $body, array $data = [], array $options = []): array
    {
        $results = [];
        $driver = $this->driver();

        foreach ($deviceTokens as $token) {
            $results[$token] = $this->sendWithFallback($token, $title, $body, $data, $options);
        }

        return $results;
    }

    public function sendToTopic(string $topic, string $title, string $body, array $data = [], array $options = []): bool
    {
        $drivers = $this->getAvailableDrivers();

        foreach ($drivers as $driverName) {
            try {
                $driver = $this->driver($driverName);

                if (!$driver->isConfigured()) {
                    continue;
                }

                // Check if driver supports topic messaging
                if (method_exists($driver, 'sendToTopic')) {
                    return $driver->sendToTopic($topic, $title, $body, $data, $options);
                }
            } catch (\Throwable $e) {
                \Log::warning("Push topic messaging failed for {$driverName}", [
                    'driver' => $driverName,
                    'error' => $e->getMessage(),
                    'topic' => $topic,
                ]);
                continue;
            }
        }

        return false;
    }

    protected function createDriver(string $name): PushProvider
    {
        $driverConfig = $this->config['drivers'][$name] ?? [];

        return match ($name) {
            'fcm' => new FCMPushProvider($driverConfig),
            'apns' => new APNSPushProvider($driverConfig),
            default => throw new \InvalidArgumentException("Unsupported Push driver: {$name}")
        };
    }

    public function getAvailableDrivers(): array
    {
        $drivers = [];
        foreach (array_keys($this->config['drivers'] ?? []) as $name) {
            try {
                $driver = $this->driver($name);
                if ($driver->isConfigured()) {
                    $drivers[] = $name;
                }
            } catch (\Throwable) {
                continue;
            }
        }
        return $drivers;
    }

    public function getAllDrivers(): array
    {
        return array_keys($this->config['drivers'] ?? []);
    }

    public function getDriverForPlatform(string $platform): ?PushProvider
    {
        $availableDrivers = $this->getAvailableDrivers();

        foreach ($availableDrivers as $driverName) {
            $driver = $this->driver($driverName);
            $supportedPlatforms = $driver->getSupportedPlatforms();

            if (in_array($platform, $supportedPlatforms)) {
                return $driver;
            }
        }

        return null;
    }

    public function verifyAllCredentials(): array
    {
        $results = [];
        $allDrivers = $this->getAllDrivers();

        foreach ($allDrivers as $driverName) {
            try {
                $driver = $this->driver($driverName);
                $results[$driverName] = [
                    'configured' => $driver->isConfigured(),
                    'verified' => $driver->isConfigured() ? $driver->verifyCredentials() : false,
                ];
            } catch (\Throwable $e) {
                $results[$driverName] = [
                    'configured' => false,
                    'verified' => false,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $results;
    }

    public function getStats(): array
    {
        $availableDrivers = $this->getAvailableDrivers();
        $allDrivers = $this->getAllDrivers();

        return [
            'total_drivers' => count($allDrivers),
            'available_drivers' => count($availableDrivers),
            'configured_drivers' => $availableDrivers,
            'default_driver' => $this->getDefaultDriver(),
        ];
    }
}