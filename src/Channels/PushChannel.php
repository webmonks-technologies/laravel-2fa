<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Managers\PushProviderManager;
use WebMonks\Laravel2FA\Contracts\PushProvider;

class PushChannel
{
    protected PushProviderManager $manager;
    protected array $config;

    public function __construct(PushProviderManager $manager, array $config = [])
    {
        $this->manager = $manager;
        $this->config = $config;
    }

    /**
     * Send the given notification.
     */
    public function send($notifiable, Notification $notification): bool
    {
        try {
            // Check if the notification supports push delivery
            if (!method_exists($notification, 'toPush')) {
                Log::warning('Notification does not support push delivery', [
                    'notification' => get_class($notification),
                ]);
                return false;
            }

            // Get push data from notification
            $pushData = $notification->toPush($notifiable);

            if (empty($pushData)) {
                Log::warning('Notification returned empty push data', [
                    'notification' => get_class($notification),
                ]);
                return false;
            }

            // Get device token from notifiable
            $deviceToken = $this->getDeviceToken($notifiable);

            if (empty($deviceToken)) {
                Log::warning('No device token found for notifiable', [
                    'notification' => get_class($notification),
                    'notifiable' => get_class($notifiable),
                ]);
                return false;
            }

            // Extract title, body, and additional data
            $title = $pushData['title'] ?? $this->config['notification_title'] ?? 'Notification';
            $body = $pushData['body'] ?? $this->config['notification_body'] ?? '';
            $data = $pushData['data'] ?? [];
            $options = $pushData['options'] ?? [];

            // Handle template variables
            $title = $this->replacePlaceholders($title, $notifiable);
            $body = $this->replacePlaceholders($body, $notifiable);

            // Send with fallback support
            $success = $this->manager->sendWithFallback($deviceToken, $title, $body, $data, $options);

            if ($success) {
                Log::info('Push notification sent successfully', [
                    'notification' => get_class($notification),
                    'device_token' => $this->maskDeviceToken($deviceToken),
                ]);
            } else {
                Log::error('Failed to send push notification', [
                    'notification' => get_class($notification),
                    'device_token' => $this->maskDeviceToken($deviceToken),
                ]);
            }

            return $success;

        } catch (\Throwable $e) {
            Log::error('Push channel error', [
                'notification' => get_class($notification),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Re-throw if configured to do so
            if ($this->config['throw_exceptions'] ?? false) {
                throw $e;
            }

            return false;
        }
    }

    /**
     * Send push notification to multiple devices.
     */
    public function sendToMultiple($notifiable, Notification $notification, array $deviceTokens): array
    {
        $results = [];

        foreach ($deviceTokens as $token) {
            // Temporarily set device token on notifiable
            $originalToken = $this->getDeviceToken($notifiable);
            $this->setDeviceToken($notifiable, $token);

            try {
                $results[$token] = $this->send($notifiable, $notification);
            } catch (\Throwable $e) {
                $results[$token] = false;
                Log::error('Push notification failed for device', [
                    'device_token' => $this->maskDeviceToken($token),
                    'error' => $e->getMessage(),
                ]);
            } finally {
                // Restore original token
                $this->setDeviceToken($notifiable, $originalToken);
            }
        }

        return $results;
    }

    /**
     * Send push notification to topic.
     */
    public function sendToTopic(string $topic, Notification $notification): bool
    {
        try {
            if (!method_exists($notification, 'toPush')) {
                return false;
            }

            $pushData = $notification->toPush(null);

            $title = $pushData['title'] ?? $this->config['notification_title'] ?? 'Notification';
            $body = $pushData['body'] ?? $this->config['notification_body'] ?? '';
            $data = $pushData['data'] ?? [];
            $options = $pushData['options'] ?? [];

            return $this->manager->sendToTopic($topic, $title, $body, $data, $options);

        } catch (\Throwable $e) {
            Log::error('Push topic notification error', [
                'topic' => $topic,
                'notification' => get_class($notification),
                'error' => $e->getMessage(),
            ]);

            if ($this->config['throw_exceptions'] ?? false) {
                throw $e;
            }

            return false;
        }
    }

    /**
     * Get device token from notifiable entity.
     */
    protected function getDeviceToken($notifiable): ?string
    {
        // Try different methods to get device token
        if (method_exists($notifiable, 'getPushDeviceToken')) {
            return $notifiable->getPushDeviceToken();
        }

        if (method_exists($notifiable, 'routeNotificationForPush')) {
            return $notifiable->routeNotificationForPush();
        }

        if (property_exists($notifiable, 'push_device_token')) {
            return $notifiable->push_device_token;
        }

        if (property_exists($notifiable, 'device_token')) {
            return $notifiable->device_token;
        }

        return null;
    }

    /**
     * Set device token on notifiable entity.
     */
    protected function setDeviceToken($notifiable, ?string $token): void
    {
        if (method_exists($notifiable, 'setPushDeviceToken')) {
            $notifiable->setPushDeviceToken($token);
        } elseif (property_exists($notifiable, 'push_device_token')) {
            $notifiable->push_device_token = $token;
        } elseif (property_exists($notifiable, 'device_token')) {
            $notifiable->device_token = $token;
        }
    }

    /**
     * Replace placeholders in message templates.
     */
    protected function replacePlaceholders(string $message, $notifiable): string
    {
        $placeholders = [
            '{app_name}' => config('app.name', 'Laravel'),
            '{user_name}' => method_exists($notifiable, 'getName') ? $notifiable->getName() : '',
            '{user_email}' => method_exists($notifiable, 'getEmailForNotifications') ? $notifiable->getEmailForNotifications() : '',
        ];

        return str_replace(array_keys($placeholders), array_values($placeholders), $message);
    }

    /**
     * Mask device token for logging (privacy).
     */
    protected function maskDeviceToken(string $deviceToken): string
    {
        if (strlen($deviceToken) <= 10) {
            return str_repeat('*', strlen($deviceToken));
        }

        return substr($deviceToken, 0, 5) . str_repeat('*', strlen($deviceToken) - 10) . substr($deviceToken, -5);
    }

    /**
     * Get the provider manager instance.
     */
    public function getManager(): PushProviderManager
    {
        return $this->manager;
    }

    /**
     * Get available push providers.
     */
    public function getAvailableProviders(): array
    {
        return $this->manager->getAvailableDrivers();
    }

    /**
     * Verify all push provider credentials.
     */
    public function verifyCredentials(): array
    {
        return $this->manager->verifyAllCredentials();
    }

    /**
     * Get push channel statistics.
     */
    public function getStats(): array
    {
        return $this->manager->getStats();
    }
}