<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Contracts;

/**
 * Interface for Push notification providers
 */
interface PushProvider
{
    /**
     * Send a push notification.
     *
     * @param string $deviceToken The device token to send to
     * @param string $title The notification title
     * @param string $body The notification body
     * @param array $data Additional data payload
     * @param array $options Additional provider-specific options
     * @return bool True if the notification was sent successfully
     * @throws \WebMonks\Laravel2FA\Exceptions\PushProviderException
     */
    public function send(string $deviceToken, string $title, string $body, array $data = [], array $options = []): bool;

    /**
     * Send push notification to multiple devices.
     *
     * @param array $deviceTokens Array of device tokens
     * @param string $title The notification title
     * @param string $body The notification body
     * @param array $data Additional data payload
     * @param array $options Additional provider-specific options
     * @return array Array of results for each device token
     * @throws \WebMonks\Laravel2FA\Exceptions\PushProviderException
     */
    public function sendMultiple(array $deviceTokens, string $title, string $body, array $data = [], array $options = []): array;

    /**
     * Send push notification to a topic.
     *
     * @param string $topic The topic to send to
     * @param string $title The notification title
     * @param string $body The notification body
     * @param array $data Additional data payload
     * @param array $options Additional provider-specific options
     * @return bool True if the notification was sent successfully
     * @throws \WebMonks\Laravel2FA\Exceptions\PushProviderException
     */
    public function sendToTopic(string $topic, string $title, string $body, array $data = [], array $options = []): bool;

    /**
     * Validate a device token format.
     *
     * @param string $deviceToken The device token to validate
     * @return bool True if the device token is valid
     */
    public function isValidDeviceToken(string $deviceToken): bool;

    /**
     * Check if the provider is configured.
     *
     * @return bool True if the provider is properly configured
     */
    public function isConfigured(): bool;

    /**
     * Get the provider name.
     *
     * @return string The provider name
     */
    public function getName(): string;

    /**
     * Get the maximum payload size supported by this provider.
     *
     * @return int The maximum payload size in bytes
     */
    public function getMaxPayloadSize(): int;

    /**
     * Get required configuration keys.
     *
     * @return array Array of required configuration key names
     */
    public function getRequiredConfig(): array;

    /**
     * Get supported platforms for this provider.
     *
     * @return array Array of supported platform names (ios, android, web, etc.)
     */
    public function getSupportedPlatforms(): array;

    /**
     * Verify credentials with the provider service.
     *
     * @return bool True if credentials are valid
     */
    public function verifyCredentials(): bool;

    /**
     * Get delivery status for a notification (if supported).
     *
     * @param string $notificationId The notification ID to check
     * @return array|null Delivery status information or null if not supported
     */
    public function getDeliveryStatus(string $notificationId): ?array;

    /**
     * Subscribe device to a topic.
     *
     * @param string $deviceToken The device token
     * @param string $topic The topic to subscribe to
     * @return bool True if subscription was successful
     */
    public function subscribeToTopic(string $deviceToken, string $topic): bool;

    /**
     * Unsubscribe device from a topic.
     *
     * @param string $deviceToken The device token
     * @param string $topic The topic to unsubscribe from
     * @return bool True if unsubscription was successful
     */
    public function unsubscribeFromTopic(string $deviceToken, string $topic): bool;
}