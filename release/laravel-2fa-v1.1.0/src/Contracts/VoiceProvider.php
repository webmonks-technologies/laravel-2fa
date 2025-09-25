<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Contracts;

/**
 * Interface for Voice call providers
 */
interface VoiceProvider
{
    /**
     * Make a voice call.
     *
     * @param string $to The recipient phone number in E.164 format
     * @param string $message The message to speak
     * @param array $options Additional provider-specific options
     * @return bool True if the call was initiated successfully
     * @throws \WebMonks\Laravel2FA\Exceptions\VoiceProviderException
     */
    public function call(string $to, string $message, array $options = []): bool;

    /**
     * Check if a phone number is valid for voice calls.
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
     * Get supported voice languages.
     *
     * @return array Array of supported language codes
     */
    public function getSupportedLanguages(): array;

    /**
     * Get supported voice types.
     *
     * @return array Array of supported voice types
     */
    public function getSupportedVoices(): array;

    /**
     * Get call status (if supported).
     *
     * @param string $callId The call ID to check
     * @return array|null Call status information or null if not supported
     */
    public function getCallStatus(string $callId): ?array;
}