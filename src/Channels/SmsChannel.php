<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Channels;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Notifications\Notification;
use WebMonks\Laravel2FA\Contracts\SmsProvider;
use WebMonks\Laravel2FA\Exceptions\SmsProviderException;

class SmsChannel
{
    /**
     * SMS provider instance.
     */
    protected SmsProvider $smsProvider;

    /**
     * Config repository instance.
     */
    protected Config $config;

    /**
     * Create a new SMS channel instance.
     *
     * @param Container $container
     * @param Config|null $config
     */
    public function __construct(Container $container, ?Config $config = null)
    {
        $this->smsProvider = $container->make(SmsProvider::class);
        $this->config = $config ?? $container->make('config');
    }

    /**
     * Send the given notification.
     *
     * @param mixed $notifiable
     * @param Notification $notification
     * @return bool|null
     */
    public function send($notifiable, Notification $notification): ?bool
    {
        try {
            // Check if notification supports SMS - using a try-catch approach for better mock compatibility
            try {
                $smsData = $notification->toSms($notifiable);
            } catch (\BadMethodCallException $e) {
                // Method doesn't exist on the notification
                return null;
            }

            if (!is_array($smsData) || !isset($smsData['to'], $smsData['message'])) {
                $this->logWarning('Invalid SMS notification data structure', [
                    'notification' => get_class($notification),
                    'notifiable' => get_class($notifiable),
                    'data' => $smsData,
                ]);
                return false;
            }

            $to = $smsData['to'];
            $message = $smsData['message'];
            $options = $smsData['options'] ?? [];

            // Validate phone number
            if (!$this->smsProvider->isValidPhoneNumber($to)) {
                $this->logError('Invalid phone number for SMS notification', [
                    'notification' => get_class($notification),
                    'notifiable' => get_class($notifiable),
                    'phone_number' => $to,
                ]);
                return false;
            }

            // Check if provider is configured
            if (!$this->smsProvider->isConfigured()) {
                $this->logError('SMS provider is not configured', [
                    'provider' => $this->smsProvider->getName(),
                    'notification' => get_class($notification),
                ]);
                return false;
            }

            // Send the SMS
            $sent = $this->smsProvider->send($to, $message, $options);

            if ($sent) {
                $this->logInfo('SMS notification sent successfully', [
                    'provider' => $this->smsProvider->getName(),
                    'notification' => get_class($notification),
                    'notifiable' => get_class($notifiable),
                    'to' => $to,
                    'message_length' => strlen($message),
                ]);
            } else {
                $this->logWarning('SMS notification failed to send', [
                    'provider' => $this->smsProvider->getName(),
                    'notification' => get_class($notification),
                    'notifiable' => get_class($notifiable),
                    'to' => $to,
                ]);
            }

            return $sent;

        } catch (SmsProviderException $e) {
            $this->logError('SMS provider error during notification', [
                'provider' => $e->getProvider(),
                'notification' => get_class($notification),
                'notifiable' => get_class($notifiable),
                'error' => $e->getMessage(),
                'context' => $e->getContext(),
            ]);

            // Re-throw for proper error handling if configured
            if ($this->config->get('two-factor.sms.throw_exceptions', false)) {
                throw $e;
            }

            return false;

        } catch (\Throwable $e) {
            try {
                $providerName = $this->smsProvider->getName();
            } catch (\Throwable) {
                $providerName = 'unknown';
            }

            $this->logError('Unexpected error during SMS notification', [
                'provider' => $providerName,
                'notification' => get_class($notification),
                'notifiable' => get_class($notifiable),
                'error' => $e->getMessage(),
                'exception' => get_class($e),
            ]);

            // Re-throw for proper error handling if configured
            if ($this->config->get('two-factor.sms.throw_exceptions', false)) {
                throw $e;
            }

            return false;
        }
    }

    /**
     * Get the SMS provider instance.
     *
     * @return SmsProvider
     */
    public function getProvider(): SmsProvider
    {
        return $this->smsProvider;
    }

    /**
     * Log error information.
     *
     * @param string $message Log message
     * @param array $context Log context
     */
    protected function logError(string $message, array $context = []): void
    {
        try {
            if (function_exists('app')) {
                app('log')->error("[SMS Channel] {$message}", $context);
            }
        } catch (\Throwable) {
            // Ignore logging errors in test environment
        }
    }

    /**
     * Log info information.
     *
     * @param string $message Log message
     * @param array $context Log context
     */
    protected function logInfo(string $message, array $context = []): void
    {
        try {
            if (function_exists('app')) {
                app('log')->info("[SMS Channel] {$message}", $context);
            }
        } catch (\Throwable) {
            // Ignore logging errors in test environment
        }
    }

    /**
     * Log warning information.
     *
     * @param string $message Log message
     * @param array $context Log context
     */
    protected function logWarning(string $message, array $context = []): void
    {
        try {
            if (function_exists('app')) {
                app('log')->warning("[SMS Channel] {$message}", $context);
            }
        } catch (\Throwable) {
            // Ignore logging errors in test environment
        }
    }
}