<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Exceptions;

/**
 * SSO Configuration Exception
 *
 * This exception is thrown when SSO provider configuration is invalid,
 * missing required parameters, or contains security violations.
 */
class SsoConfigurationException extends SsoException
{
    /**
     * Create a new SSO configuration exception instance
     *
     * @param string $message Error message
     * @param array<string, mixed> $context Additional context information
     * @param int $code HTTP status code
     * @param \Throwable|null $previous Previous exception
     */
    public function __construct(
        string $message = '',
        array $context = [],
        int $code = 500,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 'SSO_CONFIGURATION_ERROR', $context, $code, $previous);
    }

    /**
     * Create missing configuration exception
     *
     * @param string $parameter Missing parameter name
     * @param string $provider Provider name
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function missingParameter(
        string $parameter,
        string $provider,
        array $context = []
    ): static {
        return new static(
            "Missing required SSO configuration parameter '{$parameter}' for provider '{$provider}'",
            array_merge(['parameter' => $parameter, 'provider' => $provider], $context)
        );
    }

    /**
     * Create invalid configuration value exception
     *
     * @param string $parameter Parameter name
     * @param mixed $value Invalid value
     * @param string $expected Expected format/type
     * @param string $provider Provider name
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function invalidValue(
        string $parameter,
        $value,
        string $expected,
        string $provider,
        array $context = []
    ): static {
        return new static(
            "Invalid SSO configuration value for parameter '{$parameter}' in provider '{$provider}'. " .
            "Expected {$expected}, got: " . gettype($value),
            array_merge([
                'parameter' => $parameter,
                'value_type' => gettype($value),
                'expected' => $expected,
                'provider' => $provider,
            ], $context)
        );
    }

    /**
     * Create invalid URL exception
     *
     * @param string $parameter Parameter name
     * @param string $url Invalid URL
     * @param string $provider Provider name
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function invalidUrl(
        string $parameter,
        string $url,
        string $provider,
        array $context = []
    ): static {
        return new static(
            "Invalid URL in SSO configuration parameter '{$parameter}' for provider '{$provider}': {$url}",
            array_merge([
                'parameter' => $parameter,
                'url' => $url,
                'provider' => $provider,
            ], $context)
        );
    }

    /**
     * Create invalid certificate exception
     *
     * @param string $certificateType Certificate type (e.g., 'x509', 'signing')
     * @param string $provider Provider name
     * @param string $reason Reason for invalidity
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function invalidCertificate(
        string $certificateType,
        string $provider,
        string $reason = 'Invalid certificate format',
        array $context = []
    ): static {
        return new static(
            "Invalid {$certificateType} certificate for SSO provider '{$provider}': {$reason}",
            array_merge([
                'certificate_type' => $certificateType,
                'provider' => $provider,
                'reason' => $reason,
            ], $context)
        );
    }

    /**
     * Create conflicting configuration exception
     *
     * @param array<string> $parameters Conflicting parameters
     * @param string $provider Provider name
     * @param string $reason Conflict reason
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function conflictingConfiguration(
        array $parameters,
        string $provider,
        string $reason,
        array $context = []
    ): static {
        $paramList = implode(', ', $parameters);
        return new static(
            "Conflicting SSO configuration in provider '{$provider}' for parameters [{$paramList}]: {$reason}",
            array_merge([
                'parameters' => $parameters,
                'provider' => $provider,
                'reason' => $reason,
            ], $context)
        );
    }

    /**
     * Create security policy violation exception
     *
     * @param string $policy Policy name
     * @param string $violation Violation details
     * @param string $provider Provider name
     * @param array<string, mixed> $context Additional context
     * @return static
     */
    public static function securityPolicyViolation(
        string $policy,
        string $violation,
        string $provider,
        array $context = []
    ): static {
        return new static(
            "SSO configuration violates security policy '{$policy}' for provider '{$provider}': {$violation}",
            array_merge([
                'policy' => $policy,
                'violation' => $violation,
                'provider' => $provider,
            ], $context),
            403
        );
    }
}