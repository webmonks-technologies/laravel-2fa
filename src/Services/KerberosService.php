<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use WebMonks\Laravel2FA\Exceptions\SsoException;

/**
 * Kerberos Authentication Service
 *
 * This service provides Kerberos authentication capabilities for
 * Active Directory integration with secure ticket handling.
 *
 * Security Features:
 * - Secure credential handling
 * - Ticket cache management
 * - Principal validation
 * - Comprehensive error logging
 * - Timeout protection
 */
class KerberosService
{
    private const KINIT_TIMEOUT = 30; // seconds
    private const KLIST_TIMEOUT = 10; // seconds

    /**
     * Check if Kerberos is available on the system
     *
     * @return bool True if Kerberos utilities are available
     */
    public function isAvailable(): bool
    {
        try {
            // Check if kinit is available
            $result = Process::timeout(5)->run('which kinit');

            if (!$result->successful()) {
                Log::info('Kerberos kinit utility not found');
                return false;
            }

            // Check if klist is available
            $result = Process::timeout(5)->run('which klist');

            if (!$result->successful()) {
                Log::info('Kerberos klist utility not found');
                return false;
            }

            return true;

        } catch (\Exception $e) {
            Log::warning('Error checking Kerberos availability', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Authenticate user with Kerberos
     *
     * @param string $principal Kerberos principal (user@REALM)
     * @param string|null $password User password
     * @param array<string, mixed> $config Kerberos configuration
     * @return array<string, mixed>|false Ticket information or false on failure
     */
    public function authenticate(string $principal, ?string $password, array $config)
    {
        if (!$this->isAvailable()) {
            throw new SsoException('Kerberos is not available on this system');
        }

        // Validate principal format
        if (!$this->isValidPrincipal($principal)) {
            throw new SsoException('Invalid Kerberos principal format');
        }

        try {
            // Use unique cache file for this authentication attempt
            $cacheFile = $this->generateCacheFileName($principal);

            // Set environment variables
            $env = $this->buildEnvironment($config, $cacheFile);

            if ($password) {
                // Authenticate with password
                $ticket = $this->authenticateWithPassword($principal, $password, $cacheFile, $env, $config);
            } else {
                // Try existing ticket cache
                $ticket = $this->validateExistingTicket($principal, $cacheFile, $env);
                if (!$ticket) {
                    throw new SsoException('No valid ticket found and no password provided');
                }
            }

            Log::info('Kerberos authentication successful', [
                'principal' => $principal,
                'realm' => $this->extractRealm($principal),
                'cache_file' => $cacheFile,
            ]);

            return $ticket;

        } catch (SsoException $e) {
            throw $e; // Re-throw SSO exceptions
        } catch (\Exception $e) {
            Log::error('Kerberos authentication failed', [
                'principal' => $principal,
                'error' => $e->getMessage(),
            ]);
            throw new SsoException('Kerberos authentication failed: ' . $e->getMessage(), previous: $e);
        } finally {
            // Clean up cache file if it exists
            if (isset($cacheFile) && file_exists($cacheFile)) {
                @unlink($cacheFile);
            }
        }
    }

    /**
     * Validate existing Kerberos ticket
     *
     * @param string $principal Kerberos principal
     * @param string $cacheFile Cache file path
     * @param array<string, string> $env Environment variables
     * @return array<string, mixed>|false Ticket information or false if invalid
     */
    public function validateExistingTicket(string $principal, string $cacheFile, array $env)
    {
        try {
            // Check if cache file exists and is readable
            if (!file_exists($cacheFile) || !is_readable($cacheFile)) {
                return false;
            }

            // List tickets in cache
            $result = Process::timeout(self::KLIST_TIMEOUT)
                ->env($env)
                ->run("klist -c {$cacheFile}");

            if (!$result->successful()) {
                return false;
            }

            // Parse klist output
            $output = $result->output();
            $ticketInfo = $this->parseKlistOutput($output);

            // Validate that the ticket matches the principal
            if (!$this->validateTicketPrincipal($ticketInfo, $principal)) {
                return false;
            }

            // Check if ticket is still valid (not expired)
            if (!$this->isTicketValid($ticketInfo)) {
                return false;
            }

            return $ticketInfo;

        } catch (\Exception $e) {
            Log::warning('Error validating Kerberos ticket', [
                'principal' => $principal,
                'cache_file' => $cacheFile,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Get service ticket for specific service
     *
     * @param string $service Service principal (e.g., HTTP/server.example.com)
     * @param string $cacheFile Ticket cache file
     * @param array<string, string> $env Environment variables
     * @return bool True if service ticket obtained successfully
     */
    public function getServiceTicket(string $service, string $cacheFile, array $env): bool
    {
        try {
            $result = Process::timeout(self::KINIT_TIMEOUT)
                ->env($env)
                ->run("kvno -c {$cacheFile} {$service}");

            if ($result->successful()) {
                Log::info('Service ticket obtained', [
                    'service' => $service,
                    'cache_file' => $cacheFile,
                ]);
                return true;
            }

            Log::warning('Failed to obtain service ticket', [
                'service' => $service,
                'cache_file' => $cacheFile,
                'error' => $result->errorOutput(),
            ]);
            return false;

        } catch (\Exception $e) {
            Log::error('Error obtaining service ticket', [
                'service' => $service,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Destroy Kerberos ticket
     *
     * @param string $cacheFile Cache file path
     * @param array<string, string> $env Environment variables
     * @return bool True if ticket destroyed successfully
     */
    public function destroyTicket(string $cacheFile, array $env): bool
    {
        try {
            $result = Process::timeout(self::KLIST_TIMEOUT)
                ->env($env)
                ->run("kdestroy -c {$cacheFile}");

            // kdestroy returns 0 on success, but we also need to check if cache file is removed
            $success = $result->successful() || !file_exists($cacheFile);

            if ($success) {
                Log::info('Kerberos ticket destroyed', [
                    'cache_file' => $cacheFile,
                ]);
            } else {
                Log::warning('Failed to destroy Kerberos ticket', [
                    'cache_file' => $cacheFile,
                    'error' => $result->errorOutput(),
                ]);
            }

            return $success;

        } catch (\Exception $e) {
            Log::error('Error destroying Kerberos ticket', [
                'cache_file' => $cacheFile,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Authenticate with password
     *
     * @param string $principal Kerberos principal
     * @param string $password User password
     * @param string $cacheFile Cache file path
     * @param array<string, string> $env Environment variables
     * @param array<string, mixed> $config Configuration
     * @return array<string, mixed> Ticket information
     */
    private function authenticateWithPassword(
        string $principal,
        string $password,
        string $cacheFile,
        array $env,
        array $config
    ): array {
        // Create temporary file for password input
        $passwordFile = tempnam(sys_get_temp_dir(), 'krb_pwd_');
        if (!$passwordFile) {
            throw new SsoException('Failed to create temporary password file');
        }

        try {
            // Write password to temporary file with restricted permissions
            file_put_contents($passwordFile, $password);
            chmod($passwordFile, 0600);

            // Build kinit command
            $kinitCmd = $this->buildKinitCommand($principal, $passwordFile, $cacheFile, $config);

            // Execute kinit
            $result = Process::timeout(self::KINIT_TIMEOUT)
                ->env($env)
                ->run($kinitCmd);

            if (!$result->successful()) {
                $errorOutput = $result->errorOutput();

                // Check for specific error types
                if (str_contains($errorOutput, 'Password incorrect') ||
                    str_contains($errorOutput, 'Preauthentication failed')) {
                    throw new SsoException('Invalid credentials');
                } elseif (str_contains($errorOutput, 'Client not found')) {
                    throw new SsoException('Principal not found in realm');
                } elseif (str_contains($errorOutput, 'Cannot resolve network address')) {
                    throw new SsoException('Cannot contact Kerberos server');
                } else {
                    throw new SsoException('Kerberos authentication failed: ' . $errorOutput);
                }
            }

            // Validate the obtained ticket
            $ticketInfo = $this->validateExistingTicket($principal, $cacheFile, $env);
            if (!$ticketInfo) {
                throw new SsoException('Failed to validate obtained ticket');
            }

            return $ticketInfo;

        } finally {
            // Clean up password file
            if (file_exists($passwordFile)) {
                @unlink($passwordFile);
            }
        }
    }

    /**
     * Build kinit command
     *
     * @param string $principal Kerberos principal
     * @param string $passwordFile Password file path
     * @param string $cacheFile Cache file path
     * @param array<string, mixed> $config Configuration
     * @return string Kinit command
     */
    private function buildKinitCommand(string $principal, string $passwordFile, string $cacheFile, array $config): string
    {
        $cmd = "kinit -c {$cacheFile}";

        // Add lifetime if specified
        if (isset($config['lifetime'])) {
            $cmd .= " -l {$config['lifetime']}";
        }

        // Add renewable lifetime if specified
        if (isset($config['renewable_lifetime'])) {
            $cmd .= " -r {$config['renewable_lifetime']}";
        }

        // Add forwardable flag if specified
        if ($config['forwardable'] ?? false) {
            $cmd .= " -f";
        }

        // Add renewable flag if specified
        if ($config['renewable'] ?? false) {
            $cmd .= " -R";
        }

        // Add principal and redirect password from file
        $cmd .= " {$principal} < {$passwordFile}";

        return $cmd;
    }

    /**
     * Build environment variables
     *
     * @param array<string, mixed> $config Configuration
     * @param string $cacheFile Cache file path
     * @return array<string, string> Environment variables
     */
    private function buildEnvironment(array $config, string $cacheFile): array
    {
        $env = [
            'KRB5CCNAME' => "FILE:{$cacheFile}",
        ];

        // Set KDC server if specified
        if (isset($config['kdc'])) {
            $env['KRB5_KDC'] = $config['kdc'];
        }

        // Set config file if specified
        if (isset($config['config_file'])) {
            $env['KRB5_CONFIG'] = $config['config_file'];
        }

        // Set realm if specified
        if (isset($config['default_realm'])) {
            $env['KRB5_DEFAULT_REALM'] = $config['default_realm'];
        }

        return $env;
    }

    /**
     * Generate unique cache file name
     *
     * @param string $principal Kerberos principal
     * @return string Cache file path
     */
    private function generateCacheFileName(string $principal): string
    {
        $hash = hash('sha256', $principal . microtime(true) . random_bytes(16));
        $fileName = 'krb5cc_sso_' . substr($hash, 0, 16);

        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . $fileName;
    }

    /**
     * Validate principal format
     *
     * @param string $principal Kerberos principal
     * @return bool True if valid
     */
    private function isValidPrincipal(string $principal): bool
    {
        // Basic validation: must contain @ and realm
        if (!str_contains($principal, '@')) {
            return false;
        }

        // More thorough validation
        if (!preg_match('/^[a-zA-Z0-9._-]+@[A-Z0-9.-]+$/', $principal)) {
            return false;
        }

        return true;
    }

    /**
     * Extract realm from principal
     *
     * @param string $principal Kerberos principal
     * @return string Realm
     */
    private function extractRealm(string $principal): string
    {
        return substr($principal, strrpos($principal, '@') + 1);
    }

    /**
     * Parse klist output to extract ticket information
     *
     * @param string $output klist output
     * @return array<string, mixed> Ticket information
     */
    private function parseKlistOutput(string $output): array
    {
        $lines = explode("\n", $output);
        $ticketInfo = [
            'principal' => null,
            'cache' => null,
            'tickets' => [],
            'default_principal' => null,
        ];

        foreach ($lines as $line) {
            $line = trim($line);

            // Parse default principal
            if (str_starts_with($line, 'Default principal:')) {
                $ticketInfo['default_principal'] = trim(substr($line, 18));
            }

            // Parse ticket cache
            if (str_starts_with($line, 'Ticket cache:')) {
                $ticketInfo['cache'] = trim(substr($line, 13));
            }

            // Parse individual tickets
            if (preg_match('/^(\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}:\d{2})\s+(\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}:\d{2})\s+(.+)$/', $line, $matches)) {
                $ticketInfo['tickets'][] = [
                    'start_time' => $matches[1],
                    'end_time' => $matches[2],
                    'service_principal' => trim($matches[3]),
                ];
            }
        }

        return $ticketInfo;
    }

    /**
     * Validate that ticket belongs to the specified principal
     *
     * @param array<string, mixed> $ticketInfo Ticket information
     * @param string $expectedPrincipal Expected principal
     * @return bool True if ticket matches principal
     */
    private function validateTicketPrincipal(array $ticketInfo, string $expectedPrincipal): bool
    {
        $defaultPrincipal = $ticketInfo['default_principal'] ?? null;

        if (!$defaultPrincipal) {
            return false;
        }

        // Case-insensitive comparison for realm part
        return strcasecmp($defaultPrincipal, $expectedPrincipal) === 0;
    }

    /**
     * Check if ticket is still valid
     *
     * @param array<string, mixed> $ticketInfo Ticket information
     * @return bool True if ticket is valid
     */
    private function isTicketValid(array $ticketInfo): bool
    {
        if (empty($ticketInfo['tickets'])) {
            return false;
        }

        $now = time();

        // Check if any ticket is still valid
        foreach ($ticketInfo['tickets'] as $ticket) {
            $endTime = strtotime($ticket['end_time']);
            if ($endTime > $now) {
                return true;
            }
        }

        return false;
    }
}