<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers\WhatsApp;

use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Contracts\WhatsAppProvider;
use WebMonks\Laravel2FA\Exceptions\InvalidPhoneNumberException;
use WebMonks\Laravel2FA\Exceptions\WhatsAppProviderException;
use WebMonks\Laravel2FA\Utilities\PhoneNumberFormatter;

/**
 * Abstract base class for WhatsApp providers.
 */
abstract class AbstractWhatsAppProvider implements WhatsAppProvider
{
    protected array $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    /**
     * {@inheritdoc}
     */
    public function isValidPhoneNumber(string $phoneNumber): bool
    {
        try {
            $this->formatPhoneNumber($phoneNumber);
            return true;
        } catch (InvalidPhoneNumberException $e) {
            return false;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function formatPhoneNumber(string $phoneNumber, ?string $defaultCountryCode = null): string
    {
        $defaultCountryCode = $defaultCountryCode ?? $this->config['default_country_code'] ?? 'US';

        try {
            return PhoneNumberFormatter::format($phoneNumber, $defaultCountryCode);
        } catch (InvalidPhoneNumberException $e) {
            throw WhatsAppProviderException::invalidPhoneNumber($phoneNumber, $this->getName());
        }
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
    public function sendRichMessage(string $to, string $message, array $media = [], array $options = []): bool
    {
        // Default implementation falls back to regular text message
        // Providers can override this to support rich media
        return $this->send($to, $message, $options);
    }

    /**
     * {@inheritdoc}
     */
    public function sendTemplate(string $to, string $templateName, array $parameters = [], array $options = []): bool
    {
        // Default implementation throws unsupported exception
        // Providers should override this to support template messages
        throw WhatsAppProviderException::unsupportedFeature($this->getName(), 'template messages');
    }

    /**
     * Prepare the phone number for sending.
     *
     * @param string $phoneNumber The phone number to prepare
     * @return string The prepared phone number
     * @throws WhatsAppProviderException
     */
    protected function preparePhoneNumber(string $phoneNumber): string
    {
        try {
            return $this->formatPhoneNumber($phoneNumber);
        } catch (InvalidPhoneNumberException $e) {
            throw WhatsAppProviderException::invalidPhoneNumber($phoneNumber, $this->getName());
        }
    }

    /**
     * Prepare the message for sending.
     *
     * @param string $message The message to prepare
     * @return string The prepared message
     * @throws WhatsAppProviderException
     */
    protected function prepareMessage(string $message): string
    {
        $maxLength = $this->getMaxMessageLength();

        if (strlen($message) > $maxLength) {
            throw WhatsAppProviderException::messageTooLong(
                $this->getName(),
                strlen($message),
                $maxLength
            );
        }

        return trim($message);
    }

    /**
     * Handle API errors and throw appropriate exceptions.
     *
     * @param \Throwable $exception The original exception
     * @param array $context Additional context
     * @throws WhatsAppProviderException
     */
    protected function handleApiError(\Throwable $exception, array $context = []): void
    {
        $this->logError('WhatsApp API error', [
            'provider' => $this->getName(),
            'error' => $exception->getMessage(),
            'context' => $context,
        ]);

        throw WhatsAppProviderException::apiError(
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
                'service' => 'two-factor-whatsapp',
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
            'service' => 'two-factor-whatsapp',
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
            'service' => 'two-factor-whatsapp',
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
     * @throws WhatsAppProviderException If configuration is missing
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
            throw WhatsAppProviderException::missingConfiguration($this->getName(), $missingKeys);
        }
    }
}