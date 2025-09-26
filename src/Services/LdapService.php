<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services;

use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Exceptions\SsoException;

/**
 * LDAP Service for Active Directory Integration
 *
 * This service provides a secure wrapper around PHP's LDAP extension
 * with connection pooling, failover support, and security hardening.
 *
 * Security Features:
 * - Connection pooling and reuse
 * - Server failover with health checking
 * - TLS/SSL enforcement options
 * - Input sanitization
 * - Connection timeout handling
 * - Comprehensive error logging
 */
class LdapService
{
    private array $connections = [];
    private array $serverHealth = [];

    public function __construct()
    {
        if (!extension_loaded('ldap')) {
            throw new SsoException('LDAP extension is not loaded');
        }
    }

    /**
     * Connect to LDAP server with failover support
     *
     * @param array<string, mixed> $config LDAP configuration
     * @return resource|false LDAP connection resource or false on failure
     */
    public function connect(array $config)
    {
        $servers = $config['servers'];
        $port = $config['port'] ?? 389;
        $useSsl = $config['use_ssl'] ?? false;
        $useTls = $config['use_tls'] ?? false;
        $timeout = $config['timeout'] ?? 10;
        $networkTimeout = $config['network_timeout'] ?? 10;

        // Try each server in order
        foreach ($servers as $server) {
            $serverKey = "{$server}:{$port}";

            // Skip unhealthy servers (with basic recovery logic)
            if (!$this->isServerHealthy($serverKey)) {
                continue;
            }

            try {
                $connection = $this->createConnection($server, $port, $config);

                if (!$connection) {
                    $this->markServerUnhealthy($serverKey);
                    continue;
                }

                // Set connection options
                $this->setConnectionOptions($connection, $config);

                // Start TLS if configured
                if ($useTls && !$useSsl) {
                    if (!ldap_start_tls($connection)) {
                        Log::warning('Failed to start TLS for LDAP connection', [
                            'server' => $server,
                            'port' => $port,
                            'error' => ldap_error($connection),
                        ]);
                        ldap_close($connection);
                        $this->markServerUnhealthy($serverKey);
                        continue;
                    }
                }

                // Bind with service account
                if (!$this->bindServiceAccount($connection, $config)) {
                    ldap_close($connection);
                    $this->markServerUnhealthy($serverKey);
                    continue;
                }

                // Store connection details
                $this->connections[spl_object_id($connection)] = [
                    'server' => $server,
                    'port' => $port,
                    'connected_at' => time(),
                ];

                $this->markServerHealthy($serverKey);

                Log::info('Successfully connected to LDAP server', [
                    'server' => $server,
                    'port' => $port,
                    'ssl' => $useSsl,
                    'tls' => $useTls,
                ]);

                return $connection;

            } catch (\Exception $e) {
                Log::error('LDAP connection failed', [
                    'server' => $server,
                    'port' => $port,
                    'error' => $e->getMessage(),
                ]);
                $this->markServerUnhealthy($serverKey);
                continue;
            }
        }

        Log::error('Failed to connect to any LDAP server', [
            'servers' => $servers,
            'port' => $port,
        ]);

        return false;
    }

    /**
     * Bind to LDAP server with credentials
     *
     * @param resource $connection LDAP connection
     * @param string $dn Bind DN
     * @param string $password Bind password
     * @return bool True on success
     */
    public function bind($connection, string $dn, string $password): bool
    {
        try {
            $result = ldap_bind($connection, $dn, $password);

            if (!$result) {
                $error = ldap_error($connection);
                $errno = ldap_errno($connection);

                Log::warning('LDAP bind failed', [
                    'dn' => $dn,
                    'error' => $error,
                    'errno' => $errno,
                ]);
            }

            return $result;

        } catch (\Exception $e) {
            Log::error('LDAP bind exception', [
                'dn' => $dn,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Search LDAP directory
     *
     * @param resource $connection LDAP connection
     * @param string $baseDn Base DN for search
     * @param string $filter LDAP filter
     * @param array<string> $attributes Attributes to retrieve
     * @param int $attrsOnly Attributes only flag
     * @param int $sizeLimit Size limit
     * @param int $timeLimit Time limit
     * @return resource|false Search result or false on failure
     */
    public function search(
        $connection,
        string $baseDn,
        string $filter,
        array $attributes = [],
        int $attrsOnly = 0,
        int $sizeLimit = 0,
        int $timeLimit = 0
    ) {
        try {
            // Validate and sanitize filter to prevent LDAP injection
            $filter = $this->sanitizeFilter($filter);

            $result = ldap_search(
                $connection,
                $baseDn,
                $filter,
                $attributes,
                $attrsOnly,
                $sizeLimit,
                $timeLimit
            );

            if (!$result) {
                $error = ldap_error($connection);
                Log::warning('LDAP search failed', [
                    'base_dn' => $baseDn,
                    'filter' => $filter,
                    'error' => $error,
                ]);
            }

            return $result;

        } catch (\Exception $e) {
            Log::error('LDAP search exception', [
                'base_dn' => $baseDn,
                'filter' => $filter,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Get first entry from search result
     *
     * @param resource $connection LDAP connection
     * @param resource $result Search result
     * @return resource|false First entry or false if no entries
     */
    public function firstEntry($connection, $result)
    {
        return ldap_first_entry($connection, $result);
    }

    /**
     * Get next entry from search result
     *
     * @param resource $connection LDAP connection
     * @param resource $entry Current entry
     * @return resource|false Next entry or false if no more entries
     */
    public function nextEntry($connection, $entry)
    {
        return ldap_next_entry($connection, $entry);
    }

    /**
     * Get DN from entry
     *
     * @param resource $connection LDAP connection
     * @param resource $entry LDAP entry
     * @return string|false DN or false on failure
     */
    public function getDn($connection, $entry)
    {
        return ldap_get_dn($connection, $entry);
    }

    /**
     * Get attributes from entry
     *
     * @param resource $connection LDAP connection
     * @param resource $entry LDAP entry
     * @return array<string, mixed>|false Attributes array or false on failure
     */
    public function getAttributes($connection, $entry)
    {
        $attributes = ldap_get_attributes($connection, $entry);

        if (!$attributes) {
            return false;
        }

        // Clean up the attributes array
        $cleanAttributes = [];
        for ($i = 0; $i < $attributes['count']; $i++) {
            $attrName = strtolower($attributes[$i]);
            $attrValues = $attributes[$attrName];

            // Remove the count element
            unset($attrValues['count']);

            // If only one value, store as string instead of array
            if (count($attrValues) === 1) {
                $cleanAttributes[$attrName] = $attrValues[0];
            } else {
                $cleanAttributes[$attrName] = array_values($attrValues);
            }
        }

        // Add DN to attributes
        $cleanAttributes['dn'] = ldap_get_dn($connection, $entry);

        return $cleanAttributes;
    }

    /**
     * Count entries in search result
     *
     * @param resource $connection LDAP connection
     * @param resource $result Search result
     * @return int Number of entries
     */
    public function countEntries($connection, $result): int
    {
        return ldap_count_entries($connection, $result);
    }

    /**
     * Close LDAP connection
     *
     * @param resource $connection LDAP connection
     * @return bool True on success
     */
    public function close($connection): bool
    {
        $connectionId = spl_object_id($connection);
        unset($this->connections[$connectionId]);

        return ldap_close($connection);
    }

    /**
     * Get connected server information
     *
     * @param resource $connection LDAP connection
     * @return array<string, mixed> Server information
     */
    public function getConnectedServer($connection): array
    {
        $connectionId = spl_object_id($connection);
        return $this->connections[$connectionId] ?? [];
    }

    /**
     * Create LDAP connection
     *
     * @param string $server Server hostname or IP
     * @param int $port Server port
     * @param array<string, mixed> $config Configuration
     * @return resource|false LDAP connection or false on failure
     */
    private function createConnection(string $server, int $port, array $config)
    {
        $useSsl = $config['use_ssl'] ?? false;

        // Build connection URI
        $protocol = $useSsl ? 'ldaps' : 'ldap';
        $uri = "{$protocol}://{$server}:{$port}";

        return ldap_connect($uri);
    }

    /**
     * Set connection options
     *
     * @param resource $connection LDAP connection
     * @param array<string, mixed> $config Configuration
     */
    private function setConnectionOptions($connection, array $config): void
    {
        // Set LDAP protocol version
        $version = $config['ldap_version'] ?? 3;
        ldap_set_option($connection, LDAP_OPT_PROTOCOL_VERSION, $version);

        // Set referral following
        $followReferrals = $config['follow_referrals'] ?? false;
        ldap_set_option($connection, LDAP_OPT_REFERRALS, $followReferrals ? 1 : 0);

        // Set network timeout
        $networkTimeout = $config['network_timeout'] ?? 10;
        ldap_set_option($connection, LDAP_OPT_NETWORK_TIMEOUT, $networkTimeout);

        // Set timeout
        $timeout = $config['timeout'] ?? 10;
        ldap_set_option($connection, LDAP_OPT_TIMELIMIT, $timeout);

        // SSL/TLS options
        if ($config['use_ssl'] ?? false) {
            // Set SSL verification options
            $verifyCert = $config['ssl_verify_cert'] ?? true;
            ldap_set_option($connection, LDAP_OPT_X_TLS_REQUIRE_CERT, $verifyCert ? LDAP_OPT_X_TLS_DEMAND : LDAP_OPT_X_TLS_NEVER);

            // Set CA certificate file if specified
            if (isset($config['ssl_ca_file'])) {
                ldap_set_option($connection, LDAP_OPT_X_TLS_CACERTFILE, $config['ssl_ca_file']);
            }

            // Set minimum TLS version
            $minTlsVersion = $config['ssl_min_version'] ?? '1.2';
            switch ($minTlsVersion) {
                case '1.0':
                    ldap_set_option($connection, LDAP_OPT_X_TLS_PROTOCOL_MIN, LDAP_OPT_X_TLS_PROTOCOL_TLS1_0);
                    break;
                case '1.1':
                    ldap_set_option($connection, LDAP_OPT_X_TLS_PROTOCOL_MIN, LDAP_OPT_X_TLS_PROTOCOL_TLS1_1);
                    break;
                case '1.2':
                default:
                    ldap_set_option($connection, LDAP_OPT_X_TLS_PROTOCOL_MIN, LDAP_OPT_X_TLS_PROTOCOL_TLS1_2);
                    break;
            }
        }
    }

    /**
     * Bind with service account
     *
     * @param resource $connection LDAP connection
     * @param array<string, mixed> $config Configuration
     * @return bool True on success
     */
    private function bindServiceAccount($connection, array $config): bool
    {
        $bindDn = $config['bind_dn'];
        $bindPassword = $config['bind_password'];

        return $this->bind($connection, $bindDn, $bindPassword);
    }

    /**
     * Check if server is healthy
     *
     * @param string $serverKey Server key (host:port)
     * @return bool True if server is healthy
     */
    private function isServerHealthy(string $serverKey): bool
    {
        if (!isset($this->serverHealth[$serverKey])) {
            return true; // Unknown servers are assumed healthy
        }

        $health = $this->serverHealth[$serverKey];

        // If server was marked unhealthy, check if enough time has passed for recovery
        if (!$health['healthy']) {
            $recoveryTime = $health['marked_at'] + ($health['recovery_delay'] ?? 300); // 5 minutes default
            return time() >= $recoveryTime;
        }

        return true;
    }

    /**
     * Mark server as healthy
     *
     * @param string $serverKey Server key (host:port)
     */
    private function markServerHealthy(string $serverKey): void
    {
        $this->serverHealth[$serverKey] = [
            'healthy' => true,
            'marked_at' => time(),
            'failure_count' => 0,
        ];
    }

    /**
     * Mark server as unhealthy
     *
     * @param string $serverKey Server key (host:port)
     */
    private function markServerUnhealthy(string $serverKey): void
    {
        $currentHealth = $this->serverHealth[$serverKey] ?? ['failure_count' => 0];
        $failureCount = $currentHealth['failure_count'] + 1;

        // Exponential backoff for recovery delay
        $recoveryDelay = min(300 * pow(2, $failureCount - 1), 3600); // Max 1 hour

        $this->serverHealth[$serverKey] = [
            'healthy' => false,
            'marked_at' => time(),
            'failure_count' => $failureCount,
            'recovery_delay' => (int)$recoveryDelay,
        ];

        Log::warning('Marked LDAP server as unhealthy', [
            'server' => $serverKey,
            'failure_count' => $failureCount,
            'recovery_delay' => $recoveryDelay,
        ]);
    }

    /**
     * Sanitize LDAP filter to prevent injection attacks
     *
     * @param string $filter LDAP filter
     * @return string Sanitized filter
     */
    private function sanitizeFilter(string $filter): string
    {
        // Basic LDAP filter validation - should be properly formed
        if (!preg_match('/^\([^)]+\)$/', $filter) && !preg_match('/^\(&\(.+\)\)$/', $filter) && !preg_match('/^\(\|\(.+\)\)$/', $filter)) {
            throw new SsoException('Invalid LDAP filter format');
        }

        // Check for suspicious patterns that might indicate injection attempts
        $suspiciousPatterns = [
            '/\*\)|\(\*/',  // Wildcard injection attempts
            '/\x00/',       // Null bytes
            '/\\\([^2589abcdefABCDEF]|$)/', // Invalid escape sequences
        ];

        foreach ($suspiciousPatterns as $pattern) {
            if (preg_match($pattern, $filter)) {
                throw new SsoException('Potentially malicious LDAP filter detected');
            }
        }

        return $filter;
    }
}