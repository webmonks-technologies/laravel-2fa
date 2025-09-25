# Laravel 2FA Package - API Documentation

A comprehensive Laravel package for implementing two-factor authentication with support for multiple authentication methods including Email OTP, SMS OTP, TOTP (Google Authenticator), and Recovery Codes.

## Table of Contents

1. [API Overview](#api-overview)
2. [Core API Reference](#core-api-reference)
3. [Configuration Reference](#configuration-reference)
4. [Event System](#event-system)
5. [Middleware Reference](#middleware-reference)
6. [SMS Provider API](#sms-provider-api)
7. [Database Schema](#database-schema)
8. [Error Handling](#error-handling)

---

## API Overview

### Package Architecture

The Laravel 2FA package follows a modular architecture with clear separation of concerns:

- **Service Layer**: `TwoFactorAuthenticationService` - Core business logic
- **Contract Layer**: Interfaces for extensibility and testing
- **Provider Layer**: SMS providers and external service integrations
- **Model Layer**: Eloquent models for data persistence
- **Trait Layer**: User model integration
- **Command Layer**: Artisan commands for management
- **Middleware Layer**: Route protection and session management

### Main Components

- **TwoFactorAuthenticationService**: Primary service class implementing authentication logic
- **TwoFactorAuth**: Eloquent model for storing 2FA data
- **HasTwoFactorAuthentication**: Trait for user model integration
- **RequiresTwoFactorAuthentication**: Middleware for route protection
- **SMS Provider System**: Modular SMS delivery system
- **Command Suite**: Management commands for 2FA operations

### Integration Patterns

```php
// Basic integration in User model
use WebMonks\Laravel2FA\Traits\HasTwoFactorAuthentication;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;

class User extends Authenticatable implements TwoFactorAuthenticatable
{
    use HasTwoFactorAuthentication;
}

// Service usage
use WebMonks\Laravel2FA\Facades\TwoFactor;

// Enable 2FA
TwoFactor::enable($user, 'email');

// Verify code
TwoFactor::verifyCode($user, '123456', 'email');
```

---

## Core API Reference

### TwoFactorAuthenticationService

The primary service class implementing the `TwoFactorAuthenticationProvider` contract.

#### Constructor

```php
public function __construct(
    protected AuthManager $auth,
    protected array $config,
    ?SmsProvider $smsProvider = null
)
```

**Parameters:**
- `$auth` - Laravel's AuthManager instance
- `$config` - Package configuration array
- `$smsProvider` - Optional SMS provider instance

#### Core Methods

##### enable()

Enable two-factor authentication for a user.

```php
public function enable(
    TwoFactorAuthenticatable $authenticatable,
    string $method = null,
    string $guard = 'web'
): bool
```

**Parameters:**
- `$authenticatable` - User implementing TwoFactorAuthenticatable
- `$method` - 2FA method ('email', 'sms', 'totp', 'recovery_codes') [optional]
- `$guard` - Authentication guard name [default: 'web']

**Returns:** `bool` - Success status

**Example:**
```php
$user = User::find(1);
$success = TwoFactor::enable($user, 'email');

if ($success) {
    // 2FA enabled successfully
    $methods = TwoFactor::getEnabledMethods($user);
}
```

##### disable()

Disable two-factor authentication for a user.

```php
public function disable(
    TwoFactorAuthenticatable $authenticatable,
    string $guard = 'web'
): bool
```

**Parameters:**
- `$authenticatable` - User implementing TwoFactorAuthenticatable
- `$guard` - Authentication guard name [default: 'web']

**Returns:** `bool` - Success status

**Example:**
```php
$success = TwoFactor::disable($user);
// All 2FA data is cleared: secrets, recovery codes, trusted devices
```

##### generateCode()

Generate and send a 2FA code via email or SMS.

```php
public function generateCode(
    TwoFactorAuthenticatable $authenticatable,
    string $method,
    string $guard = 'web'
): bool
```

**Parameters:**
- `$authenticatable` - User implementing TwoFactorAuthenticatable
- `$method` - Code delivery method ('email' or 'sms')
- `$guard` - Authentication guard name [default: 'web']

**Returns:** `bool` - Success status

**Example:**
```php
// Generate email OTP
$sent = TwoFactor::generateCode($user, 'email');

// Generate SMS OTP (requires phone number)
TwoFactor::setPhoneNumber($user, '+1234567890');
$sent = TwoFactor::generateCode($user, 'sms');
```

##### verifyCode()

Verify a 2FA code for authentication.

```php
public function verifyCode(
    TwoFactorAuthenticatable $authenticatable,
    ?string $code,
    string $method = null,
    string $guard = 'web'
): bool
```

**Parameters:**
- `$authenticatable` - User implementing TwoFactorAuthenticatable
- `$code` - The code to verify
- `$method` - Verification method ('email', 'sms', 'totp') [optional - auto-detected]
- `$guard` - Authentication guard name [default: 'web']

**Returns:** `bool` - Verification success status

**Example:**
```php
$isValid = TwoFactor::verifyCode($user, '123456', 'email');

if ($isValid) {
    // Code is valid, user authenticated
    session(['two_factor_verified' => true]);
}
```

##### verifyRecoveryCode()

Verify a recovery code for backup authentication.

```php
public function verifyRecoveryCode(
    TwoFactorAuthenticatable $authenticatable,
    string $code,
    string $guard = 'web'
): bool
```

**Parameters:**
- `$authenticatable` - User implementing TwoFactorAuthenticatable
- `$code` - Recovery code to verify
- `$guard` - Authentication guard name [default: 'web']

**Returns:** `bool` - Verification success status

**Example:**
```php
$isValid = TwoFactor::verifyRecoveryCode($user, 'ABC123XYZ0');

if ($isValid) {
    // Recovery code used, new codes may be generated if threshold reached
}
```

##### generateRecoveryCodes()

Generate new recovery codes for backup authentication.

```php
public function generateRecoveryCodes(
    TwoFactorAuthenticatable $authenticatable,
    string $guard = 'web'
): array
```

**Parameters:**
- `$authenticatable` - User implementing TwoFactorAuthenticatable
- `$guard` - Authentication guard name [default: 'web']

**Returns:** `array` - Array of recovery codes

**Example:**
```php
$codes = TwoFactor::generateRecoveryCodes($user);
// Returns: ['ABC123XYZ0', 'DEF456UVW1', ...]

// Store codes securely for user
foreach ($codes as $code) {
    // Display to user for safe storage
}
```

##### generateTotpSecret()

Generate a TOTP secret for authenticator app setup.

```php
public function generateTotpSecret(
    TwoFactorAuthenticatable $authenticatable,
    string $guard = 'web'
): string
```

**Parameters:**
- `$authenticatable` - User implementing TwoFactorAuthenticatable
- `$guard` - Authentication guard name [default: 'web']

**Returns:** `string` - Base32-encoded TOTP secret

**Example:**
```php
$secret = TwoFactor::generateTotpSecret($user);
// Returns: "JBSWY3DPEHPK3PXP"
```

##### getTotpQrCodeUrl()

Generate QR code URL for TOTP setup.

```php
public function getTotpQrCodeUrl(
    TwoFactorAuthenticatable $authenticatable,
    string $guard = 'web'
): string
```

**Parameters:**
- `$authenticatable` - User implementing TwoFactorAuthenticatable
- `$guard` - Authentication guard name [default: 'web']

**Returns:** `string` - QR code URL for authenticator apps

**Example:**
```php
$qrUrl = TwoFactor::getTotpQrCodeUrl($user);
// Returns: "https://chart.googleapis.com/chart?chs=200x200&chld=M|0&cht=qr&chl=otpauth%3A//totp/..."

// In Blade template:
<img src="{{ $qrUrl }}" alt="QR Code">
```

##### confirmTotpSetup()

Confirm TOTP setup with a verification code.

```php
public function confirmTotpSetup(
    TwoFactorAuthenticatable $authenticatable,
    string $code,
    string $guard = 'web'
): bool
```

**Parameters:**
- `$authenticatable` - User implementing TwoFactorAuthenticatable
- `$code` - TOTP code from authenticator app
- `$guard` - Authentication guard name [default: 'web']

**Returns:** `bool` - Confirmation success status

**Example:**
```php
// User scans QR code and enters code from authenticator app
$confirmed = TwoFactor::confirmTotpSetup($user, '123456');

if ($confirmed) {
    // TOTP is now active and can be used for authentication
}
```

##### Status and Information Methods

###### isEnabled()

Check if 2FA is enabled for a user.

```php
public function isEnabled(
    TwoFactorAuthenticatable $authenticatable,
    string $guard = 'web'
): bool
```

**Example:**
```php
if (TwoFactor::isEnabled($user)) {
    // Show 2FA status and options
}
```

###### getAvailableMethods()

Get available 2FA methods for a guard.

```php
public function getAvailableMethods(string $guard = 'web'): array
```

**Returns:** `array` - Available method names

**Example:**
```php
$methods = TwoFactor::getAvailableMethods('web');
// Returns: ['email', 'sms', 'totp', 'recovery_codes']
```

###### getEnabledMethods()

Get enabled 2FA methods for a user.

```php
public function getEnabledMethods(
    TwoFactorAuthenticatable $authenticatable,
    string $guard = 'web'
): array
```

**Returns:** `array` - Enabled method names for the user

**Example:**
```php
$userMethods = TwoFactor::getEnabledMethods($user);
// Returns: ['email', 'totp'] // Based on user's setup
```

##### Device and Session Management

###### setPhoneNumber()

Set phone number for SMS authentication.

```php
public function setPhoneNumber(
    TwoFactorAuthenticatable $authenticatable,
    string $phoneNumber,
    string $guard = 'web'
): bool
```

**Parameters:**
- `$phoneNumber` - Phone number in any format (will be normalized to E.164)

**Example:**
```php
TwoFactor::setPhoneNumber($user, '+1 (555) 123-4567');
// Stored as: +15551234567
```

###### trustDevice()

Mark a device as trusted to skip 2FA.

```php
public function trustDevice(
    TwoFactorAuthenticatable $authenticatable,
    string $deviceFingerprint,
    string $guard = 'web'
): bool
```

**Parameters:**
- `$deviceFingerprint` - Unique device identifier

**Example:**
```php
$fingerprint = hash('sha256', $request->userAgent() . $request->ip());
TwoFactor::trustDevice($user, $fingerprint);
```

###### isDeviceTrusted()

Check if a device is trusted.

```php
public function isDeviceTrusted(
    TwoFactorAuthenticatable $authenticatable,
    string $deviceFingerprint,
    string $guard = 'web'
): bool
```

###### removeTrustedDevice()

Remove a trusted device.

```php
public function removeTrustedDevice(
    TwoFactorAuthenticatable $authenticatable,
    string $deviceFingerprint,
    string $guard = 'web'
): bool
```

###### getTrustedDevices()

Get all trusted devices for a user.

```php
public function getTrustedDevices(
    TwoFactorAuthenticatable $authenticatable,
    string $guard = 'web'
): array
```

**Returns:** Array of trusted device information

##### Rate Limiting Methods

###### isRateLimited()

Check if user is currently rate limited.

```php
public function isRateLimited(
    TwoFactorAuthenticatable $authenticatable,
    string $guard = 'web'
): bool
```

###### getRemainingAttempts()

Get remaining verification attempts before rate limiting.

```php
public function getRemainingAttempts(
    TwoFactorAuthenticatable $authenticatable,
    string $guard = 'web'
): int
```

###### clearRateLimit()

Clear rate limiting for a user.

```php
public function clearRateLimit(
    TwoFactorAuthenticatable $authenticatable,
    string $guard = 'web'
): bool
```

### TwoFactorAuth Model

Eloquent model for storing 2FA data with encrypted sensitive fields.

#### Properties

```php
// Table configuration
protected $table = 'two_factor_auth';
protected $connection = null; // Uses config value

// Mass assignable attributes
protected $fillable = [
    'authenticatable_type', 'authenticatable_id', 'guard_name',
    'enabled', 'enabled_at', 'disabled_at',
    'email_otp_secret', 'email_otp_expires_at', 'email_otp_attempts', 'email_otp_last_sent_at',
    'phone_number', 'sms_otp_secret', 'sms_otp_expires_at', 'sms_otp_attempts', 'sms_otp_last_sent_at',
    'totp_secret', 'totp_confirmed_at', 'totp_backup_codes',
    'recovery_codes', 'recovery_codes_generated_at', 'used_recovery_codes',
    'trusted_devices', 'last_used_at', 'last_used_method',
    'failed_attempts', 'locked_until', 'last_ip_address', 'user_agent', 'metadata'
];

// Hidden from serialization (sensitive data)
protected $hidden = [
    'email_otp_secret', 'sms_otp_secret', 'totp_secret',
    'totp_backup_codes', 'recovery_codes'
];

// Cast attributes
protected $casts = [
    'enabled' => 'boolean',
    'enabled_at' => 'datetime',
    'disabled_at' => 'datetime',
    'email_otp_expires_at' => 'datetime',
    'email_otp_attempts' => 'integer',
    'email_otp_last_sent_at' => 'datetime',
    'sms_otp_expires_at' => 'datetime',
    'sms_otp_attempts' => 'integer',
    'sms_otp_last_sent_at' => 'datetime',
    'totp_confirmed_at' => 'datetime',
    'totp_backup_codes' => 'array',
    'recovery_codes' => 'array',
    'recovery_codes_generated_at' => 'datetime',
    'used_recovery_codes' => 'array',
    'trusted_devices' => 'array',
    'last_used_at' => 'datetime',
    'failed_attempts' => 'integer',
    'locked_until' => 'datetime',
    'metadata' => 'array'
];
```

#### Methods

##### isEnabled()

```php
public function isEnabled(): bool
```

Check if 2FA is currently enabled.

##### isLockedOut()

```php
public function isLockedOut(): bool
```

Check if user is currently locked out due to failed attempts.

##### isTotpConfirmed()

```php
public function isTotpConfirmed(): bool
```

Check if TOTP setup has been confirmed.

##### hasRecoveryCodes()

```php
public function hasRecoveryCodes(): bool
```

Check if user has unused recovery codes available.

##### getRemainingRecoveryCodesCount()

```php
public function getRemainingRecoveryCodesCount(): int
```

Get count of remaining recovery codes.

##### Device Management

###### isDeviceTrusted()

```php
public function isDeviceTrusted(string $deviceFingerprint): bool
```

###### addTrustedDevice()

```php
public function addTrustedDevice(string $deviceFingerprint, string $deviceName = null): void
```

###### removeTrustedDevice()

```php
public function removeTrustedDevice(string $deviceFingerprint): void
```

###### cleanupExpiredTrustedDevices()

```php
public function cleanupExpiredTrustedDevices(): void
```

#### Relationships

##### authenticatable()

```php
public function authenticatable(): MorphTo
```

Polymorphic relationship to the authenticatable entity (User, Admin, etc.).

### HasTwoFactorAuthentication Trait

Trait for integrating 2FA functionality into user models.

#### Methods

##### twoFactorAuth()

```php
public function twoFactorAuth(): MorphOne
```

Relationship to the TwoFactorAuth model.

##### hasTwoFactorAuthenticationEnabled()

```php
public function hasTwoFactorAuthenticationEnabled(): bool
```

Check if 2FA is enabled for this user.

##### Information Methods

###### getTwoFactorEmail()

```php
public function getTwoFactorEmail(): string
```

Get email address for 2FA (defaults to `$this->email`).

###### getTwoFactorPhoneNumber()

```php
public function getTwoFactorPhoneNumber(): ?string
```

Get phone number for 2FA (checks multiple sources).

###### getTwoFactorDisplayName()

```php
public function getTwoFactorDisplayName(): string
```

Get display name for QR codes (checks name, username, email).

###### getTwoFactorAuthenticatableId()

```php
public function getTwoFactorAuthenticatableId(): string|int
```

Get the authenticatable identifier.

###### getTwoFactorGuardName()

```php
public function getTwoFactorGuardName(): string
```

Get the guard name for this entity.

##### Method Management

###### canUseTwoFactorMethod()

```php
public function canUseTwoFactorMethod(string $method): bool
```

Check if user can use a specific 2FA method.

**Example:**
```php
if ($user->canUseTwoFactorMethod('sms')) {
    // User has phone number and SMS is enabled
}
```

###### getPreferredTwoFactorMethod()

```php
public function getPreferredTwoFactorMethod(): ?string
```

Get user's preferred 2FA method.

###### setPreferredTwoFactorMethod()

```php
public function setPreferredTwoFactorMethod(string $method): void
```

Set user's preferred 2FA method.

##### Verification Status

###### hasTwoFactorEmailVerified()

```php
public function hasTwoFactorEmailVerified(): bool
```

Check if email is verified for 2FA.

###### hasTwoFactorPhoneVerified()

```php
public function hasTwoFactorPhoneVerified(): bool
```

Check if phone number is verified for 2FA.

### TwoFactorAuthenticatable Contract

Interface that user models must implement for 2FA support.

```php
interface TwoFactorAuthenticatable
{
    public function twoFactorAuth(): MorphOne;
    public function hasTwoFactorAuthenticationEnabled(): bool;
    public function getTwoFactorEmail(): string;
    public function getTwoFactorPhoneNumber(): ?string;
    public function getTwoFactorDisplayName(): string;
    public function getTwoFactorAuthenticatableId(): string|int;
    public function getTwoFactorGuardName(): string;
    public function canUseTwoFactorMethod(string $method): bool;
    public function getPreferredTwoFactorMethod(): ?string;
    public function setPreferredTwoFactorMethod(string $method): void;
    public function hasTwoFactorEmailVerified(): bool;
    public function hasTwoFactorPhoneVerified(): bool;
}
```

### TwoFactor Facade

Laravel facade for easy access to the TwoFactorAuthenticationService.

```php
use WebMonks\Laravel2FA\Facades\TwoFactor;

// All service methods are available through the facade
TwoFactor::enable($user, 'email');
TwoFactor::verifyCode($user, '123456');
```

See [TwoFactorAuthenticationService](#twofactorauthenticationservice) for complete method documentation.

---

## Configuration Reference

### Main Configuration File

Location: `config/two-factor.php`

#### Core Settings

```php
// Default 2FA method when enabling
'default_method' => env('TWO_FACTOR_DEFAULT_METHOD', 'email'),

// Enabled methods globally
'enabled_methods' => [
    'email' => env('TWO_FACTOR_EMAIL_ENABLED', true),
    'sms' => env('TWO_FACTOR_SMS_ENABLED', false),
    'totp' => env('TWO_FACTOR_TOTP_ENABLED', true),
    'recovery_codes' => env('TWO_FACTOR_RECOVERY_CODES_ENABLED', true),
],
```

#### Guard Configuration

```php
'guards' => [
    'web' => [
        'enabled' => env('TWO_FACTOR_WEB_ENABLED', true),
        'model' => \App\Models\User::class,
        'routes' => [
            'challenge' => '/two-factor/challenge',
            'verify' => '/two-factor/verify',
            'setup' => '/two-factor/setup',
            'recovery' => '/two-factor/recovery',
        ],
    ],
    'admin' => [
        'enabled' => env('TWO_FACTOR_ADMIN_ENABLED', false),
        'model' => \App\Models\Admin::class,
        'routes' => [
            'challenge' => '/admin/two-factor/challenge',
            'verify' => '/admin/two-factor/verify',
            'setup' => '/admin/two-factor/setup',
            'recovery' => '/admin/two-factor/recovery',
        ],
    ],
    'api' => [
        'enabled' => env('TWO_FACTOR_API_ENABLED', false),
        'model' => \App\Models\User::class,
        'stateless' => true, // No session-based verification
    ],
],
```

#### Email OTP Configuration

```php
'email' => [
    'enabled' => env('TWO_FACTOR_EMAIL_ENABLED', true),
    'length' => env('TWO_FACTOR_EMAIL_OTP_LENGTH', 6),
    'expire_minutes' => env('TWO_FACTOR_EMAIL_EXPIRE_MINUTES', 10),
    'throttle_minutes' => env('TWO_FACTOR_EMAIL_THROTTLE_MINUTES', 1),
    'max_attempts' => env('TWO_FACTOR_EMAIL_MAX_ATTEMPTS', 5),
    'mailable' => \WebMonks\Laravel2FA\Mail\TwoFactorCodeMail::class,
    'queue' => env('TWO_FACTOR_EMAIL_QUEUE', 'default'),
],
```

#### SMS Configuration

```php
'sms' => [
    'enabled' => env('TWO_FACTOR_SMS_ENABLED', false),
    'length' => env('TWO_FACTOR_SMS_OTP_LENGTH', 6),
    'expire_minutes' => env('TWO_FACTOR_SMS_EXPIRE_MINUTES', 10),
    'throttle_minutes' => env('TWO_FACTOR_SMS_THROTTLE_MINUTES', 1),
    'max_attempts' => env('TWO_FACTOR_SMS_MAX_ATTEMPTS', 5),
    'queue' => env('TWO_FACTOR_SMS_QUEUE', true),
    'queue_name' => env('TWO_FACTOR_SMS_QUEUE_NAME', 'default'),
    'throw_exceptions' => env('TWO_FACTOR_SMS_THROW_EXCEPTIONS', false),

    'driver' => env('TWO_FACTOR_SMS_DRIVER', 'twilio'),
    'message_template' => env('TWO_FACTOR_SMS_MESSAGE_TEMPLATE',
        'Your {app_name} verification code is: {code}. This code expires in {expiry_minutes} minutes.'
    ),

    'phone_number' => [
        'default_country_code' => env('TWO_FACTOR_SMS_DEFAULT_COUNTRY', 'US'),
        'require_verification' => env('TWO_FACTOR_SMS_REQUIRE_PHONE_VERIFICATION', false),
        'allowed_countries' => env('TWO_FACTOR_SMS_ALLOWED_COUNTRIES', null),
    ],
],
```

#### TOTP Configuration

```php
'totp' => [
    'enabled' => env('TWO_FACTOR_TOTP_ENABLED', true),
    'issuer' => env('TWO_FACTOR_TOTP_ISSUER', env('APP_NAME', 'Laravel')),
    'algorithm' => env('TWO_FACTOR_TOTP_ALGORITHM', 'sha1'),
    'digits' => env('TWO_FACTOR_TOTP_DIGITS', 6),
    'period' => env('TWO_FACTOR_TOTP_PERIOD', 30),
    'window' => env('TWO_FACTOR_TOTP_WINDOW', 1),
    'qr_code' => [
        'size' => env('TWO_FACTOR_QR_CODE_SIZE', 200),
        'margin' => env('TWO_FACTOR_QR_CODE_MARGIN', 0),
    ],
],
```

#### Recovery Codes Configuration

```php
'recovery_codes' => [
    'enabled' => env('TWO_FACTOR_RECOVERY_CODES_ENABLED', true),
    'count' => env('TWO_FACTOR_RECOVERY_CODES_COUNT', 8),
    'length' => env('TWO_FACTOR_RECOVERY_CODES_LENGTH', 10),
    'regenerate_threshold' => env('TWO_FACTOR_RECOVERY_CODES_REGENERATE_THRESHOLD', 3),
],
```

#### Rate Limiting Configuration

```php
'rate_limiting' => [
    'enabled' => env('TWO_FACTOR_RATE_LIMITING_ENABLED', true),
    'max_attempts' => env('TWO_FACTOR_RATE_LIMIT_MAX_ATTEMPTS', 5),
    'decay_minutes' => env('TWO_FACTOR_RATE_LIMIT_DECAY_MINUTES', 15),
    'key_prefix' => env('TWO_FACTOR_RATE_LIMIT_KEY_PREFIX', '2fa'),
],
```

#### Session Configuration

```php
'session' => [
    'key' => env('TWO_FACTOR_SESSION_KEY', 'two_factor'),
    'timeout_minutes' => env('TWO_FACTOR_SESSION_TIMEOUT_MINUTES', 60),
    'remember_device_days' => env('TWO_FACTOR_REMEMBER_DEVICE_DAYS', 30),
],
```

### Environment Variables

Complete list of environment variables for configuration:

```bash
# Core Settings
TWO_FACTOR_DEFAULT_METHOD=email

# Method Toggles
TWO_FACTOR_EMAIL_ENABLED=true
TWO_FACTOR_SMS_ENABLED=false
TWO_FACTOR_TOTP_ENABLED=true
TWO_FACTOR_RECOVERY_CODES_ENABLED=true

# Guard Settings
TWO_FACTOR_WEB_ENABLED=true
TWO_FACTOR_ADMIN_ENABLED=false
TWO_FACTOR_API_ENABLED=false

# Email OTP
TWO_FACTOR_EMAIL_OTP_LENGTH=6
TWO_FACTOR_EMAIL_EXPIRE_MINUTES=10
TWO_FACTOR_EMAIL_THROTTLE_MINUTES=1
TWO_FACTOR_EMAIL_MAX_ATTEMPTS=5
TWO_FACTOR_EMAIL_QUEUE=default

# SMS Configuration
TWO_FACTOR_SMS_DRIVER=twilio
TWO_FACTOR_SMS_OTP_LENGTH=6
TWO_FACTOR_SMS_EXPIRE_MINUTES=10
TWO_FACTOR_SMS_THROTTLE_MINUTES=1
TWO_FACTOR_SMS_MAX_ATTEMPTS=5
TWO_FACTOR_SMS_QUEUE=true
TWO_FACTOR_SMS_QUEUE_NAME=default
TWO_FACTOR_SMS_THROW_EXCEPTIONS=false
TWO_FACTOR_SMS_DEFAULT_COUNTRY=US
TWO_FACTOR_SMS_REQUIRE_PHONE_VERIFICATION=false

# Twilio Settings
TWILIO_SID=your_twilio_account_sid
TWILIO_TOKEN=your_twilio_auth_token
TWILIO_FROM=your_twilio_phone_number
TWILIO_REGION=us1
TWILIO_MAX_MESSAGE_LENGTH=1600
TWILIO_TEST_CONNECTION=false
TWILIO_DEBUG=false

# TOTP Settings
TWO_FACTOR_TOTP_ISSUER="Your App Name"
TWO_FACTOR_TOTP_ALGORITHM=sha1
TWO_FACTOR_TOTP_DIGITS=6
TWO_FACTOR_TOTP_PERIOD=30
TWO_FACTOR_TOTP_WINDOW=1
TWO_FACTOR_QR_CODE_SIZE=200

# Recovery Codes
TWO_FACTOR_RECOVERY_CODES_COUNT=8
TWO_FACTOR_RECOVERY_CODES_LENGTH=10
TWO_FACTOR_RECOVERY_CODES_REGENERATE_THRESHOLD=3

# Rate Limiting
TWO_FACTOR_RATE_LIMITING_ENABLED=true
TWO_FACTOR_RATE_LIMIT_MAX_ATTEMPTS=5
TWO_FACTOR_RATE_LIMIT_DECAY_MINUTES=15

# Session
TWO_FACTOR_SESSION_TIMEOUT_MINUTES=60
TWO_FACTOR_REMEMBER_DEVICE_DAYS=30

# Database
TWO_FACTOR_DB_CONNECTION=null
TWO_FACTOR_DB_TABLE=two_factor_auth
TWO_FACTOR_LOAD_MIGRATIONS=true

# Encryption
TWO_FACTOR_ENCRYPTION_ENABLED=true

# Logging
TWO_FACTOR_LOGGING_ENABLED=true
TWO_FACTOR_LOG_CHANNEL=stack
```

---

## Event System

The package logs important events and provides hooks for custom event handling.

### Logged Events

#### Event Types

1. **enabled** - 2FA enabled for user
2. **disabled** - 2FA disabled for user
3. **verified** - Successful code verification
4. **failed** - Failed verification attempt
5. **recovery_used** - Recovery code used

#### Event Data Structure

```php
[
    'authenticatable_type' => 'App\\Models\\User',
    'authenticatable_id' => 123,
    'guard' => 'web',
    'event' => 'verified',
    'method' => 'email', // Context-specific
    'ip_address' => '192.168.1.1', // When available
    'user_agent' => 'Mozilla/5.0...', // When available
]
```

#### Event Configuration

```php
'logging' => [
    'enabled' => env('TWO_FACTOR_LOGGING_ENABLED', true),
    'channel' => env('TWO_FACTOR_LOG_CHANNEL', 'stack'),
    'events' => [
        'enabled' => env('TWO_FACTOR_LOG_ENABLED_EVENT', true),
        'disabled' => env('TWO_FACTOR_LOG_DISABLED_EVENT', true),
        'verified' => env('TWO_FACTOR_LOG_VERIFIED_EVENT', true),
        'failed' => env('TWO_FACTOR_LOG_FAILED_EVENT', true),
        'recovery_used' => env('TWO_FACTOR_LOG_RECOVERY_USED_EVENT', true),
    ],
],
```

### Custom Event Handling

#### Laravel Event Listeners

Create custom listeners for 2FA events:

```php
// In EventServiceProvider
protected $listen = [
    'two-factor.enabled' => [
        SendWelcome2FAEmail::class,
        NotifyAdminOf2FAActivation::class,
    ],
    'two-factor.failed' => [
        LogSuspiciousActivity::class,
        IncrementSecurityMetrics::class,
    ],
];
```

#### Model Events

Monitor model changes:

```php
// In TwoFactorAuth model or observer
protected static function boot()
{
    parent::boot();

    static::updated(function (TwoFactorAuth $model) {
        if ($model->isDirty('failed_attempts')) {
            event('two-factor.failed-attempt', $model);
        }
    });
}
```

#### Log Channel Configuration

Custom log channel for 2FA events:

```php
// config/logging.php
'channels' => [
    'two_factor' => [
        'driver' => 'daily',
        'path' => storage_path('logs/two-factor.log'),
        'level' => 'info',
        'days' => 30,
    ],
],
```

---

## Middleware Reference

### RequiresTwoFactorAuthentication

Middleware for protecting routes that require 2FA verification.

#### Basic Usage

```php
// In routes/web.php
Route::middleware(['auth', 'two-factor'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/settings', [SettingsController::class, 'index']);
});

// Or on individual routes
Route::get('/admin', AdminController::class)
    ->middleware(['auth:admin', 'two-factor:admin']);
```

#### Parameters

```php
// Guard-specific middleware
'two-factor' // Uses default guard
'two-factor:web' // Explicit web guard
'two-factor:admin' // Admin guard
'two-factor:api' // API guard
```

#### Middleware Logic

1. **Authentication Check**: Verifies user is authenticated
2. **Contract Validation**: Ensures user implements TwoFactorAuthenticatable
3. **Guard Configuration**: Checks if 2FA is enabled for the guard
4. **2FA Status**: Verifies user has 2FA enabled
5. **Session Verification**: Checks if already verified in session
6. **Trusted Device**: Checks device trust status
7. **Route Exclusion**: Allows 2FA routes to pass through
8. **API Handling**: Returns JSON for API requests
9. **Redirect**: Redirects web requests to 2FA challenge

#### Configuration

Guard-specific middleware configuration:

```php
'guards' => [
    'web' => [
        'enabled' => true,
        'routes' => [
            'challenge' => '/two-factor/challenge',
            'verify' => '/two-factor/verify',
            'setup' => '/two-factor/setup',
            'recovery' => '/two-factor/recovery',
        ],
    ],
],
```

#### Session Management

The middleware manages session state for verified users:

```php
// Session key pattern
'two_factor.{guard}.{user_id}' => [
    'timestamp' => Carbon instance,
    'guard' => 'web',
    'user_id' => 123,
    'ip_address' => '192.168.1.1',
    'user_agent' => 'Mozilla/5.0...',
]
```

#### API Response Format

For API requests requiring 2FA:

```json
{
    "message": "Two-factor authentication required",
    "error": "two_factor_required",
    "challenge_url": "/api/two-factor/challenge"
}
```

#### Device Fingerprinting

Automatic device fingerprinting for trusted device feature:

```php
// Generated from request characteristics
$fingerprint = hash('sha256', implode('|', [
    $request->userAgent(),
    $request->header('Accept-Language'),
    $request->header('Accept-Encoding'),
    $request->ip(),
]));
```

#### Middleware Registration

Register in `app/Http/Kernel.php`:

```php
protected $middlewareAliases = [
    'two-factor' => \WebMonks\Laravel2FA\Http\Middleware\RequiresTwoFactorAuthentication::class,
];
```

#### Advanced Usage

##### Custom Challenge Routes

```php
// Custom middleware that redirects to specific route
class CustomTwoFactorMiddleware extends RequiresTwoFactorAuthentication
{
    protected function getTwoFactorChallengeUrl(string $guard): string
    {
        return route('custom.two-factor.challenge');
    }
}
```

##### Conditional Middleware

```php
// Apply middleware conditionally
Route::middleware(['auth', function ($request, $next) {
    if ($request->user()->isAdmin()) {
        return app(RequiresTwoFactorAuthentication::class)
            ->handle($request, $next, 'admin');
    }
    return $next($request);
}])->group(function () {
    // Routes
});
```

---

## SMS Provider API

### SmsProvider Contract

Interface for implementing SMS providers.

```php
interface SmsProvider
{
    public function send(string $to, string $message, array $options = []): bool;
    public function isValidPhoneNumber(string $phoneNumber): bool;
    public function formatPhoneNumber(string $phoneNumber, ?string $defaultCountryCode = null): string;
    public function isConfigured(): bool;
    public function getName(): string;
    public function getMaxMessageLength(): int;
    public function getRequiredConfig(): array;
}
```

#### Method Details

##### send()

Send an SMS message.

```php
public function send(string $to, string $message, array $options = []): bool
```

**Parameters:**
- `$to` - Recipient phone number in E.164 format
- `$message` - Message content
- `$options` - Provider-specific options

**Returns:** `bool` - Success status

**Throws:** `SmsProviderException` on failure

##### isValidPhoneNumber()

Validate phone number format.

```php
public function isValidPhoneNumber(string $phoneNumber): bool
```

##### formatPhoneNumber()

Format phone number to E.164 standard.

```php
public function formatPhoneNumber(string $phoneNumber, ?string $defaultCountryCode = null): string
```

**Throws:** `InvalidPhoneNumberException` for invalid numbers

##### isConfigured()

Check if provider is properly configured.

```php
public function isConfigured(): bool
```

##### getName()

Get provider identifier.

```php
public function getName(): string
```

##### getMaxMessageLength()

Get maximum message length supported.

```php
public function getMaxMessageLength(): int
```

##### getRequiredConfig()

Get array of required configuration keys.

```php
public function getRequiredConfig(): array
```

### AbstractSmsProvider

Base class for SMS providers with common functionality.

#### Features

- Phone number validation and formatting
- Configuration validation
- Error handling utilities
- Logging helpers

#### Usage

```php
class CustomSmsProvider extends AbstractSmsProvider
{
    public function send(string $to, string $message, array $options = []): bool
    {
        try {
            $formattedTo = $this->preparePhoneNumber($to);
            $preparedMessage = $this->prepareMessage($message);

            // Custom sending logic
            $result = $this->apiCall($formattedTo, $preparedMessage);

            $this->logInfo('SMS sent successfully', [
                'to' => $formattedTo,
                'message_length' => strlen($preparedMessage),
            ]);

            return true;

        } catch (\Throwable $e) {
            $this->handleApiError($e, ['to' => $to]);
            return false;
        }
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
        return ['api_key', 'sender_id'];
    }
}
```

### TwilioSmsProvider

Built-in Twilio SMS provider implementation.

#### Configuration

```php
'sms' => [
    'driver' => 'twilio',
    'drivers' => [
        'twilio' => [
            'sid' => env('TWILIO_SID'),
            'token' => env('TWILIO_TOKEN'),
            'from' => env('TWILIO_FROM'),
            'region' => env('TWILIO_REGION', 'us1'),
            'max_message_length' => env('TWILIO_MAX_MESSAGE_LENGTH', 1600),
            'test_connection' => env('TWILIO_TEST_CONNECTION', false),
            'debug' => env('TWILIO_DEBUG', false),
            'default_country_code' => env('TWILIO_DEFAULT_COUNTRY_CODE', 'US'),

            // Advanced options
            'messaging_service_sid' => env('TWILIO_MESSAGING_SERVICE_SID'),
            'webhook_url' => env('TWILIO_WEBHOOK_URL'),
            'smart_encoding' => env('TWILIO_SMART_ENCODING', true),
            'validity_period' => env('TWILIO_VALIDITY_PERIOD', 600),
            'attempt_timeout' => env('TWILIO_ATTEMPT_TIMEOUT', 30),
        ],
    ],
],
```

#### Additional Methods

##### isTwilioAvailable()

```php
public function isTwilioAvailable(): bool
```

Check if Twilio SDK is installed.

##### getAccountInfo()

```php
public function getAccountInfo(): array
```

Get Twilio account information for verification.

##### setRegion()

```php
public function setRegion(string $region): void
```

Set Twilio region for geographic optimization.

##### getAvailableRegions()

```php
public function getAvailableRegions(): array
```

Get list of available Twilio regions.

#### Advanced Options

##### Messaging Service

Use Twilio Messaging Service for branded sending:

```php
$options = [
    'messaging_service_sid' => 'MGxxx...',
];

TwoFactor::generateCode($user, 'sms', 'web', $options);
```

##### Status Webhooks

Configure delivery status callbacks:

```php
$options = [
    'callback_url' => 'https://yourapp.com/twilio/webhook',
    'callback_events' => ['delivered', 'failed'],
];
```

##### Media Messages (MMS)

Send messages with media attachments:

```php
$options = [
    'media_urls' => ['https://example.com/image.jpg'],
];
```

### PhoneNumberFormatter Utility

Utility class for phone number validation and formatting.

#### Methods

##### format()

```php
public static function format(string $phoneNumber, ?string $defaultCountryCode = null): string
```

Format phone number to E.164 standard.

**Example:**
```php
use WebMonks\Laravel2FA\Utilities\PhoneNumberFormatter;

$formatted = PhoneNumberFormatter::format('(555) 123-4567', 'US');
// Returns: '+15551234567'

$formatted = PhoneNumberFormatter::format('+44 20 7946 0958');
// Returns: '+442079460958'
```

##### isValid()

```php
public static function isValid(string $phoneNumber, ?string $countryCode = null): bool
```

Validate phone number without formatting.

##### isValidE164()

```php
public static function isValidE164(string $phoneNumber): bool
```

Validate if number is in proper E.164 format.

##### getSupportedCountryCodes()

```php
public static function getSupportedCountryCodes(): array
```

Get list of supported country codes.

##### extractCountryCode()

```php
public static function extractCountryCode(string $phoneNumber): ?string
```

Extract country code from phone number.

#### Supported Countries

- US/CA (+1)
- GB (+44)
- AU (+61)
- IN (+91)
- DE (+49)
- FR (+33)
- BR (+55)
- JP (+81)
- KR (+82)

### Creating Custom SMS Providers

#### Implementation Steps

1. **Create Provider Class**

```php
use WebMonks\Laravel2FA\Providers\Sms\AbstractSmsProvider;

class VonageSmsProvider extends AbstractSmsProvider
{
    public function send(string $to, string $message, array $options = []): bool
    {
        // Implementation
    }

    public function getName(): string
    {
        return 'vonage';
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

2. **Register Provider**

```php
// In a service provider
$this->app->bind('sms.vonage', function ($app) {
    $config = $app['config']['two-factor.sms.drivers.vonage'];
    return new VonageSmsProvider($config);
});
```

3. **Configure Driver**

```php
// config/two-factor.php
'sms' => [
    'driver' => 'vonage',
    'drivers' => [
        'vonage' => [
            'api_key' => env('VONAGE_API_KEY'),
            'api_secret' => env('VONAGE_API_SECRET'),
            'from' => env('VONAGE_FROM'),
        ],
    ],
],
```

### SmsChannel for Notifications

Laravel notification channel for SMS delivery.

#### Usage

```php
use WebMonks\Laravel2FA\Notifications\TwoFactorSmsCode;

// Send notification
$user->notify(new TwoFactorSmsCode('123456', $user));
```

#### Custom SMS Notifications

```php
use Illuminate\Notifications\Notification;
use WebMonks\Laravel2FA\Channels\SmsChannel;

class CustomSmsNotification extends Notification
{
    public function via($notifiable)
    {
        return [SmsChannel::class];
    }

    public function toSms($notifiable)
    {
        return [
            'to' => $notifiable->phone_number,
            'message' => 'Your custom message',
            'options' => [], // Provider-specific options
        ];
    }
}
```

---

## Database Schema

### two_factor_auth Table

Primary table for storing 2FA data.

#### Column Structure

```sql
CREATE TABLE `two_factor_auth` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `authenticatable_type` varchar(255) NOT NULL,
  `authenticatable_id` bigint unsigned NOT NULL,
  `guard_name` varchar(255) NOT NULL DEFAULT 'web',

  -- Status fields
  `enabled` tinyint(1) NOT NULL DEFAULT '0',
  `enabled_at` timestamp NULL DEFAULT NULL,
  `disabled_at` timestamp NULL DEFAULT NULL,

  -- Email OTP fields
  `email_otp_secret` text,
  `email_otp_expires_at` timestamp NULL DEFAULT NULL,
  `email_otp_attempts` int unsigned NOT NULL DEFAULT '0',
  `email_otp_last_sent_at` timestamp NULL DEFAULT NULL,

  -- SMS OTP fields
  `phone_number` varchar(20) DEFAULT NULL,
  `sms_otp_secret` text,
  `sms_otp_expires_at` timestamp NULL DEFAULT NULL,
  `sms_otp_attempts` int unsigned NOT NULL DEFAULT '0',
  `sms_otp_last_sent_at` timestamp NULL DEFAULT NULL,

  -- TOTP fields
  `totp_secret` text,
  `totp_confirmed_at` timestamp NULL DEFAULT NULL,
  `totp_backup_codes` json DEFAULT NULL,

  -- Recovery codes
  `recovery_codes` json DEFAULT NULL,
  `recovery_codes_generated_at` timestamp NULL DEFAULT NULL,
  `used_recovery_codes` json DEFAULT NULL,

  -- Security fields
  `trusted_devices` json DEFAULT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `last_used_method` varchar(50) DEFAULT NULL,
  `failed_attempts` int unsigned NOT NULL DEFAULT '0',
  `locked_until` timestamp NULL DEFAULT NULL,

  -- Audit fields
  `last_ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text,
  `metadata` json DEFAULT NULL,

  -- Timestamps
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,

  PRIMARY KEY (`id`),
  UNIQUE KEY `two_factor_auth_unique` (`authenticatable_type`,`authenticatable_id`,`guard_name`),
  KEY `two_factor_auth_enabled_index` (`enabled`),
  KEY `two_factor_auth_locked_until_index` (`locked_until`),
  KEY `two_factor_auth_authenticatable_index` (`authenticatable_type`,`authenticatable_id`)
);
```

#### Column Descriptions

##### Identity Columns

- **id**: Primary key
- **authenticatable_type**: Polymorphic type (e.g., 'App\\Models\\User')
- **authenticatable_id**: ID of the authenticatable entity
- **guard_name**: Authentication guard name

##### Status Columns

- **enabled**: Whether 2FA is currently enabled
- **enabled_at**: Timestamp when 2FA was enabled
- **disabled_at**: Timestamp when 2FA was disabled

##### Email OTP Columns

- **email_otp_secret**: Encrypted OTP code for email verification
- **email_otp_expires_at**: When the email OTP expires
- **email_otp_attempts**: Number of verification attempts for current OTP
- **email_otp_last_sent_at**: When the last email OTP was sent

##### SMS OTP Columns

- **phone_number**: User's phone number for SMS delivery
- **sms_otp_secret**: Encrypted OTP code for SMS verification
- **sms_otp_expires_at**: When the SMS OTP expires
- **sms_otp_attempts**: Number of verification attempts for current OTP
- **sms_otp_last_sent_at**: When the last SMS OTP was sent

##### TOTP Columns

- **totp_secret**: Encrypted TOTP secret key
- **totp_confirmed_at**: When TOTP setup was confirmed
- **totp_backup_codes**: Encrypted TOTP backup codes (legacy)

##### Recovery Code Columns

- **recovery_codes**: JSON array of encrypted recovery codes
- **recovery_codes_generated_at**: When recovery codes were generated
- **used_recovery_codes**: JSON array of used recovery codes

##### Security Columns

- **trusted_devices**: JSON array of trusted device information
- **last_used_at**: Last successful 2FA verification timestamp
- **last_used_method**: Method used for last successful verification
- **failed_attempts**: Number of consecutive failed attempts
- **locked_until**: Timestamp until which user is locked out

##### Audit Columns

- **last_ip_address**: IP address from last activity
- **user_agent**: User agent from last activity
- **metadata**: JSON object for additional data storage

#### Indexes

- **Primary Key**: `id`
- **Unique Constraint**: `(authenticatable_type, authenticatable_id, guard_name)`
- **Performance Indexes**: `enabled`, `locked_until`, `(authenticatable_type, authenticatable_id)`

#### Data Encryption

Sensitive fields are automatically encrypted when encryption is enabled:

- **email_otp_secret**
- **sms_otp_secret**
- **totp_secret**
- **recovery_codes** (each code individually)

#### JSON Field Structures

##### trusted_devices

```json
[
  {
    "fingerprint": "sha256_hash",
    "name": "Chrome on Windows",
    "added_at": "2023-01-01T12:00:00Z",
    "expires_at": "2023-01-31T12:00:00Z"
  }
]
```

##### recovery_codes

```json
[
  "encrypted_code_1",
  "encrypted_code_2",
  "encrypted_code_3"
]
```

##### used_recovery_codes

```json
[
  "USED_CODE_1",
  "USED_CODE_2"
]
```

##### metadata

```json
{
  "preferred_method": "email",
  "phone_verified": true,
  "setup_completed_at": "2023-01-01T12:00:00Z",
  "custom_settings": {}
}
```

### Migration

The package includes migration files for creating the required table structure.

#### Publishing Migrations

```bash
php artisan two-factor:install --migrations
```

#### Running Migrations

```bash
php artisan migrate
```

#### Custom Table Configuration

Configure custom table name and connection:

```php
// config/two-factor.php
'database' => [
    'connection' => 'custom_connection',
    'table' => 'user_two_factor_auth',
    'load_migrations' => true,
],
```

---

## Error Handling

### Exception Types

#### SmsProviderException

Exception for SMS provider-related errors.

```php
class SmsProviderException extends Exception
{
    public function __construct(
        string $message,
        protected ?string $provider = null,
        protected array $context = [],
        ?\Throwable $previous = null
    );

    public function getProvider(): ?string;
    public function getContext(): array;
}
```

##### Static Factory Methods

```php
// Configuration errors
SmsProviderException::missingConfiguration($provider, $missingKeys);
SmsProviderException::providerNotAvailable($provider, $reason);

// API errors
SmsProviderException::apiError($provider, $message, $context);
SmsProviderException::rateLimited($provider, $retryAfter);

// Validation errors
SmsProviderException::invalidPhoneNumber($phoneNumber, $provider);
```

##### Usage Example

```php
try {
    TwoFactor::generateCode($user, 'sms');
} catch (SmsProviderException $e) {
    Log::error('SMS sending failed', [
        'provider' => $e->getProvider(),
        'context' => $e->getContext(),
        'message' => $e->getMessage(),
    ]);

    // Handle specific error types
    if (str_contains($e->getMessage(), 'rate limit')) {
        return response()->json(['error' => 'Too many SMS requests'], 429);
    }

    return response()->json(['error' => 'SMS service unavailable'], 503);
}
```

#### InvalidPhoneNumberException

Exception for phone number validation errors.

```php
class InvalidPhoneNumberException extends InvalidArgumentException
{
    public function __construct(
        protected string $phoneNumber,
        protected ?string $reason = null,
        ?\Throwable $previous = null
    );

    public function getPhoneNumber(): string;
    public function getReason(): ?string;
}
```

##### Static Factory Methods

```php
InvalidPhoneNumberException::empty();
InvalidPhoneNumberException::invalidFormat($phoneNumber);
InvalidPhoneNumberException::unsupportedCountryCode($phoneNumber, $countryCode);
InvalidPhoneNumberException::tooLong($phoneNumber, $maxLength);
InvalidPhoneNumberException::tooShort($phoneNumber, $minLength);
```

##### Usage Example

```php
try {
    $formatted = PhoneNumberFormatter::format($phoneNumber, 'US');
} catch (InvalidPhoneNumberException $e) {
    return response()->json([
        'error' => 'Invalid phone number',
        'phone_number' => $e->getPhoneNumber(),
        'reason' => $e->getReason(),
    ], 422);
}
```

### Error Handling Patterns

#### Service Layer Error Handling

```php
class TwoFactorController extends Controller
{
    public function enable(Request $request, TwoFactorAuthenticationProvider $twoFactor)
    {
        try {
            $method = $request->input('method', 'email');
            $user = $request->user();

            if ($method === 'sms') {
                $phone = $request->input('phone_number');
                if (!$phone) {
                    return response()->json(['error' => 'Phone number required for SMS'], 422);
                }

                $twoFactor->setPhoneNumber($user, $phone);
            }

            $success = $twoFactor->enable($user, $method);

            if (!$success) {
                return response()->json(['error' => 'Failed to enable 2FA'], 500);
            }

            return response()->json(['message' => '2FA enabled successfully']);

        } catch (InvalidPhoneNumberException $e) {
            return response()->json([
                'error' => 'Invalid phone number format',
                'details' => $e->getReason(),
            ], 422);

        } catch (SmsProviderException $e) {
            Log::error('SMS provider error', [
                'user_id' => $user->id,
                'provider' => $e->getProvider(),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'SMS service temporarily unavailable',
            ], 503);

        } catch (\Throwable $e) {
            Log::error('Unexpected 2FA error', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'error' => 'An unexpected error occurred',
            ], 500);
        }
    }
}
```

#### Validation Error Handling

```php
public function verify(Request $request, TwoFactorAuthenticationProvider $twoFactor)
{
    $validator = Validator::make($request->all(), [
        'code' => 'required|string|min:4|max:10',
        'method' => 'sometimes|string|in:email,sms,totp',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'error' => 'Validation failed',
            'details' => $validator->errors(),
        ], 422);
    }

    $user = $request->user();
    $code = $request->input('code');
    $method = $request->input('method');

    // Check rate limiting
    if ($twoFactor->isRateLimited($user)) {
        return response()->json([
            'error' => 'Too many failed attempts',
            'retry_after' => 15 * 60, // 15 minutes
        ], 429);
    }

    $verified = $twoFactor->verifyCode($user, $code, $method);

    if (!$verified) {
        $remaining = $twoFactor->getRemainingAttempts($user);

        return response()->json([
            'error' => 'Invalid verification code',
            'remaining_attempts' => $remaining,
        ], 422);
    }

    return response()->json(['message' => 'Verification successful']);
}
```

#### Global Exception Handling

```php
// In app/Exceptions/Handler.php
public function register()
{
    $this->renderable(function (SmsProviderException $e, $request) {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'SMS service error',
                'message' => 'Unable to send verification code',
            ], 503);
        }

        return redirect()->back()->withErrors([
            'sms' => 'Unable to send SMS. Please try again later.',
        ]);
    });

    $this->renderable(function (InvalidPhoneNumberException $e, $request) {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Invalid phone number',
                'message' => $e->getReason(),
            ], 422);
        }

        return redirect()->back()->withErrors([
            'phone_number' => $e->getReason(),
        ]);
    });
}
```

### Debugging and Troubleshooting

#### Enable Debug Mode

```bash
# Enable Twilio debug logging
TWILIO_DEBUG=true

# Enable 2FA logging
TWO_FACTOR_LOGGING_ENABLED=true
TWO_FACTOR_LOG_CHANNEL=daily
```

#### Common Error Scenarios

##### SMS Configuration Issues

```php
// Check provider configuration
$provider = app(SmsProvider::class);
if (!$provider->isConfigured()) {
    $required = $provider->getRequiredConfig();
    Log::error('SMS provider not configured', [
        'provider' => $provider->getName(),
        'required_config' => $required,
    ]);
}
```

##### Phone Number Validation

```php
// Validate phone number before setting
try {
    $formatted = PhoneNumberFormatter::format($phoneNumber, 'US');
    TwoFactor::setPhoneNumber($user, $formatted);
} catch (InvalidPhoneNumberException $e) {
    // Handle validation error
    Log::warning('Invalid phone number provided', [
        'phone' => $phoneNumber,
        'reason' => $e->getReason(),
    ]);
}
```

##### Rate Limiting Issues

```php
// Check and clear rate limiting
if (TwoFactor::isRateLimited($user)) {
    $remaining = TwoFactor::getRemainingAttempts($user);
    Log::info('User is rate limited', [
        'user_id' => $user->id,
        'remaining_attempts' => $remaining,
    ]);

    // Admin can clear rate limiting
    if ($isAdmin) {
        TwoFactor::clearRateLimit($user);
    }
}
```

##### TOTP Synchronization

```php
// Handle TOTP time sync issues
try {
    $verified = TwoFactor::verifyCode($user, $code, 'totp');
    if (!$verified) {
        // Try with extended window for time sync issues
        $config = config('two-factor.totp');
        $config['window'] = 2; // Extend time window

        // Re-verify with extended window
    }
} catch (\Exception $e) {
    Log::error('TOTP verification failed', [
        'user_id' => $user->id,
        'error' => $e->getMessage(),
    ]);
}
```

### Error Response Standards

#### API Error Responses

Consistent error response format:

```json
{
  "error": "error_code",
  "message": "Human-readable error message",
  "details": {
    "field": "specific field error"
  },
  "context": {
    "timestamp": "2023-01-01T12:00:00Z",
    "request_id": "uuid"
  }
}
```

#### HTTP Status Codes

- **200**: Success
- **400**: Bad Request (invalid input)
- **401**: Unauthorized (2FA required)
- **422**: Validation Error (invalid code, phone number)
- **429**: Rate Limited (too many attempts)
- **500**: Internal Server Error
- **503**: Service Unavailable (SMS provider down)

---

## Artisan Commands

### Installation Command

```bash
php artisan two-factor:install [options]
```

**Options:**
- `--force`: Overwrite existing files
- `--migrations`: Publish migrations only
- `--config`: Publish configuration only
- `--views`: Publish views only
- `--all`: Publish all assets

### User Management Commands

#### Enable 2FA

```bash
php artisan two-factor:enable {model} {id} [options]
```

**Arguments:**
- `model`: Model class (e.g., App\\Models\\User)
- `id`: Model ID

**Options:**
- `--method=`: 2FA method (email, sms, totp)
- `--guard=web`: Authentication guard
- `--phone=`: Phone number for SMS method

**Example:**
```bash
php artisan two-factor:enable "App\\Models\\User" 1 --method=email
php artisan two-factor:enable "App\\Models\\User" 2 --method=sms --phone="+1234567890"
```

#### Disable 2FA

```bash
php artisan two-factor:disable {model} {id} [options]
```

**Options:**
- `--guard=web`: Authentication guard
- `--force`: Skip confirmation prompt

#### Check Status

```bash
php artisan two-factor:status [model] [id] [options]
```

**Options:**
- `--guard=web`: Authentication guard
- `--all`: Show system-wide status

**Examples:**
```bash
# Check specific user
php artisan two-factor:status "App\\Models\\User" 1

# System overview
php artisan two-factor:status --all
```

This comprehensive API documentation covers all aspects of the Laravel 2FA package, providing developers with detailed information about integration, usage, and customization options.