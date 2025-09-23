<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers\Sms;

use WebMonks\Laravel2FA\Contracts\SmsProvider;
use WebMonks\Laravel2FA\Exceptions\InvalidPhoneNumberException;
use WebMonks\Laravel2FA\Exceptions\SmsProviderException;
use WebMonks\Laravel2FA\Utilities\PhoneNumberFormatter;

abstract class AbstractSmsProvider implements SmsProvider
{
    /**
     * Provider configuration.
     */
    protected array $config;

    /**
     * Create a new SMS provider instance.
     *
     * @param array $config Provider configuration
     */
    public function __construct(array $config = [])
    {
        $this->config = $config;
        $this->validateConfiguration();
    }

    /**
     * {@inheritdoc}
     */
    public function isValidPhoneNumber(string $phoneNumber): bool
    {
        return PhoneNumberFormatter::isValid($phoneNumber, $this->getDefaultCountryCode());
    }

    /**
     * {@inheritdoc}
     */
    public function formatPhoneNumber(string $phoneNumber, ?string $defaultCountryCode = null): string
    {
        try {
            return PhoneNumberFormatter::format(
                $phoneNumber,
                $defaultCountryCode ?? $this->getDefaultCountryCode()
            );
        } catch (InvalidPhoneNumberException $e) {
            throw $e;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function isConfigured(): bool
    {
        $required = $this->getRequiredConfig();
        foreach ($required as $key) {
            if (empty($this->config[$key])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Get configuration value.
     *
     * @param string $key Configuration key
     * @param mixed $default Default value if key not found
     * @return mixed Configuration value
     */
    protected function getConfig(string $key, mixed $default = null): mixed
    {
        return $this->config[$key] ?? $default;
    }

    /**
     * Get the default country code for phone number formatting.
     *
     * @return string|null Default country code
     */
    protected function getDefaultCountryCode(): ?string
    {
        return $this->getConfig('default_country_code');
    }

    /**
     * Validate that all required configuration is present.
     *
     * @throws SmsProviderException
     */
    protected function validateConfiguration(): void
    {
        $required = $this->getRequiredConfig();
        $missing = [];

        foreach ($required as $key) {
            if (empty($this->config[$key])) {
                $missing[] = $key;
            }
        }

        if (!empty($missing)) {
            throw SmsProviderException::missingConfiguration($this->getName(), $missing);
        }
    }

    /**
     * Prepare phone number for sending.
     *
     * @param string $phoneNumber The phone number
     * @return string Formatted phone number
     * @throws InvalidPhoneNumberException
     */
    protected function preparePhoneNumber(string $phoneNumber): string
    {
        return $this->formatPhoneNumber($phoneNumber);
    }

    /**
     * Prepare message for sending.
     *
     * @param string $message The message content
     * @return string Prepared message
     * @throws SmsProviderException
     */
    protected function prepareMessage(string $message): string
    {
        $maxLength = $this->getMaxMessageLength();

        $messageLength = strlen($message);
        if ($messageLength > $maxLength) {
            throw new SmsProviderException(
                "Message length ({$messageLength}) exceeds maximum allowed length ({$maxLength}) for provider {$this->getName()}",
                $this->getName(),
                ['message_length' => $messageLength, 'max_length' => $maxLength]
            );
        }

        return $message;
    }

    /**
     * Handle API errors and convert them to SMS provider exceptions.
     *
     * @param \Throwable $e The original exception
     * @param array $context Additional context
     * @throws SmsProviderException
     */
    protected function handleApiError(\Throwable $e, array $context = []): void
    {
        throw SmsProviderException::apiError(
            $this->getName(),
            $e->getMessage(),
            array_merge($context, ['original_exception' => get_class($e)])
        );
    }

    /**
     * Log debug information if logging is enabled.
     *
     * @param string $message Log message
     * @param array $context Log context
     */
    protected function logDebug(string $message, array $context = []): void
    {
        if ($this->getConfig('debug', false) && function_exists('app')) {
            try {
                app('log')->debug("[SMS:{$this->getName()}] {$message}", $context);
            } catch (\Throwable) {
                // Ignore logging errors in test environment
            }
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
        if (function_exists('app')) {
            try {
                app('log')->info("[SMS:{$this->getName()}] {$message}", $context);
            } catch (\Throwable) {
                // Ignore logging errors in test environment
            }
        }
    }

    /**
     * Log error information.
     *
     * @param string $message Log message
     * @param array $context Log context
     */
    protected function logError(string $message, array $context = []): void
    {
        if (function_exists('app')) {
            try {
                app('log')->error("[SMS:{$this->getName()}] {$message}", $context);
            } catch (\Throwable) {
                // Ignore logging errors in test environment
            }
        }
    }
}