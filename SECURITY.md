# Security Policy

## Supported Versions

We take security seriously and actively maintain security updates for the following versions:

| Version | Supported          |
| ------- | ------------------ |
| 1.1.x   | :white_check_mark: |
| 1.0.x   | :white_check_mark: |

## Reporting a Vulnerability

**Please do not report security vulnerabilities through public GitHub issues.**

If you discover a security vulnerability in the Laravel 2FA package, please report it to us privately. We appreciate your efforts to responsibly disclose your findings.

### How to Report

1. **Email**: Send a detailed report to [darshan@webmonks.in](mailto:darshan@webmonks.in)
2. **Subject**: `[SECURITY] Laravel 2FA - {Brief Description}`
3. **Include**:
   - Description of the vulnerability
   - Steps to reproduce the issue
   - Potential impact assessment
   - Any proof of concept code (if applicable)
   - Your suggested fix (if you have one)

### What to Expect

- **Acknowledgment**: Within 24 hours of your report
- **Initial Assessment**: Within 48 hours of acknowledgment
- **Status Updates**: Weekly updates on our progress
- **Resolution Timeline**: Critical issues within 7 days, others within 30 days

### Responsible Disclosure

We request that you:
- Give us reasonable time to investigate and fix the issue
- Do not publicly disclose the vulnerability until it has been resolved
- Do not exploit the vulnerability for malicious purposes
- Provide sufficient information to help us understand and reproduce the issue

## Security Measures

### Package Security Features (v1.1)

Laravel 2FA v1.1 implements comprehensive security measures including new enhancements:

#### Data Protection
- **Encryption**: All sensitive 2FA data (secrets, recovery codes) encrypted at rest
- **Secure Generation**: Cryptographically secure random number generation for codes
- **No Plain Text**: Never stores sensitive authentication data in plain text
- **Key Management**: Proper Laravel encryption key usage

#### Authentication Security
- **Short Expiry**: Default 5-minute expiry for OTP codes (10 minutes for voice calls)
- **Single Use**: All codes are single-use only
- **Multi-Layer Rate Limiting**: Global, per-user, per-IP, and per-device rate limiting
- **Enhanced Device Trust**: Advanced device fingerprinting with configurable expiration
- **Provider Validation**: WhatsApp and Voice call sender verification
- **Push Notification Security**: Biometric verification and device context validation

#### Session Management
- **Session Security**: Proper session invalidation and regeneration
- **Device Fingerprinting**: Browser and device characteristic tracking
- **Automatic Cleanup**: Expired codes and sessions automatically purged

#### Input Validation
- **Sanitization**: All user inputs properly validated and sanitized
- **Type Safety**: Strong typing and validation throughout
- **SQL Injection**: Protection through Laravel's query builder and ORM

### Configuration Security

#### Environment Variables
```env
# Ensure strong encryption keys
APP_KEY=base64:your-32-character-secret-key

# Use secure database credentials
DB_PASSWORD=strong-unique-password

# Configure proper SMS provider security
TWILIO_SID=your-account-sid
TWILIO_TOKEN=your-auth-token  # Keep this secret!
```

#### Production Recommendations
- Use HTTPS in production environments
- Implement proper CSRF protection
- Configure secure session settings
- Use environment variables for secrets
- Regular security updates and monitoring

### Rate Limiting Configuration
```php
// config/two-factor.php
'rate_limiting' => [
    'attempts' => 5,           // Maximum attempts before lockout
    'decay_minutes' => 15,     // Lockout duration in minutes
    'per_ip' => true,          // Enable IP-based limiting
    'track_devices' => true,   // Track device fingerprints
],
```

## Security Best Practices

### For Developers Using This Package

1. **Keep Updated**: Always use the latest version of the package
2. **Secure Configuration**: Use strong, unique configuration values
3. **HTTPS Only**: Never use 2FA over unencrypted connections
4. **Monitor Logs**: Implement proper logging and monitoring
5. **Regular Audits**: Perform regular security audits of your implementation

### For Package Integration

```php
// Secure middleware usage
Route::middleware(['auth', '2fa.required', 'throttle:5,1'])->group(function () {
    // Your protected routes
});

// Proper error handling
try {
    TwoFactor::generateCode($user, 'email');
} catch (Exception $e) {
    // Log the error securely (don't expose sensitive details)
    Log::error('2FA generation failed', ['user_id' => $user->id]);
    // Show user-friendly error message
    return response()->json(['error' => 'Authentication failed'], 422);
}

// Secure cleanup
TwoFactor::cleanupExpiredCodes(); // Run regularly via scheduler
```

### Communication Security Considerations

#### SMS Security
- **Provider Security**: Use reputable SMS providers with proper security
- **Message Content**: Never include sensitive data in SMS messages
- **Phone Validation**: Always validate and sanitize phone numbers
- **Provider Rotation**: Multiple providers with intelligent fallback

#### WhatsApp Security
- **Business API Validation**: Use official WhatsApp Business API when possible
- **Message Templates**: Follow WhatsApp's security guidelines for templates
- **Sender Verification**: Verify WhatsApp sender numbers are properly authenticated
- **Rate Limiting**: Implement WhatsApp-specific rate limiting to prevent abuse

#### Voice Call Security
- **TTS Security**: Ensure voice synthesis doesn't leak sensitive information
- **Call Validation**: Verify voice call completion before considering code delivered
- **Language Selection**: Validate language codes to prevent injection attacks

#### Push Notification Security
- **Token Validation**: Validate device tokens before sending notifications
- **Payload Encryption**: Encrypt sensitive data in push payloads
- **Biometric Verification**: Require biometric verification for high-security approvals
- **Device Context**: Include device and location context for security verification

## Known Security Considerations

### Rate Limiting
The package implements rate limiting, but you should also implement application-level rate limiting and monitoring for additional protection.

### SMS Vulnerabilities
SMS-based 2FA has known vulnerabilities (SIM swapping, SS7 attacks). Consider this when choosing 2FA methods for high-security applications.

### Session Management
Ensure your Laravel session configuration is secure, especially for production environments.

### Database Security
The package encrypts sensitive data, but ensure your database is properly secured and access is restricted.

## Security Updates

### Notification Process
- **Critical**: Immediate notification via GitHub Security Advisory
- **High**: Notification within 24 hours
- **Medium/Low**: Included in regular release notes

### Update Recommendations
- **Critical**: Update immediately
- **High**: Update within 7 days
- **Medium**: Update within 30 days
- **Low**: Update at next convenient maintenance window

## Security Research

We welcome security research and responsible disclosure. Security researchers who follow our responsible disclosure process may be acknowledged in our security advisories (with their permission).

### Hall of Fame

We maintain a security researchers hall of fame for those who help keep our package secure:

- *[No reports yet - be the first!]*

## Contact

For security-related questions or concerns:
- **Security Email**: darshan@webmonks.in
- **General Issues**: GitHub Issues (for non-security bugs)
- **Documentation**: GitHub Discussions

Thank you for helping keep Laravel 2FA secure! 🔒