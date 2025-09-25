# Upgrade Guide

This guide provides detailed instructions for upgrading Laravel 2FA from v1.0 to v1.1.

## Table of Contents
- [Overview](#overview)
- [Pre-Upgrade Checklist](#pre-upgrade-checklist)
- [Automatic Upgrade](#automatic-upgrade)
- [Breaking Changes](#breaking-changes)
- [Configuration Changes](#configuration-changes)
- [New Features Configuration](#new-features-configuration)
- [Database Updates](#database-updates)
- [Testing Your Upgrade](#testing-your-upgrade)
- [Rollback Plan](#rollback-plan)
- [Common Issues](#common-issues)

## Overview

Laravel 2FA v1.1 introduces significant new features while maintaining backward compatibility with v1.0 installations. This upgrade adds:

- **WhatsApp OTP** integration
- **Voice Call OTP** support
- **Push Notifications** (FCM & APNS)
- **Additional SMS Providers** (Vonage, AWS SNS)
- **Custom Delivery Providers** (Slack, Discord, Telegram)
- **Performance Optimizations** (caching, circuit breakers, batch processing)
- **Enhanced Security** features

## Pre-Upgrade Checklist

### 1. Environment Preparation

- [ ] **Laravel Version**: Ensure Laravel 10.0+ (v1.1 supports Laravel 10.x, 11.x, 12.x)
- [ ] **PHP Version**: Ensure PHP 8.1+ (supports 8.1, 8.2, 8.3)
- [ ] **Database Backup**: Create full database backup before upgrade
- [ ] **Code Backup**: Commit all changes to version control
- [ ] **Configuration Backup**: Backup your `config/two-factor.php` file

### 2. Current Installation Check

```bash
# Check current version
composer show webmonks/laravel-2fa

# Verify current configuration
php artisan config:show two-factor

# Test current 2FA functionality
php artisan two-factor:status --all
```

### 3. Dependency Review

```bash
# Check for conflicting dependencies
composer outdated
composer audit

# Verify optional dependencies for new features
# (Install only if you plan to use these features)
composer show twilio/sdk        # For WhatsApp & Voice
composer show vonage/client     # For Vonage SMS
composer show aws/aws-sdk-php   # For AWS SNS
```

## Automatic Upgrade

### Step 1: Update Package

```bash
# Update to v1.1
composer update webmonks/laravel-2fa

# Verify update
composer show webmonks/laravel-2fa
# Should show version 1.1.x
```

### Step 2: Run Migrations

```bash
# Run new database migrations
php artisan migrate

# Verify migration status
php artisan migrate:status
```

### Step 3: Update Configuration

```bash
# Publish updated configuration (optional but recommended)
php artisan vendor:publish --tag=two-factor-config --force

# Publish new performance configuration
php artisan vendor:publish --tag=two-factor-performance-config

# Clear configuration cache
php artisan config:cache
```

### Step 4: Clear Caches

```bash
# Clear all caches
php artisan cache:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Restart queue workers if using queues
php artisan queue:restart
```

## Breaking Changes

### 1. Configuration Structure Changes

#### Old Configuration (v1.0)
```php
// config/two-factor.php
'enabled_methods' => [
    'email' => true,
    'sms' => false,
    'totp' => true,
],
```

#### New Configuration (v1.1)
```php
// config/two-factor.php
'enabled_methods' => [
    'email' => env('TWO_FACTOR_EMAIL_ENABLED', true),
    'sms' => env('TWO_FACTOR_SMS_ENABLED', false),
    'whatsapp' => env('TWO_FACTOR_WHATSAPP_ENABLED', false),  // NEW
    'voice' => env('TWO_FACTOR_VOICE_ENABLED', false),        // NEW
    'push' => env('TWO_FACTOR_PUSH_ENABLED', false),          // NEW
    'totp' => env('TWO_FACTOR_TOTP_ENABLED', true),
    'recovery_codes' => env('TWO_FACTOR_RECOVERY_CODES_ENABLED', true),
],
```

#### Migration Action Required
If you have customized your configuration file:

```bash
# Backup current configuration
cp config/two-factor.php config/two-factor.php.backup

# Merge your customizations with new configuration
php artisan vendor:publish --tag=two-factor-config --force

# Review and merge your customizations from backup
```

### 2. Method Signature Changes

#### Enhanced Device Trust Management

**Old Method (v1.0):**
```php
TwoFactor::trustDevice($user, $deviceFingerprint);
```

**New Method (v1.1):**
```php
// Old syntax still works (backward compatible)
TwoFactor::trustDevice($user, $deviceFingerprint);

// New enhanced syntax with additional options
TwoFactor::trustDevice($user, $deviceFingerprint, [
    'device_name' => 'MacBook Pro',
    'location' => ['country' => 'US', 'region' => 'CA'],
    'expires_at' => now()->addDays(30),
]);
```

#### Enhanced Code Generation

**Old Method (v1.0):**
```php
TwoFactor::generateCode($user, 'sms');
```

**New Method (v1.1):**
```php
// Old syntax still works
TwoFactor::generateCode($user, 'sms');

// New methods for additional providers
TwoFactor::generateCode($user, 'whatsapp');
TwoFactor::generateCode($user, 'voice');
TwoFactor::generateCode($user, 'push');
```

### 3. Environment Variable Changes

#### New Required Environment Variables

Add these to your `.env` file for new features:

```env
# WhatsApp Configuration (optional)
TWO_FACTOR_WHATSAPP_ENABLED=false
TWO_FACTOR_WHATSAPP_DRIVER=twilio
TWILIO_WHATSAPP_FROM=whatsapp:+14155238886

# Voice Call Configuration (optional)
TWO_FACTOR_VOICE_ENABLED=false
TWO_FACTOR_VOICE_LANGUAGE=en-US
TWO_FACTOR_VOICE_TYPE=woman

# Push Notification Configuration (optional)
TWO_FACTOR_PUSH_ENABLED=false
TWO_FACTOR_PUSH_DRIVER=fcm

# Additional SMS Providers (optional)
VONAGE_API_KEY=
VONAGE_API_SECRET=
AWS_SNS_SENDER_ID=

# Performance Optimizations
TWO_FACTOR_CACHE_ENABLED=true
TWO_FACTOR_CIRCUIT_BREAKER_ENABLED=true
TWO_FACTOR_BATCH_ENABLED=true
```

#### Changed Environment Variables

| Old Variable | New Variable | Notes |
|-------------|-------------|--------|
| `NEXMO_KEY` | `VONAGE_API_KEY` | Nexmo rebranded to Vonage |
| `NEXMO_SECRET` | `VONAGE_API_SECRET` | Backward compatibility maintained |
| No change | `TWO_FACTOR_SMS_FALLBACK_DRIVERS` | New fallback system |

## Configuration Changes

### 1. SMS Provider Fallback

**New Feature**: Configure automatic fallback between SMS providers.

```php
// config/two-factor.php
'sms' => [
    'driver' => env('TWO_FACTOR_SMS_DRIVER', 'twilio'),
    'fallback_drivers' => env('TWO_FACTOR_SMS_FALLBACK_DRIVERS', ['vonage', 'aws-sns']),

    // Fallback settings
    'fallback_delay' => 30, // Wait 30s before trying fallback
    'max_fallback_attempts' => 2,
],
```

### 2. Performance Configuration

**New File**: `config/performance.php` for performance optimization settings.

```php
// config/performance.php
return [
    'caching' => [
        'enabled' => env('TWO_FACTOR_CACHE_ENABLED', true),
        'ttl' => [
            'provider_config' => 300,
            'phone_validation' => 300,
            'template' => 3600,
        ],
    ],

    'circuit_breaker' => [
        'enabled' => env('TWO_FACTOR_CIRCUIT_BREAKER_ENABLED', true),
        'failure_threshold' => 5,
        'timeout_seconds' => 300,
    ],

    'batch_processing' => [
        'enabled' => env('TWO_FACTOR_BATCH_ENABLED', true),
        'default_size' => 10,
        'max_size' => 100,
    ],
];
```

### 3. Custom Delivery Providers

**New Section**: Configure custom delivery methods.

```php
// config/two-factor.php
'custom_delivery' => [
    'enabled' => env('TWO_FACTOR_CUSTOM_DELIVERY_ENABLED', false),

    'providers' => [
        'slack' => [
            'webhook_url' => env('SLACK_2FA_WEBHOOK_URL'),
            'channel' => env('SLACK_2FA_CHANNEL', '#security'),
            'username' => env('SLACK_2FA_USERNAME', '2FA Bot'),
        ],

        'discord' => [
            'webhook_url' => env('DISCORD_2FA_WEBHOOK_URL'),
            'username' => env('DISCORD_2FA_USERNAME', '2FA Bot'),
        ],

        'telegram' => [
            'bot_token' => env('TELEGRAM_BOT_TOKEN'),
            'chat_id' => env('TELEGRAM_CHAT_ID'),
        ],
    ],
],
```

## New Features Configuration

### 1. WhatsApp OTP Setup

#### Option A: Twilio WhatsApp (Recommended)

```bash
# Install Twilio SDK
composer require twilio/sdk
```

```env
# .env configuration
TWO_FACTOR_WHATSAPP_ENABLED=true
TWO_FACTOR_WHATSAPP_DRIVER=twilio
TWILIO_SID=your_account_sid
TWILIO_TOKEN=your_auth_token
TWILIO_WHATSAPP_FROM=whatsapp:+14155238886
```

#### Option B: WhatsApp Business API

```env
# .env configuration
TWO_FACTOR_WHATSAPP_ENABLED=true
TWO_FACTOR_WHATSAPP_DRIVER=whatsapp_business
WHATSAPP_BUSINESS_ACCESS_TOKEN=your_access_token
WHATSAPP_BUSINESS_PHONE_NUMBER_ID=your_phone_number_id
WHATSAPP_BUSINESS_API_VERSION=v18.0
```

#### Usage Example

```php
// Enable WhatsApp 2FA for user
TwoFactor::enable($user, 'whatsapp');

// Set user's WhatsApp number (E.164 format)
TwoFactor::setPhoneNumber($user, '+1234567890');

// Generate and send WhatsApp code
$sent = TwoFactor::generateCode($user, 'whatsapp');

// Verify WhatsApp code
$isValid = TwoFactor::verifyCode($user, $code, 'whatsapp');
```

### 2. Voice Call OTP Setup

```bash
# Requires Twilio SDK
composer require twilio/sdk
```

```env
# .env configuration
TWO_FACTOR_VOICE_ENABLED=true
TWILIO_SID=your_account_sid
TWILIO_TOKEN=your_auth_token
TWILIO_VOICE_FROM=+1234567890
TWO_FACTOR_VOICE_LANGUAGE=en-US
TWO_FACTOR_VOICE_TYPE=woman
TWO_FACTOR_VOICE_SPEED=1.0
TWO_FACTOR_VOICE_REPEAT_COUNT=2
```

#### Supported Languages

| Language | Code | Voice Options |
|----------|------|---------------|
| English (US) | `en-US` | woman, man, alice |
| Spanish (Spain) | `es-ES` | woman, man, alice |
| French (France) | `fr-FR` | woman, man, alice |
| German | `de-DE` | woman, man, alice |
| Italian | `it-IT` | woman, man, alice |
| Portuguese (Brazil) | `pt-BR` | woman, man, alice |
| Russian | `ru-RU` | woman, man, alice |
| Japanese | `ja-JP` | woman, man, alice |
| Korean | `ko-KR` | woman, man, alice |
| Chinese (Mandarin) | `zh-CN` | woman, man, alice |

#### Usage Example

```php
// Enable voice call 2FA
TwoFactor::enable($user, 'voice');

// Generate and make voice call
$called = TwoFactor::generateCode($user, 'voice');

// Verify voice code
$isValid = TwoFactor::verifyCode($user, $code, 'voice');
```

### 3. Push Notifications Setup

#### Option A: Firebase Cloud Messaging (FCM)

```bash
# Install FCM dependencies (optional)
composer require google/cloud-firestore
```

```env
# .env configuration
TWO_FACTOR_PUSH_ENABLED=true
TWO_FACTOR_PUSH_DRIVER=fcm
FCM_SERVER_KEY=your_server_key
FCM_SENDER_ID=your_sender_id
FCM_PROJECT_ID=your_project_id
FCM_CREDENTIALS_FILE=/path/to/service-account.json
```

#### Option B: Apple Push Notification Service (APNS)

```bash
# Install APNS dependencies (optional)
composer require pushok/pushok
```

```env
# .env configuration
TWO_FACTOR_PUSH_ENABLED=true
TWO_FACTOR_PUSH_DRIVER=apns
APNS_KEY_ID=your_key_id
APNS_TEAM_ID=your_team_id
APNS_APP_BUNDLE_ID=com.yourapp.bundle
APNS_PRIVATE_KEY_PATH=/path/to/AuthKey_XXXXX.p8
APNS_PRODUCTION=false
```

#### Usage Example

```php
// Register user's push device
TwoFactor::registerPushDevice($user, $fcmToken, 'android', [
    'device_name' => 'John\'s Phone',
    'device_model' => 'Samsung Galaxy S21',
    'app_version' => '2.1.0',
]);

// Enable push 2FA
TwoFactor::enable($user, 'push');

// Send push notification for approval
$sent = TwoFactor::generateCode($user, 'push');

// Check approval status (usually done via polling or webhook)
$isApproved = TwoFactor::isPushApproved($user, $challengeId);

// Approve push notification (from mobile app)
TwoFactor::approvePushChallenge($user, $challengeId, [
    'biometric_used' => true,
    'location' => ['lat' => 37.7749, 'lng' => -122.4194],
]);
```

### 4. Additional SMS Providers Setup

#### Vonage (formerly Nexmo)

```bash
# Install Vonage SDK
composer require vonage/client
```

```env
# .env configuration
VONAGE_API_KEY=your_api_key
VONAGE_API_SECRET=your_api_secret
VONAGE_FROM=YourApp
```

#### AWS SNS

```bash
# Install AWS SDK
composer require aws/aws-sdk-php
```

```env
# .env configuration
AWS_ACCESS_KEY_ID=your_access_key
AWS_SECRET_ACCESS_KEY=your_secret_key
AWS_DEFAULT_REGION=us-east-1
AWS_SNS_SENDER_ID=YourApp
```

#### Configure Fallback Chain

```php
// config/two-factor.php
'sms' => [
    'driver' => 'twilio',
    'fallback_drivers' => ['vonage', 'aws-sns'],
    'fallback_delay' => 30, // seconds
    'max_fallback_attempts' => 2,
],
```

### 5. Custom Delivery Providers

#### Slack Integration

```env
# .env configuration
TWO_FACTOR_CUSTOM_DELIVERY_ENABLED=true
SLACK_2FA_WEBHOOK_URL=https://hooks.slack.com/services/xxx/yyy/zzz
SLACK_2FA_CHANNEL=#security
SLACK_2FA_USERNAME=2FA Bot
```

```php
// Usage
TwoFactor::enableCustomDelivery($user, 'slack', [
    'channel' => '@john.doe', // Or specific user
]);

TwoFactor::generateCode($user, 'slack');
```

#### Discord Integration

```env
# .env configuration
DISCORD_2FA_WEBHOOK_URL=https://discord.com/api/webhooks/xxx/yyy
DISCORD_2FA_USERNAME=2FA Bot
```

```php
// Usage
TwoFactor::enableCustomDelivery($user, 'discord');
TwoFactor::generateCode($user, 'discord');
```

#### Telegram Bot Integration

```env
# .env configuration
TELEGRAM_BOT_TOKEN=your_bot_token
TELEGRAM_CHAT_ID=your_chat_id
```

```php
// Usage
TwoFactor::enableCustomDelivery($user, 'telegram');
TwoFactor::generateCode($user, 'telegram');
```

## Database Updates

### New Tables (Auto-created by Migration)

The v1.1 migration adds the following columns and indexes:

#### Two Factor Auth Table Updates
```sql
-- New columns added
ALTER TABLE two_factor_auth ADD COLUMN provider_metadata TEXT;
ALTER TABLE two_factor_auth ADD COLUMN device_info TEXT;
ALTER TABLE two_factor_auth ADD COLUMN location_data TEXT;
ALTER TABLE two_factor_auth ADD COLUMN challenge_id VARCHAR(255);
ALTER TABLE two_factor_auth ADD COLUMN approval_status VARCHAR(50);
ALTER TABLE two_factor_auth ADD COLUMN biometric_used BOOLEAN DEFAULT FALSE;

-- New indexes for performance
CREATE INDEX idx_two_factor_auth_challenge_id ON two_factor_auth(challenge_id);
CREATE INDEX idx_two_factor_auth_approval_status ON two_factor_auth(approval_status);
CREATE INDEX idx_two_factor_auth_created_at ON two_factor_auth(created_at);
```

#### Push Device Registration Table
```sql
CREATE TABLE two_factor_push_devices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    user_type VARCHAR(255) NOT NULL DEFAULT 'App\\Models\\User',
    device_token VARCHAR(500) NOT NULL,
    device_type VARCHAR(50) NOT NULL, -- 'android', 'ios', 'web'
    device_name VARCHAR(255),
    device_model VARCHAR(255),
    app_version VARCHAR(100),
    is_active BOOLEAN DEFAULT TRUE,
    last_used_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,

    INDEX idx_push_devices_user (user_id, user_type),
    INDEX idx_push_devices_token (device_token),
    INDEX idx_push_devices_active (is_active),
    UNIQUE KEY unique_user_device (user_id, user_type, device_token)
);
```

#### Performance Metrics Table
```sql
CREATE TABLE two_factor_metrics (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider VARCHAR(100) NOT NULL,
    method VARCHAR(50) NOT NULL,
    response_time_ms INT UNSIGNED,
    success BOOLEAN NOT NULL,
    error_message TEXT,
    created_at TIMESTAMP NULL,

    INDEX idx_metrics_provider (provider),
    INDEX idx_metrics_method (method),
    INDEX idx_metrics_created_at (created_at)
);
```

### Migration Verification

```bash
# Verify migrations ran successfully
php artisan migrate:status

# Check new tables exist
php artisan tinker
> Schema::hasTable('two_factor_push_devices');
> Schema::hasTable('two_factor_metrics');

# Verify new columns
> Schema::hasColumns('two_factor_auth', [
    'provider_metadata', 'device_info', 'challenge_id'
  ]);
```

## Testing Your Upgrade

### 1. Verify Core Functionality

```php
// Test existing 2FA methods still work
php artisan tinker

$user = App\Models\User::first();

// Test Email OTP
\TwoFactor::enable($user, 'email');
\TwoFactor::generateCode($user, 'email');
// Check email received

// Test SMS OTP (if configured)
\TwoFactor::enable($user, 'sms');
\TwoFactor::generateCode($user, 'sms');
// Check SMS received

// Test TOTP
\TwoFactor::enable($user, 'totp');
$qrUrl = \TwoFactor::getTotpQrCodeUrl($user);
echo $qrUrl; // Should display QR code URL
```

### 2. Test New Features

```php
// Test WhatsApp (if configured)
\TwoFactor::enable($user, 'whatsapp');
\TwoFactor::generateCode($user, 'whatsapp');

// Test Voice (if configured)
\TwoFactor::enable($user, 'voice');
\TwoFactor::generateCode($user, 'voice');

// Test Push Notifications (if configured)
\TwoFactor::registerPushDevice($user, 'test_token', 'android');
\TwoFactor::enable($user, 'push');
\TwoFactor::generateCode($user, 'push');
```

### 3. Performance Testing

```bash
# Test caching
php artisan two-factor:test-cache

# Test circuit breaker
php artisan two-factor:test-circuit-breaker

# Test batch processing
php artisan two-factor:test-batch-processing
```

### 4. Integration Testing

```bash
# Run package tests
./vendor/bin/pest tests/Feature/WhatsAppOtpTest.php
./vendor/bin/pest tests/Feature/VoiceOtpTest.php
./vendor/bin/pest tests/Feature/PushNotificationTest.php

# Run all tests
composer test
```

## Rollback Plan

If you encounter issues and need to rollback:

### 1. Package Rollback

```bash
# Rollback to v1.0
composer require webmonks/laravel-2fa:^1.0

# Restore old configuration
cp config/two-factor.php.backup config/two-factor.php

# Clear caches
php artisan config:cache
php artisan cache:clear
```

### 2. Database Rollback

```bash
# Rollback migrations (if needed)
php artisan migrate:rollback

# Or rollback specific migration
php artisan migrate:rollback --step=1
```

### 3. Environment Rollback

Remove v1.1 specific environment variables from `.env`:

```env
# Remove these variables
TWO_FACTOR_WHATSAPP_ENABLED=
TWO_FACTOR_VOICE_ENABLED=
TWO_FACTOR_PUSH_ENABLED=
FCM_SERVER_KEY=
VONAGE_API_KEY=
# ... etc
```

## Common Issues

### 1. Configuration Cache Issues

**Symptoms**: New features not available, old configuration still active

**Solution**:
```bash
php artisan config:clear
php artisan config:cache
php artisan cache:clear
```

### 2. Migration Failures

**Symptoms**: Migration fails with foreign key constraints

**Solution**:
```bash
# Check foreign key constraints
php artisan db:show

# If using MySQL and foreign keys are issues
SET FOREIGN_KEY_CHECKS=0;
# Run migration
# SET FOREIGN_KEY_CHECKS=1;
```

### 3. WhatsApp Sandbox Issues

**Symptoms**: WhatsApp messages not sending

**Solutions**:
- Ensure WhatsApp Sandbox is configured in Twilio Console
- Verify phone number is added to sandbox
- Check WhatsApp Business API approval status

### 4. Push Notification Issues

**Symptoms**: Push notifications not sending

**Solutions**:
- Verify FCM/APNS credentials
- Check device token validity
- Ensure app has notification permissions
- Verify network connectivity

### 5. Provider Fallback Not Working

**Symptoms**: Fallback providers not being used

**Solutions**:
```php
// Enable fallback debugging
'sms' => [
    'debug_fallback' => true,
    'fallback_drivers' => ['vonage', 'aws-sns'],
],
```

### 6. Performance Issues

**Symptoms**: Slower response times after upgrade

**Solutions**:
```bash
# Enable performance optimizations
php artisan two-factor:optimize

# Check performance configuration
php artisan config:show performance

# Monitor performance metrics
php artisan two-factor:metrics
```

### 7. Custom Provider Issues

**Symptoms**: Custom delivery providers not working

**Solutions**:
- Verify webhook URLs are accessible
- Check API credentials
- Test provider connections manually
- Enable debug logging

## Getting Help

If you encounter issues during upgrade:

1. **Check Logs**: `tail -f storage/logs/laravel.log`
2. **Enable Debug Mode**: Set `APP_DEBUG=true` temporarily
3. **Consult Documentation**: Review [API.md](API.md) and [CONFIGURATION.md](CONFIGURATION.md)
4. **GitHub Issues**: Create an issue with complete error details
5. **Community Support**: Laravel community forums and Discord

## Post-Upgrade Checklist

- [ ] All existing 2FA methods working
- [ ] New features configured (if desired)
- [ ] Performance optimizations enabled
- [ ] Tests passing
- [ ] Logs show no errors
- [ ] Documentation updated
- [ ] Team notified of new features

## Conclusion

The v1.1 upgrade significantly enhances Laravel 2FA with powerful new communication channels and performance improvements while maintaining full backward compatibility. Most users can upgrade seamlessly with the automatic upgrade process, while the enhanced features provide exciting new possibilities for authentication workflows.

For additional help, consult the comprehensive documentation files:
- [API.md](API.md) - Complete API reference
- [CONFIGURATION.md](CONFIGURATION.md) - Detailed configuration guide
- [PERFORMANCE.md](PERFORMANCE.md) - Performance optimization guide
- [SECURITY.md](SECURITY.md) - Security best practices