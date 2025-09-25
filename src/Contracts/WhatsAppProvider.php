<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Contracts;

/**
 * Interface for WhatsApp providers
 */
interface WhatsAppProvider
{
    /**
     * Send a WhatsApp message.
     *
     * @param string $to The recipient phone number in E.164 format
     * @param string $message The message content
     * @param array $options Additional provider-specific options
     * @return bool True if the message was sent successfully
     * @throws \WebMonks\Laravel2FA\Exceptions\WhatsAppProviderException
     */
    public function send(string $to, string $message, array $options = []): bool;

    /**
     * Check if a phone number is valid for WhatsApp.
     *
     * @param string $phoneNumber The phone number to validate
     * @return bool True if the phone number is valid
     */
    public function isValidPhoneNumber(string $phoneNumber): bool;

    /**
     * Format a phone number to E.164 standard.
     *
     * @param string $phoneNumber The phone number to format
     * @param string|null $defaultCountryCode The default country code if not provided
     * @return string The formatted phone number
     * @throws \WebMonks\Laravel2FA\Exceptions\InvalidPhoneNumberException
     */
    public function formatPhoneNumber(string $phoneNumber, ?string $defaultCountryCode = null): string;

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
     * Get the maximum message length supported by this provider.
     *
     * @return int The maximum message length in characters
     */
    public function getMaxMessageLength(): int;

    /**
     * Get required configuration keys.
     *
     * @return array Array of required configuration key names
     */
    public function getRequiredConfig(): array;

    /**
     * Send a rich media message (with images, documents, etc.).
     *
     * @param string $to The recipient phone number in E.164 format
     * @param string $message The message content
     * @param array $media Array of media attachments
     * @param array $options Additional provider-specific options
     * @return bool True if the message was sent successfully
     */
    public function sendRichMessage(string $to, string $message, array $media = [], array $options = []): bool;

    /**
     * Send a template message (for WhatsApp Business API).
     *
     * @param string $to The recipient phone number in E.164 format
     * @param string $templateName The template name
     * @param array $parameters Template parameters
     * @param array $options Additional provider-specific options
     * @return bool True if the message was sent successfully
     */
    public function sendTemplate(string $to, string $templateName, array $parameters = [], array $options = []): bool;
}