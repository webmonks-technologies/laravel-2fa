<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers\Sso;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Contracts\SsoProvider;
use WebMonks\Laravel2FA\Models\SsoSession;
use WebMonks\Laravel2FA\Exceptions\SsoException;
use WebMonks\Laravel2FA\Exceptions\SsoConfigurationException;
use WebMonks\Laravel2FA\Services\SsoAuditService;
use WebMonks\Laravel2FA\Services\LdapService;
use WebMonks\Laravel2FA\Services\KerberosService;

/**
 * Active Directory LDAP Provider Implementation
 *
 * This class implements Active Directory integration with LDAP/LDAPS
 * connectivity, user authentication, group synchronization, and
 * optional Kerberos authentication support.
 *
 * Security Features:
 * - LDAPS (LDAP over SSL/TLS) support
 * - LDAP injection protection
 * - Connection pooling and failover
 * - Group-based authorization
 * - Comprehensive audit logging
 * - Kerberos authentication integration
 */
class ActiveDirectoryProvider implements SsoProvider
{
    private const PROVIDER_NAME = 'active_directory';
    private const SUPPORTED_FEATURES = ['ldap', 'ldaps', 'groups', 'sync', 'kerberos', 'failover'];

    // Standard AD object classes and attributes
    private const USER_OBJECT_CLASS = 'user';
    private const GROUP_OBJECT_CLASS = 'group';
    private const STANDARD_USER_ATTRIBUTES = [
        'samaccountname', 'userprincipalname', 'displayname', 'givenname',
        'sn', 'mail', 'telephonenumber', 'department', 'title', 'manager',
        'memberof', 'whencreated', 'whenchanged', 'lastlogon', 'badpwdcount',
        'accountexpires', 'useraccountcontrol'
    ];

    public function __construct(
        private readonly SsoAuditService $auditService,
        private readonly LdapService $ldapService,
        private readonly KerberosService $kerberosService
    ) {}

    /**
     * {@inheritdoc}
     */
    public function initiate(array $config, array $options = []): array
    {
        $this->validateConfiguration($config);

        // AD doesn't use traditional OAuth-style redirects
        // Instead, we prepare for direct authentication
        $authMethod = $options['method'] ?? 'ldap';

        try {
            if ($authMethod === 'kerberos' && $this->supportsFeature('kerberos')) {
                return $this->initiateKerberosAuth($config, $options);
            }

            return $this->initiateLdapAuth($config, $options);

        } catch (\Exception $e) {
            $this->auditService->logSsoError([
                'provider' => self::PROVIDER_NAME,
                'error' => 'initiation_failed',
                'message' => $e->getMessage(),
                'auth_method' => $authMethod,
                'domain' => $config['domain'] ?? 'unknown',
            ]);

            throw new SsoException(
                'Active Directory authentication initiation failed: ' . $e->getMessage(),
                previous: $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function handleCallback(Request $request, array $config): SsoSession
    {
        $this->validateConfiguration($config);

        $username = $request->input('username');
        $password = $request->input('password');
        $authMethod = $request->input('method', 'ldap');

        if (!$username) {
            throw new SsoException('Username is required for Active Directory authentication');
        }

        try {
            if ($authMethod === 'kerberos' && $this->supportsFeature('kerberos')) {
                return $this->handleKerberosAuth($username, $password, $config);
            }

            return $this->handleLdapAuth($username, $password, $config);

        } catch (SsoException $e) {
            throw $e; // Re-throw SSO exceptions
        } catch (\Exception $e) {
            $this->auditService->logSsoError([
                'provider' => self::PROVIDER_NAME,
                'error' => 'authentication_failed',
                'message' => $e->getMessage(),
                'username' => $username,
                'auth_method' => $authMethod,
                'domain' => $config['domain'] ?? 'unknown',
            ]);

            throw new SsoException(
                'Active Directory authentication failed: ' . $e->getMessage(),
                previous: $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function validateResponse($response, array $config): bool
    {
        // For AD, we validate the user data structure
        if (!is_array($response) || !isset($response['dn'])) {
            return false;
        }

        // Check if user account is active
        $userAccountControl = $response['useraccountcontrol'][0] ?? 0;

        // Check if account is disabled (UF_ACCOUNTDISABLE = 0x0002)
        if ($userAccountControl & 0x0002) {
            Log::warning('AD user account is disabled', [
                'dn' => $response['dn'],
                'samaccountname' => $response['samaccountname'][0] ?? 'unknown',
            ]);
            return false;
        }

        // Check if account is locked out (UF_LOCKOUT = 0x0010)
        if ($userAccountControl & 0x0010) {
            Log::warning('AD user account is locked out', [
                'dn' => $response['dn'],
                'samaccountname' => $response['samaccountname'][0] ?? 'unknown',
            ]);
            return false;
        }

        // Check account expiration
        $accountExpires = $response['accountexpires'][0] ?? 0;
        if ($accountExpires > 0) {
            // Convert Windows FILETIME to Unix timestamp
            $expiryTime = ($accountExpires - 116444736000000000) / 10000000;
            if (time() > $expiryTime) {
                Log::warning('AD user account has expired', [
                    'dn' => $response['dn'],
                    'samaccountname' => $response['samaccountname'][0] ?? 'unknown',
                    'expires_at' => date('Y-m-d H:i:s', (int)$expiryTime),
                ]);
                return false;
            }
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function extractUserAttributes($response, array $mapping = []): array
    {
        if (!is_array($response)) {
            return [];
        }

        $attributes = [];

        // Apply custom mapping first
        foreach ($mapping as $localKey => $adKey) {
            if (isset($response[strtolower($adKey)])) {
                $value = $response[strtolower($adKey)];
                $attributes[$localKey] = is_array($value) && count($value) === 1 ? $value[0] : $value;
            }
        }

        // Apply standard mappings if not already mapped
        $standardMappings = [
            'user_id' => ['samaccountname', 'userprincipalname'],
            'username' => ['samaccountname'],
            'email' => ['mail', 'userprincipalname'],
            'name' => ['displayname', 'cn'],
            'first_name' => ['givenname'],
            'last_name' => ['sn'],
            'phone' => ['telephonenumber'],
            'department' => ['department'],
            'title' => ['title'],
            'manager' => ['manager'],
            'groups' => ['memberof'],
        ];

        foreach ($standardMappings as $localKey => $possibleKeys) {
            if (!isset($attributes[$localKey])) {
                foreach ($possibleKeys as $key) {
                    if (isset($response[strtolower($key)])) {
                        $value = $response[strtolower($key)];
                        $attributes[$localKey] = is_array($value) && count($value) === 1 ? $value[0] : $value;
                        break;
                    }
                }
            }
        }

        // Process group memberships
        if (isset($attributes['groups']) && is_array($attributes['groups'])) {
            $attributes['groups'] = $this->processGroupMemberships($attributes['groups']);
        }

        // Add metadata
        $attributes['_metadata'] = [
            'dn' => $response['dn'] ?? null,
            'domain' => $this->extractDomainFromDn($response['dn'] ?? ''),
            'last_logon' => $this->convertAdTimestamp($response['lastlogon'][0] ?? 0),
            'when_created' => $this->convertAdTimestamp($response['whencreated'][0] ?? 0),
            'when_changed' => $this->convertAdTimestamp($response['whenchanged'][0] ?? 0),
            'bad_pwd_count' => (int)($response['badpwdcount'][0] ?? 0),
            'account_expires' => $this->convertAdTimestamp($response['accountexpires'][0] ?? 0),
        ];

        return $attributes;
    }

    /**
     * {@inheritdoc}
     */
    public function generateLogoutUrl(array $config, ?string $sessionId = null): ?string
    {
        // Active Directory doesn't have a web-based logout URL
        // Logout is handled by clearing local session
        return null;
    }

    /**
     * {@inheritdoc}
     */
    public function handleLogout(Request $request, array $config): bool
    {
        // For AD, we just log the logout event
        $username = $request->input('username', 'unknown');

        $this->auditService->logSsoLogout([
            'provider' => self::PROVIDER_NAME,
            'username' => $username,
            'domain' => $config['domain'] ?? 'unknown',
        ]);

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function getMetadata(array $config): array
    {
        return [
            'provider' => self::PROVIDER_NAME,
            'domain' => $config['domain'],
            'servers' => $config['servers'],
            'base_dn' => $config['base_dn'],
            'bind_dn' => $config['bind_dn'],
            'features' => self::SUPPORTED_FEATURES,
            'ldap_version' => $config['ldap_version'] ?? 3,
            'use_ssl' => $config['use_ssl'] ?? false,
            'use_tls' => $config['use_tls'] ?? false,
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function validateConfiguration(array $config): bool
    {
        $requiredKeys = [
            'domain',
            'servers',
            'base_dn',
            'bind_dn',
            'bind_password',
        ];

        foreach ($requiredKeys as $key) {
            if (empty($config[$key])) {
                throw new SsoConfigurationException("Missing required AD configuration key: {$key}");
            }
        }

        // Validate servers array
        if (!is_array($config['servers']) || empty($config['servers'])) {
            throw new SsoConfigurationException('AD servers must be a non-empty array');
        }

        // Validate DN format
        if (!$this->isValidDn($config['base_dn'])) {
            throw new SsoConfigurationException('Invalid base_dn format');
        }

        if (!$this->isValidDn($config['bind_dn'])) {
            throw new SsoConfigurationException('Invalid bind_dn format');
        }

        // Validate port numbers
        $port = $config['port'] ?? 389;
        if (!is_int($port) || $port < 1 || $port > 65535) {
            throw new SsoConfigurationException('Invalid LDAP port number');
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function getName(): string
    {
        return self::PROVIDER_NAME;
    }

    /**
     * {@inheritdoc}
     */
    public function supportsFeature(string $feature): bool
    {
        return in_array($feature, self::SUPPORTED_FEATURES, true);
    }

    /**
     * Initiate LDAP-based authentication
     */
    private function initiateLdapAuth(array $config, array $options): array
    {
        // Test LDAP connectivity
        $connection = $this->ldapService->connect($config);

        if (!$connection) {
            throw new SsoException('Failed to connect to Active Directory servers');
        }

        $this->auditService->logSsoInitiation([
            'provider' => self::PROVIDER_NAME,
            'auth_method' => 'ldap',
            'domain' => $config['domain'],
            'servers' => $config['servers'],
        ]);

        return [
            'method' => 'form',
            'action' => $options['callback_url'] ?? '/sso/ad/callback',
            'fields' => [
                'username' => ['type' => 'text', 'required' => true],
                'password' => ['type' => 'password', 'required' => true],
                'method' => ['type' => 'hidden', 'value' => 'ldap'],
            ],
        ];
    }

    /**
     * Initiate Kerberos authentication
     */
    private function initiateKerberosAuth(array $config, array $options): array
    {
        if (!$this->kerberosService->isAvailable()) {
            throw new SsoException('Kerberos authentication is not available');
        }

        $this->auditService->logSsoInitiation([
            'provider' => self::PROVIDER_NAME,
            'auth_method' => 'kerberos',
            'domain' => $config['domain'],
            'realm' => $config['kerberos']['realm'] ?? strtoupper($config['domain']),
        ]);

        return [
            'method' => 'negotiate',
            'realm' => $config['kerberos']['realm'] ?? strtoupper($config['domain']),
            'service_principal' => $config['kerberos']['service_principal'] ?? null,
        ];
    }

    /**
     * Handle LDAP authentication
     */
    private function handleLdapAuth(string $username, ?string $password, array $config): SsoSession
    {
        if (!$password) {
            throw new SsoException('Password is required for LDAP authentication');
        }

        // Sanitize username to prevent LDAP injection
        $username = $this->sanitizeLdapInput($username);

        // Connect to AD
        $connection = $this->ldapService->connect($config);
        if (!$connection) {
            throw new SsoException('Failed to connect to Active Directory');
        }

        try {
            // Authenticate user
            $userDn = $this->findUserDn($connection, $username, $config);
            if (!$userDn) {
                throw new SsoException('User not found in Active Directory');
            }

            // Attempt bind with user credentials
            if (!$this->ldapService->bind($connection, $userDn, $password)) {
                throw new SsoException('Invalid credentials');
            }

            // Get user details
            $userDetails = $this->getUserDetails($connection, $userDn, $config);
            if (!$userDetails) {
                throw new SsoException('Failed to retrieve user details');
            }

            // Validate user account status
            if (!$this->validateResponse($userDetails, $config)) {
                throw new SsoException('User account is disabled, locked, or expired');
            }

            // Extract attributes
            $attributes = $this->extractUserAttributes($userDetails, $config['attribute_mapping'] ?? []);

            // Create SSO session
            $ssoSession = new SsoSession([
                'provider' => self::PROVIDER_NAME,
                'external_id' => $attributes['user_id'] ?? $username,
                'session_id' => uniqid('ad_', true),
                'attributes' => $attributes,
                'valid_until' => $this->calculateSessionExpiry($config),
                'metadata' => [
                    'auth_method' => 'ldap',
                    'domain' => $config['domain'],
                    'dn' => $userDn,
                    'server' => $this->ldapService->getConnectedServer($connection),
                ],
            ]);

            // Log successful authentication
            $this->auditService->logSsoSuccess([
                'provider' => self::PROVIDER_NAME,
                'external_id' => $ssoSession->external_id,
                'username' => $username,
                'auth_method' => 'ldap',
                'domain' => $config['domain'],
                'dn' => $userDn,
            ]);

            return $ssoSession;

        } finally {
            $this->ldapService->close($connection);
        }
    }

    /**
     * Handle Kerberos authentication
     */
    private function handleKerberosAuth(string $username, ?string $password, array $config): SsoSession
    {
        $realm = $config['kerberos']['realm'] ?? strtoupper($config['domain']);
        $principal = $username . '@' . $realm;

        try {
            // Authenticate via Kerberos
            $ticket = $this->kerberosService->authenticate($principal, $password, $config['kerberos']);

            if (!$ticket) {
                throw new SsoException('Kerberos authentication failed');
            }

            // Get user details from LDAP using service account
            $connection = $this->ldapService->connect($config);
            if (!$connection) {
                throw new SsoException('Failed to connect to Active Directory for user lookup');
            }

            try {
                $userDn = $this->findUserDn($connection, $username, $config);
                if (!$userDn) {
                    throw new SsoException('User not found in Active Directory');
                }

                $userDetails = $this->getUserDetails($connection, $userDn, $config);
                if (!$userDetails) {
                    throw new SsoException('Failed to retrieve user details');
                }

                // Extract attributes
                $attributes = $this->extractUserAttributes($userDetails, $config['attribute_mapping'] ?? []);

                // Create SSO session
                $ssoSession = new SsoSession([
                    'provider' => self::PROVIDER_NAME,
                    'external_id' => $attributes['user_id'] ?? $username,
                    'session_id' => uniqid('ad_krb_', true),
                    'attributes' => $attributes,
                    'valid_until' => $this->calculateSessionExpiry($config),
                    'metadata' => [
                        'auth_method' => 'kerberos',
                        'domain' => $config['domain'],
                        'realm' => $realm,
                        'principal' => $principal,
                        'dn' => $userDn,
                        'ticket' => $ticket,
                    ],
                ]);

                // Log successful authentication
                $this->auditService->logSsoSuccess([
                    'provider' => self::PROVIDER_NAME,
                    'external_id' => $ssoSession->external_id,
                    'username' => $username,
                    'auth_method' => 'kerberos',
                    'domain' => $config['domain'],
                    'realm' => $realm,
                    'principal' => $principal,
                ]);

                return $ssoSession;

            } finally {
                $this->ldapService->close($connection);
            }

        } catch (\Exception $e) {
            throw new SsoException('Kerberos authentication failed: ' . $e->getMessage(), previous: $e);
        }
    }

    /**
     * Find user DN by username
     */
    private function findUserDn($connection, string $username, array $config): ?string
    {
        $baseDn = $config['base_dn'];
        $filter = $this->buildUserSearchFilter($username, $config);

        $result = $this->ldapService->search($connection, $baseDn, $filter, ['dn']);

        if (!$result || $this->ldapService->countEntries($connection, $result) === 0) {
            return null;
        }

        $entry = $this->ldapService->firstEntry($connection, $result);
        return $entry ? $this->ldapService->getDn($connection, $entry) : null;
    }

    /**
     * Get user details from LDAP
     */
    private function getUserDetails($connection, string $userDn, array $config): ?array
    {
        $attributes = array_merge(
            self::STANDARD_USER_ATTRIBUTES,
            $config['additional_attributes'] ?? []
        );

        $result = $this->ldapService->search($connection, $userDn, '(objectClass=*)', $attributes);

        if (!$result || $this->ldapService->countEntries($connection, $result) === 0) {
            return null;
        }

        $entry = $this->ldapService->firstEntry($connection, $result);
        return $entry ? $this->ldapService->getAttributes($connection, $entry) : null;
    }

    /**
     * Build user search filter
     */
    private function buildUserSearchFilter(string $username, array $config): string
    {
        $searchAttributes = $config['user_search_attributes'] ?? ['samaccountname', 'userprincipalname'];

        if (count($searchAttributes) === 1) {
            return sprintf('(&(objectClass=%s)(%s=%s))', self::USER_OBJECT_CLASS, $searchAttributes[0], $username);
        }

        $conditions = array_map(
            fn($attr) => "({$attr}={$username})",
            $searchAttributes
        );

        return sprintf('(&(objectClass=%s)(|%s))', self::USER_OBJECT_CLASS, implode('', $conditions));
    }

    /**
     * Process group memberships to extract group names
     */
    private function processGroupMemberships(array $groups): array
    {
        $processedGroups = [];

        foreach ($groups as $group) {
            if (is_string($group)) {
                // Extract CN from DN (e.g., "CN=Domain Admins,CN=Users,DC=example,DC=com" -> "Domain Admins")
                if (preg_match('/^CN=([^,]+),/', $group, $matches)) {
                    $processedGroups[] = $matches[1];
                } else {
                    $processedGroups[] = $group;
                }
            }
        }

        return array_unique($processedGroups);
    }

    /**
     * Convert Active Directory timestamp to Unix timestamp
     */
    private function convertAdTimestamp(string $adTimestamp): ?int
    {
        if (empty($adTimestamp) || $adTimestamp === '0') {
            return null;
        }

        // Convert Windows FILETIME (100-nanosecond intervals since 1601-01-01) to Unix timestamp
        $unixTimestamp = ($adTimestamp - 116444736000000000) / 10000000;

        return (int)$unixTimestamp;
    }

    /**
     * Extract domain from DN
     */
    private function extractDomainFromDn(string $dn): string
    {
        if (preg_match_all('/DC=([^,]+)/i', $dn, $matches)) {
            return implode('.', $matches[1]);
        }

        return '';
    }

    /**
     * Sanitize LDAP input to prevent injection attacks
     */
    private function sanitizeLdapInput(string $input): string
    {
        // Escape LDAP special characters
        $input = str_replace(['\\', '*', '(', ')', "\x00"], ['\\5c', '\\2a', '\\28', '\\29', '\\00'], $input);

        // Remove or escape other potentially dangerous characters
        $input = preg_replace('/[<>&"\']/u', '', $input);

        return trim($input);
    }

    /**
     * Validate DN format
     */
    private function isValidDn(string $dn): bool
    {
        // Basic DN validation - should contain at least one component
        return preg_match('/^[A-Za-z]+=.+/', $dn) === 1;
    }

    /**
     * Calculate session expiry based on configuration
     */
    private function calculateSessionExpiry(array $config): ?\DateTimeInterface
    {
        $hours = $config['session_lifetime_hours'] ?? 8;
        return new \DateTime("+{$hours} hours");
    }
}