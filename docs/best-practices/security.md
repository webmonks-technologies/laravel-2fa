# Security Best Practices

Comprehensive security best practices for implementing and maintaining Laravel 2FA v1.2 Enterprise in production environments.

## Table of Contents

- [Security Principles](#security-principles)
- [Implementation Security](#implementation-security)
- [Infrastructure Security](#infrastructure-security)
- [Application Security](#application-security)
- [Data Protection](#data-protection)
- [Access Control](#access-control)
- [Monitoring & Detection](#monitoring--detection)
- [Incident Response](#incident-response)
- [Security Testing](#security-testing)
- [Compliance & Auditing](#compliance--auditing)

## Security Principles

### Defense in Depth

Implement multiple layers of security controls:

```
┌─────────────────────────────────────────────┐
│                 User Layer                   │
├─────────────────────────────────────────────┤
│              Application Layer               │
├─────────────────────────────────────────────┤
│               Network Layer                  │
├─────────────────────────────────────────────┤
│              Infrastructure Layer            │
├─────────────────────────────────────────────┤
│                 Data Layer                   │
└─────────────────────────────────────────────┘
```

### Zero Trust Architecture

Never trust, always verify:

1. **Identity Verification**: Every user and device must be authenticated
2. **Least Privilege**: Minimum access rights for users and applications
3. **Assume Breach**: Design assuming the network is already compromised
4. **Continuous Validation**: Ongoing verification of security posture

### Security by Design

Build security into every component:

```php
// Secure Configuration Example
class SecureConfigurationManager
{
    public function getSecureDefaults(): array
    {
        return [
            // Encryption defaults
            'encryption' => [
                'algorithm' => 'AES-256-GCM',
                'key_rotation_days' => 90,
                'enforce_encryption' => true,
            ],

            // Session security
            'session' => [
                'secure' => true,               // HTTPS only
                'http_only' => true,           // No JS access
                'same_site' => 'strict',       // CSRF protection
                'lifetime' => 120,             // 2 hours max
            ],

            // Rate limiting
            'rate_limiting' => [
                'enabled' => true,
                'max_attempts' => 5,
                'decay_minutes' => 15,
                'lockout_duration' => 900,     // 15 minutes
            ],

            // Audit logging
            'audit' => [
                'enabled' => true,
                'level' => 'info',
                'retention_days' => 2555,      // 7 years
                'real_time_alerts' => true,
            ],
        ];
    }
}
```

## Implementation Security

### Secure Coding Practices

#### Input Validation & Sanitization

```php
// Comprehensive Input Validation
class SecureInputValidator
{
    public function validatePhoneNumber(string $phone): bool
    {
        // Remove all non-digit characters
        $cleaned = preg_replace('/[^0-9+]/', '', $phone);

        // Check format (E.164)
        if (!preg_match('/^\+[1-9]\d{1,14}$/', $cleaned)) {
            throw new InvalidArgumentException('Invalid phone number format');
        }

        // Additional security checks
        if (strlen($cleaned) > 16) {
            throw new InvalidArgumentException('Phone number too long');
        }

        return true;
    }

    public function validateOtpCode(string $code): bool
    {
        // Only allow digits
        if (!preg_match('/^[0-9]{6,8}$/', $code)) {
            throw new InvalidArgumentException('Invalid OTP format');
        }

        // Rate limit validation attempts
        $this->checkRateLimit();

        return true;
    }

    public function sanitizeUserAgent(string $userAgent): string
    {
        // Remove potentially dangerous characters
        $sanitized = preg_replace('/[<>"\']/', '', $userAgent);

        // Limit length
        return substr($sanitized, 0, 255);
    }

    private function checkRateLimit(): void
    {
        $key = 'validation_attempts:' . request()->ip();
        $attempts = cache()->get($key, 0);

        if ($attempts >= 10) {
            throw new TooManyRequestsException('Rate limit exceeded');
        }

        cache()->put($key, $attempts + 1, 300); // 5 minutes
    }
}
```

#### SQL Injection Prevention

```php
// Secure Database Queries
class SecureDatabaseAccess
{
    public function getUserTwoFactorStatus(int $userId): ?object
    {
        // Use parameterized queries
        return DB::table('two_factor_auth')
            ->where('user_id', '=', $userId)  // Parameterized
            ->select(['method', 'enabled', 'verified', 'last_used_at'])
            ->first();
    }

    public function logAuthenticationAttempt(array $data): void
    {
        // Validate and sanitize data
        $cleanData = [
            'user_id' => (int) $data['user_id'],
            'method' => $this->validateMethod($data['method']),
            'success' => (bool) $data['success'],
            'ip_address' => filter_var($data['ip_address'], FILTER_VALIDATE_IP),
            'user_agent' => $this->sanitizeUserAgent($data['user_agent']),
            'created_at' => now(),
        ];

        DB::table('two_factor_analytics_events')->insert($cleanData);
    }

    private function validateMethod(string $method): string
    {
        $allowedMethods = ['email', 'sms', 'totp', 'webauthn', 'recovery'];

        if (!in_array($method, $allowedMethods)) {
            throw new InvalidArgumentException('Invalid 2FA method');
        }

        return $method;
    }
}
```

#### XSS Prevention

```php
// XSS Protection
class XssProtection
{
    public function sanitizeOutput(string $content): string
    {
        // HTML entity encoding
        return htmlspecialchars($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public function sanitizeJsonResponse(array $data): array
    {
        return array_map(function ($value) {
            if (is_string($value)) {
                return $this->sanitizeOutput($value);
            }
            if (is_array($value)) {
                return $this->sanitizeJsonResponse($value);
            }
            return $value;
        }, $data);
    }

    public function generateCspHeader(): string
    {
        return "default-src 'self'; " .
               "script-src 'self' 'unsafe-inline'; " .
               "style-src 'self' 'unsafe-inline'; " .
               "img-src 'self' data: https:; " .
               "connect-src 'self'; " .
               "frame-ancestors 'none'; " .
               "base-uri 'self'; " .
               "form-action 'self'";
    }
}
```

#### CSRF Protection

```php
// Enhanced CSRF Protection
class CsrfProtection extends VerifyCsrfToken
{
    protected $except = [
        // No exceptions for 2FA endpoints
    ];

    public function handle($request, Closure $next)
    {
        // Add additional CSRF validation for sensitive operations
        if ($this->isSensitive2FAOperation($request)) {
            $this->validateDoubleSubmitCookie($request);
        }

        return parent::handle($request, $next);
    }

    private function isSensitive2FAOperation($request): bool
    {
        $sensitiveRoutes = [
            'two-factor/disable',
            'two-factor/recovery-codes/generate',
            'webauthn/register',
        ];

        return in_array($request->path(), $sensitiveRoutes);
    }

    private function validateDoubleSubmitCookie($request): void
    {
        $cookieToken = $request->cookie('csrf-token');
        $headerToken = $request->header('X-CSRF-TOKEN');

        if (!$cookieToken || !$headerToken || !hash_equals($cookieToken, $headerToken)) {
            throw new TokenMismatchException('CSRF token validation failed');
        }
    }
}
```

### Cryptographic Security

#### Secure Key Management

```php
// Secure Key Management
class SecureKeyManager
{
    private string $keyPath;
    private array $keyRotationSchedule;

    public function __construct()
    {
        $this->keyPath = config('two-factor.encryption.key_path');
        $this->keyRotationSchedule = config('two-factor.encryption.rotation_schedule');
    }

    public function generateEncryptionKey(): string
    {
        // Use cryptographically secure random generator
        return base64_encode(random_bytes(32)); // 256-bit key
    }

    public function rotateKeys(): void
    {
        $newKey = $this->generateEncryptionKey();
        $oldKey = $this->getCurrentKey();

        // Store new key
        $this->storeKey($newKey, 'current');

        // Keep old key for decryption
        $this->storeKey($oldKey, 'previous');

        // Re-encrypt data with new key
        $this->reEncryptData($oldKey, $newKey);

        // Schedule old key deletion
        Schedule::call(function () use ($oldKey) {
            $this->securelyDeleteKey($oldKey);
        })->delay(now()->addDays(30));
    }

    public function encryptSensitiveData(string $data): string
    {
        $key = $this->getCurrentKey();
        $nonce = random_bytes(12); // 96-bit nonce for GCM

        $encrypted = sodium_crypto_aead_aes256gcm_encrypt(
            $data,
            '', // No additional data
            $nonce,
            $key
        );

        return base64_encode($nonce . $encrypted);
    }

    public function decryptSensitiveData(string $encryptedData): string
    {
        $data = base64_decode($encryptedData);
        $nonce = substr($data, 0, 12);
        $encrypted = substr($data, 12);

        // Try current key first
        try {
            return sodium_crypto_aead_aes256gcm_decrypt(
                $encrypted,
                '',
                $nonce,
                $this->getCurrentKey()
            );
        } catch (SodiumException $e) {
            // Try previous key for backward compatibility
            return sodium_crypto_aead_aes256gcm_decrypt(
                $encrypted,
                '',
                $nonce,
                $this->getPreviousKey()
            );
        }
    }

    private function securelyDeleteKey(string $key): void
    {
        // Overwrite memory
        sodium_memzero($key);

        // Remove from storage
        $this->removeKeyFromStorage($key);
    }
}
```

#### Secure Random Number Generation

```php
// Secure Random Number Generation
class SecureRandomGenerator
{
    public function generateOtpCode(int $length = 6): string
    {
        $code = '';
        $max = pow(10, $length) - 1;

        do {
            $random = random_int(0, $max);
            $code = str_pad($random, $length, '0', STR_PAD_LEFT);
        } while ($this->isWeakCode($code));

        return $code;
    }

    public function generateRecoveryCode(int $length = 10): string
    {
        $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // Removed confusing chars
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];

            // Add hyphen every 5 characters for readability
            if ($i === 4 && $length > 5) {
                $code .= '-';
            }
        }

        return $code;
    }

    public function generateChallenge(int $length = 32): string
    {
        return base64_encode(random_bytes($length));
    }

    private function isWeakCode(string $code): bool
    {
        // Check for patterns
        if (preg_match('/(.)\1{2,}/', $code)) return true; // Repeating digits
        if (preg_match('/012|123|234|345|456|567|678|789/', $code)) return true; // Sequential
        if (preg_match('/987|876|765|654|543|432|321|210/', $code)) return true; // Reverse sequential

        return false;
    }
}
```

## Infrastructure Security

### Network Security

#### Firewall Configuration

```bash
#!/bin/bash
# Secure Firewall Configuration

# Default policies
ufw default deny incoming
ufw default allow outgoing

# SSH (restrict to management IPs)
ufw allow from 10.0.0.0/8 to any port 22
ufw allow from 172.16.0.0/12 to any port 22
ufw allow from 192.168.0.0/16 to any port 22

# HTTP/HTTPS (public access)
ufw allow 80/tcp
ufw allow 443/tcp

# Database (restrict to application servers)
ufw allow from 10.0.1.0/24 to any port 5432  # PostgreSQL
ufw allow from 10.0.1.0/24 to any port 3306  # MySQL

# Redis (restrict to application servers)
ufw allow from 10.0.1.0/24 to any port 6379

# Monitoring (restrict to monitoring servers)
ufw allow from 10.0.2.0/24 to any port 9090  # Prometheus
ufw allow from 10.0.2.0/24 to any port 3000  # Grafana

# Enable firewall
ufw enable

# Rate limiting for SSH
ufw limit ssh

# DDoS protection
ufw limit 80/tcp
ufw limit 443/tcp
```

#### Load Balancer Security

```nginx
# Nginx Security Configuration
server {
    listen 443 ssl http2;
    server_name your-app.com;

    # SSL Configuration
    ssl_certificate /etc/ssl/certs/your-app.crt;
    ssl_certificate_key /etc/ssl/private/your-app.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers ECDHE-RSA-AES256-GCM-SHA384:ECDHE-RSA-CHACHA20-POLY1305:ECDHE-RSA-AES128-GCM-SHA256;
    ssl_prefer_server_ciphers off;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 1d;
    ssl_session_tickets off;

    # HSTS
    add_header Strict-Transport-Security "max-age=63072000; includeSubDomains; preload" always;

    # Security headers
    add_header X-Frame-Options DENY always;
    add_header X-Content-Type-Options nosniff always;
    add_header X-XSS-Protection "1; mode=block" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'" always;

    # Rate limiting
    limit_req_zone $binary_remote_addr zone=auth:10m rate=5r/m;
    limit_req_zone $binary_remote_addr zone=api:10m rate=100r/m;

    # 2FA endpoints rate limiting
    location /two-factor/ {
        limit_req zone=auth burst=10 nodelay;
        proxy_pass http://backend;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }

    # API endpoints rate limiting
    location /api/ {
        limit_req zone=api burst=200 nodelay;
        proxy_pass http://backend;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }

    # Block common attack patterns
    location ~* /(wp-admin|wp-login|xmlrpc.php) {
        return 444;
    }

    # Block user agent patterns
    if ($http_user_agent ~* (bot|spider|crawler)) {
        return 444;
    }

    # Geo-blocking (if needed)
    # allow <trusted_countries>;
    # deny all;
}

# Rate limiting backend
upstream backend {
    least_conn;
    server 10.0.1.10:8080 max_fails=3 fail_timeout=30s;
    server 10.0.1.11:8080 max_fails=3 fail_timeout=30s;
    server 10.0.1.12:8080 max_fails=3 fail_timeout=30s;
}
```

### Database Security

```sql
-- Database Security Configuration

-- Create dedicated 2FA database user
CREATE USER 'laravel2fa'@'%' IDENTIFIED BY 'SecureRandomPassword123!';

-- Grant minimal required permissions
GRANT SELECT, INSERT, UPDATE, DELETE ON laravel2fa.two_factor_auth TO 'laravel2fa'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON laravel2fa.webauthn_credentials TO 'laravel2fa'@'%';
GRANT SELECT, INSERT ON laravel2fa.two_factor_analytics_events TO 'laravel2fa'@'%';

-- Enable SSL
ALTER USER 'laravel2fa'@'%' REQUIRE SSL;

-- Set connection limits
ALTER USER 'laravel2fa'@'%' WITH MAX_CONNECTIONS_PER_HOUR 1000;

-- Enable audit logging
SET GLOBAL general_log = 'ON';
SET GLOBAL log_output = 'TABLE';

-- Configure secure defaults
SET GLOBAL validate_password.policy = 'STRONG';
SET GLOBAL validate_password.length = 12;
SET GLOBAL validate_password.mixed_case_count = 1;
SET GLOBAL validate_password.number_count = 1;
SET GLOBAL validate_password.special_char_count = 1;

-- Enable slow query log
SET GLOBAL slow_query_log = 'ON';
SET GLOBAL long_query_time = 2;

FLUSH PRIVILEGES;
```

## Application Security

### Authentication Security

```php
// Enhanced Authentication Security
class EnhancedAuthSecurity
{
    public function implementSecureSession(): void
    {
        // Secure session configuration
        config([
            'session.driver' => 'redis',
            'session.lifetime' => 120,        // 2 hours
            'session.expire_on_close' => true,
            'session.encrypt' => true,
            'session.http_only' => true,
            'session.same_site' => 'strict',
            'session.secure' => true,         // HTTPS only
        ]);
    }

    public function implementSessionSecurity(Request $request): void
    {
        // Regenerate session ID after authentication
        $request->session()->regenerate();

        // Set session security flags
        $request->session()->put('_security', [
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => time(),
            'last_activity' => time(),
        ]);
    }

    public function validateSession(Request $request): bool
    {
        $security = $request->session()->get('_security');

        if (!$security) {
            return false;
        }

        // Validate IP address (optional, can break with mobile networks)
        if (config('auth.strict_ip_validation')) {
            if ($security['ip_address'] !== $request->ip()) {
                $this->logSecurityEvent('session_ip_mismatch', $request);
                return false;
            }
        }

        // Validate user agent
        if ($security['user_agent'] !== $request->userAgent()) {
            $this->logSecurityEvent('session_user_agent_mismatch', $request);
            return false;
        }

        // Check session age
        $maxAge = config('session.lifetime') * 60;
        if (time() - $security['created_at'] > $maxAge) {
            $this->logSecurityEvent('session_expired', $request);
            return false;
        }

        return true;
    }

    private function logSecurityEvent(string $event, Request $request): void
    {
        Log::warning("Security event: {$event}", [
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'session_id' => $request->session()->getId(),
            'user_id' => auth()->id(),
        ]);
    }
}
```

### API Security

```php
// API Security Implementation
class ApiSecurityMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        // Validate API key
        $this->validateApiKey($request);

        // Rate limiting
        $this->checkRateLimit($request);

        // Request signing validation
        $this->validateRequestSignature($request);

        // Input validation
        $this->validateInput($request);

        return $next($request);
    }

    private function validateApiKey(Request $request): void
    {
        $apiKey = $request->bearerToken();

        if (!$apiKey) {
            throw new UnauthorizedException('API key required');
        }

        // Hash the API key for comparison
        $hashedKey = hash('sha256', $apiKey);

        $client = ApiClient::where('api_key_hash', $hashedKey)
            ->where('active', true)
            ->first();

        if (!$client) {
            $this->logSecurityEvent('invalid_api_key', $request);
            throw new UnauthorizedException('Invalid API key');
        }

        // Check API key expiration
        if ($client->expires_at && $client->expires_at < now()) {
            throw new UnauthorizedException('API key expired');
        }

        // Update last used timestamp
        $client->update(['last_used_at' => now()]);

        // Set client context for request
        $request->attributes->set('api_client', $client);
    }

    private function validateRequestSignature(Request $request): void
    {
        $signature = $request->header('X-Signature');
        $timestamp = $request->header('X-Timestamp');

        if (!$signature || !$timestamp) {
            throw new BadRequestException('Request signature required');
        }

        // Check timestamp (prevent replay attacks)
        if (abs(time() - $timestamp) > 300) { // 5 minutes
            throw new BadRequestException('Request timestamp too old');
        }

        // Verify signature
        $client = $request->attributes->get('api_client');
        $payload = $request->getContent();
        $expectedSignature = hash_hmac('sha256', $timestamp . $payload, $client->secret);

        if (!hash_equals($signature, $expectedSignature)) {
            $this->logSecurityEvent('invalid_signature', $request);
            throw new UnauthorizedException('Invalid request signature');
        }
    }
}
```

## Data Protection

### Data Classification

```php
// Data Classification System
class DataClassificationService
{
    const CLASSIFICATION_PUBLIC = 'public';
    const CLASSIFICATION_INTERNAL = 'internal';
    const CLASSIFICATION_CONFIDENTIAL = 'confidential';
    const CLASSIFICATION_RESTRICTED = 'restricted';

    private array $dataClassifications = [
        // Public data (no encryption required)
        'user_id' => self::CLASSIFICATION_PUBLIC,
        'created_at' => self::CLASSIFICATION_PUBLIC,
        'method' => self::CLASSIFICATION_PUBLIC,

        // Internal data (encryption recommended)
        'ip_address' => self::CLASSIFICATION_INTERNAL,
        'user_agent' => self::CLASSIFICATION_INTERNAL,
        'location' => self::CLASSIFICATION_INTERNAL,

        // Confidential data (encryption required)
        'phone_number' => self::CLASSIFICATION_CONFIDENTIAL,
        'email' => self::CLASSIFICATION_CONFIDENTIAL,

        // Restricted data (strong encryption + access controls)
        'totp_secret' => self::CLASSIFICATION_RESTRICTED,
        'recovery_codes' => self::CLASSIFICATION_RESTRICTED,
        'webauthn_private_key' => self::CLASSIFICATION_RESTRICTED,
    ];

    public function getClassification(string $field): string
    {
        return $this->dataClassifications[$field] ?? self::CLASSIFICATION_INTERNAL;
    }

    public function requiresEncryption(string $field): bool
    {
        $classification = $this->getClassification($field);
        return in_array($classification, [
            self::CLASSIFICATION_CONFIDENTIAL,
            self::CLASSIFICATION_RESTRICTED
        ]);
    }

    public function getEncryptionStrength(string $field): string
    {
        $classification = $this->getClassification($field);

        return match ($classification) {
            self::CLASSIFICATION_RESTRICTED => 'AES-256-GCM',
            self::CLASSIFICATION_CONFIDENTIAL => 'AES-256-CBC',
            default => 'AES-128-CBC'
        };
    }
}
```

### Data Anonymization

```php
// Data Anonymization Service
class DataAnonymizationService
{
    public function anonymizeAnalyticsData(): void
    {
        // Anonymize old analytics data
        DB::table('two_factor_analytics_events')
            ->where('created_at', '<', now()->subDays(90))
            ->update([
                'ip_address' => DB::raw("CONCAT(SUBSTRING_INDEX(ip_address, '.', 3), '.0')"),
                'user_agent' => 'anonymized',
                'detailed_location' => null,
            ]);
    }

    public function anonymizeUserData(int $userId): void
    {
        // Replace with anonymized values
        DB::table('two_factor_analytics_events')
            ->where('user_id', $userId)
            ->update([
                'user_id' => null,
                'email_hash' => null,
                'anonymized' => true,
            ]);
    }

    public function pseudonymizeData(array $data): array
    {
        $pseudonymized = [];

        foreach ($data as $key => $value) {
            if (in_array($key, ['email', 'phone_number'])) {
                $pseudonymized[$key] = $this->generatePseudonym($value);
            } elseif ($key === 'ip_address') {
                $pseudonymized[$key] = $this->anonymizeIpAddress($value);
            } else {
                $pseudonymized[$key] = $value;
            }
        }

        return $pseudonymized;
    }

    private function generatePseudonym(string $value): string
    {
        // Use HMAC with a secret key for consistent pseudonymization
        $key = config('app.pseudonym_key');
        return hash_hmac('sha256', $value, $key);
    }

    private function anonymizeIpAddress(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            // IPv4: Replace last octet with 0
            $parts = explode('.', $ip);
            $parts[3] = '0';
            return implode('.', $parts);
        } elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            // IPv6: Replace last 80 bits with zeros
            $parts = explode(':', $ip);
            return implode(':', array_slice($parts, 0, 3)) . '::';
        }

        return 'anonymous';
    }
}
```

## Monitoring & Detection

### Security Monitoring

```php
// Comprehensive Security Monitoring
class SecurityMonitoringService
{
    public function monitorAuthenticationPatterns(): void
    {
        // Detect brute force attacks
        $this->detectBruteForceAttacks();

        // Detect credential stuffing
        $this->detectCredentialStuffing();

        // Detect unusual access patterns
        $this->detectUnusualAccessPatterns();

        // Detect device anomalies
        $this->detectDeviceAnomalies();
    }

    private function detectBruteForceAttacks(): void
    {
        $threshold = 10; // Failed attempts
        $timeWindow = 300; // 5 minutes

        $attackers = DB::table('two_factor_analytics_events')
            ->select('ip_address', DB::raw('COUNT(*) as attempts'))
            ->where('success', false)
            ->where('created_at', '>=', now()->subSeconds($timeWindow))
            ->groupBy('ip_address')
            ->having('attempts', '>=', $threshold)
            ->get();

        foreach ($attackers as $attacker) {
            $this->handleSecurityIncident('brute_force_attack', [
                'ip_address' => $attacker->ip_address,
                'attempts' => $attacker->attempts,
                'time_window' => $timeWindow,
            ]);
        }
    }

    private function detectCredentialStuffing(): void
    {
        // Detect multiple users from same IP with failed attempts
        $stuffingAttempts = DB::table('two_factor_analytics_events')
            ->select('ip_address', DB::raw('COUNT(DISTINCT user_id) as unique_users'))
            ->where('success', false)
            ->where('created_at', '>=', now()->subHour())
            ->groupBy('ip_address')
            ->having('unique_users', '>=', 5)
            ->get();

        foreach ($stuffingAttempts as $attempt) {
            $this->handleSecurityIncident('credential_stuffing', [
                'ip_address' => $attempt->ip_address,
                'unique_users' => $attempt->unique_users,
            ]);
        }
    }

    private function detectUnusualAccessPatterns(): void
    {
        // Detect access from unusual locations
        $users = User::with('twoFactorAuth')->get();

        foreach ($users as $user) {
            $recentLocations = $this->getUserRecentLocations($user->id);
            $currentLocation = $this->getCurrentUserLocation($user->id);

            if ($currentLocation && !$this->isLocationFamiliar($recentLocations, $currentLocation)) {
                $this->handleSecurityIncident('unusual_location', [
                    'user_id' => $user->id,
                    'current_location' => $currentLocation,
                    'recent_locations' => $recentLocations,
                ]);
            }
        }
    }

    private function handleSecurityIncident(string $type, array $details): void
    {
        // Log incident
        Log::warning("Security incident detected: {$type}", $details);

        // Create incident record
        SecurityIncident::create([
            'type' => $type,
            'severity' => $this->getIncidentSeverity($type),
            'details' => json_encode($details),
            'status' => 'open',
            'detected_at' => now(),
        ]);

        // Trigger automated response
        $this->triggerAutomatedResponse($type, $details);

        // Send alerts
        $this->sendSecurityAlert($type, $details);
    }

    private function triggerAutomatedResponse(string $type, array $details): void
    {
        switch ($type) {
            case 'brute_force_attack':
                // Block IP temporarily
                $this->blockIpAddress($details['ip_address'], 3600); // 1 hour
                break;

            case 'credential_stuffing':
                // Block IP and require additional verification
                $this->blockIpAddress($details['ip_address'], 7200); // 2 hours
                break;

            case 'unusual_location':
                // Require step-up authentication
                $this->requireStepUpAuth($details['user_id']);
                break;
        }
    }
}
```

### Threat Intelligence Integration

```php
// Threat Intelligence Integration
class ThreatIntelligenceService
{
    private array $threatFeeds = [
        'malicious_ips' => 'https://feeds.example.com/malicious-ips.txt',
        'tor_exit_nodes' => 'https://check.torproject.org/torbulkexitlist',
        'vpn_providers' => 'https://feeds.example.com/vpn-ips.json',
    ];

    public function updateThreatIntelligence(): void
    {
        foreach ($this->threatFeeds as $type => $url) {
            try {
                $data = Http::timeout(30)->get($url)->body();
                $this->processThreatFeed($type, $data);
            } catch (\Exception $e) {
                Log::error("Failed to update threat feed {$type}: " . $e->getMessage());
            }
        }
    }

    public function checkIpThreatLevel(string $ip): array
    {
        $threats = [];

        // Check against known malicious IPs
        if ($this->isKnownMaliciousIp($ip)) {
            $threats[] = 'malicious_ip';
        }

        // Check if it's a Tor exit node
        if ($this->isTorExitNode($ip)) {
            $threats[] = 'tor_exit_node';
        }

        // Check if it's from a VPN provider
        if ($this->isVpnProvider($ip)) {
            $threats[] = 'vpn_provider';
        }

        return [
            'threats' => $threats,
            'risk_score' => $this->calculateRiskScore($threats),
            'action_required' => count($threats) > 0,
        ];
    }

    private function calculateRiskScore(array $threats): float
    {
        $scores = [
            'malicious_ip' => 1.0,
            'tor_exit_node' => 0.7,
            'vpn_provider' => 0.3,
        ];

        $totalScore = 0;
        foreach ($threats as $threat) {
            $totalScore += $scores[$threat] ?? 0;
        }

        return min(1.0, $totalScore);
    }
}
```

## Incident Response

### Incident Response Plan

```php
// Incident Response Automation
class IncidentResponseManager
{
    public function handleSecurityBreach(SecurityIncident $incident): void
    {
        // 1. Immediate containment
        $this->containBreach($incident);

        // 2. Assessment
        $this->assessImpact($incident);

        // 3. Notification
        $this->notifyStakeholders($incident);

        // 4. Investigation
        $this->startInvestigation($incident);

        // 5. Recovery
        $this->initiateRecovery($incident);

        // 6. Documentation
        $this->documentIncident($incident);
    }

    private function containBreach(SecurityIncident $incident): void
    {
        switch ($incident->type) {
            case 'data_breach':
                // Isolate affected systems
                $this->isolateAffectedSystems($incident->details);

                // Revoke compromised credentials
                $this->revokeCompromisedCredentials($incident->details);

                // Block suspicious IPs
                $this->blockSuspiciousIps($incident->details);
                break;

            case 'account_takeover':
                // Lock affected accounts
                $this->lockAffectedAccounts($incident->details);

                // Force password reset
                $this->forcePasswordReset($incident->details);

                // Disable 2FA temporarily
                $this->temporarilyDisable2FA($incident->details);
                break;
        }
    }

    private function notifyStakeholders(SecurityIncident $incident): void
    {
        // Internal notifications
        $this->notifySecurityTeam($incident);
        $this->notifyManagement($incident);

        // External notifications (if required)
        if ($this->requiresExternalNotification($incident)) {
            $this->notifyRegulators($incident);
            $this->notifyAffectedUsers($incident);
            $this->notifyBusinessPartners($incident);
        }
    }

    private function requiresExternalNotification(SecurityIncident $incident): bool
    {
        // Check if incident meets notification criteria
        $criteria = [
            'affects_personal_data' => $this->affectsPersonalData($incident),
            'high_severity' => $incident->severity === 'critical',
            'regulatory_requirement' => $this->hasRegulatoryRequirement($incident),
        ];

        return in_array(true, $criteria);
    }

    public function generateIncidentReport(SecurityIncident $incident): array
    {
        return [
            'incident_id' => $incident->id,
            'type' => $incident->type,
            'severity' => $incident->severity,
            'detected_at' => $incident->detected_at,
            'resolved_at' => $incident->resolved_at,
            'timeline' => $this->generateTimeline($incident),
            'impact_assessment' => $this->getImpactAssessment($incident),
            'root_cause_analysis' => $this->getRootCauseAnalysis($incident),
            'lessons_learned' => $this->getLessonsLearned($incident),
            'remediation_actions' => $this->getRemediationActions($incident),
        ];
    }
}
```

## Security Testing

### Automated Security Testing

```php
// Security Testing Suite
class SecurityTestSuite
{
    public function runSecurityTests(): array
    {
        $results = [];

        $results['authentication'] = $this->testAuthenticationSecurity();
        $results['authorization'] = $this->testAuthorizationSecurity();
        $results['input_validation'] = $this->testInputValidation();
        $results['session_management'] = $this->testSessionManagement();
        $results['cryptography'] = $this->testCryptographicSecurity();
        $results['error_handling'] = $this->testErrorHandling();

        return $results;
    }

    private function testAuthenticationSecurity(): array
    {
        $tests = [];

        // Test brute force protection
        $tests['brute_force_protection'] = $this->testBruteForceProtection();

        // Test credential validation
        $tests['credential_validation'] = $this->testCredentialValidation();

        // Test multi-factor authentication
        $tests['mfa_bypass'] = $this->testMfaBypass();

        // Test account lockout
        $tests['account_lockout'] = $this->testAccountLockout();

        return $tests;
    }

    private function testInputValidation(): array
    {
        $tests = [];

        // Test SQL injection
        $tests['sql_injection'] = $this->testSqlInjection();

        // Test XSS
        $tests['xss'] = $this->testXssVulnerabilities();

        // Test command injection
        $tests['command_injection'] = $this->testCommandInjection();

        // Test path traversal
        $tests['path_traversal'] = $this->testPathTraversal();

        return $tests;
    }

    private function testSqlInjection(): array
    {
        $payloads = [
            "'; DROP TABLE users; --",
            "1' OR '1'='1",
            "' UNION SELECT * FROM two_factor_auth --",
            "'; EXEC xp_cmdshell('whoami'); --",
        ];

        $results = [];

        foreach ($payloads as $payload) {
            try {
                // Test against various endpoints
                $response = Http::post('/api/2fa/v1/verify', [
                    'code' => $payload,
                    'method' => 'email'
                ]);

                $results[] = [
                    'payload' => $payload,
                    'blocked' => $response->status() === 400,
                    'response' => $response->json(),
                ];
            } catch (\Exception $e) {
                $results[] = [
                    'payload' => $payload,
                    'blocked' => true,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $results;
    }

    private function testXssVulnerabilities(): array
    {
        $payloads = [
            "<script>alert('XSS')</script>",
            "javascript:alert('XSS')",
            "<img src=x onerror=alert('XSS')>",
            "';alert('XSS');//",
        ];

        $results = [];

        foreach ($payloads as $payload) {
            // Test various input fields
            $response = Http::post('/api/2fa/v1/webauthn/register', [
                'device_name' => $payload,
            ]);

            $results[] = [
                'payload' => $payload,
                'sanitized' => !str_contains($response->body(), $payload),
                'response' => $response->json(),
            ];
        }

        return $results;
    }
}
```

### Penetration Testing Checklist

```markdown
# 2FA Penetration Testing Checklist

## Authentication Bypass
- [ ] Test for authentication bypass vulnerabilities
- [ ] Test for session fixation attacks
- [ ] Test for privilege escalation
- [ ] Test for JWT token manipulation
- [ ] Test for OAuth flow vulnerabilities

## Multi-Factor Authentication
- [ ] Test for MFA bypass techniques
- [ ] Test for backup code enumeration
- [ ] Test for TOTP time manipulation
- [ ] Test for SMS interception vulnerabilities
- [ ] Test for WebAuthn replay attacks

## Session Management
- [ ] Test for session hijacking
- [ ] Test for session fixation
- [ ] Test for concurrent session handling
- [ ] Test for session timeout enforcement
- [ ] Test for secure session destruction

## Input Validation
- [ ] Test for SQL injection in all parameters
- [ ] Test for NoSQL injection (if applicable)
- [ ] Test for XSS in user inputs
- [ ] Test for CSRF vulnerabilities
- [ ] Test for XML external entity (XXE) attacks

## Business Logic
- [ ] Test for rate limiting bypass
- [ ] Test for concurrent request handling
- [ ] Test for race conditions
- [ ] Test for backup code reuse
- [ ] Test for recovery flow vulnerabilities

## Infrastructure
- [ ] Test for information disclosure
- [ ] Test for directory traversal
- [ ] Test for file upload vulnerabilities
- [ ] Test for server-side request forgery (SSRF)
- [ ] Test for remote code execution
```

## Compliance & Auditing

### Audit Logging Implementation

```php
// Comprehensive Audit Logging
class AuditLogger
{
    public function logSecurityEvent(string $event, array $context = []): void
    {
        $auditData = [
            'event_id' => Str::uuid(),
            'event_type' => $event,
            'user_id' => auth()->id(),
            'session_id' => session()->getId(),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(),
            'method' => request()->method(),
            'timestamp' => now(),
            'context' => $context,
            'risk_score' => $this->calculateRiskScore($event, $context),
        ];

        // Store in database
        DB::table('security_audit_logs')->insert($auditData);

        // Send to SIEM if configured
        if (config('audit.siem.enabled')) {
            $this->sendToSiem($auditData);
        }

        // Real-time alerting for high-risk events
        if ($auditData['risk_score'] >= 0.8) {
            $this->sendRealTimeAlert($auditData);
        }
    }

    public function logDataAccess(string $dataType, array $details = []): void
    {
        $this->logSecurityEvent('data_access', array_merge([
            'data_type' => $dataType,
            'classification' => $this->getDataClassification($dataType),
        ], $details));
    }

    public function logPrivilegeEscalation(array $details): void
    {
        $this->logSecurityEvent('privilege_escalation', array_merge([
            'severity' => 'high',
            'requires_investigation' => true,
        ], $details));
    }

    public function generateComplianceReport(string $framework, array $filters = []): array
    {
        $query = DB::table('security_audit_logs')
            ->where('timestamp', '>=', $filters['start_date'] ?? now()->subYear())
            ->where('timestamp', '<=', $filters['end_date'] ?? now());

        if (isset($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        $events = $query->get();

        return [
            'framework' => $framework,
            'period' => [
                'start' => $filters['start_date'] ?? now()->subYear(),
                'end' => $filters['end_date'] ?? now(),
            ],
            'total_events' => $events->count(),
            'security_events' => $events->where('risk_score', '>=', 0.5)->count(),
            'data_access_events' => $events->where('event_type', 'data_access')->count(),
            'authentication_events' => $events->whereIn('event_type', [
                'login_success', 'login_failure', '2fa_success', '2fa_failure'
            ])->count(),
            'compliance_violations' => $this->identifyComplianceViolations($events, $framework),
            'recommendations' => $this->generateRecommendations($events, $framework),
        ];
    }
}
```

---

**Security Implementation Complete!** 🔒

This comprehensive security guide provides enterprise-grade security practices for Laravel 2FA v1.2. Regular security reviews and updates are essential for maintaining a strong security posture.

For additional security resources:
- [Compliance Documentation](../compliance/README.md)
- [Monitoring Guide](../operations/monitoring.md)
- [Incident Response Playbook](../operations/incident-response.md)