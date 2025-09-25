<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use WebMonks\Laravel2FA\Channels\VoiceChannel;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;

/**
 * Voice notification for two-factor authentication codes.
 */
class TwoFactorVoiceCode extends Notification implements ShouldQueue
{
    use Queueable;

    protected string $code;
    protected TwoFactorAuthenticatable $user;
    protected array $options;

    public function __construct(string $code, TwoFactorAuthenticatable $user, array $options = [])
    {
        $this->code = $code;
        $this->user = $user;
        $this->options = $options;

        // Set queue configuration
        $this->onQueue(config('two-factor.voice.queue_name', 'default'));
    }

    /**
     * Get the notification's delivery channels.
     */
    public function via($notifiable): array
    {
        return [VoiceChannel::class];
    }

    /**
     * Get the Voice representation of the notification.
     */
    public function toVoice($notifiable): array
    {
        $phoneNumber = $this->getPhoneNumber($notifiable);
        $message = $this->buildMessage();

        return [
            'to' => $phoneNumber,
            'message' => $message,
            'options' => $this->buildOptions(),
        ];
    }

    /**
     * Get the phone number for the notification.
     */
    protected function getPhoneNumber($notifiable): string
    {
        if (method_exists($notifiable, 'getTwoFactorPhoneNumber')) {
            return $notifiable->getTwoFactorPhoneNumber();
        }

        if (isset($notifiable->phone_number)) {
            return $notifiable->phone_number;
        }

        if (isset($notifiable->phone)) {
            return $notifiable->phone;
        }

        throw new \InvalidArgumentException('No phone number available for Voice notification');
    }

    /**
     * Build the voice message.
     */
    protected function buildMessage(): string
    {
        $template = config('two-factor.voice.message_template',
            'Hello, your {app_name} verification code is: {code}. I repeat, your verification code is: {code}. This code expires in {expiry_minutes} minutes.'
        );

        $appName = config('app.name', 'Laravel');
        $expiryMinutes = config('two-factor.voice.expire_minutes', 10);

        // Replace placeholders
        $message = strtr($template, [
            '{app_name}' => $appName,
            '{code}' => $this->spellOutCode($this->code),
            '{expiry_minutes}' => $expiryMinutes,
        ]);

        return $message;
    }

    /**
     * Spell out the verification code for clearer voice synthesis.
     */
    protected function spellOutCode(string $code): string
    {
        $digits = str_split($code);
        $spokenDigits = [];

        foreach ($digits as $digit) {
            $spokenDigits[] = $this->digitToWord($digit);
        }

        return implode(' ', $spokenDigits);
    }

    /**
     * Convert digit to spoken word.
     */
    protected function digitToWord(string $digit): string
    {
        $digitMap = [
            '0' => 'zero',
            '1' => 'one',
            '2' => 'two',
            '3' => 'three',
            '4' => 'four',
            '5' => 'five',
            '6' => 'six',
            '7' => 'seven',
            '8' => 'eight',
            '9' => 'nine',
        ];

        return $digitMap[$digit] ?? $digit;
    }

    /**
     * Build additional options for the Voice provider.
     */
    protected function buildOptions(): array
    {
        $options = $this->options;

        // Add voice settings from config
        $voiceSettings = config('two-factor.voice.voice_settings', []);
        $options = array_merge($voiceSettings, $options);

        // Add tracking information
        $options['notification_id'] = $this->id ?? uniqid('voice_', true);
        $options['user_id'] = $this->user->getTwoFactorAuthenticatableId();
        $options['timestamp'] = now()->toISOString();

        // Add any status callback URLs if configured
        if ($webhookUrl = config('two-factor.voice.webhook_url')) {
            $options['status_callback'] = $webhookUrl;
        }

        // Set timeout for the call
        $options['timeout'] = $options['timeout'] ?? 30; // 30 seconds

        // Enable answering machine detection if configured
        $options['machine_detection'] = $options['machine_detection'] ?? 'DetectMessageEnd';

        return $options;
    }

    /**
     * Get the notification's delivery delay.
     */
    public function withDelay($notifiable): ?\DateTimeInterface
    {
        // Check for throttling
        $throttleMinutes = config('two-factor.voice.throttle_minutes', 2);

        if ($throttleMinutes > 0) {
            // This would need to be implemented with rate limiting logic
            // For now, we'll return no delay
            return null;
        }

        return null;
    }

    /**
     * Determine if the notification should be sent.
     */
    public function shouldSend($notifiable, string $channel): bool
    {
        // Check if Voice is enabled
        if (!config('two-factor.voice.enabled', false)) {
            return false;
        }

        // Check if the notifiable has a phone number
        try {
            $this->getPhoneNumber($notifiable);
            return true;
        } catch (\InvalidArgumentException $e) {
            return false;
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        // Log the failure
        \Log::error('Voice 2FA notification failed', [
            'user_id' => $this->user->getTwoFactorAuthenticatableId(),
            'code' => substr($this->code, 0, 2) . '****', // Partially mask the code
            'error' => $exception->getMessage(),
        ]);

        // You could also trigger a fallback notification here
        // For example, send an SMS or email instead
    }

    /**
     * Get the notification's retry settings.
     */
    public function retryUntil(): \DateTime
    {
        // Retry for 3 minutes (voice calls are time-sensitive)
        return now()->addMinutes(3);
    }

    /**
     * Calculate the number of seconds to wait before retrying.
     */
    public function backoff(): array
    {
        // Shorter backoff for voice calls: 15 seconds, 30 seconds
        return [15, 30];
    }
}