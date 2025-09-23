<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Exceptions;

use InvalidArgumentException;

class InvalidPhoneNumberException extends InvalidArgumentException
{
    /**
     * Create a new invalid phone number exception.
     *
     * @param string $phoneNumber The invalid phone number
     * @param string|null $reason Additional reason for the error
     * @param \Throwable|null $previous Previous exception
     */
    public function __construct(
        protected string $phoneNumber,
        protected ?string $reason = null,
        ?\Throwable $previous = null
    ) {
        $message = "Invalid phone number: {$phoneNumber}";
        if ($reason) {
            $message .= " ({$reason})";
        }

        parent::__construct($message, 0, $previous);
    }

    /**
     * Get the invalid phone number.
     */
    public function getPhoneNumber(): string
    {
        return $this->phoneNumber;
    }

    /**
     * Get the reason for the error.
     */
    public function getReason(): ?string
    {
        return $this->reason;
    }

    /**
     * Create an exception for an empty phone number.
     */
    public static function empty(): static
    {
        return new static('', 'Phone number cannot be empty');
    }

    /**
     * Create an exception for an invalid format.
     */
    public static function invalidFormat(string $phoneNumber): static
    {
        return new static($phoneNumber, 'Invalid phone number format');
    }

    /**
     * Create an exception for an unsupported country code.
     */
    public static function unsupportedCountryCode(string $phoneNumber, string $countryCode): static
    {
        return new static($phoneNumber, "Unsupported country code: {$countryCode}");
    }

    /**
     * Create an exception for a number that's too long.
     */
    public static function tooLong(string $phoneNumber, int $maxLength): static
    {
        return new static($phoneNumber, "Phone number exceeds maximum length of {$maxLength} characters");
    }

    /**
     * Create an exception for a number that's too short.
     */
    public static function tooShort(string $phoneNumber, int $minLength): static
    {
        return new static($phoneNumber, "Phone number is shorter than minimum length of {$minLength} characters");
    }
}