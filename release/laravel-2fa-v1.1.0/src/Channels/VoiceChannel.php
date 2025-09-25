<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Contracts\VoiceProvider;
use WebMonks\Laravel2FA\Exceptions\VoiceProviderException;

/**
 * Voice notification channel for Laravel notifications.
 */
class VoiceChannel
{
    protected VoiceProvider $voiceProvider;

    public function __construct(VoiceProvider $voiceProvider)
    {
        $this->voiceProvider = $voiceProvider;
    }

    /**
     * Send the given notification.
     *
     * @param mixed $notifiable
     * @param \Illuminate\Notifications\Notification $notification
     * @return void
     * @throws VoiceProviderException
     */
    public function send($notifiable, Notification $notification): void
    {
        if (!method_exists($notification, 'toVoice')) {
            throw new \InvalidArgumentException('Notification must implement toVoice method');
        }

        // Check if Voice is enabled
        if (!config('two-factor.voice.enabled', false)) {
            Log::warning('Voice channel disabled, skipping notification', [
                'notification' => get_class($notification),
                'notifiable_id' => $notifiable->getKey(),
            ]);
            return;
        }

        // Check if provider is configured
        if (!$this->voiceProvider->isConfigured()) {
            $missingConfig = $this->voiceProvider->getRequiredConfig();

            Log::error('Voice provider not configured', [
                'provider' => $this->voiceProvider->getName(),
                'missing_config' => $missingConfig,
                'notification' => get_class($notification),
            ]);

            if (config('two-factor.voice.throw_exceptions', false)) {
                throw VoiceProviderException::missingConfiguration(
                    $this->voiceProvider->getName(),
                    $missingConfig
                );
            }

            return;
        }

        try {
            $voiceData = $notification->toVoice($notifiable);

            $to = $voiceData['to'] ?? null;
            $message = $voiceData['message'] ?? '';
            $options = $voiceData['options'] ?? [];

            if (empty($to)) {
                throw new \InvalidArgumentException('Voice notification must specify "to" phone number');
            }

            if (empty($message)) {
                throw new \InvalidArgumentException('Voice notification must specify "message" content');
            }

            // Log the attempt
            Log::info('Making voice call notification', [
                'provider' => $this->voiceProvider->getName(),
                'to' => $this->maskPhoneNumber($to),
                'message_length' => strlen($message),
                'notification' => get_class($notification),
                'notifiable_id' => $notifiable->getKey(),
                'options' => $this->sanitizeOptionsForLogging($options),
            ]);

            // Make the call
            $callInitiated = $this->voiceProvider->call($to, $message, $options);

            if (!$callInitiated) {
                Log::error('Voice notification call failed to initiate', [
                    'provider' => $this->voiceProvider->getName(),
                    'to' => $this->maskPhoneNumber($to),
                    'notification' => get_class($notification),
                ]);

                if (config('two-factor.voice.throw_exceptions', false)) {
                    throw new VoiceProviderException(
                        'Failed to initiate voice call notification',
                        $this->voiceProvider->getName()
                    );
                }
            } else {
                Log::info('Voice notification call initiated successfully', [
                    'provider' => $this->voiceProvider->getName(),
                    'to' => $this->maskPhoneNumber($to),
                    'notification' => get_class($notification),
                ]);

                // If we have a call ID from the provider response, we could store it
                // for status tracking (implementation would depend on the provider)
            }

        } catch (VoiceProviderException $e) {
            Log::error('Voice provider error', [
                'provider' => $e->getProvider(),
                'error' => $e->getMessage(),
                'context' => $e->getContext(),
                'notification' => get_class($notification),
            ]);

            if (config('two-factor.voice.throw_exceptions', false)) {
                throw $e;
            }

        } catch (\Throwable $e) {
            Log::error('Unexpected voice notification error', [
                'provider' => $this->voiceProvider->getName(),
                'error' => $e->getMessage(),
                'notification' => get_class($notification),
                'trace' => $e->getTraceAsString(),
            ]);

            if (config('two-factor.voice.throw_exceptions', false)) {
                throw new VoiceProviderException(
                    'Unexpected error making voice call notification: ' . $e->getMessage(),
                    $this->voiceProvider->getName(),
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

    /**
     * Sanitize options array for logging (remove sensitive data).
     */
    protected function sanitizeOptionsForLogging(array $options): array
    {
        $sanitized = $options;

        // Remove or mask sensitive data
        $sensitiveKeys = [
            'status_callback', 'webhook_url', 'api_key', 'token', 'sid',
            'password', 'secret', 'auth_token', 'access_token'
        ];

        foreach ($sensitiveKeys as $key) {
            if (isset($sanitized[$key])) {
                $sanitized[$key] = '***REDACTED***';
            }
        }

        return $sanitized;
    }

    /**
     * Get the voice provider instance.
     */
    public function getVoiceProvider(): VoiceProvider
    {
        return $this->voiceProvider;
    }

    /**
     * Set a different voice provider.
     */
    public function setVoiceProvider(VoiceProvider $voiceProvider): void
    {
        $this->voiceProvider = $voiceProvider;
    }
}