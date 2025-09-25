<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Contracts;

interface SmsProvider
{
    /**
     * Send an SMS message.
     *
     * @param string $to The recipient phone number in E.164 format
     * @param string $message The message to send
     * @param array $options Additional provider-specific options
     * @return bool True if the message was sent successfully
     * @throws \WebMonks\Laravel2FA\Exceptions\SmsProviderException
     */
    public function send(string $to, string $message, array $options = []): bool;

    /**
     * Validate a phone number format.
     *
     * @param string $phoneNumber The phone number to validate
     * @return bool True if the phone number is valid
     */
    public function isValidPhoneNumber(string $phoneNumber): bool;

    /**
     * Format a phone number to E.164 format.
     *
     * @param string $phoneNumber The phone number to format
     * @param string|null $defaultCountryCode The default country code if not present in the number
     * @return string The formatted phone number
     * @throws \WebMonks\Laravel2FA\Exceptions\InvalidPhoneNumberException
     */
    public function formatPhoneNumber(string $phoneNumber, ?string $defaultCountryCode = null): string;

    /**
     * Check if the provider is properly configured.
     *
     * @return bool True if the provider is configured
     */
    public function isConfigured(): bool;

    /**
     * Get the provider name.
     *
     * @return string The provider name
     */
    public function getName(): string;

    /**
     * Get the maximum message length supported by the provider.
     *
     * @return int Maximum message length in characters
     */
    public function getMaxMessageLength(): int;

    /**
     * Get provider-specific configuration requirements.
     *
     * @return array Array of required configuration keys
     */
    public function getRequiredConfig(): array;
}