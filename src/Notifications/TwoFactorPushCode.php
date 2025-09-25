<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use WebMonks\Laravel2FA\Channels\PushChannel;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;

/**
 * Two-Factor Authentication Push Code Notification.
 *
 * Sends push notifications for 2FA approval/denial requests.
 */
class TwoFactorPushCode extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     *
     * @param string $code The two-factor authentication code
     * @param TwoFactorAuthenticatable $authenticatable The authenticatable entity
     * @param array $options Additional options
     */
    public function __construct(
        protected string $code,
        protected TwoFactorAuthenticatable $authenticatable,
        protected array $options = []
    ) {
        $this->onQueue(config('two-factor.push.queue', 'default'));
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param mixed $notifiable
     * @return array
     */
    public function via($notifiable): array
    {
        return [PushChannel::class];
    }

    /**
     * Get the push notification representation.
     *
     * @param mixed $notifiable
     * @return array
     */
    public function toPush($notifiable): array
    {
        $deviceToken = $this->getDeviceToken($notifiable);
        $title = $this->getTitle();
        $body = $this->getBody();
        $data = $this->getPushData($notifiable);

        return [
            'device_token' => $deviceToken,
            'title' => $title,
            'body' => $body,
            'data' => $data,
            'options' => $this->getPushOptions($notifiable),
        ];
    }

    /**
     * Get the push notification title.
     *
     * @return string
     */
    protected function getTitle(): string
    {
        $customTitle = $this->options['title'] ?? null;

        if ($customTitle) {
            return $this->replacePlaceholders($customTitle);
        }

        $configTitle = config('two-factor.push.title');

        if ($configTitle) {
            return $this->replacePlaceholders($configTitle);
        }

        return $this->getDefaultTitle();
    }

    /**
     * Get the default push notification title.
     *
     * @return string
     */
    protected function getDefaultTitle(): string
    {
        return 'Sign-in Request';
    }

    /**
     * Get the push notification body.
     *
     * @return string
     */
    protected function getBody(): string
    {
        $template = $this->getTemplate();
        return $this->replacePlaceholders($template);
    }

    /**
     * Get the push notification template.
     *
     * @return string
     */
    protected function getTemplate(): string
    {
        $customTemplate = $this->options['template'] ?? null;

        if ($customTemplate) {
            return $customTemplate;
        }

        $configTemplate = config('two-factor.push.message_template');

        if ($configTemplate) {
            return $configTemplate;
        }

        return $this->getDefaultTemplate();
    }

    /**
     * Get the default push notification template.
     *
     * @return string
     */
    protected function getDefaultTemplate(): string
    {
        return 'Someone is trying to sign in to your {app_name} account. If this was you, approve the request. If not, deny it immediately.';
    }

    /**
     * Replace placeholders in text.
     *
     * @param string $text Text with placeholders
     * @return string Text with placeholders replaced
     */
    protected function replacePlaceholders(string $text): string
    {
        $appName = config('app.name', 'Application');
        $expiryMinutes = config('two-factor.push.expire_minutes', 5);

        $placeholders = [
            '{code}' => $this->code,
            '{app_name}' => $appName,
            '{expiry_minutes}' => $expiryMinutes,
            '{device_info}' => $this->getDeviceInfo(),
            '{location}' => $this->getLocationInfo(),
            '{ip_address}' => $this->getIpAddress(),
            '{timestamp}' => now()->format('Y-m-d H:i:s'),
        ];

        return str_replace(array_keys($placeholders), array_values($placeholders), $text);
    }

    /**
     * Get device token for the notifiable entity.
     *
     * @param mixed $notifiable
     * @return string
     */
    protected function getDeviceToken($notifiable): string
    {
        // Try to get device token from various sources
        if (method_exists($notifiable, 'getTwoFactorDeviceToken')) {
            $token = $notifiable->getTwoFactorDeviceToken();
            if (!empty($token)) {
                return $token;
            }
        }

        if (isset($notifiable->twoFactorAuth->device_token) && !empty($notifiable->twoFactorAuth->device_token)) {
            return $notifiable->twoFactorAuth->device_token;
        }

        if (isset($notifiable->device_token) && !empty($notifiable->device_token)) {
            return $notifiable->device_token;
        }

        if (isset($notifiable->push_token) && !empty($notifiable->push_token)) {
            return $notifiable->push_token;
        }

        // Check for multiple device tokens (return first active one)
        if (isset($notifiable->deviceTokens) && $notifiable->deviceTokens->isNotEmpty()) {
            $activeToken = $notifiable->deviceTokens->where('active', true)->first();
            if ($activeToken && !empty($activeToken->token)) {
                return $activeToken->token;
            }
        }

        throw new \InvalidArgumentException(
            'No device token found for notifiable entity. Please implement getTwoFactorDeviceToken() method or ensure device_token is available.'
        );
    }

    /**
     * Get push notification data payload.
     *
     * @param mixed $notifiable
     * @return array
     */
    protected function getPushData($notifiable): array
    {
        $data = [
            'type' => 'two_factor_auth',
            'action' => 'approval_request',
            'code' => $this->code,
            'authenticatable_id' => (string) $this->authenticatable->getTwoFactorAuthenticatableId(),
            'authenticatable_type' => get_class($this->authenticatable),
            'timestamp' => now()->toISOString(),
            'expires_at' => now()->addMinutes(config('two-factor.push.expire_minutes', 5))->toISOString(),
            'request_id' => $this->generateRequestId(),
        ];

        // Add device and location information
        $deviceInfo = $this->getDeviceInfo();
        if ($deviceInfo) {
            $data['device_info'] = $deviceInfo;
        }

        $locationInfo = $this->getLocationInfo();
        if ($locationInfo) {
            $data['location'] = $locationInfo;
        }

        $ipAddress = $this->getIpAddress();
        if ($ipAddress) {
            $data['ip_address'] = $ipAddress;
        }

        // Add biometric requirement flag
        if ($this->requiresBiometric()) {
            $data['requires_biometric'] = true;
        }

        // Add custom data from options
        if (isset($this->options['data']) && is_array($this->options['data'])) {
            $data = array_merge($data, $this->options['data']);
        }

        // Add approval URLs for deep linking
        $data['approve_url'] = $this->getApproveUrl();
        $data['deny_url'] = $this->getDenyUrl();

        return $data;
    }

    /**
     * Get push notification options.
     *
     * @param mixed $notifiable
     * @return array
     */
    protected function getPushOptions($notifiable): array
    {
        $options = $this->options['push_options'] ?? [];

        // Determine platform
        $platform = $this->determinePlatform($notifiable);
        $options['platform'] = $platform;

        // Set high priority for authentication requests
        $options['priority'] = 'high';

        // Add platform-specific options
        if ($platform === 'ios') {
            $options = array_merge($options, $this->getIosOptions());
        } elseif ($platform === 'android') {
            $options = array_merge($options, $this->getAndroidOptions());
        }

        // Add biometric options
        if ($this->requiresBiometric()) {
            $options['requires_biometric'] = true;
        }

        // Set expiration
        $expiryMinutes = config('two-factor.push.expire_minutes', 5);
        $options['expiration'] = now()->addMinutes($expiryMinutes)->timestamp;

        // Add category for interactive notifications
        $options['category'] = 'TWO_FACTOR_AUTH';
        $options['thread_id'] = 'two_factor_auth';

        return $options;
    }

    /**
     * Get iOS-specific options.
     *
     * @return array
     */
    protected function getIosOptions(): array
    {
        return [
            'sound' => 'default',
            'badge' => 1,
            'mutable_content' => true,
            'interruption_level' => 'time-sensitive',
            'push_type' => 'alert',
        ];
    }

    /**
     * Get Android-specific options.
     *
     * @return array
     */
    protected function getAndroidOptions(): array
    {
        return [
            'sound' => 'default',
            'priority' => 'high',
            'ttl' => config('two-factor.push.expire_minutes', 5) * 60,
            'collapse_key' => 'two_factor_auth',
        ];
    }

    /**
     * Determine platform from notifiable or device token.
     *
     * @param mixed $notifiable
     * @return string
     */
    protected function determinePlatform($notifiable): string
    {
        // Try to get platform from notifiable
        if (method_exists($notifiable, 'getTwoFactorPlatform')) {
            return $notifiable->getTwoFactorPlatform();
        }

        if (isset($notifiable->twoFactorAuth->platform)) {
            return $notifiable->twoFactorAuth->platform;
        }

        if (isset($notifiable->platform)) {
            return $notifiable->platform;
        }

        // Try to determine from device token format
        $deviceToken = $this->getDeviceToken($notifiable);

        // APNS tokens are 64 hex characters
        if (strlen($deviceToken) === 64 && ctype_xdigit($deviceToken)) {
            return 'ios';
        }

        // FCM tokens are longer and contain various characters
        if (strlen($deviceToken) > 100) {
            return 'android';
        }

        // Default to android for FCM
        return 'android';
    }

    /**
     * Check if biometric authentication is required.
     *
     * @return bool
     */
    protected function requiresBiometric(): bool
    {
        return $this->options['requires_biometric'] ?? config('two-factor.push.requires_biometric', false);
    }

    /**
     * Get device information.
     *
     * @return string|null
     */
    protected function getDeviceInfo(): ?string
    {
        if (isset($this->options['device_info'])) {
            return $this->options['device_info'];
        }

        // Try to build from request
        if (request()) {
            $userAgent = request()->userAgent();
            if ($userAgent) {
                return $this->parseUserAgent($userAgent);
            }
        }

        return null;
    }

    /**
     * Get location information.
     *
     * @return string|null
     */
    protected function getLocationInfo(): ?string
    {
        if (isset($this->options['location'])) {
            return $this->options['location'];
        }

        // This could be enhanced with IP geolocation
        return null;
    }

    /**
     * Get IP address.
     *
     * @return string|null
     */
    protected function getIpAddress(): ?string
    {
        if (isset($this->options['ip_address'])) {
            return $this->options['ip_address'];
        }

        if (request()) {
            return request()->ip();
        }

        return null;
    }

    /**
     * Parse user agent string.
     *
     * @param string $userAgent
     * @return string
     */
    protected function parseUserAgent(string $userAgent): string
    {
        // Simple user agent parsing
        if (strpos($userAgent, 'iPhone') !== false) {
            return 'iPhone';
        } elseif (strpos($userAgent, 'iPad') !== false) {
            return 'iPad';
        } elseif (strpos($userAgent, 'Android') !== false) {
            return 'Android Device';
        } elseif (strpos($userAgent, 'Windows') !== false) {
            return 'Windows Device';
        } elseif (strpos($userAgent, 'Macintosh') !== false) {
            return 'Mac';
        }

        return 'Unknown Device';
    }

    /**
     * Generate unique request ID.
     *
     * @return string
     */
    protected function generateRequestId(): string
    {
        return 'tfa_' . uniqid('', true);
    }

    /**
     * Get approval URL for deep linking.
     *
     * @return string
     */
    protected function getApproveUrl(): string
    {
        $baseUrl = config('two-factor.push.approve_url', config('app.url') . '/two-factor/approve');
        return $baseUrl . '?code=' . $this->code . '&action=approve';
    }

    /**
     * Get denial URL for deep linking.
     *
     * @return string
     */
    protected function getDenyUrl(): string
    {
        $baseUrl = config('two-factor.push.deny_url', config('app.url') . '/two-factor/deny');
        return $baseUrl . '?code=' . $this->code . '&action=deny';
    }

    /**
     * Get the notification's database type.
     *
     * @return string
     */
    public function databaseType(): string
    {
        return 'two-factor-push';
    }

    /**
     * Get the array representation for database storage.
     *
     * @param mixed $notifiable
     * @return array
     */
    public function toDatabase($notifiable): array
    {
        return [
            'type' => 'two_factor_push_code',
            'authenticatable_id' => $this->authenticatable->getTwoFactorAuthenticatableId(),
            'authenticatable_type' => get_class($this->authenticatable),
            'device_token' => $this->maskDeviceToken($this->getDeviceToken($notifiable)),
            'platform' => $this->determinePlatform($notifiable),
            'sent_at' => now()->toISOString(),
            'expires_at' => now()->addMinutes(config('two-factor.push.expire_minutes', 5))->toISOString(),
            'requires_biometric' => $this->requiresBiometric(),
            'request_id' => $this->generateRequestId(),
        ];
    }

    /**
     * Get the array representation for logging.
     *
     * @param mixed $notifiable
     * @return array
     */
    public function toArray($notifiable): array
    {
        return [
            'type' => 'two_factor_push_code',
            'authenticatable_id' => $this->authenticatable->getTwoFactorAuthenticatableId(),
            'authenticatable_type' => get_class($this->authenticatable),
            'device_token' => $this->maskDeviceToken($this->getDeviceToken($notifiable)),
            'platform' => $this->determinePlatform($notifiable),
            'title' => $this->getTitle(),
            'body_length' => strlen($this->getBody()),
            'sent_at' => now()->toISOString(),
        ];
    }

    /**
     * Mask device token for logging (privacy).
     *
     * @param string $deviceToken
     * @return string
     */
    protected function maskDeviceToken(string $deviceToken): string
    {
        if (strlen($deviceToken) <= 10) {
            return str_repeat('*', strlen($deviceToken));
        }

        return substr($deviceToken, 0, 5) . str_repeat('*', strlen($deviceToken) - 10) . substr($deviceToken, -5);
    }
}