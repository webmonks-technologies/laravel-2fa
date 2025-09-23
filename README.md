# Laravel 2FA

[![Latest Version on Packagist](https://img.shields.io/packagist/v/webmonks/laravel-2fa.svg?style=flat-square)](https://packagist.org/packages/webmonks/laravel-2fa)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/webmonks-technologies/laravel-2fa/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/webmonks-technologies/laravel-2fa/actions?query=workflow%3Atests+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/webmonks/laravel-2fa.svg?style=flat-square)](https://packagist.org/packages/webmonks/laravel-2fa)
[![PHP Version Require](https://img.shields.io/packagist/php-v/webmonks/laravel-2fa?style=flat-square)](https://packagist.org/packages/webmonks/laravel-2fa)
[![License](https://img.shields.io/github/license/webmonks-technologies/laravel-2fa?style=flat-square)](https://github.com/webmonks-technologies/laravel-2fa/blob/main/LICENSE.md)

**The definitive Laravel 2FA package with true plug-and-play architecture. Zero configuration required - works instantly with Laravel Mail, then scales to enterprise needs.**

Transform your Laravel authentication from basic to bulletproof in 30 seconds. Unlike other 2FA packages that force you into rigid patterns, Laravel 2FA gives you the freedom to start simple and customize everything as your requirements evolve.

## Why Laravel 2FA?

**🚀 30-Second Setup**: Install, migrate, protect routes - done. Email OTP works immediately with your existing Laravel Mail configuration.

**🔌 True Plug & Play**: Start with zero configuration, then customize anything. No vendor lock-in, no forced dependencies, no architectural constraints.

**🎯 Production Battle-Tested**: 96 comprehensive tests, 227 assertions, extensive security features, and real-world deployment experience.

**🏗️ Enterprise-Ready Architecture**: Multi-auth support, device trust management, comprehensive rate limiting, audit logging, and extensible provider system.

## Key Features

- **🔐 Complete 2FA Methods**: Email OTP (zero-config), SMS OTP, TOTP/Google Authenticator, Recovery Codes
- **🛡️ Multi-Auth Guards**: Native support for web, admin, api, customer - any authentication guard
- **📱 SMS Provider Flexibility**: Twilio, Vonage, AWS SNS with multi-provider fallback architecture
- **🎛️ Device Trust Management**: Remember trusted devices with configurable expiration
- **⚡ Advanced Security**: Rate limiting, encrypted storage, audit logging, brute force protection
- **🔧 100% Customizable**: Override providers, templates, logic, UI - or use sensible defaults
- **🧪 Thoroughly Tested**: 95%+ coverage with PestPHP for rock-solid reliability
- **📦 Laravel 10, 11, 12+ Ready**: Modern Laravel compatibility with future-proof architecture

## Requirements

- **PHP**: 8.1+ minimum
- **Laravel**: 10.0+ (supports 11.x, 12.x)
- **Optional SMS**: Twilio SDK, Vonage, or AWS SNS for SMS functionality

## Quick Start (30 Seconds)

### 1. Install & Setup

```bash
composer require webmonks/laravel-2fa
php artisan two-factor:install
php artisan migrate
```

### 2. Prepare Your User Model

```php
<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Traits\HasTwoFactorAuthentication;

class User extends Authenticatable implements TwoFactorAuthenticatable
{
    use HasTwoFactorAuthentication;

    // Your existing model code...
}
```

### 3. Protect Routes & Enable 2FA

```php
// Protect routes (in routes/web.php)
Route::group(['middleware' => ['auth', '2fa']], function () {
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/sensitive-data', [DataController::class, 'show']);
});

// Enable 2FA for users (in your controller)
use WebMonks\Laravel2FA\Facades\TwoFactor;

// Email OTP (works immediately - zero configuration needed)
TwoFactor::enable($user, 'email');

// TOTP/Google Authenticator
TwoFactor::enable($user, 'totp');
$qrCodeUrl = TwoFactor::getTotpQrCodeUrl($user); // Show this QR to user
```

**That's it!** Your routes are now protected with email-based 2FA using Laravel's built-in mail system.

## Zero Configuration Philosophy

Laravel 2FA works instantly with your existing setup, then grows with your needs:

```php
// Day 1: Email OTP (works immediately)
TwoFactor::enable($user, 'email');
TwoFactor::generateCode($user, 'email'); // Sends via Laravel Mail

// Day 30: Add SMS when ready
// .env: TWILIO_SID=xxx TWILIO_TOKEN=yyy TWILIO_FROM=+1234567890
TwoFactor::setPhoneNumber($user, '+15551234567');
TwoFactor::enable($user, 'sms');

// Day 90: Add TOTP for power users
TwoFactor::enable($user, 'totp');
$qrCode = TwoFactor::getTotpQrCodeUrl($user);

// Day 180: Add device trust and recovery codes
$recoveryCodes = TwoFactor::generateRecoveryCodes($user);
TwoFactor::trustDevice($user, $deviceFingerprint);
```

## Complete Installation Guide

### Basic Installation

```bash
# Install the package
composer require webmonks/laravel-2fa

# Run installation (publishes config, migrations)
php artisan two-factor:install

# Run migrations
php artisan migrate
```

### Optional: Publish Configuration

```bash
# Publish config for customization (optional)
php artisan vendor:publish --tag=two-factor-config

# Publish views for UI customization (optional)
php artisan vendor:publish --tag=two-factor-views
```

### Optional: SMS Provider Setup

#### For Twilio (Recommended)

```bash
composer require twilio/sdk
```

```env
# .env
TWO_FACTOR_SMS_ENABLED=true
TWILIO_SID=your_account_sid
TWILIO_TOKEN=your_auth_token
TWILIO_FROM=+15551234567
```

#### For Vonage/Nexmo

```bash
composer require vonage/client
```

```env
# .env
TWO_FACTOR_SMS_ENABLED=true
TWO_FACTOR_SMS_DRIVER=vonage
VONAGE_API_KEY=your_api_key
VONAGE_API_SECRET=your_api_secret
VONAGE_FROM=YourApp
```

#### For AWS SNS

```bash
composer require aws/aws-sdk-php
```

```env
# .env
TWO_FACTOR_SMS_ENABLED=true
TWO_FACTOR_SMS_DRIVER=aws-sns
AWS_ACCESS_KEY_ID=your_access_key
AWS_SECRET_ACCESS_KEY=your_secret_key
AWS_DEFAULT_REGION=us-east-1
```

## Usage Examples

### Email OTP (Zero Configuration)

```php
use WebMonks\Laravel2FA\Facades\TwoFactor;

// Enable email 2FA (works immediately with Laravel Mail)
TwoFactor::enable($user, 'email');

// Generate and send code
TwoFactor::generateCode($user, 'email');
// User receives: "Your verification code is: 123456"

// Verify code
$isValid = TwoFactor::verifyCode($user, '123456', 'email');

// Check status
$isEnabled = TwoFactor::isEnabled($user, 'email');
```

### SMS OTP (Once Provider Configured)

```php
// Set user's phone number
TwoFactor::setPhoneNumber($user, '+15551234567');

// Enable SMS 2FA
TwoFactor::enable($user, 'sms');

// Generate and send SMS
$sent = TwoFactor::generateCode($user, 'sms');
if ($sent) {
    return response()->json(['message' => 'SMS sent to your phone']);
}

// Verify SMS code
$isValid = TwoFactor::verifyCode($user, $request->input('code'), 'sms');
```

### TOTP/Google Authenticator

```php
// Enable TOTP
TwoFactor::enable($user, 'totp');

// Get QR code URL for setup
$qrCodeUrl = TwoFactor::getTotpQrCodeUrl($user);
// Display this QR code to user for scanning with Google Authenticator

// Get setup key (alternative to QR code)
$setupKey = TwoFactor::getTotpSecretKey($user);

// Verify TOTP code
$isValid = TwoFactor::verifyCode($user, '123456', 'totp');
```

### Recovery Codes

```php
// Generate recovery codes
$codes = TwoFactor::generateRecoveryCodes($user);
// Returns: ['a1b2c3d4e5', 'f6g7h8i9j0', ...] (8 codes by default)

// Show codes to user for safe storage
foreach ($codes as $code) {
    echo "Recovery code: {$code}\n";
}

// Verify recovery code
$isValid = TwoFactor::verifyRecoveryCode($user, 'a1b2c3d4e5');

// Check remaining recovery codes
$remaining = TwoFactor::getRemainingRecoveryCodes($user);
```

### Device Trust Management

```php
// Generate device fingerprint (your implementation)
$deviceFingerprint = hash('sha256', $request->ip() . $request->userAgent());

// Trust current device
TwoFactor::trustDevice($user, $deviceFingerprint);

// Check if device is trusted
if (TwoFactor::isDeviceTrusted($user, $deviceFingerprint)) {
    // Skip 2FA for trusted device
    return redirect('/dashboard');
}

// Remove trusted device
TwoFactor::removeTrustedDevice($user, $deviceFingerprint);

// Get all trusted devices
$trustedDevices = TwoFactor::getTrustedDevices($user);
```

## Multi-Auth Guard Support

Laravel 2FA natively supports multiple authentication guards for complex applications:

### Configuration

```php
// config/two-factor.php
'guards' => [
    'web' => [
        'enabled' => true,
        'model' => \App\Models\User::class,
        'routes' => [
            'challenge' => '/two-factor/challenge',
            'verify' => '/two-factor/verify',
        ],
    ],
    'admin' => [
        'enabled' => true,
        'model' => \App\Models\Admin::class,
        'routes' => [
            'challenge' => '/admin/two-factor/challenge',
            'verify' => '/admin/two-factor/verify',
        ],
    ],
    'api' => [
        'enabled' => true,
        'model' => \App\Models\User::class,
        'stateless' => true, // No sessions for API
    ],
    'customer' => [
        'enabled' => true,
        'model' => \App\Models\Customer::class,
        'routes' => [
            'challenge' => '/customer/two-factor/challenge',
            'verify' => '/customer/two-factor/verify',
        ],
    ],
],
```

### Usage with Guards

```php
// Enable 2FA for different guards
TwoFactor::enable($user, 'email', 'web');
TwoFactor::enable($admin, 'totp', 'admin');
TwoFactor::enable($customer, 'sms', 'customer');

// Guard-specific middleware
Route::group(['middleware' => ['auth:admin', '2fa:admin']], function () {
    Route::get('/admin/dashboard', [AdminController::class, 'dashboard']);
});

Route::group(['middleware' => ['auth:customer', '2fa:customer']], function () {
    Route::get('/customer/profile', [CustomerController::class, 'profile']);
});

// API routes with stateless 2FA
Route::middleware(['auth:sanctum', '2fa:api'])->group(function () {
    Route::get('/api/user', function (Request $request) {
        return $request->user();
    });
});

// Verify codes with specific guard
$isValid = TwoFactor::verifyCode($admin, $code, 'totp', 'admin');
$isValid = TwoFactor::verifyCode($user, $code, 'email', 'api');
```

## Advanced Features

### Rate Limiting & Security

```php
// Built-in rate limiting (configurable)
'rate_limiting' => [
    'enabled' => true,
    'max_attempts' => 5,           // 5 attempts
    'decay_minutes' => 15,         // per 15 minutes
],

// SMS-specific rate limiting
'sms' => [
    'rate_limiting' => [
        'per_phone_number' => [
            'max_attempts' => 10,      // 10 SMS per phone
            'decay_minutes' => 60,     // per hour
        ],
        'global' => [
            'max_attempts' => 1000,    // 1000 SMS total
            'decay_minutes' => 60,     // per hour
        ],
    ],
],
```

### Audit Logging

```php
// Enable comprehensive logging
'logging' => [
    'enabled' => true,
    'channel' => 'stack', // Uses Laravel's logging
    'events' => [
        'enabled' => true,      // Log when 2FA enabled
        'disabled' => true,     // Log when 2FA disabled
        'verified' => true,     // Log successful verifications
        'failed' => true,       // Log failed attempts
        'recovery_used' => true, // Log recovery code usage
    ],
],
```

### Custom Email Templates

```php
// Publish views for customization
php artisan vendor:publish --tag=two-factor-views

// Customize email templates in:
// resources/views/vendor/two-factor/emails/code.blade.php
// resources/views/vendor/two-factor/emails/code-text.blade.php
```

### Custom SMS Provider

```php
<?php

namespace App\Providers\Sms;

use WebMonks\Laravel2FA\Contracts\SmsProvider;
use WebMonks\Laravel2FA\Providers\Sms\AbstractSmsProvider;

class CustomSmsProvider extends AbstractSmsProvider
{
    public function send(string $to, string $message, array $options = []): bool
    {
        // Your custom SMS logic here
        $response = Http::post('https://api.yoursms.com/send', [
            'api_key' => $this->config['api_key'],
            'to' => $to,
            'message' => $message,
        ]);

        return $response->successful();
    }

    public function getName(): string
    {
        return 'custom';
    }

    public function getMaxMessageLength(): int
    {
        return 160;
    }

    public function getRequiredConfig(): array
    {
        return ['api_key', 'api_secret'];
    }
}
```

Register in your service provider:

```php
// AppServiceProvider.php
public function register()
{
    $this->app->bind('two-factor.sms.custom', function ($app) {
        $config = config('two-factor.sms.drivers.custom', []);
        return new CustomSmsProvider($config);
    });
}
```

## API & JSON Responses

For API applications, Laravel 2FA provides structured JSON responses:

### API Middleware

```php
Route::middleware(['auth:sanctum', '2fa:api'])->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::post('/sensitive-action', [ApiController::class, 'sensitiveAction']);
});
```

### JSON Response Format

When 2FA is required, the middleware returns:

```json
{
    "message": "Two-factor authentication required",
    "error": "two_factor_required",
    "available_methods": ["email", "sms", "totp"],
    "challenge_url": "/api/two-factor/challenge"
}
```

### API Endpoints

```php
// Generate codes via API
POST /api/two-factor/generate
{
    "method": "email"
}

// Verify codes via API
POST /api/two-factor/verify
{
    "code": "123456",
    "method": "email"
}

// Get user 2FA status
GET /api/two-factor/status
```

## Testing

### Running Tests

```bash
# Run all tests
composer test

# Run with coverage
composer test-coverage

# Run specific test suite
./vendor/bin/pest tests/Feature/EmailOtpTest.php
./vendor/bin/pest tests/Feature/SmsOtpTest.php
./vendor/bin/pest tests/Feature/TotpTest.php
```

### Test Your Integration

```php
use Illuminate\Support\Facades\Notification;
use WebMonks\Laravel2FA\Notifications\TwoFactorSmsCode;
use WebMonks\Laravel2FA\Facades\TwoFactor;

public function test_email_otp_flow()
{
    Mail::fake();

    // Enable email 2FA
    TwoFactor::enable($this->user, 'email');

    // Generate code
    TwoFactor::generateCode($this->user, 'email');

    // Assert email was sent
    Mail::assertSent(TwoFactorCodeMail::class);

    // Verify code works
    $code = TwoFactor::getLastGeneratedCode($this->user, 'email');
    $this->assertTrue(TwoFactor::verifyCode($this->user, $code, 'email'));
}

public function test_sms_otp_flow()
{
    Notification::fake();

    // Setup SMS
    TwoFactor::setPhoneNumber($this->user, '+15551234567');
    TwoFactor::enable($this->user, 'sms');

    // Generate SMS code
    TwoFactor::generateCode($this->user, 'sms');

    // Assert SMS notification sent
    Notification::assertSentTo($this->user, TwoFactorSmsCode::class);
}
```

## Artisan Commands

Laravel 2FA includes helpful Artisan commands for management:

```bash
# Install package (publishes config & migrations)
php artisan two-factor:install

# Enable 2FA for a user
php artisan two-factor:enable "App\Models\User" 1 --method=email
php artisan two-factor:enable "App\Models\Admin" 5 --method=totp --guard=admin

# Disable 2FA for a user
php artisan two-factor:disable "App\Models\User" 1
php artisan two-factor:disable "App\Models\Admin" 5 --guard=admin

# Check 2FA status
php artisan two-factor:status "App\Models\User" 1
php artisan two-factor:status --all
php artisan two-factor:status --guard=admin

# Generate recovery codes
php artisan two-factor:recovery-codes "App\Models\User" 1
```

## Configuration Reference

### Core Configuration

```php
// config/two-factor.php

'default_method' => 'email',

'enabled_methods' => [
    'email' => true,            // Email OTP (zero config)
    'sms' => false,             // SMS OTP (requires provider)
    'totp' => true,             // TOTP/Google Authenticator
    'recovery_codes' => true,   // Recovery codes
],

'email' => [
    'length' => 6,              // Code length
    'expire_minutes' => 10,     // Code expiration
    'throttle_minutes' => 1,    // Send throttling
    'max_attempts' => 5,        // Max verification attempts
    'queue' => 'default',       // Queue for sending emails
],

'sms' => [
    'length' => 6,
    'expire_minutes' => 10,
    'driver' => 'twilio',       // SMS provider
    'message_template' => 'Your {app_name} code: {code}',
],

'totp' => [
    'issuer' => 'YourApp',      // App name in authenticator
    'algorithm' => 'sha1',      // TOTP algorithm
    'digits' => 6,              // Code digits
    'period' => 30,             // Code validity period
    'window' => 1,              // Time window tolerance
],

'recovery_codes' => [
    'count' => 8,               // Number of recovery codes
    'length' => 10,             // Recovery code length
],
```

### Environment Variables

```env
# Core settings
TWO_FACTOR_DEFAULT_METHOD=email
TWO_FACTOR_EMAIL_ENABLED=true
TWO_FACTOR_SMS_ENABLED=false
TWO_FACTOR_TOTP_ENABLED=true

# Email settings
TWO_FACTOR_EMAIL_OTP_LENGTH=6
TWO_FACTOR_EMAIL_EXPIRE_MINUTES=10
TWO_FACTOR_EMAIL_MAX_ATTEMPTS=5

# SMS settings (Twilio example)
TWILIO_SID=your_account_sid
TWILIO_TOKEN=your_auth_token
TWILIO_FROM=+15551234567

# Rate limiting
TWO_FACTOR_RATE_LIMITING_ENABLED=true
TWO_FACTOR_RATE_LIMIT_MAX_ATTEMPTS=5
TWO_FACTOR_RATE_LIMIT_DECAY_MINUTES=15

# Security
TWO_FACTOR_ENCRYPTION_ENABLED=true
TWO_FACTOR_LOGGING_ENABLED=true
TWO_FACTOR_REMEMBER_DEVICE_DAYS=30
```

## Performance & Optimization

### Queue Configuration

```php
// Email & SMS can be queued for better performance
'email' => [
    'queue' => true,
    'queue_name' => 'notifications',
],

'sms' => [
    'queue' => true,
    'queue_name' => 'sms',
],
```

### Database Optimization

```php
// Add indexes for better performance (included in migrations)
Schema::table('two_factor_auth', function (Blueprint $table) {
    $table->index(['user_id', 'user_type']);
    $table->index(['expires_at']);
    $table->index(['created_at']);
});
```

### Caching

```php
// Cache TOTP secrets and settings for performance
'totp' => [
    'cache_enabled' => true,
    'cache_ttl' => 3600, // 1 hour
],
```

## Security Considerations

### Data Protection

- **Encryption**: All sensitive data (secrets, codes) encrypted at rest
- **Secure Deletion**: Used codes and expired data automatically purged
- **No Plain Text**: Codes never stored in plain text, always hashed
- **Secure Transmission**: HTTPS recommended for all 2FA operations

### Rate Limiting

```php
// Multi-layer rate limiting
'rate_limiting' => [
    'global' => [
        'max_attempts' => 1000,     // Global limit
        'decay_minutes' => 60,
    ],
    'per_user' => [
        'max_attempts' => 10,       // Per user limit
        'decay_minutes' => 60,
    ],
    'per_ip' => [
        'max_attempts' => 50,       // Per IP limit
        'decay_minutes' => 60,
    ],
],
```

### Best Practices

1. **Use HTTPS**: Always serve your application over HTTPS
2. **Secure Sessions**: Use secure session configuration
3. **Monitor Logs**: Enable audit logging and monitor for suspicious activity
4. **Regular Updates**: Keep the package and dependencies updated
5. **Backup Recovery Codes**: Ensure users safely store recovery codes
6. **Test Thoroughly**: Test 2FA flows in staging before production

## Troubleshooting

### Common Issues

#### Email OTP Not Sending

```php
// Check Laravel Mail configuration
php artisan config:cache
php artisan queue:work

// Test Laravel Mail directly
Mail::to('test@example.com')->send(new TestMail());

// Check 2FA logs
tail -f storage/logs/laravel.log | grep "2fa"
```

#### SMS Issues

```php
// Verify SMS provider credentials
php artisan tinker
> config('two-factor.sms.drivers.twilio')

// Test provider connection
> TwoFactor::testSmsProvider('twilio')

// Check phone number format
> PhoneNumberFormatter::format('+1-555-123-4567', 'US')
```

#### TOTP Sync Issues

```php
// Increase time window tolerance
'totp' => [
    'window' => 2, // Allow ±2 time periods (±60 seconds)
],

// Check server time synchronization
date_default_timezone_set('UTC');
```

### Debug Mode

```env
# Enable detailed logging
TWO_FACTOR_LOGGING_ENABLED=true
TWILIO_DEBUG=true
LOG_LEVEL=debug
```

### Support Channels

- **Documentation**: [Complete documentation and examples](https://github.com/webmonks-technologies/laravel-2fa/wiki)
- **Issues**: [Bug reports and feature requests](https://github.com/webmonks-technologies/laravel-2fa/issues)
- **Questions**: [GitHub Issues](https://github.com/webmonks-technologies/laravel-2fa/issues) with "question" label
- **Security**: [Report security vulnerabilities](mailto:darshan@webmonks.in)

## Roadmap

### Version 1.1 (Q1 2025)
- **WhatsApp OTP**: WhatsApp Business API integration
- **Push Notifications**: FCM/APNS support
- **Admin Dashboard**: Web UI for 2FA management
- **Enhanced Analytics**: Usage statistics and metrics

### Version 2.0 (Q2 2025)
- **WebAuthn/FIDO2**: Hardware security keys (YubiKey)
- **Biometric Support**: Touch ID, Face ID integration
- **Risk-Based Auth**: AI-powered adaptive authentication
- **Multi-Tenant Support**: SaaS application features

## Contributing

We welcome contributions! Please see our [Contributing Guide](CONTRIBUTING.md) for details.

### Development Setup

```bash
git clone https://github.com/webmonks-technologies/laravel-2fa.git
cd laravel-2fa
composer install
cp .env.example .env
./vendor/bin/pest
```

### Code Standards

- **PSR-12**: Follow PSR-12 coding standards
- **Tests**: All features must include tests
- **Documentation**: Update docs for new features
- **Backwards Compatibility**: Maintain BC unless major version

## Security Vulnerabilities

If you discover a security vulnerability, please send an email to [darshan@webmonks.in](mailto:darshan@webmonks.in). All security vulnerabilities will be promptly addressed.

## License

Laravel 2FA is open-sourced software licensed under the [MIT License](LICENSE.md).

## Credits

- **WebMonks Team**: [Core maintainers](https://github.com/webmonks)
- **Contributors**: [All amazing contributors](https://github.com/webmonks-technologies/laravel-2fa/contributors)
- **Inspiration**: Built on the shoulders of giants in the Laravel ecosystem

---

**Ready to secure your Laravel application?**

```bash
composer require webmonks/laravel-2fa
php artisan two-factor:install
php artisan migrate
```

From zero to bulletproof authentication in 30 seconds. 🚀