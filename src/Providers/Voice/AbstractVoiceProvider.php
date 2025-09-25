<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers\Voice;

use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Contracts\VoiceProvider;
use WebMonks\Laravel2FA\Exceptions\InvalidPhoneNumberException;
use WebMonks\Laravel2FA\Exceptions\VoiceProviderException;
use WebMonks\Laravel2FA\Utilities\PhoneNumberFormatter;

/**
 * Abstract base class for Voice providers.
 */
abstract class AbstractVoiceProvider implements VoiceProvider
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
            throw VoiceProviderException::invalidPhoneNumber($phoneNumber, $this->getName());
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
    public function getSupportedLanguages(): array
    {
        // Default supported languages - providers can override
        return [
            'en-US' => 'English (US)',
            'en-GB' => 'English (UK)',
            'es-ES' => 'Spanish (Spain)',
            'es-MX' => 'Spanish (Mexico)',
            'fr-FR' => 'French (France)',
            'de-DE' => 'German (Germany)',
            'it-IT' => 'Italian (Italy)',
            'pt-BR' => 'Portuguese (Brazil)',
            'ja-JP' => 'Japanese (Japan)',
            'ko-KR' => 'Korean (South Korea)',
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function getSupportedVoices(): array
    {
        // Default supported voices - providers can override
        return [
            'woman' => 'Woman',
            'man' => 'Man',
            'alice' => 'Alice (Enhanced)',
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function getCallStatus(string $callId): ?array
    {
        // Default implementation returns null - providers should override
        return null;
    }

    /**
     * Prepare the phone number for calling.
     *
     * @param string $phoneNumber The phone number to prepare
     * @return string The prepared phone number
     * @throws VoiceProviderException
     */
    protected function preparePhoneNumber(string $phoneNumber): string
    {
        try {
            return $this->formatPhoneNumber($phoneNumber);
        } catch (InvalidPhoneNumberException $e) {
            throw VoiceProviderException::invalidPhoneNumber($phoneNumber, $this->getName());
        }
    }

    /**
     * Prepare the message for voice synthesis.
     *
     * @param string $message The message to prepare
     * @return string The prepared message
     * @throws VoiceProviderException
     */
    protected function prepareMessage(string $message): string
    {
        $maxLength = $this->getMaxMessageLength();

        if (strlen($message) > $maxLength) {
            throw VoiceProviderException::messageTooLong(
                $this->getName(),
                strlen($message),
                $maxLength
            );
        }

        // Clean up the message for voice synthesis
        $message = trim($message);

        // Replace some common patterns to make voice more natural
        $message = str_replace([
            '&', '@', '#', '$', '%', '^', '*', '(', ')', '-', '_', '=', '+',
            '[', ']', '{', '}', '|', '\\', ':', ';', '"', "'", '<', '>', ',', '.', '?', '/',
        ], [
            ' and ', ' at ', ' hash ', ' dollar ', ' percent ', ' caret ', ' star ',
            ' ', ' ', ' ', ' ', ' equals ', ' plus ',
            ' ', ' ', ' ', ' ', ' ', ' ', ' ', ' ', ' ', ' ', ' ', ' ', ' ', ' ', ' ',
        ], $message);

        // Replace multiple spaces with single space
        $message = preg_replace('/\s+/', ' ', $message);

        return trim($message);
    }

    /**
     * Prepare voice settings from configuration and options.
     *
     * @param array $options Additional options
     * @return array Prepared voice settings
     */
    protected function prepareVoiceSettings(array $options = []): array
    {
        $settings = [
            'language' => $options['language'] ?? $this->config['voice_settings']['language'] ?? 'en-US',
            'voice' => $options['voice'] ?? $this->config['voice_settings']['voice'] ?? 'woman',
            'speed' => $options['speed'] ?? $this->config['voice_settings']['speed'] ?? 1.0,
            'repeat_count' => $options['repeat_count'] ?? $this->config['voice_settings']['repeat_count'] ?? 2,
        ];

        // Validate speed
        $settings['speed'] = max(0.5, min(2.0, (float) $settings['speed']));

        // Validate repeat count
        $settings['repeat_count'] = max(1, min(5, (int) $settings['repeat_count']));

        return $settings;
    }

    /**
     * Create a message with repetition for voice calls.
     *
     * @param string $message The base message
     * @param int $repeatCount How many times to repeat the code
     * @return string The message with repetition
     */
    protected function createRepeatedMessage(string $message, int $repeatCount = 2): string
    {
        if ($repeatCount <= 1) {
            return $message;
        }

        // Extract the code if possible (assuming it's numeric)
        if (preg_match('/(\d{4,8})/', $message, $matches)) {
            $code = $matches[1];

            // Create repeated version
            $repeatedPart = '';
            for ($i = 0; $i < $repeatCount; $i++) {
                if ($i > 0) {
                    $repeatedPart .= $i === ($repeatCount - 1) ? '. I repeat, ' : ', ';
                }
                $repeatedPart .= $this->spellOutDigits($code);
            }

            return str_replace($code, $repeatedPart, $message);
        }

        return $message;
    }

    /**
     * Spell out digits for clearer voice synthesis.
     *
     * @param string $digits The digits to spell out
     * @return string The spelled out digits
     */
    protected function spellOutDigits(string $digits): string
    {
        $digitNames = [
            '0' => 'zero', '1' => 'one', '2' => 'two', '3' => 'three', '4' => 'four',
            '5' => 'five', '6' => 'six', '7' => 'seven', '8' => 'eight', '9' => 'nine'
        ];

        $spelled = [];
        for ($i = 0; $i < strlen($digits); $i++) {
            $digit = $digits[$i];
            $spelled[] = $digitNames[$digit] ?? $digit;
        }

        return implode(' ', $spelled);
    }

    /**
     * Handle API errors and throw appropriate exceptions.
     *
     * @param \Throwable $exception The original exception
     * @param array $context Additional context
     * @throws VoiceProviderException
     */
    protected function handleApiError(\Throwable $exception, array $context = []): void
    {
        $this->logError('Voice API error', [
            'provider' => $this->getName(),
            'error' => $exception->getMessage(),
            'context' => $context,
        ]);

        throw VoiceProviderException::apiError(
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
                'service' => 'two-factor-voice',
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
            'service' => 'two-factor-voice',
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
            'service' => 'two-factor-voice',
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
     * @throws VoiceProviderException If configuration is missing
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
            throw VoiceProviderException::missingConfiguration($this->getName(), $missingKeys);
        }
    }

    /**
     * Mask phone number for logging (privacy).
     *
     * @param string $phoneNumber The phone number to mask
     * @return string The masked phone number
     */
    protected function maskPhoneNumber(string $phoneNumber): string
    {
        if (strlen($phoneNumber) <= 4) {
            return str_repeat('*', strlen($phoneNumber));
        }

        return substr($phoneNumber, 0, 3) . str_repeat('*', strlen($phoneNumber) - 6) . substr($phoneNumber, -3);
    }
}