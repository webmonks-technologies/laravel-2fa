<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use WebMonks\Laravel2FA\Channels\SmsChannel;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;

class TwoFactorSmsCode extends Notification implements ShouldQueue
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
        $this->onQueue(config('two-factor.sms.queue', 'default'));
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param mixed $notifiable
     * @return array
     */
    public function via($notifiable): array
    {
        return [SmsChannel::class];
    }

    /**
     * Get the SMS representation of the notification.
     *
     * @param mixed $notifiable
     * @return array
     */
    public function toSms($notifiable): array
    {
        $message = $this->generateMessage();
        $phoneNumber = $this->getPhoneNumber($notifiable);

        return [
            'to' => $phoneNumber,
            'message' => $message,
            'options' => $this->getSmsOptions(),
        ];
    }

    /**
     * Generate the SMS message content.
     *
     * @return string
     */
    protected function generateMessage(): string
    {
        $template = $this->getTemplate();
        $appName = config('app.name', 'Application');
        $expiryMinutes = config('two-factor.sms.expire_minutes', 10);

        return str_replace(
            ['{code}', '{app_name}', '{expiry_minutes}'],
            [$this->code, $appName, $expiryMinutes],
            $template
        );
    }

    /**
     * Get the SMS message template.
     *
     * @return string
     */
    protected function getTemplate(): string
    {
        $customTemplate = $this->options['template'] ?? null;

        if ($customTemplate) {
            return $customTemplate;
        }

        $configTemplate = config('two-factor.sms.message_template');

        if ($configTemplate) {
            return $configTemplate;
        }

        return $this->getDefaultTemplate();
    }

    /**
     * Get the default SMS message template.
     *
     * @return string
     */
    protected function getDefaultTemplate(): string
    {
        return 'Your {app_name} verification code is: {code}. This code expires in {expiry_minutes} minutes. Do not share this code with anyone.';
    }

    /**
     * Get the phone number for the notifiable entity.
     *
     * @param mixed $notifiable
     * @return string
     */
    protected function getPhoneNumber($notifiable): string
    {
        // Try to get phone number from various sources
        if (method_exists($notifiable, 'getTwoFactorPhoneNumber')) {
            $phone = $notifiable->getTwoFactorPhoneNumber();
            if (!empty($phone)) {
                return $phone;
            }
        }

        if (isset($notifiable->twoFactorAuth->phone_number) && !empty($notifiable->twoFactorAuth->phone_number)) {
            return $notifiable->twoFactorAuth->phone_number;
        }

        if (isset($notifiable->phone_number) && !empty($notifiable->phone_number)) {
            return $notifiable->phone_number;
        }

        if (isset($notifiable->phone) && !empty($notifiable->phone)) {
            return $notifiable->phone;
        }

        if (isset($notifiable->mobile) && !empty($notifiable->mobile)) {
            return $notifiable->mobile;
        }

        throw new \InvalidArgumentException(
            'No phone number found for notifiable entity. Please implement getTwoFactorPhoneNumber() method or ensure phone_number is available.'
        );
    }

    /**
     * Get SMS-specific options.
     *
     * @return array
     */
    protected function getSmsOptions(): array
    {
        $options = $this->options['sms_options'] ?? [];

        // Add default options
        return array_merge([
            'validity_period' => config('two-factor.sms.expire_minutes', 10) * 60,
            'smart_encoding' => true,
        ], $options);
    }

    /**
     * Get the notification's database type.
     *
     * @return string
     */
    public function databaseType(): string
    {
        return 'two-factor-sms';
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
            'type' => 'two_factor_sms_code',
            'authenticatable_id' => $this->authenticatable->getTwoFactorAuthenticatableId(),
            'authenticatable_type' => get_class($this->authenticatable),
            'phone_number' => $this->getPhoneNumber($notifiable),
            'code_length' => strlen($this->code),
            'sent_at' => now()->toISOString(),
            'expires_at' => now()->addMinutes(config('two-factor.sms.expire_minutes', 10))->toISOString(),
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
            'type' => 'two_factor_sms_code',
            'authenticatable_id' => $this->authenticatable->getTwoFactorAuthenticatableId(),
            'authenticatable_type' => get_class($this->authenticatable),
            'phone_number' => $this->getPhoneNumber($notifiable),
            'message_length' => strlen($this->generateMessage()),
            'sent_at' => now()->toISOString(),
        ];
    }
}