<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Managers;

use Illuminate\Contracts\Foundation\Application;
use WebMonks\Laravel2FA\Contracts\WhatsAppProvider;
use WebMonks\Laravel2FA\Providers\WhatsApp\TwilioWhatsAppProvider;
use WebMonks\Laravel2FA\Providers\WhatsApp\WhatsAppBusinessProvider;

class WhatsAppProviderManager
{
    protected Application $app;
    protected array $config;
    protected array $providers = [];

    public function __construct(Application $app, array $config)
    {
        $this->app = $app;
        $this->config = $config;
    }

    public function driver(?string $name = null): WhatsAppProvider
    {
        $name = $name ?: $this->getDefaultDriver();

        if (!isset($this->providers[$name])) {
            $this->providers[$name] = $this->createDriver($name);
        }

        return $this->providers[$name];
    }

    public function getDefaultDriver(): string
    {
        return $this->config['driver'] ?? 'twilio';
    }

    public function sendWithFallback(string $to, string $message, array $options = []): bool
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

                if ($driver->send($to, $message, $options)) {
                    return true;
                }
            } catch (\Throwable $e) {
                \Log::warning("WhatsApp provider {$driverName} failed", [
                    'driver' => $driverName,
                    'error' => $e->getMessage(),
                    'to' => $to,
                ]);
                continue;
            }
        }

        return false;
    }

    protected function createDriver(string $name): WhatsAppProvider
    {
        $driverConfig = $this->config['drivers'][$name] ?? [];

        return match ($name) {
            'twilio' => new TwilioWhatsAppProvider($driverConfig),
            'whatsapp_business' => new WhatsAppBusinessProvider($driverConfig),
            default => throw new \InvalidArgumentException("Unsupported WhatsApp driver: {$name}")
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
}