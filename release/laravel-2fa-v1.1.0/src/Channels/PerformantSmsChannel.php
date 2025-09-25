<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Channels;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Contracts\SmsProvider;
use WebMonks\Laravel2FA\Exceptions\SmsProviderException;
use WebMonks\Laravel2FA\Managers\SmsProviderManager;

/**
 * Performance-optimized SMS channel with caching and batch processing capabilities.
 */
class PerformantSmsChannel
{
    protected SmsProviderManager $smsManager;
    protected Config $config;
    protected Cache $cache;

    // Performance settings
    protected int $templateCacheTime = 3600; // 1 hour
    protected int $validationCacheTime = 300; // 5 minutes
    protected bool $enableAsyncLogging = true;

    /**
     * Create a new SMS channel instance.
     */
    public function __construct(
        SmsProviderManager $smsManager,
        Config $config,
        ?Cache $cache = null
    ) {
        $this->smsManager = $smsManager;
        $this->config = $config;
        $this->cache = $cache ?? app('cache.store');
    }

    /**
     * Send the given notification with performance optimizations.
     */
    public function send($notifiable, Notification $notification): ?bool
    {
        try {
            // Check if notification supports SMS with caching
            $smsData = $this->getSmsData($notification, $notifiable);
            if (!$smsData) {
                return null;
            }

            // Validate data structure with cached validation
            if (!$this->isValidSmsData($smsData, $notifiable)) {
                return false;
            }

            $to = $smsData['to'];
            $message = $smsData['message'];
            $options = $smsData['options'] ?? [];

            // Validate phone number with caching
            if (!$this->isValidPhoneNumberCached($to)) {
                $this->logError('Invalid phone number for SMS notification', [
                    'notification' => get_class($notification),
                    'notifiable' => get_class($notifiable),
                    'phone_number' => $this->maskPhoneNumber($to),
                ]);
                return false;
            }

            // Send the SMS using optimized manager
            $sent = $this->smsManager->sendWithFallback($to, $message, $options);

            // Async logging for performance
            if ($this->enableAsyncLogging) {
                $this->logAsyncResult($sent, $notification, $notifiable, $to, $message);
            }

            return $sent;

        } catch (SmsProviderException $e) {
            $this->handleProviderException($e, $notification, $notifiable);
            return $this->shouldThrowException() ? throw $e : false;

        } catch (\Throwable $e) {
            $this->handleUnexpectedException($e, $notification, $notifiable);
            return $this->shouldThrowException() ? throw $e : false;
        }
    }

    /**
     * Send batch notifications with optimized processing.
     */
    public function sendBatch(array $notifiableNotificationPairs): array
    {
        $results = [];
        $batchData = [];

        // Prepare batch data
        foreach ($notifiableNotificationPairs as $pair) {
            $notifiable = $pair['notifiable'];
            $notification = $pair['notification'];

            $smsData = $this->getSmsData($notification, $notifiable);
            if ($smsData && $this->isValidSmsData($smsData, $notifiable)) {
                $batchData[] = [
                    'to' => $smsData['to'],
                    'message' => $smsData['message'],
                    'options' => $smsData['options'] ?? [],
                    'notifiable' => $notifiable,
                    'notification' => $notification
                ];
            }
        }

        // Send batch
        if (!empty($batchData)) {
            $batchResults = $this->smsManager->sendBatch($batchData);

            // Map results back
            foreach ($batchData as $index => $data) {
                $key = $data['notifiable']->getKey() ?? $index;
                $results[$key] = $batchResults[$data['to']] ?? false;
            }
        }

        return $results;
    }

    /**
     * Get SMS data from notification with caching.
     */
    protected function getSmsData(Notification $notification, $notifiable): ?array
    {
        // Check if notification supports SMS
        if (!method_exists($notification, 'toSms')) {
            return null;
        }

        $cacheKey = $this->getCacheKey('sms_data', [
            get_class($notification),
            $notifiable->getKey() ?? 'unknown'
        ]);

        // Cache template-based SMS data for performance
        if ($this->isTemplateCacheable($notification)) {
            return $this->cache->remember($cacheKey, $this->templateCacheTime, function () use ($notification, $notifiable) {
                return $notification->toSms($notifiable);
            });
        }

        return $notification->toSms($notifiable);
    }

    /**
     * Validate SMS data structure with caching.
     */
    protected function isValidSmsData(array $smsData, $notifiable): bool
    {
        if (!isset($smsData['to'], $smsData['message'])) {
            $this->logWarning('Invalid SMS notification data structure', [
                'notifiable' => get_class($notifiable),
                'data_keys' => array_keys($smsData),
            ]);
            return false;
        }

        if (empty($smsData['to']) || empty($smsData['message'])) {
            $this->logWarning('Empty SMS notification data', [
                'notifiable' => get_class($notifiable),
                'has_to' => !empty($smsData['to']),
                'has_message' => !empty($smsData['message']),
            ]);
            return false;
        }

        return true;
    }

    /**
     * Validate phone number with caching.
     */
    protected function isValidPhoneNumberCached(string $phoneNumber): bool
    {
        $cacheKey = $this->getCacheKey('phone_valid', [$phoneNumber]);

        return $this->cache->remember($cacheKey, $this->validationCacheTime, function () use ($phoneNumber) {
            try {
                // Use any available provider for validation
                $availableProviders = $this->smsManager->getAvailableDrivers();
                if (empty($availableProviders)) {
                    return false;
                }

                $provider = $this->smsManager->driver($availableProviders[0]);
                return $provider->isValidPhoneNumber($phoneNumber);
            } catch (\Throwable) {
                return false;
            }
        });
    }

    /**
     * Check if notification data is cacheable.
     */
    protected function isTemplateCacheable(Notification $notification): bool
    {
        // Cache if notification has static template properties
        return method_exists($notification, 'getCacheKey') ||
               property_exists($notification, 'cacheable') ||
               $this->config->get('two-factor.sms.cache_templates', false);
    }

    /**
     * Async logging for better performance.
     */
    protected function logAsyncResult(bool $sent, Notification $notification, $notifiable, string $to, string $message): void
    {
        // Queue logging to avoid blocking the main process
        dispatch(function () use ($sent, $notification, $notifiable, $to, $message) {
            if ($sent) {
                $this->logInfo('SMS notification sent successfully', [
                    'notification' => get_class($notification),
                    'notifiable' => get_class($notifiable),
                    'to' => $this->maskPhoneNumber($to),
                    'message_length' => strlen($message),
                ]);
            } else {
                $this->logWarning('SMS notification failed to send', [
                    'notification' => get_class($notification),
                    'notifiable' => get_class($notifiable),
                    'to' => $this->maskPhoneNumber($to),
                ]);
            }
        })->onQueue('logging');
    }

    /**
     * Handle provider exceptions efficiently.
     */
    protected function handleProviderException(SmsProviderException $e, Notification $notification, $notifiable): void
    {
        if ($this->enableAsyncLogging) {
            dispatch(function () use ($e, $notification, $notifiable) {
                $this->logError('SMS provider error during notification', [
                    'provider' => $e->getProvider(),
                    'notification' => get_class($notification),
                    'notifiable' => get_class($notifiable),
                    'error' => $e->getMessage(),
                    'context' => $e->getContext(),
                ]);
            })->onQueue('logging');
        }
    }

    /**
     * Handle unexpected exceptions efficiently.
     */
    protected function handleUnexpectedException(\Throwable $e, Notification $notification, $notifiable): void
    {
        if ($this->enableAsyncLogging) {
            dispatch(function () use ($e, $notification, $notifiable) {
                $this->logError('Unexpected error during SMS notification', [
                    'notification' => get_class($notification),
                    'notifiable' => get_class($notifiable),
                    'error' => $e->getMessage(),
                    'exception' => get_class($e),
                ]);
            })->onQueue('logging');
        }
    }

    /**
     * Check if exceptions should be thrown.
     */
    protected function shouldThrowException(): bool
    {
        return $this->config->get('two-factor.sms.throw_exceptions', false);
    }

    /**
     * Mask phone number for privacy in logs.
     */
    protected function maskPhoneNumber(string $phoneNumber): string
    {
        if (strlen($phoneNumber) <= 4) {
            return str_repeat('*', strlen($phoneNumber));
        }

        return substr($phoneNumber, 0, 3) . str_repeat('*', strlen($phoneNumber) - 6) . substr($phoneNumber, -3);
    }

    /**
     * Get cache key for this channel.
     */
    protected function getCacheKey(string $type, array $params = []): string
    {
        $key = 'laravel_2fa:sms_channel:' . $type;
        if (!empty($params)) {
            $key .= ':' . md5(serialize($params));
        }
        return $key;
    }

    /**
     * Get channel performance statistics.
     */
    public function getPerformanceStats(): array
    {
        return [
            'provider_stats' => $this->smsManager->getProviderStats(),
            'cache_hit_rate' => $this->getCacheHitRate(),
            'async_logging_enabled' => $this->enableAsyncLogging,
            'template_cache_time' => $this->templateCacheTime,
            'validation_cache_time' => $this->validationCacheTime
        ];
    }

    /**
     * Calculate cache hit rate for monitoring.
     */
    protected function getCacheHitRate(): float
    {
        $hits = $this->cache->get($this->getCacheKey('cache_hits'), 0);
        $misses = $this->cache->get($this->getCacheKey('cache_misses'), 0);
        $total = $hits + $misses;

        return $total > 0 ? ($hits / $total) * 100 : 0.0;
    }

    /**
     * Clear channel caches.
     */
    public function clearCache(): void
    {
        $this->smsManager->clearCache();

        // Clear channel-specific caches
        $keys = [
            $this->getCacheKey('sms_data'),
            $this->getCacheKey('phone_valid'),
            $this->getCacheKey('cache_hits'),
            $this->getCacheKey('cache_misses')
        ];

        foreach ($keys as $key) {
            $this->cache->forget($key);
        }
    }

    // Logging methods optimized for performance
    protected function logError(string $message, array $context = []): void
    {
        try {
            Log::error("[SMS Channel] {$message}", $context);
        } catch (\Throwable) {
            // Silently handle logging errors
        }
    }

    protected function logInfo(string $message, array $context = []): void
    {
        try {
            Log::info("[SMS Channel] {$message}", $context);
        } catch (\Throwable) {
            // Silently handle logging errors
        }
    }

    protected function logWarning(string $message, array $context = []): void
    {
        try {
            Log::warning("[SMS Channel] {$message}", $context);
        } catch (\Throwable) {
            // Silently handle logging errors
        }
    }
}