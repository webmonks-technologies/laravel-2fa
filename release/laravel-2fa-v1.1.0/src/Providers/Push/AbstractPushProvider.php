<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers\Push;

use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Contracts\PushProvider;
use WebMonks\Laravel2FA\Exceptions\PushProviderException;

/**
 * Abstract base class for Push providers.
 */
abstract class AbstractPushProvider implements PushProvider
{
    protected array $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    /**
     * {@inheritdoc}
     */
    public function isConfigured(): bool
    {
        $requiredKeys = $this->getRequiredConfig();

        foreach ($requiredKeys as $key) {
            if (empty($this->config[$key])) {
                return false;
            }
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function sendMultiple(array $deviceTokens, string $title, string $body, array $data = [], array $options = []): array
    {
        $results = [];

        foreach ($deviceTokens as $deviceToken) {
            try {
                $success = $this->send($deviceToken, $title, $body, $data, $options);
                $results[$deviceToken] = [
                    'success' => $success,
                    'error' => null,
                ];
            } catch (\Throwable $e) {
                $results[$deviceToken] = [
                    'success' => false,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $results;
    }

    /**
     * {@inheritdoc}
     */
    public function sendToTopic(string $topic, string $title, string $body, array $data = [], array $options = []): bool
    {
        // Default implementation throws unsupported exception
        // Providers should override this if they support topic messaging
        throw PushProviderException::apiError(
            $this->getName(),
            'Topic messaging not supported by this provider'
        );
    }

    /**
     * {@inheritdoc}
     */
    public function getSupportedPlatforms(): array
    {
        // Default supported platforms - providers should override
        return ['ios', 'android'];
    }

    /**
     * {@inheritdoc}
     */
    public function verifyCredentials(): bool
    {
        // Default implementation returns true if configured
        // Providers should override to actually verify credentials
        return $this->isConfigured();
    }

    /**
     * {@inheritdoc}
     */
    public function getDeliveryStatus(string $notificationId): ?array
    {
        // Default implementation returns null - providers should override
        return null;
    }

    /**
     * {@inheritdoc}
     */
    public function subscribeToTopic(string $deviceToken, string $topic): bool
    {
        // Default implementation throws unsupported exception
        throw PushProviderException::apiError(
            $this->getName(),
            'Topic subscription not supported by this provider'
        );
    }

    /**
     * {@inheritdoc}
     */
    public function unsubscribeFromTopic(string $deviceToken, string $topic): bool
    {
        // Default implementation throws unsupported exception
        throw PushProviderException::apiError(
            $this->getName(),
            'Topic unsubscription not supported by this provider'
        );
    }

    /**
     * Prepare the notification payload.
     *
     * @param string $title The notification title
     * @param string $body The notification body
     * @param array $data Additional data
     * @param array $options Provider options
     * @return array The prepared payload
     * @throws PushProviderException
     */
    protected function preparePayload(string $title, string $body, array $data = [], array $options = []): array
    {
        $payload = [
            'title' => trim($title),
            'body' => trim($body),
            'data' => $data,
        ];

        // Add optional fields
        if (isset($options['icon'])) {
            $payload['icon'] = $options['icon'];
        }

        if (isset($options['sound'])) {
            $payload['sound'] = $options['sound'];
        }

        if (isset($options['badge'])) {
            $payload['badge'] = (int) $options['badge'];
        }

        if (isset($options['click_action'])) {
            $payload['click_action'] = $options['click_action'];
        }

        // Check payload size
        $payloadSize = strlen(json_encode($payload));
        $maxSize = $this->getMaxPayloadSize();

        if ($payloadSize > $maxSize) {
            throw PushProviderException::payloadTooLarge($this->getName(), $payloadSize, $maxSize);
        }

        return $payload;
    }

    /**
     * Validate device token format.
     *
     * @param string $deviceToken The device token to validate
     * @throws PushProviderException If device token is invalid
     */
    protected function validateDeviceToken(string $deviceToken): void
    {
        if (!$this->isValidDeviceToken($deviceToken)) {
            throw PushProviderException::invalidDeviceToken($deviceToken, $this->getName());
        }
    }

    /**
     * Handle API errors and throw appropriate exceptions.
     *
     * @param \Throwable $exception The original exception
     * @param array $context Additional context
     * @throws PushProviderException
     */
    protected function handleApiError(\Throwable $exception, array $context = []): void
    {
        $this->logError('Push API error', [
            'provider' => $this->getName(),
            'error' => $exception->getMessage(),
            'context' => $context,
        ]);

        throw PushProviderException::apiError(
            $this->getName(),
            $exception->getMessage(),
            array_merge($context, ['original_exception' => $exception])
        );
    }

    /**
     * Log an informational message.
     *
     * @param string $message The message to log
     * @param array $context Additional context
     */
    protected function logInfo(string $message, array $context = []): void
    {
        if ($this->config['debug'] ?? false) {
            Log::info($message, array_merge($context, [
                'provider' => $this->getName(),
                'service' => 'two-factor-push',
            ]));
        }
    }

    /**
     * Log an error message.
     *
     * @param string $message The message to log
     * @param array $context Additional context
     */
    protected function logError(string $message, array $context = []): void
    {
        Log::error($message, array_merge($context, [
            'provider' => $this->getName(),
            'service' => 'two-factor-push',
        ]));
    }

    /**
     * Log a warning message.
     *
     * @param string $message The message to log
     * @param array $context Additional context
     */
    protected function logWarning(string $message, array $context = []): void
    {
        Log::warning($message, array_merge($context, [
            'provider' => $this->getName(),
            'service' => 'two-factor-push',
        ]));
    }

    /**
     * Get a configuration value.
     *
     * @param string $key The configuration key
     * @param mixed $default The default value
     * @return mixed The configuration value
     */
    protected function getConfig(string $key, $default = null)
    {
        return $this->config[$key] ?? $default;
    }

    /**
     * Check if a configuration key exists and is not empty.
     *
     * @param string $key The configuration key
     * @return bool True if the key exists and is not empty
     */
    protected function hasConfig(string $key): bool
    {
        return !empty($this->config[$key]);
    }

    /**
     * Validate that all required configuration is present.
     *
     * @throws PushProviderException If configuration is missing
     */
    protected function validateConfiguration(): void
    {
        $requiredKeys = $this->getRequiredConfig();
        $missingKeys = [];

        foreach ($requiredKeys as $key) {
            if (!$this->hasConfig($key)) {
                $missingKeys[] = $key;
            }
        }

        if (!empty($missingKeys)) {
            throw PushProviderException::missingConfiguration($this->getName(), $missingKeys);
        }
    }

    /**
     * Mask device token for logging (privacy).
     *
     * @param string $deviceToken The device token to mask
     * @return string The masked device token
     */
    protected function maskDeviceToken(string $deviceToken): string
    {
        if (strlen($deviceToken) <= 10) {
            return str_repeat('*', strlen($deviceToken));
        }

        return substr($deviceToken, 0, 5) . str_repeat('*', strlen($deviceToken) - 10) . substr($deviceToken, -5);
    }

    /**
     * Create a unique notification ID.
     *
     * @return string A unique notification ID
     */
    protected function generateNotificationId(): string
    {
        return $this->getName() . '_' . uniqid('', true);
    }
}