<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Contracts\WhatsAppProvider;
use WebMonks\Laravel2FA\Exceptions\WhatsAppProviderException;

/**
 * WhatsApp notification channel for Laravel notifications.
 */
class WhatsAppChannel
{
    protected WhatsAppProvider $whatsappProvider;

    public function __construct(WhatsAppProvider $whatsappProvider)
    {
        $this->whatsappProvider = $whatsappProvider;
    }

    /**
     * Send the given notification.
     *
     * @param mixed $notifiable
     * @param \Illuminate\Notifications\Notification $notification
     * @return void
     * @throws WhatsAppProviderException
     */
    public function send($notifiable, Notification $notification): void
    {
        if (!method_exists($notification, 'toWhatsApp')) {
            throw new \InvalidArgumentException('Notification must implement toWhatsApp method');
        }

        // Check if WhatsApp is enabled
        if (!config('two-factor.whatsapp.enabled', false)) {
            Log::warning('WhatsApp channel disabled, skipping notification', [
                'notification' => get_class($notification),
                'notifiable_id' => $notifiable->getKey(),
            ]);
            return;
        }

        // Check if provider is configured
        if (!$this->whatsappProvider->isConfigured()) {
            $missingConfig = $this->whatsappProvider->getRequiredConfig();

            Log::error('WhatsApp provider not configured', [
                'provider' => $this->whatsappProvider->getName(),
                'missing_config' => $missingConfig,
                'notification' => get_class($notification),
            ]);

            if (config('two-factor.whatsapp.throw_exceptions', false)) {
                throw WhatsAppProviderException::missingConfiguration(
                    $this->whatsappProvider->getName(),
                    $missingConfig
                );
            }

            return;
        }

        try {
            $whatsappData = $notification->toWhatsApp($notifiable);

            $to = $whatsappData['to'] ?? null;
            $message = $whatsappData['message'] ?? '';
            $options = $whatsappData['options'] ?? [];

            if (empty($to)) {
                throw new \InvalidArgumentException('WhatsApp notification must specify "to" phone number');
            }

            if (empty($message)) {
                throw new \InvalidArgumentException('WhatsApp notification must specify "message" content');
            }

            // Log the attempt
            Log::info('Sending WhatsApp notification', [
                'provider' => $this->whatsappProvider->getName(),
                'to' => $this->maskPhoneNumber($to),
                'message_length' => strlen($message),
                'notification' => get_class($notification),
                'notifiable_id' => $notifiable->getKey(),
            ]);

            // Send the message
            $sent = $this->whatsappProvider->send($to, $message, $options);

            if (!$sent) {
                Log::error('WhatsApp notification failed to send', [
                    'provider' => $this->whatsappProvider->getName(),
                    'to' => $this->maskPhoneNumber($to),
                    'notification' => get_class($notification),
                ]);

                if (config('two-factor.whatsapp.throw_exceptions', false)) {
                    throw new WhatsAppProviderException(
                        'Failed to send WhatsApp notification',
                        $this->whatsappProvider->getName()
                    );
                }
            } else {
                Log::info('WhatsApp notification sent successfully', [
                    'provider' => $this->whatsappProvider->getName(),
                    'to' => $this->maskPhoneNumber($to),
                    'notification' => get_class($notification),
                ]);
            }

        } catch (WhatsAppProviderException $e) {
            Log::error('WhatsApp provider error', [
                'provider' => $e->getProvider(),
                'error' => $e->getMessage(),
                'context' => $e->getContext(),
                'notification' => get_class($notification),
            ]);

            if (config('two-factor.whatsapp.throw_exceptions', false)) {
                throw $e;
            }

        } catch (\Throwable $e) {
            Log::error('Unexpected WhatsApp notification error', [
                'provider' => $this->whatsappProvider->getName(),
                'error' => $e->getMessage(),
                'notification' => get_class($notification),
                'trace' => $e->getTraceAsString(),
            ]);

            if (config('two-factor.whatsapp.throw_exceptions', false)) {
                throw new WhatsAppProviderException(
                    'Unexpected error sending WhatsApp notification: ' . $e->getMessage(),
                    $this->whatsappProvider->getName(),
                    ['original_exception' => $e],
                    $e
                );
            }
        }
    }

    /**
     * Mask phone number for logging (privacy).
     */
    protected function maskPhoneNumber(string $phoneNumber): string
    {
        if (strlen($phoneNumber) <= 4) {
            return str_repeat('*', strlen($phoneNumber));
        }

        return substr($phoneNumber, 0, 3) . str_repeat('*', strlen($phoneNumber) - 6) . substr($phoneNumber, -3);
    }
}