<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Utilities;

use WebMonks\Laravel2FA\Exceptions\InvalidPhoneNumberException;

class PhoneNumberFormatter
{
    /**
     * Country code patterns and their formatting rules.
     */
    protected static array $countryCodes = [
        'US' => [
            'code' => '+1',
            'pattern' => '/^\+?1?([2-9][0-9]{9})$/',
            'format' => '+1%s',
            'length' => [10, 11],
        ],
        'CA' => [
            'code' => '+1',
            'pattern' => '/^\+?1?([2-9][0-9]{9})$/',
            'format' => '+1%s',
            'length' => [10, 11],
        ],
        'GB' => [
            'code' => '+44',
            'pattern' => '/^(\+?44)?([17][0-9]{8,9}|20[0-9]{8}|11[0-9]{8})$/',
            'format' => '+44%s',
            'length' => [10, 11],
        ],
        'AU' => [
            'code' => '+61',
            'pattern' => '/^(\+?61)?([2-478][0-9]{8})$/',
            'format' => '+61%s',
            'length' => [9, 10],
        ],
        'IN' => [
            'code' => '+91',
            'pattern' => '/^(\+?91)?([6-9][0-9]{9})$/',
            'format' => '+91%s',
            'length' => [10, 11],
        ],
        'DE' => [
            'code' => '+49',
            'pattern' => '/^(\+?49)?([1-9][0-9]{7,11})$/',
            'format' => '+49%s',
            'length' => [8, 12],
        ],
        'FR' => [
            'code' => '+33',
            'pattern' => '/^(\+?33)?([1-9][0-9]{8})$/',
            'format' => '+33%s',
            'length' => [9, 10],
        ],
        'BR' => [
            'code' => '+55',
            'pattern' => '/^(\+?55)?([1-9][0-9]{10})$/',
            'format' => '+55%s',
            'length' => [11, 12],
        ],
        'JP' => [
            'code' => '+81',
            'pattern' => '/^(\+?81)?([1-9][0-9]{8,9})$/',
            'format' => '+81%s',
            'length' => [9, 11],
        ],
        'KR' => [
            'code' => '+82',
            'pattern' => '/^(\+?82)?([1-9][0-9]{7,8})$/',
            'format' => '+82%s',
            'length' => [8, 10],
        ],
    ];

    /**
     * Format a phone number to E.164 format.
     *
     * @param string $phoneNumber The phone number to format
     * @param string|null $defaultCountryCode The default country code (e.g., 'US', 'GB')
     * @return string The formatted phone number in E.164 format
     * @throws InvalidPhoneNumberException
     */
    public static function format(string $phoneNumber, ?string $defaultCountryCode = null): string
    {
        if (empty(trim($phoneNumber))) {
            throw InvalidPhoneNumberException::empty();
        }

        // Remove all non-digit characters except '+'
        $cleaned = preg_replace('/[^\d+]/', '', $phoneNumber);

        // Handle international prefix 00
        if (preg_match('/^00(\d+)$/', $cleaned, $matches)) {
            $cleaned = '+' . $matches[1];
        }

        if (empty($cleaned)) {
            throw InvalidPhoneNumberException::invalidFormat($phoneNumber);
        }

        // If already in E.164 format (+xxx...), validate and return
        if (str_starts_with($cleaned, '+')) {
            if (self::isValidE164($cleaned)) {
                return $cleaned;
            }
            throw InvalidPhoneNumberException::invalidFormat($phoneNumber);
        }

        // Try to format with default country code first
        if ($defaultCountryCode) {
            $formatted = self::formatWithCountryCode($cleaned, $defaultCountryCode);
            if ($formatted) {
                return $formatted;
            }
        }

        // Try default country (US) for 10-digit numbers if no default provided
        if (!$defaultCountryCode && strlen($cleaned) === 10 && preg_match('/^[2-9][0-9]{9}$/', $cleaned)) {
            return '+1' . $cleaned;
        }

        // Try to detect country code from the number itself
        $detected = self::detectAndFormat($cleaned);
        if ($detected) {
            return $detected;
        }

        throw InvalidPhoneNumberException::invalidFormat($phoneNumber);
    }

    /**
     * Validate if a phone number is in valid E.164 format.
     *
     * @param string $phoneNumber The phone number to validate
     * @return bool True if valid E.164 format
     */
    public static function isValidE164(string $phoneNumber): bool
    {
        // E.164 format: +[1-15 digits]
        if (!preg_match('/^\+[1-9]\d{1,14}$/', $phoneNumber)) {
            return false;
        }

        // Additional validation against known country codes
        foreach (self::$countryCodes as $country) {
            if (str_starts_with($phoneNumber, $country['code'])) {
                // For US/CA numbers, use proper validation
                if ($country['code'] === '+1') {
                    return preg_match('/^\+1[2-9][0-9]{9}$/', $phoneNumber) === 1;
                }
                // Use more lenient pattern matching for other countries
                $remainingDigits = substr($phoneNumber, strlen($country['code']));
                return strlen($remainingDigits) >= 7 && strlen($remainingDigits) <= 11 && ctype_digit($remainingDigits);
            }
        }

        // If no specific country code pattern matches, do basic validation
        return strlen($phoneNumber) >= 8 && strlen($phoneNumber) <= 16;
    }

    /**
     * Validate a phone number without formatting.
     *
     * @param string $phoneNumber The phone number to validate
     * @param string|null $countryCode Optional country code for context
     * @return bool True if the phone number is valid
     */
    public static function isValid(string $phoneNumber, ?string $countryCode = null): bool
    {
        try {
            self::format($phoneNumber, $countryCode);
            return true;
        } catch (InvalidPhoneNumberException) {
            return false;
        }
    }

    /**
     * Get supported country codes.
     *
     * @return array Array of supported country codes
     */
    public static function getSupportedCountryCodes(): array
    {
        return array_keys(self::$countryCodes);
    }

    /**
     * Get country information for a country code.
     *
     * @param string $countryCode The country code (e.g., 'US', 'GB')
     * @return array|null Country information or null if not supported
     */
    public static function getCountryInfo(string $countryCode): ?array
    {
        return self::$countryCodes[strtoupper($countryCode)] ?? null;
    }

    /**
     * Extract country code from a phone number.
     *
     * @param string $phoneNumber The phone number to analyze
     * @return string|null The detected country code or null
     */
    public static function extractCountryCode(string $phoneNumber): ?string
    {
        $cleaned = preg_replace('/[^\d+]/', '', $phoneNumber);

        if (str_starts_with($cleaned, '+')) {
            foreach (self::$countryCodes as $code => $info) {
                if (str_starts_with($cleaned, $info['code'])) {
                    return $code;
                }
            }
        }

        return null;
    }

    /**
     * Format phone number with a specific country code.
     *
     * @param string $phoneNumber The cleaned phone number (digits only)
     * @param string $countryCode The country code (e.g., 'US', 'GB')
     * @return string|null The formatted phone number or null if invalid
     */
    protected static function formatWithCountryCode(string $phoneNumber, string $countryCode): ?string
    {
        $countryCode = strtoupper($countryCode);
        $country = self::$countryCodes[$countryCode] ?? null;

        if (!$country) {
            return null;
        }

        // Remove country code if already present
        $code = ltrim($country['code'], '+');
        if (str_starts_with($phoneNumber, $code)) {
            $phoneNumber = substr($phoneNumber, strlen($code));
        } elseif (str_starts_with($phoneNumber, '0')) {
            // Remove leading zero for international format
            $phoneNumber = ltrim($phoneNumber, '0');
        }

        // For US/CA numbers, handle the specific format
        if (in_array($countryCode, ['US', 'CA'])) {
            // Test the number pattern for US/CA: 10 digits starting with valid area code
            if (preg_match('/^[2-9][0-9]{9}$/', $phoneNumber)) {
                return $country['code'] . $phoneNumber;
            }
        } else {
            $testNumber = $country['code'] . $phoneNumber;
            if (preg_match($country['pattern'], $testNumber)) {
                return $testNumber;
            }
        }

        return null;
    }

    /**
     * Try to detect country code and format the number.
     *
     * @param string $phoneNumber The cleaned phone number (digits only)
     * @return string|null The formatted phone number or null if couldn't detect
     */
    protected static function detectAndFormat(string $phoneNumber): ?string
    {
        // Try US/CA first for common patterns (10 digits starting with valid area code)
        if (strlen($phoneNumber) === 10 && preg_match('/^[2-9][0-9]{9}$/', $phoneNumber)) {
            return '+1' . $phoneNumber;
        }

        // Try other countries' patterns in order of preference
        $orderedCountries = ['GB', 'AU', 'IN', 'DE', 'FR', 'BR', 'JP', 'KR'];

        foreach ($orderedCountries as $countryCode) {
            $country = self::$countryCodes[$countryCode];

            $testNumber = $country['code'] . $phoneNumber;
            if (preg_match($country['pattern'], $testNumber)) {
                return $testNumber;
            }

            // Try without leading zero
            if (str_starts_with($phoneNumber, '0')) {
                $testNumber = $country['code'] . ltrim($phoneNumber, '0');
                if (preg_match($country['pattern'], $testNumber)) {
                    return $testNumber;
                }
            }
        }

        return null;
    }
}