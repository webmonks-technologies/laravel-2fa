# API Documentation

Complete API reference for Laravel 2FA v1.1 with all methods, parameters, and examples.

## Table of Contents
- [Facade Overview](#facade-overview)
- [Core Methods](#core-methods)
- [Provider-Specific Methods](#provider-specific-methods)
- [Device Management](#device-management)
- [Security & Audit](#security--audit)
- [Testing & Development](#testing--development)
- [Response Formats](#response-formats)
- [Error Handling](#error-handling)

## Facade Overview

Laravel 2FA provides a convenient facade for all operations:

```php
use WebMonks\Laravel2FA\Facades\TwoFactor;

// All methods are accessed via the TwoFactor facade
TwoFactor::enable($user, 'email');
```

## Core Methods

### `enable()`

Enable two-factor authentication for a user with a specific method.

```php
TwoFactor::enable(
    Authenticatable $user,
    string $method,
    string $guard = 'web',
    array $options = []
): bool
```

**Parameters:**
- `$user` - The authenticatable user instance
- `$method` - Authentication method: `email`, `sms`, `whatsapp`, `voice`, `push`, `totp`, `recovery_codes`
- `$guard` - Laravel guard name (optional, defaults to 'web')
- `$options` - Method-specific options (optional)

**Returns:** `bool` - Success status

**Examples:**

```php
// Basic usage
TwoFactor::enable($user, 'email');

// With specific guard
TwoFactor::enable($admin, 'totp', 'admin');

// With options
TwoFactor::enable($user, 'sms', 'web', [
    'phone_number' => '+1234567890',
    'auto_verify' => true
]);

TwoFactor::enable($user, 'voice', 'web', [
    'language' => 'es-ES',
    'voice_type' => 'woman',
    'speed' => 1.2
]);
```

### `disable()`

Disable two-factor authentication for a user.

```php
TwoFactor::disable(
    Authenticatable $user,
    string $method = null,
    string $guard = 'web'
): bool
```

**Parameters:**
- `$user` - The authenticatable user instance
- `$method` - Specific method to disable (optional, null disables all methods)
- `$guard` - Laravel guard name (optional)

**Returns:** `bool` - Success status

**Examples:**

```php
// Disable specific method
TwoFactor::disable($user, 'sms');

// Disable all 2FA methods
TwoFactor::disable($user);

// With specific guard
TwoFactor::disable($admin, 'totp', 'admin');
```

### `isEnabled()`

Check if two-factor authentication is enabled for a user.

```php
TwoFactor::isEnabled(
    Authenticatable $user,
    string $method = null,
    string $guard = 'web'
): bool
```

**Parameters:**
- `$user` - The authenticatable user instance
- `$method` - Specific method to check (optional, null checks if any method is enabled)
- `$guard` - Laravel guard name (optional)

**Returns:** `bool` - Enabled status

**Examples:**

```php
// Check if any 2FA method is enabled
if (TwoFactor::isEnabled($user)) {
    // User has 2FA enabled
}

// Check specific method
if (TwoFactor::isEnabled($user, 'email')) {
    // User has email 2FA enabled
}

// Check with specific guard
if (TwoFactor::isEnabled($admin, 'totp', 'admin')) {
    // Admin has TOTP enabled
}
```

### `generateCode()`

Generate and send a verification code.

```php
TwoFactor::generateCode(
    Authenticatable $user,
    string $method,
    string $guard = 'web',
    array $options = []
): bool|array
```

**Parameters:**
- `$user` - The authenticatable user instance
- `$method` - Authentication method
- `$guard` - Laravel guard name (optional)
- `$options` - Method-specific options (optional)

**Returns:** `bool|array` - Success status or detailed response array

**Examples:**

```php
// Generate email code
$sent = TwoFactor::generateCode($user, 'email');

// Generate SMS code
$sent = TwoFactor::generateCode($user, 'sms');

// Generate WhatsApp code with custom template
$sent = TwoFactor::generateCode($user, 'whatsapp', 'web', [
    'message_template' => 'Your *{app_name}* code: *{code}* (expires in {expiry_minutes}min)'
]);

// Generate voice call with specific language
$sent = TwoFactor::generateCode($user, 'voice', 'web', [
    'language' => 'fr-FR',
    'voice_type' => 'woman',
    'repeat_count' => 3
]);

// Generate push notification
$response = TwoFactor::generateCode($user, 'push');
if (is_array($response)) {
    $challengeId = $response['challenge_id'];
    $expiresAt = $response['expires_at'];
}
```

### `verifyCode()`

Verify a submitted verification code.

```php
TwoFactor::verifyCode(
    Authenticatable $user,
    string $code,
    string $method,
    string $guard = 'web',
    array $options = []
): bool
```

**Parameters:**
- `$user` - The authenticatable user instance
- `$code` - The verification code to verify
- `$method` - Authentication method
- `$guard` - Laravel guard name (optional)
- `$options` - Method-specific options (optional)

**Returns:** `bool` - Verification success status

**Examples:**

```php
// Verify email code
$isValid = TwoFactor::verifyCode($user, '123456', 'email');

// Verify SMS code
$isValid = TwoFactor::verifyCode($user, '123456', 'sms');

// Verify TOTP code with time window tolerance
$isValid = TwoFactor::verifyCode($user, '123456', 'totp', 'web', [
    'window' => 2 // Allow ±60 seconds tolerance
]);

// Verify with rate limiting bypass (for testing)
$isValid = TwoFactor::verifyCode($user, '123456', 'email', 'web', [
    'bypass_rate_limit' => true
]);
```

### `getAvailableMethods()`

Get available two-factor authentication methods for a user.

```php
TwoFactor::getAvailableMethods(
    Authenticatable $user = null,
    string $guard = 'web'
): array
```

**Parameters:**
- `$user` - The authenticatable user instance (optional)
- `$guard` - Laravel guard name (optional)

**Returns:** `array` - Array of available method names

**Examples:**

```php
// Get globally available methods
$methods = TwoFactor::getAvailableMethods();
// Returns: ['email', 'sms', 'totp', 'recovery_codes']

// Get methods available for specific user (checks phone number, device registration, etc.)
$methods = TwoFactor::getAvailableMethods($user);
// Returns: ['email', 'sms', 'totp'] (sms available because user has phone number)

// Get methods for specific guard
$methods = TwoFactor::getAvailableMethods($admin, 'admin');
```

### `getEnabledMethods()`

Get enabled two-factor authentication methods for a user.

```php
TwoFactor::getEnabledMethods(
    Authenticatable $user,
    string $guard = 'web'
): array
```

**Parameters:**
- `$user` - The authenticatable user instance
- `$guard` - Laravel guard name (optional)

**Returns:** `array` - Array of enabled method names

**Examples:**

```php
// Get enabled methods for user
$enabledMethods = TwoFactor::getEnabledMethods($user);
// Returns: ['email', 'totp']

// Get enabled methods for specific guard
$enabledMethods = TwoFactor::getEnabledMethods($admin, 'admin');
```

## Provider-Specific Methods

### Email OTP Methods

#### `setEmailAddress()`

Set or update the email address for email OTP delivery.

```php
TwoFactor::setEmailAddress(
    Authenticatable $user,
    string $email
): bool
```

**Examples:**

```php
TwoFactor::setEmailAddress($user, 'user@example.com');
```

### SMS/WhatsApp/Voice Methods

#### `setPhoneNumber()`

Set or update the phone number for SMS, WhatsApp, or voice delivery.

```php
TwoFactor::setPhoneNumber(
    Authenticatable $user,
    string $phoneNumber,
    string $countryCode = null
): bool
```

**Parameters:**
- `$user` - The authenticatable user instance
- `$phoneNumber` - Phone number (E.164 format recommended)
- `$countryCode` - Country code for formatting (optional)

**Examples:**

```php
// Set phone number in E.164 format
TwoFactor::setPhoneNumber($user, '+1234567890');

// Set with country code for automatic formatting
TwoFactor::setPhoneNumber($user, '234-567-8900', 'US');

// Set international number
TwoFactor::setPhoneNumber($user, '+44123456789');
```

#### `getPhoneNumber()`

Get the stored phone number for a user.

```php
TwoFactor::getPhoneNumber(Authenticatable $user): ?string
```

**Examples:**

```php
$phoneNumber = TwoFactor::getPhoneNumber($user);
// Returns: '+1234567890' or null
```

#### `validatePhoneNumber()`

Validate a phone number format.

```php
TwoFactor::validatePhoneNumber(
    string $phoneNumber,
    string $countryCode = null
): array
```

**Returns:** Array with validation results

**Examples:**

```php
$validation = TwoFactor::validatePhoneNumber('+1234567890');
// Returns: [
//     'valid' => true,
//     'formatted' => '+1234567890',
//     'country' => 'US',
//     'type' => 'mobile'
// ]

$validation = TwoFactor::validatePhoneNumber('invalid-number');
// Returns: [
//     'valid' => false,
//     'error' => 'Invalid phone number format'
// ]
```

### TOTP Methods

#### `getTotpSecretKey()`

Get the TOTP secret key for a user.

```php
TwoFactor::getTotpSecretKey(Authenticatable $user): ?string
```

**Examples:**

```php
$secretKey = TwoFactor::getTotpSecretKey($user);
// Returns: 'JBSWY3DPEHPK3PXP' or null
```

#### `getTotpQrCodeUrl()`

Get the TOTP QR code URL for scanning with authenticator apps.

```php
TwoFactor::getTotpQrCodeUrl(
    Authenticatable $user,
    array $options = []
): ?string
```

**Parameters:**
- `$user` - The authenticatable user instance
- `$options` - QR code options (size, issuer, account name)

**Examples:**

```php
// Basic QR code URL
$qrUrl = TwoFactor::getTotpQrCodeUrl($user);

// Custom QR code with options
$qrUrl = TwoFactor::getTotpQrCodeUrl($user, [
    'size' => 300,
    'issuer' => 'My App',
    'account_name' => $user->email
]);

// Display QR code in view
echo '<img src="' . $qrUrl . '" alt="TOTP QR Code">';
```

#### `getTotpQrCodeSvg()`

Get the TOTP QR code as SVG for inline display.

```php
TwoFactor::getTotpQrCodeSvg(
    Authenticatable $user,
    array $options = []
): ?string
```

**Examples:**

```php
$qrSvg = TwoFactor::getTotpQrCodeSvg($user);
echo $qrSvg; // Outputs SVG directly
```

### Push Notification Methods

#### `registerPushDevice()`

Register a push notification device for a user.

```php
TwoFactor::registerPushDevice(
    Authenticatable $user,
    string $deviceToken,
    string $deviceType,
    array $deviceInfo = []
): bool
```

**Parameters:**
- `$user` - The authenticatable user instance
- `$deviceToken` - FCM token or APNS token
- `$deviceType` - Device type: `android`, `ios`, `web`
- `$deviceInfo` - Additional device information

**Examples:**

```php
// Register Android device
TwoFactor::registerPushDevice($user, $fcmToken, 'android', [
    'device_name' => 'John\'s Pixel 7',
    'device_model' => 'Pixel 7',
    'app_version' => '2.1.0',
    'os_version' => 'Android 13'
]);

// Register iOS device
TwoFactor::registerPushDevice($user, $apnsToken, 'ios', [
    'device_name' => 'Jane\'s iPhone',
    'device_model' => 'iPhone 14 Pro',
    'app_version' => '2.1.0',
    'os_version' => 'iOS 16.1'
]);

// Register web push device
TwoFactor::registerPushDevice($user, $webPushToken, 'web', [
    'device_name' => 'Chrome on MacBook',
    'browser' => 'Chrome 108',
    'os' => 'macOS 13.0'
]);
```

#### `unregisterPushDevice()`

Unregister a push notification device.

```php
TwoFactor::unregisterPushDevice(
    Authenticatable $user,
    string $deviceToken
): bool
```

**Examples:**

```php
TwoFactor::unregisterPushDevice($user, $deviceToken);
```

#### `getPushDevices()`

Get all registered push devices for a user.

```php
TwoFactor::getPushDevices(Authenticatable $user): Collection
```

**Examples:**

```php
$devices = TwoFactor::getPushDevices($user);

foreach ($devices as $device) {
    echo "Device: {$device->device_name} ({$device->device_type})";
    echo "Last used: {$device->last_used_at}";
}
```

#### `approvePushChallenge()`

Approve a push notification challenge (typically called from mobile app).

```php
TwoFactor::approvePushChallenge(
    Authenticatable $user,
    string $challengeId,
    array $approvalData = []
): bool
```

**Parameters:**
- `$user` - The authenticatable user instance
- `$challengeId` - The challenge ID from the push notification
- `$approvalData` - Additional approval data (biometric info, location, etc.)

**Examples:**

```php
// Basic approval
TwoFactor::approvePushChallenge($user, $challengeId);

// Approval with biometric and location data
TwoFactor::approvePushChallenge($user, $challengeId, [
    'biometric_used' => true,
    'biometric_type' => 'fingerprint',
    'location' => [
        'lat' => 37.7749,
        'lng' => -122.4194,
        'accuracy' => 10
    ],
    'device_info' => [
        'battery_level' => 85,
        'network_type' => 'wifi',
        'app_version' => '2.1.0'
    ]
]);
```

#### `denyPushChallenge()`

Deny a push notification challenge.

```php
TwoFactor::denyPushChallenge(
    Authenticatable $user,
    string $challengeId,
    string $reason = null
): bool
```

**Examples:**

```php
TwoFactor::denyPushChallenge($user, $challengeId, 'User denied');
```

#### `isPushApproved()`

Check if a push notification challenge has been approved.

```php
TwoFactor::isPushApproved(
    Authenticatable $user,
    string $challengeId
): bool
```

**Examples:**

```php
$isApproved = TwoFactor::isPushApproved($user, $challengeId);

if ($isApproved) {
    // Proceed with authentication
    return redirect('/dashboard');
}
```

#### `getPushChallengeStatus()`

Get detailed status of a push notification challenge.

```php
TwoFactor::getPushChallengeStatus(
    Authenticatable $user,
    string $challengeId
): ?array
```

**Returns:** Array with challenge status details or null

**Examples:**

```php
$status = TwoFactor::getPushChallengeStatus($user, $challengeId);

if ($status) {
    // Returns: [
    //     'status' => 'approved', // 'pending', 'approved', 'denied', 'expired'
    //     'approved_at' => '2025-01-15 10:30:00',
    //     'biometric_used' => true,
    //     'device_info' => [...],
    //     'location' => [...],
    //     'expires_at' => '2025-01-15 10:35:00'
    // ]
}
```

### Recovery Code Methods

#### `generateRecoveryCodes()`

Generate new recovery codes for a user.

```php
TwoFactor::generateRecoveryCodes(
    Authenticatable $user,
    int $count = null
): array
```

**Parameters:**
- `$user` - The authenticatable user instance
- `$count` - Number of codes to generate (optional, uses config default)

**Returns:** `array` - Array of recovery codes

**Examples:**

```php
// Generate default number of recovery codes (8)
$codes = TwoFactor::generateRecoveryCodes($user);
// Returns: ['a1b2c3d4e5', 'f6g7h8i9j0', ...]

// Generate specific number of codes
$codes = TwoFactor::generateRecoveryCodes($user, 10);

// Display codes to user for safe storage
foreach ($codes as $code) {
    echo "Recovery code: {$code}\n";
}
```

#### `verifyRecoveryCode()`

Verify a recovery code and mark it as used.

```php
TwoFactor::verifyRecoveryCode(
    Authenticatable $user,
    string $code
): bool
```

**Examples:**

```php
$isValid = TwoFactor::verifyRecoveryCode($user, 'a1b2c3d4e5');

if ($isValid) {
    // Code is valid and has been marked as used
    // User can now access their account
}
```

#### `getRemainingRecoveryCodes()`

Get count of remaining unused recovery codes.

```php
TwoFactor::getRemainingRecoveryCodes(Authenticatable $user): int
```

**Examples:**

```php
$remaining = TwoFactor::getRemainingRecoveryCodes($user);

if ($remaining <= 2) {
    // Warn user to generate new codes
    session()->flash('warning', 'You have only ' . $remaining . ' recovery codes left.');
}
```

#### `hasRecoveryCodes()`

Check if user has any unused recovery codes.

```php
TwoFactor::hasRecoveryCodes(Authenticatable $user): bool
```

**Examples:**

```php
if (!TwoFactor::hasRecoveryCodes($user)) {
    // Generate new recovery codes
    $codes = TwoFactor::generateRecoveryCodes($user);
}
```

### Custom Delivery Methods

#### `enableCustomDelivery()`

Enable custom delivery method for a user.

```php
TwoFactor::enableCustomDelivery(
    Authenticatable $user,
    string $provider,
    array $config = []
): bool
```

**Parameters:**
- `$user` - The authenticatable user instance
- `$provider` - Custom provider name (`slack`, `discord`, `telegram`, etc.)
- `$config` - Provider-specific configuration

**Examples:**

```php
// Enable Slack delivery
TwoFactor::enableCustomDelivery($user, 'slack', [
    'channel' => '#security-team',
    'username' => '2FA Security Bot'
]);

// Enable Discord delivery
TwoFactor::enableCustomDelivery($user, 'discord', [
    'webhook_url' => 'https://discord.com/api/webhooks/xxx',
    'username' => '2FA Bot'
]);

// Enable Telegram delivery
TwoFactor::enableCustomDelivery($user, 'telegram', [
    'chat_id' => '@username'
]);

// Enable custom email provider
TwoFactor::enableCustomDelivery($user, 'sendgrid', [
    'template_id' => 'your_template_id',
    'from_email' => 'noreply@yourapp.com'
]);
```

#### `disableCustomDelivery()`

Disable custom delivery method for a user.

```php
TwoFactor::disableCustomDelivery(
    Authenticatable $user,
    string $provider
): bool
```

**Examples:**

```php
TwoFactor::disableCustomDelivery($user, 'slack');
```

## Device Management

### `trustDevice()`

Trust a device to skip 2FA for future logins.

```php
TwoFactor::trustDevice(
    Authenticatable $user,
    string $deviceFingerprint,
    array $deviceInfo = []
): bool
```

**Parameters:**
- `$user` - The authenticatable user instance
- `$deviceFingerprint` - Unique device identifier
- `$deviceInfo` - Additional device information

**Examples:**

```php
// Basic device trust
$deviceFingerprint = hash('sha256', request()->ip() . request()->userAgent());
TwoFactor::trustDevice($user, $deviceFingerprint);

// Trust device with additional info
TwoFactor::trustDevice($user, $deviceFingerprint, [
    'device_name' => 'MacBook Pro',
    'location' => [
        'country' => 'US',
        'region' => 'California',
        'city' => 'San Francisco'
    ],
    'expires_at' => now()->addDays(30),
    'user_agent' => request()->userAgent(),
    'ip_address' => request()->ip()
]);
```

### `isDeviceTrusted()`

Check if a device is trusted.

```php
TwoFactor::isDeviceTrusted(
    Authenticatable $user,
    string $deviceFingerprint
): bool
```

**Examples:**

```php
$deviceFingerprint = hash('sha256', request()->ip() . request()->userAgent());

if (TwoFactor::isDeviceTrusted($user, $deviceFingerprint)) {
    // Skip 2FA challenge
    return redirect('/dashboard');
} else {
    // Show 2FA challenge
    return view('two-factor.challenge');
}
```

### `removeTrustedDevice()`

Remove a trusted device.

```php
TwoFactor::removeTrustedDevice(
    Authenticatable $user,
    string $deviceFingerprint
): bool
```

**Examples:**

```php
TwoFactor::removeTrustedDevice($user, $deviceFingerprint);
```

### `getTrustedDevices()`

Get all trusted devices for a user.

```php
TwoFactor::getTrustedDevices(Authenticatable $user): Collection
```

**Examples:**

```php
$trustedDevices = TwoFactor::getTrustedDevices($user);

foreach ($trustedDevices as $device) {
    echo "Device: {$device->device_name}";
    echo "Location: {$device->location['city']}, {$device->location['country']}";
    echo "Last used: {$device->last_used_at}";
    echo "Expires: {$device->expires_at}";
}
```

### `clearTrustedDevices()`

Remove all trusted devices for a user.

```php
TwoFactor::clearTrustedDevices(Authenticatable $user): int
```

**Returns:** Number of devices removed

**Examples:**

```php
$removedCount = TwoFactor::clearTrustedDevices($user);
echo "Removed {$removedCount} trusted devices.";
```

## Security & Audit

### `getAttemptCount()`

Get current attempt count for rate limiting.

```php
TwoFactor::getAttemptCount(
    Authenticatable $user,
    string $method,
    string $guard = 'web'
): int
```

**Examples:**

```php
$attempts = TwoFactor::getAttemptCount($user, 'email');

if ($attempts >= 5) {
    // User is locked out
    return back()->with('error', 'Too many attempts. Please try again later.');
}
```

### `getRemainingAttempts()`

Get remaining attempts before lockout.

```php
TwoFactor::getRemainingAttempts(
    Authenticatable $user,
    string $method,
    string $guard = 'web'
): int
```

**Examples:**

```php
$remaining = TwoFactor::getRemainingAttempts($user, 'sms');

return response()->json([
    'attempts_remaining' => $remaining,
    'locked_out' => $remaining === 0
]);
```

### `clearAttempts()`

Clear attempt count for a user (admin function).

```php
TwoFactor::clearAttempts(
    Authenticatable $user,
    string $method = null,
    string $guard = 'web'
): bool
```

**Examples:**

```php
// Clear attempts for specific method
TwoFactor::clearAttempts($user, 'email');

// Clear all attempts
TwoFactor::clearAttempts($user);
```

### `getAuditLog()`

Get audit log entries for a user's 2FA activities.

```php
TwoFactor::getAuditLog(
    Authenticatable $user = null,
    array $filters = []
): Collection
```

**Parameters:**
- `$user` - User to get logs for (optional, null for all users - admin only)
- `$filters` - Filter options (date range, event types, etc.)

**Examples:**

```php
// Get all audit logs for user
$logs = TwoFactor::getAuditLog($user);

// Get logs with filters
$logs = TwoFactor::getAuditLog($user, [
    'from_date' => now()->subDays(30),
    'to_date' => now(),
    'events' => ['enabled', 'disabled', 'verified', 'failed'],
    'methods' => ['email', 'sms']
]);

foreach ($logs as $log) {
    echo "Event: {$log->event}";
    echo "Method: {$log->method}";
    echo "Date: {$log->created_at}";
    echo "IP: {$log->ip_address}";
}
```

### `logSecurityEvent()`

Log a custom security event.

```php
TwoFactor::logSecurityEvent(
    string $event,
    Authenticatable $user = null,
    array $data = []
): bool
```

**Examples:**

```php
TwoFactor::logSecurityEvent('suspicious_activity', $user, [
    'reason' => 'Multiple failed attempts from different locations',
    'ip_addresses' => ['192.168.1.1', '10.0.0.1'],
    'user_agents' => ['Chrome/108.0', 'Firefox/107.0']
]);
```

## Testing & Development

### Testing Methods

#### `enableTestMode()`

Enable test mode for development and testing.

```php
TwoFactor::enableTestMode(bool $enabled = true): void
```

**Examples:**

```php
// Enable test mode
TwoFactor::enableTestMode(true);

// Test mode automatically sets:
// - Predictable test codes
// - Disabled real provider calls
// - Enhanced logging
// - Bypassed rate limiting (optional)

// Disable test mode
TwoFactor::enableTestMode(false);
```

#### `setTestCode()`

Set a specific test code for testing purposes.

```php
TwoFactor::setTestCode(string $code): void
```

**Examples:**

```php
// Set predictable test code
TwoFactor::setTestCode('123456');

// Now all generate calls will use this code
$sent = TwoFactor::generateCode($user, 'email');
$isValid = TwoFactor::verifyCode($user, '123456', 'email'); // true
```

#### `getLastGeneratedCode()`

Get the last generated code for testing verification.

```php
TwoFactor::getLastGeneratedCode(
    Authenticatable $user,
    string $method
): ?string
```

**Examples:**

```php
// Generate code
TwoFactor::generateCode($user, 'email');

// Get the generated code for testing
$code = TwoFactor::getLastGeneratedCode($user, 'email');
$isValid = TwoFactor::verifyCode($user, $code, 'email');
```

### Provider Testing

#### `testProvider()`

Test a specific provider connection and configuration.

```php
TwoFactor::testProvider(string $provider, array $config = []): array
```

**Examples:**

```php
// Test Twilio SMS configuration
$result = TwoFactor::testProvider('twilio_sms');
// Returns: [
//     'success' => true,
//     'response_time' => 250, // milliseconds
//     'provider_response' => [...],
//     'error' => null
// ]

// Test WhatsApp with specific config
$result = TwoFactor::testProvider('twilio_whatsapp', [
    'test_number' => '+1234567890'
]);

// Test push notification provider
$result = TwoFactor::testProvider('fcm', [
    'test_token' => 'test_fcm_token'
]);
```

#### `testAllProviders()`

Test all configured providers.

```php
TwoFactor::testAllProviders(): array
```

**Examples:**

```php
$results = TwoFactor::testAllProviders();

foreach ($results as $provider => $result) {
    echo "Provider: {$provider}";
    echo "Status: " . ($result['success'] ? 'OK' : 'FAILED');
    if (!$result['success']) {
        echo "Error: {$result['error']}";
    }
}
```

### Performance Testing

#### `benchmark()`

Benchmark 2FA operations performance.

```php
TwoFactor::benchmark(array $operations = [], int $iterations = 100): array
```

**Examples:**

```php
$results = TwoFactor::benchmark([
    'generate_email' => fn() => TwoFactor::generateCode($user, 'email'),
    'generate_sms' => fn() => TwoFactor::generateCode($user, 'sms'),
    'verify_code' => fn() => TwoFactor::verifyCode($user, '123456', 'email'),
], 50);

// Returns: [
//     'generate_email' => [
//         'avg_time' => 145.2, // milliseconds
//         'min_time' => 98.1,
//         'max_time' => 203.7,
//         'success_rate' => 100.0 // percentage
//     ],
//     ...
// ]
```

## Response Formats

### Success Responses

Most methods return boolean `true` for success:

```php
$success = TwoFactor::enable($user, 'email');
// Returns: true
```

### Detailed Responses

Some methods return detailed response arrays:

#### Push Notification Response

```php
$response = TwoFactor::generateCode($user, 'push');
// Returns: [
//     'success' => true,
//     'challenge_id' => 'uuid-string',
//     'expires_at' => '2025-01-15T10:35:00Z',
//     'notification_sent' => true,
//     'devices_notified' => 2
// ]
```

#### Provider Test Response

```php
$response = TwoFactor::testProvider('twilio_sms');
// Returns: [
//     'success' => true,
//     'provider' => 'twilio_sms',
//     'response_time' => 250,
//     'provider_response' => [...],
//     'error' => null,
//     'timestamp' => '2025-01-15T10:30:00Z'
// ]
```

#### Phone Validation Response

```php
$response = TwoFactor::validatePhoneNumber('+1234567890');
// Returns: [
//     'valid' => true,
//     'formatted' => '+1234567890',
//     'country' => 'US',
//     'type' => 'mobile',
//     'carrier' => 'Verizon',
//     'timezone' => 'America/New_York'
// ]
```

### Collection Responses

Methods returning multiple items use Laravel Collections:

```php
$devices = TwoFactor::getTrustedDevices($user);
// Returns: Illuminate\Support\Collection

$logs = TwoFactor::getAuditLog($user);
// Returns: Illuminate\Support\Collection
```

## Error Handling

### Exceptions

Laravel 2FA throws specific exceptions for different error conditions:

#### `SmsProviderException`

```php
use WebMonks\Laravel2FA\Exceptions\SmsProviderException;

try {
    TwoFactor::generateCode($user, 'sms');
} catch (SmsProviderException $e) {
    Log::error('SMS provider failed: ' . $e->getMessage());

    // Check if fallback providers are available
    if ($e->hasFallbackProviders()) {
        // Will automatically try fallback providers
    } else {
        // No fallback available, show error to user
        return back()->with('error', 'SMS service temporarily unavailable.');
    }
}
```

#### `VoiceProviderException`

```php
use WebMonks\Laravel2FA\Exceptions\VoiceProviderException;

try {
    TwoFactor::generateCode($user, 'voice');
} catch (VoiceProviderException $e) {
    // Voice call failed
    Log::error('Voice provider failed: ' . $e->getMessage());
}
```

#### `PushProviderException`

```php
use WebMonks\Laravel2FA\Exceptions\PushProviderException;

try {
    TwoFactor::generateCode($user, 'push');
} catch (PushProviderException $e) {
    // Push notification failed
    Log::error('Push provider failed: ' . $e->getMessage());
}
```

#### `WhatsAppProviderException`

```php
use WebMonks\Laravel2FA\Exceptions\WhatsAppProviderException;

try {
    TwoFactor::generateCode($user, 'whatsapp');
} catch (WhatsAppProviderException $e) {
    // WhatsApp provider failed
    Log::error('WhatsApp provider failed: ' . $e->getMessage());

    // Get specific error details
    $errorCode = $e->getProviderErrorCode();
    $errorDetails = $e->getProviderErrorDetails();
}
```

#### `InvalidPhoneNumberException`

```php
use WebMonks\Laravel2FA\Exceptions\InvalidPhoneNumberException;

try {
    TwoFactor::setPhoneNumber($user, 'invalid-number');
} catch (InvalidPhoneNumberException $e) {
    return back()->withErrors([
        'phone_number' => 'Please enter a valid phone number.'
    ]);
}
```

#### `RateLimitExceededException`

```php
use WebMonks\Laravel2FA\Exceptions\RateLimitExceededException;

try {
    TwoFactor::generateCode($user, 'email');
} catch (RateLimitExceededException $e) {
    $retryAfter = $e->getRetryAfterSeconds();

    return response()->json([
        'error' => 'Rate limit exceeded',
        'retry_after' => $retryAfter,
        'message' => "Please wait {$retryAfter} seconds before trying again."
    ], 429);
}
```

### Graceful Error Handling

Use the package's built-in error handling methods:

```php
// Check if method is available before using
if (TwoFactor::isMethodAvailable($user, 'sms')) {
    TwoFactor::generateCode($user, 'sms');
} else {
    // Fall back to email
    TwoFactor::generateCode($user, 'email');
}

// Check provider health before sending
if (TwoFactor::isProviderHealthy('twilio_sms')) {
    TwoFactor::generateCode($user, 'sms');
} else {
    // Use fallback provider automatically
    TwoFactor::generateCodeWithFallback($user, 'sms');
}
```

### Configuration Error Checking

```php
// Validate configuration before use
$configErrors = TwoFactor::validateConfiguration();

if (!empty($configErrors)) {
    foreach ($configErrors as $error) {
        Log::warning("2FA Configuration Error: {$error}");
    }
}
```

## Best Practices

### 1. Always Check Availability

```php
// Check if method is available before enabling
$availableMethods = TwoFactor::getAvailableMethods($user);

if (in_array('sms', $availableMethods)) {
    TwoFactor::enable($user, 'sms');
} else {
    // Show error or offer alternative method
}
```

### 2. Use Try-Catch for Provider Operations

```php
try {
    $sent = TwoFactor::generateCode($user, 'whatsapp');

    if ($sent) {
        session()->flash('success', 'WhatsApp code sent successfully.');
    }
} catch (WhatsAppProviderException $e) {
    // Log error and fallback to SMS
    Log::error('WhatsApp failed, falling back to SMS', ['error' => $e->getMessage()]);

    try {
        TwoFactor::generateCode($user, 'sms');
        session()->flash('success', 'SMS code sent successfully.');
    } catch (SmsProviderException $e) {
        // Final fallback to email
        TwoFactor::generateCode($user, 'email');
        session()->flash('info', 'Code sent to your email address.');
    }
}
```

### 3. Implement Rate Limit Feedback

```php
$remaining = TwoFactor::getRemainingAttempts($user, 'email');

if ($remaining > 0) {
    return response()->json([
        'message' => 'Invalid code. ' . $remaining . ' attempts remaining.',
        'attempts_remaining' => $remaining
    ]);
} else {
    return response()->json([
        'message' => 'Too many attempts. Please try again later.',
        'locked_out' => true,
        'retry_after' => TwoFactor::getRetryAfterSeconds($user, 'email')
    ], 429);
}
```

### 4. Use Device Trust Appropriately

```php
// Only trust devices after successful 2FA verification
if (TwoFactor::verifyCode($user, $code, $method)) {
    // Authentication successful

    if ($request->has('trust_device') && $request->trust_device) {
        $deviceFingerprint = hash('sha256', $request->ip() . $request->userAgent());

        TwoFactor::trustDevice($user, $deviceFingerprint, [
            'device_name' => $this->getDeviceName($request),
            'location' => $this->getLocationData($request),
            'expires_at' => now()->addDays(30)
        ]);
    }

    return redirect('/dashboard');
}
```

This comprehensive API documentation covers all methods available in Laravel 2FA v1.1. Each method includes detailed parameter descriptions, return value information, and practical usage examples.