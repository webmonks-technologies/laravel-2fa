<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Managers;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Foundation\Application;
use WebMonks\Laravel2FA\Contracts\SmsProvider;
use WebMonks\Laravel2FA\Providers\Sms\TwilioSmsProvider;
use WebMonks\Laravel2FA\Providers\Sms\VonageSmsProvider;
use WebMonks\Laravel2FA\Providers\Sms\AwsSnsSmsProvider;

class SmsProviderManager extends PerformantProviderManager
{
    public function __construct(Application $app, array $config, ?Cache $cache = null)
    {
        parent::__construct($app, $config, $cache);
    }

    public function driver(?string $name = null): SmsProvider
    {
        return parent::driver($name);
    }

    public function getDefaultDriver(): string
    {
        return $this->config['driver'] ?? 'twilio';
    }

    public function getFallbackDrivers(): array
    {
        return $this->config['fallback_drivers'] ?? [];
    }

    public function sendSmsWithFallback(string $to, string $message, array $options = []): bool
    {
        return parent::sendWithFallback('send', [$to, $message, $options]);
    }

    protected function createDriver(string $name): SmsProvider
    {
        $driverConfig = $this->config['drivers'][$name] ?? [];

        return match ($name) {
            'twilio' => new TwilioSmsProvider($driverConfig),
            'vonage' => new VonageSmsProvider($driverConfig),
            'aws-sns' => new AwsSnsSmsProvider($driverConfig),
            default => throw new \InvalidArgumentException("Unsupported SMS driver: {$name}")
        };
    }

    /**
     * Send SMS to multiple recipients with optimized batch processing.
     */
    public function sendBatch(array $recipients): array
    {
        $results = [];
        $batchSize = $this->config['batch_size'] ?? 10;
        $batches = array_chunk($recipients, $batchSize, true);

        foreach ($batches as $batch) {
            $batchResults = $this->processBatch($batch);
            $results = array_merge($results, $batchResults);
        }

        return $results;
    }

    /**
     * Process a batch of SMS messages with connection reuse.
     */
    protected function processBatch(array $batch): array
    {
        $results = [];

        foreach ($batch as $recipient) {
            $to = $recipient['to'] ?? '';
            $message = $recipient['message'] ?? '';
            $options = $recipient['options'] ?? [];

            $results[$to] = $this->sendSmsWithFallback($to, $message, $options);
        }

        return $results;
    }

    /**
     * Get provider statistics for monitoring.
     */
    public function getProviderStats(): array
    {
        $stats = parent::getHealthStats();

        // Add SMS-specific metrics
        foreach ($stats as $driver => &$driverStats) {
            $driverStats['type'] = 'sms';
            $driverStats['last_message_count'] = $this->cache->get(
                $this->getCacheKey("message_count_{$driver}"), 0
            );
        }

        return $stats;
    }
}