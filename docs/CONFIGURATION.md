# Configuration Guide

Complete configuration reference for Laravel 2FA v1.1 with detailed explanations and examples.

## Table of Contents
- [Overview](#overview)
- [Configuration Files](#configuration-files)
- [Environment Variables](#environment-variables)
- [Core Configuration](#core-configuration)
- [Provider Configuration](#provider-configuration)
- [Performance Configuration](#performance-configuration)
- [Security Configuration](#security-configuration)
- [Advanced Configuration](#advanced-configuration)
- [Testing Configuration](#testing-configuration)
- [Troubleshooting](#troubleshooting)

## Overview

Laravel 2FA uses a comprehensive configuration system that allows you to:

- **Start Simple**: Zero configuration needed for email OTP
- **Scale Up**: Add SMS, WhatsApp, Voice, and Push notifications as needed
- **Customize Everything**: Override any behavior while maintaining sensible defaults
- **Optimize Performance**: Fine-tune caching, batching, and circuit breakers
- **Enhance Security**: Configure rate limiting, audit logging, and device trust

## Configuration Files

### Primary Configuration

**File**: `config/two-factor.php`

This is the main configuration file containing all 2FA settings.

```bash
# Publish the configuration file
php artisan vendor:publish --tag=two-factor-config

# Update existing configuration (overwrites changes)
php artisan vendor:publish --tag=two-factor-config --force
```

### Performance Configuration

**File**: `config/performance.php` *(New in v1.1)*

Contains performance optimization settings including caching, circuit breakers, and batch processing.

```bash
# Publish performance configuration
php artisan vendor:publish --tag=two-factor-performance-config
```

### View Files

**Optional**: Customize email templates and UI components

```bash
# Publish view files for customization
php artisan vendor:publish --tag=two-factor-views
```

## Environment Variables

### Core Settings

```env
# Basic 2FA Configuration
TWO_FACTOR_ENABLED=true
TWO_FACTOR_DEFAULT_METHOD=email

# Enable/disable methods
TWO_FACTOR_EMAIL_ENABLED=true
TWO_FACTOR_SMS_ENABLED=false
TWO_FACTOR_WHATSAPP_ENABLED=false
TWO_FACTOR_VOICE_ENABLED=false
TWO_FACTOR_PUSH_ENABLED=false
TWO_FACTOR_TOTP_ENABLED=true
TWO_FACTOR_RECOVERY_CODES_ENABLED=true

# Guard Configuration
TWO_FACTOR_WEB_ENABLED=true
TWO_FACTOR_ADMIN_ENABLED=false
TWO_FACTOR_API_ENABLED=false
```

### Email OTP Configuration

```env
# Email OTP Settings
TWO_FACTOR_EMAIL_OTP_LENGTH=6
TWO_FACTOR_EMAIL_EXPIRE_MINUTES=10
TWO_FACTOR_EMAIL_THROTTLE_MINUTES=1
TWO_FACTOR_EMAIL_MAX_ATTEMPTS=5
TWO_FACTOR_EMAIL_QUEUE=default
```

### SMS Configuration

```env
# SMS Provider Settings
TWO_FACTOR_SMS_ENABLED=false
TWO_FACTOR_SMS_DRIVER=twilio
TWO_FACTOR_SMS_OTP_LENGTH=6
TWO_FACTOR_SMS_EXPIRE_MINUTES=10
TWO_FACTOR_SMS_THROTTLE_MINUTES=1
TWO_FACTOR_SMS_MAX_ATTEMPTS=5
TWO_FACTOR_SMS_QUEUE=true
TWO_FACTOR_SMS_QUEUE_NAME=sms

# SMS Provider Fallback
TWO_FACTOR_SMS_FALLBACK_DRIVERS=vonage,aws-sns

# Twilio Configuration
TWILIO_SID=your_account_sid
TWILIO_TOKEN=your_auth_token
TWILIO_FROM=+15551234567
TWILIO_REGION=us1
TWILIO_DEBUG=false

# Vonage Configuration
VONAGE_API_KEY=your_api_key
VONAGE_API_SECRET=your_api_secret
VONAGE_FROM=YourApp

# AWS SNS Configuration
AWS_ACCESS_KEY_ID=your_access_key
AWS_SECRET_ACCESS_KEY=your_secret_key
AWS_DEFAULT_REGION=us-east-1
AWS_SNS_SENDER_ID=YourApp
```

### WhatsApp Configuration

```env
# WhatsApp OTP Settings
TWO_FACTOR_WHATSAPP_ENABLED=false
TWO_FACTOR_WHATSAPP_DRIVER=twilio
TWO_FACTOR_WHATSAPP_OTP_LENGTH=6
TWO_FACTOR_WHATSAPP_EXPIRE_MINUTES=10
TWO_FACTOR_WHATSAPP_THROTTLE_MINUTES=1
TWO_FACTOR_WHATSAPP_MAX_ATTEMPTS=5

# Twilio WhatsApp
TWILIO_WHATSAPP_FROM=whatsapp:+14155238886
TWILIO_WHATSAPP_DEBUG=false

# WhatsApp Business API
WHATSAPP_BUSINESS_ACCESS_TOKEN=your_access_token
WHATSAPP_BUSINESS_PHONE_NUMBER_ID=your_phone_number_id
WHATSAPP_BUSINESS_API_VERSION=v18.0
WHATSAPP_BUSINESS_DEBUG=false
```

### Voice Call Configuration

```env
# Voice Call OTP Settings
TWO_FACTOR_VOICE_ENABLED=false
TWO_FACTOR_VOICE_OTP_LENGTH=6
TWO_FACTOR_VOICE_EXPIRE_MINUTES=10
TWO_FACTOR_VOICE_THROTTLE_MINUTES=2
TWO_FACTOR_VOICE_MAX_ATTEMPTS=3

# Twilio Voice Settings
TWILIO_VOICE_FROM=+15551234567
TWILIO_VOICE_DEBUG=false

# Voice Customization
TWO_FACTOR_VOICE_LANGUAGE=en-US
TWO_FACTOR_VOICE_TYPE=woman
TWO_FACTOR_VOICE_SPEED=1.0
TWO_FACTOR_VOICE_REPEAT_COUNT=2
```

### Push Notification Configuration

```env
# Push Notification Settings
TWO_FACTOR_PUSH_ENABLED=false
TWO_FACTOR_PUSH_DRIVER=fcm
TWO_FACTOR_PUSH_EXPIRE_MINUTES=5
TWO_FACTOR_PUSH_THROTTLE_MINUTES=1
TWO_FACTOR_PUSH_MAX_ATTEMPTS=5

# Firebase Cloud Messaging (FCM)
FCM_SERVER_KEY=your_server_key
FCM_SENDER_ID=your_sender_id
FCM_PROJECT_ID=your_project_id
FCM_CREDENTIALS_FILE=/path/to/service-account.json
FCM_DEBUG=false

# Apple Push Notification Service (APNS)
APNS_KEY_ID=your_key_id
APNS_TEAM_ID=your_team_id
APNS_APP_BUNDLE_ID=com.yourapp.bundle
APNS_PRIVATE_KEY_PATH=/path/to/AuthKey_XXXXX.p8
APNS_PRODUCTION=false
APNS_DEBUG=false

# Push Notification Customization
TWO_FACTOR_PUSH_TITLE={app_name} Authentication
TWO_FACTOR_PUSH_BODY=Tap to approve sign-in attempt
TWO_FACTOR_PUSH_REQUIRE_BIOMETRIC=false
TWO_FACTOR_PUSH_INCLUDE_LOCATION=true
TWO_FACTOR_PUSH_INCLUDE_DEVICE_INFO=true
```

### Custom Delivery Configuration

```env
# Custom Delivery Providers
TWO_FACTOR_CUSTOM_DELIVERY_ENABLED=false

# Slack Integration
SLACK_2FA_WEBHOOK_URL=https://hooks.slack.com/services/xxx/yyy/zzz
SLACK_2FA_CHANNEL=#security
SLACK_2FA_USERNAME=2FA Bot

# Discord Integration
DISCORD_2FA_WEBHOOK_URL=https://discord.com/api/webhooks/xxx/yyy
DISCORD_2FA_USERNAME=2FA Bot

# Telegram Bot Integration
TELEGRAM_BOT_TOKEN=your_bot_token
TELEGRAM_CHAT_ID=your_chat_id

# SendGrid Email Integration
SENDGRID_API_KEY=your_api_key
SENDGRID_FROM_EMAIL=noreply@yourapp.com
SENDGRID_FROM_NAME=Your App
SENDGRID_2FA_TEMPLATE_ID=your_template_id
```

### Performance Configuration

```env
# Caching Settings
TWO_FACTOR_CACHE_ENABLED=true
TWO_FACTOR_CACHE_STORE=redis
TWO_FACTOR_CACHE_PREFIX=laravel_2fa
TWO_FACTOR_CACHE_CONFIG_TTL=300
TWO_FACTOR_CACHE_PHONE_TTL=300
TWO_FACTOR_CACHE_TEMPLATE_TTL=3600
TWO_FACTOR_CACHE_HEALTH_TTL=60

# Circuit Breaker Settings
TWO_FACTOR_CIRCUIT_BREAKER_ENABLED=true
TWO_FACTOR_CIRCUIT_BREAKER_THRESHOLD=5
TWO_FACTOR_CIRCUIT_BREAKER_TIMEOUT=300

# Batch Processing
TWO_FACTOR_BATCH_ENABLED=true
TWO_FACTOR_BATCH_SIZE=10
TWO_FACTOR_BATCH_MAX_SIZE=100
TWO_FACTOR_BATCH_RATE_LIMIT=100

# Connection Pooling
TWO_FACTOR_CONNECTION_POOLING_ENABLED=true
TWO_FACTOR_MAX_CONNECTIONS=10
TWO_FACTOR_CONNECTION_TIMEOUT=10
TWO_FACTOR_REQUEST_TIMEOUT=30

# Async Processing
TWO_FACTOR_ASYNC_ENABLED=true
TWO_FACTOR_LOGGING_QUEUE=logging
TWO_FACTOR_NOTIFICATION_QUEUE=notifications
```

### Security Configuration

```env
# Rate Limiting
TWO_FACTOR_RATE_LIMITING_ENABLED=true
TWO_FACTOR_RATE_LIMIT_MAX_ATTEMPTS=5
TWO_FACTOR_RATE_LIMIT_DECAY_MINUTES=15

# Device Trust
TWO_FACTOR_REMEMBER_DEVICE_DAYS=30

# Session Security
TWO_FACTOR_SESSION_TIMEOUT_MINUTES=60

# Encryption
TWO_FACTOR_ENCRYPTION_ENABLED=true

# Logging
TWO_FACTOR_LOGGING_ENABLED=true
TWO_FACTOR_LOG_CHANNEL=stack
```

## Core Configuration

### Enabled Methods

Control which 2FA methods are available in your application:

```php
// config/two-factor.php
'enabled_methods' => [
    'email' => env('TWO_FACTOR_EMAIL_ENABLED', true),
    'sms' => env('TWO_FACTOR_SMS_ENABLED', false),
    'whatsapp' => env('TWO_FACTOR_WHATSAPP_ENABLED', false),
    'voice' => env('TWO_FACTOR_VOICE_ENABLED', false),
    'push' => env('TWO_FACTOR_PUSH_ENABLED', false),
    'totp' => env('TWO_FACTOR_TOTP_ENABLED', true),
    'recovery_codes' => env('TWO_FACTOR_RECOVERY_CODES_ENABLED', true),
],
```

### Authentication Guards

Configure 2FA for different authentication guards:

```php
// config/two-factor.php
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
        'stateless' => true, // No sessions for API
    ],
],
```

**Usage with Guards:**

```php
// Enable 2FA for different guards
TwoFactor::enable($user, 'email', 'web');
TwoFactor::enable($admin, 'totp', 'admin');
TwoFactor::enable($apiUser, 'email', 'api');

// Middleware usage
Route::middleware(['auth:admin', '2fa:admin'])->group(function () {
    Route::get('/admin/dashboard', [AdminController::class, 'dashboard']);
});
```

## Provider Configuration

### Email OTP Configuration

Email OTP works immediately with Laravel's mail configuration:

```php
// config/two-factor.php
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

**Custom Email Mailable:**

```php
<?php

namespace App\Mail;

use WebMonks\Laravel2FA\Mail\TwoFactorCodeMail;

class CustomTwoFactorMail extends TwoFactorCodeMail
{
    public function build()
    {
        return $this->subject('Your Security Code')
                    ->view('emails.two-factor-custom')
                    ->with([
                        'code' => $this->code,
                        'expiresAt' => $this->expiresAt,
                        'appName' => config('app.name'),
                    ]);
    }
}
```

```php
// Update configuration to use custom mailable
'email' => [
    'mailable' => \App\Mail\CustomTwoFactorMail::class,
],
```

### SMS Configuration

Configure SMS providers with fallback support:

```php
// config/two-factor.php
'sms' => [
    'enabled' => env('TWO_FACTOR_SMS_ENABLED', false),
    'length' => env('TWO_FACTOR_SMS_OTP_LENGTH', 6),
    'expire_minutes' => env('TWO_FACTOR_SMS_EXPIRE_MINUTES', 10),
    'driver' => env('TWO_FACTOR_SMS_DRIVER', 'twilio'),
    'fallback_drivers' => env('TWO_FACTOR_SMS_FALLBACK_DRIVERS', []),

    'message_template' => env('TWO_FACTOR_SMS_MESSAGE_TEMPLATE',
        'Your {app_name} verification code is: {code}. This code expires in {expiry_minutes} minutes.'
    ),

    'drivers' => [
        'twilio' => [
            'sid' => env('TWILIO_SID'),
            'token' => env('TWILIO_TOKEN'),
            'from' => env('TWILIO_FROM'),
            'region' => env('TWILIO_REGION', 'us1'),
            'debug' => env('TWILIO_DEBUG', false),
        ],

        'vonage' => [
            'api_key' => env('VONAGE_API_KEY'),
            'api_secret' => env('VONAGE_API_SECRET'),
            'from' => env('VONAGE_FROM'),
        ],

        'aws-sns' => [
            'access_key_id' => env('AWS_ACCESS_KEY_ID'),
            'secret_access_key' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            'sender_id' => env('AWS_SNS_SENDER_ID'),
        ],
    ],

    // Rate limiting per provider
    'rate_limiting' => [
        'per_phone_number' => [
            'max_attempts' => 10,
            'decay_minutes' => 60,
        ],
        'global' => [
            'max_attempts' => 1000,
            'decay_minutes' => 60,
        ],
    ],
],
```

**Fallback Configuration:**

```env
# Configure fallback chain
TWO_FACTOR_SMS_FALLBACK_DRIVERS=vonage,aws-sns

# Or in configuration array format
TWO_FACTOR_SMS_FALLBACK_DRIVERS='["vonage", "aws-sns"]'
```

### WhatsApp Configuration

Configure WhatsApp OTP with multiple providers:

```php
// config/two-factor.php
'whatsapp' => [
    'enabled' => env('TWO_FACTOR_WHATSAPP_ENABLED', false),
    'driver' => env('TWO_FACTOR_WHATSAPP_DRIVER', 'twilio'),

    'message_template' => env('TWO_FACTOR_WHATSAPP_MESSAGE_TEMPLATE',
        'Your *{app_name}* verification code is: *{code}*\n\nThis code expires in {expiry_minutes} minutes. 🔐'
    ),

    'drivers' => [
        'twilio' => [
            'sid' => env('TWILIO_SID'),
            'token' => env('TWILIO_TOKEN'),
            'from' => env('TWILIO_WHATSAPP_FROM', 'whatsapp:+14155238886'),
        ],

        'whatsapp_business' => [
            'access_token' => env('WHATSAPP_BUSINESS_ACCESS_TOKEN'),
            'phone_number_id' => env('WHATSAPP_BUSINESS_PHONE_NUMBER_ID'),
            'version' => env('WHATSAPP_BUSINESS_API_VERSION', 'v18.0'),
        ],
    ],
],
```

**WhatsApp Message Templates:**

```php
// Rich formatting examples
'message_templates' => [
    'default' => 'Your *{app_name}* verification code: *{code}*\n\n⏰ Expires in {expiry_minutes} minutes',
    'formal' => 'Hello,\n\nYour {app_name} security code is: {code}\n\nThis code will expire in {expiry_minutes} minutes.\n\nIf you did not request this code, please ignore this message.',
    'emoji' => '🔐 *Security Code*\n\nYour {app_name} code: *{code}*\n\n⏰ Expires: {expiry_minutes}min\n🚫 Don\'t share this code',
],
```

### Voice Call Configuration

Configure voice calls with multi-language support:

```php
// config/two-factor.php
'voice' => [
    'enabled' => env('TWO_FACTOR_VOICE_ENABLED', false),
    'driver' => env('TWO_FACTOR_VOICE_DRIVER', 'twilio'),

    'message_template' => env('TWO_FACTOR_VOICE_MESSAGE_TEMPLATE',
        'Hello, your {app_name} verification code is: {code}. I repeat, your verification code is: {code}.'
    ),

    'voice_settings' => [
        'language' => env('TWO_FACTOR_VOICE_LANGUAGE', 'en-US'),
        'voice' => env('TWO_FACTOR_VOICE_TYPE', 'woman'), // woman, man, alice
        'speed' => env('TWO_FACTOR_VOICE_SPEED', 1.0), // 0.5 to 2.0
        'repeat_count' => env('TWO_FACTOR_VOICE_REPEAT_COUNT', 2),
    ],

    'drivers' => [
        'twilio' => [
            'sid' => env('TWILIO_SID'),
            'token' => env('TWILIO_TOKEN'),
            'from' => env('TWILIO_VOICE_FROM'),
        ],
    ],
],
```

**Supported Languages:**

```php
'supported_languages' => [
    'en-US' => 'English (United States)',
    'es-ES' => 'Spanish (Spain)',
    'fr-FR' => 'French (France)',
    'de-DE' => 'German (Germany)',
    'it-IT' => 'Italian (Italy)',
    'pt-BR' => 'Portuguese (Brazil)',
    'ru-RU' => 'Russian',
    'ja-JP' => 'Japanese',
    'ko-KR' => 'Korean',
    'zh-CN' => 'Chinese (Mandarin)',
],

'voice_types' => [
    'woman' => 'Female voice',
    'man' => 'Male voice',
    'alice' => 'Alice (supports more languages)',
],
```

### Push Notification Configuration

Configure push notifications for mobile apps:

```php
// config/two-factor.php
'push' => [
    'enabled' => env('TWO_FACTOR_PUSH_ENABLED', false),
    'driver' => env('TWO_FACTOR_PUSH_DRIVER', 'fcm'),
    'expire_minutes' => env('TWO_FACTOR_PUSH_EXPIRE_MINUTES', 5),

    'notification_title' => env('TWO_FACTOR_PUSH_TITLE', '{app_name} Authentication'),
    'notification_body' => env('TWO_FACTOR_PUSH_BODY', 'Tap to approve sign-in attempt'),

    'drivers' => [
        'fcm' => [
            'server_key' => env('FCM_SERVER_KEY'),
            'sender_id' => env('FCM_SENDER_ID'),
            'project_id' => env('FCM_PROJECT_ID'),
            'credentials_file' => env('FCM_CREDENTIALS_FILE'),
        ],

        'apns' => [
            'key_id' => env('APNS_KEY_ID'),
            'team_id' => env('APNS_TEAM_ID'),
            'app_bundle_id' => env('APNS_APP_BUNDLE_ID'),
            'private_key_path' => env('APNS_PRIVATE_KEY_PATH'),
            'production' => env('APNS_PRODUCTION', false),
        ],
    ],

    'approval_settings' => [
        'require_biometric' => env('TWO_FACTOR_PUSH_REQUIRE_BIOMETRIC', false),
        'include_location' => env('TWO_FACTOR_PUSH_INCLUDE_LOCATION', true),
        'include_device_info' => env('TWO_FACTOR_PUSH_INCLUDE_DEVICE_INFO', true),
    ],
],
```

**Push Notification Payloads:**

```php
// FCM payload customization
'fcm_payload' => [
    'notification' => [
        'title' => '{app_name} Authentication',
        'body' => 'Tap to approve your sign-in attempt',
        'icon' => 'security_icon',
        'color' => '#007bff',
        'sound' => 'default',
    ],
    'data' => [
        'type' => 'two_factor_auth',
        'challenge_id' => '{challenge_id}',
        'expires_at' => '{expires_at}',
        'location' => '{location}',
        'device_info' => '{device_info}',
    ],
    'android' => [
        'priority' => 'high',
        'ttl' => '300s', // 5 minutes
    ],
],

// APNS payload customization
'apns_payload' => [
    'aps' => [
        'alert' => [
            'title' => '{app_name} Authentication',
            'body' => 'Tap to approve your sign-in attempt',
        ],
        'sound' => 'default',
        'badge' => 1,
        'category' => 'TWO_FACTOR_AUTH',
    ],
    'challenge_id' => '{challenge_id}',
    'expires_at' => '{expires_at}',
],
```

### TOTP Configuration

Configure TOTP/Google Authenticator support:

```php
// config/two-factor.php
'totp' => [
    'enabled' => env('TWO_FACTOR_TOTP_ENABLED', true),
    'issuer' => env('TWO_FACTOR_TOTP_ISSUER', env('APP_NAME', 'Laravel')),
    'algorithm' => env('TWO_FACTOR_TOTP_ALGORITHM', 'sha1'), // sha1, sha256, sha512
    'digits' => env('TWO_FACTOR_TOTP_DIGITS', 6), // 6 or 8
    'period' => env('TWO_FACTOR_TOTP_PERIOD', 30), // seconds
    'window' => env('TWO_FACTOR_TOTP_WINDOW', 1), // time tolerance

    'qr_code' => [
        'size' => env('TWO_FACTOR_QR_CODE_SIZE', 200),
        'margin' => env('TWO_FACTOR_QR_CODE_MARGIN', 0),
        'format' => 'svg', // svg, png
    ],

    // Cache TOTP secrets for performance
    'cache_enabled' => env('TWO_FACTOR_TOTP_CACHE_ENABLED', true),
    'cache_ttl' => env('TWO_FACTOR_TOTP_CACHE_TTL', 3600), // 1 hour
],
```

### Recovery Codes Configuration

Configure recovery codes as backup authentication:

```php
// config/two-factor.php
'recovery_codes' => [
    'enabled' => env('TWO_FACTOR_RECOVERY_CODES_ENABLED', true),
    'count' => env('TWO_FACTOR_RECOVERY_CODES_COUNT', 8),
    'length' => env('TWO_FACTOR_RECOVERY_CODES_LENGTH', 10),
    'regenerate_threshold' => env('TWO_FACTOR_RECOVERY_CODES_REGENERATE_THRESHOLD', 3),

    // Character sets for code generation
    'character_set' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789',
    'exclude_ambiguous' => true, // Exclude O, 0, I, 1, etc.

    // Auto-regeneration settings
    'auto_regenerate' => env('TWO_FACTOR_RECOVERY_AUTO_REGENERATE', true),
    'notification_on_regenerate' => env('TWO_FACTOR_RECOVERY_NOTIFY_REGENERATE', true),
],
```

### Custom Delivery Providers

Configure custom delivery methods:

```php
// config/two-factor.php
'custom_delivery' => [
    'enabled' => env('TWO_FACTOR_CUSTOM_DELIVERY_ENABLED', false),

    'providers' => [
        'slack' => [
            'webhook_url' => env('SLACK_2FA_WEBHOOK_URL'),
            'channel' => env('SLACK_2FA_CHANNEL', '#security'),
            'username' => env('SLACK_2FA_USERNAME', '2FA Bot'),
            'icon_emoji' => env('SLACK_2FA_ICON', ':lock:'),
        ],

        'discord' => [
            'webhook_url' => env('DISCORD_2FA_WEBHOOK_URL'),
            'username' => env('DISCORD_2FA_USERNAME', '2FA Bot'),
            'avatar_url' => env('DISCORD_2FA_AVATAR_URL'),
        ],

        'telegram' => [
            'bot_token' => env('TELEGRAM_BOT_TOKEN'),
            'chat_id' => env('TELEGRAM_CHAT_ID'),
            'parse_mode' => 'Markdown', // Markdown, HTML
        ],

        'sendgrid' => [
            'api_key' => env('SENDGRID_API_KEY'),
            'from_email' => env('SENDGRID_FROM_EMAIL'),
            'from_name' => env('SENDGRID_FROM_NAME'),
            'template_id' => env('SENDGRID_2FA_TEMPLATE_ID'),
        ],
    ],

    // Advanced fallback chains
    'fallback_chain' => [
        'enabled' => env('TWO_FACTOR_FALLBACK_CHAIN_ENABLED', false),
        'primary_to_fallback_delay' => env('TWO_FACTOR_FALLBACK_DELAY', 30),
        'chains' => [
            'sms_fallback' => ['sms', 'whatsapp', 'voice', 'email'],
            'email_fallback' => ['email', 'push'],
            'push_fallback' => ['push', 'sms', 'email'],
            'enterprise_fallback' => ['push', 'whatsapp', 'voice', 'slack', 'email'],
        ],
    ],
],
```

## Performance Configuration

### Caching Configuration

```php
// config/performance.php
'caching' => [
    'enabled' => env('TWO_FACTOR_CACHE_ENABLED', true),
    'store' => env('TWO_FACTOR_CACHE_STORE', null), // null = default store
    'prefix' => env('TWO_FACTOR_CACHE_PREFIX', 'laravel_2fa'),

    'ttl' => [
        'provider_config' => env('TWO_FACTOR_CACHE_CONFIG_TTL', 300), // 5 minutes
        'phone_validation' => env('TWO_FACTOR_CACHE_PHONE_TTL', 300),
        'template' => env('TWO_FACTOR_CACHE_TEMPLATE_TTL', 3600), // 1 hour
        'health_check' => env('TWO_FACTOR_CACHE_HEALTH_TTL', 60), // 1 minute
    ],

    'cache_templates' => env('TWO_FACTOR_CACHE_TEMPLATES', true),
],
```

**Recommended Cache Stores:**

```php
// For high-performance applications
'cache_stores' => [
    'redis' => 'Best for production with Redis cluster',
    'memcached' => 'Good for single-server setups',
    'database' => 'Fallback option',
    'file' => 'Development only',
],
```

### Circuit Breaker Configuration

Prevent cascading failures with circuit breaker pattern:

```php
// config/performance.php
'circuit_breaker' => [
    'enabled' => env('TWO_FACTOR_CIRCUIT_BREAKER_ENABLED', true),
    'failure_threshold' => env('TWO_FACTOR_CIRCUIT_BREAKER_THRESHOLD', 5),
    'timeout_seconds' => env('TWO_FACTOR_CIRCUIT_BREAKER_TIMEOUT', 300), // 5 minutes
    'half_open_max_calls' => env('TWO_FACTOR_CIRCUIT_BREAKER_HALF_OPEN', 3),

    // Per-provider circuit breaker settings
    'providers' => [
        'twilio_sms' => [
            'failure_threshold' => 3,
            'timeout_seconds' => 180,
        ],
        'whatsapp' => [
            'failure_threshold' => 5,
            'timeout_seconds' => 300,
        ],
        'fcm' => [
            'failure_threshold' => 10,
            'timeout_seconds' => 120,
        ],
    ],
],
```

### Batch Processing Configuration

Optimize bulk operations with batch processing:

```php
// config/performance.php
'batch_processing' => [
    'enabled' => env('TWO_FACTOR_BATCH_ENABLED', true),
    'default_size' => env('TWO_FACTOR_BATCH_SIZE', 10),
    'max_size' => env('TWO_FACTOR_BATCH_MAX_SIZE', 100),
    'rate_limit_ms' => env('TWO_FACTOR_BATCH_RATE_LIMIT', 100),
    'timeout_seconds' => env('TWO_FACTOR_BATCH_TIMEOUT', 300),

    'queue' => [
        'connection' => env('TWO_FACTOR_BATCH_QUEUE_CONNECTION', null),
        'name' => env('TWO_FACTOR_BATCH_QUEUE_NAME', 'sms'),
        'retry_after' => env('TWO_FACTOR_BATCH_RETRY_AFTER', 90),
        'max_tries' => env('TWO_FACTOR_BATCH_MAX_TRIES', 3),
    ],
],
```

### Connection Pooling Configuration

```php
// config/performance.php
'connection_pooling' => [
    'enabled' => env('TWO_FACTOR_CONNECTION_POOLING_ENABLED', true),
    'max_connections' => env('TWO_FACTOR_MAX_CONNECTIONS', 10),
    'max_idle_time' => env('TWO_FACTOR_MAX_IDLE_TIME', 30), // seconds
    'connection_timeout' => env('TWO_FACTOR_CONNECTION_TIMEOUT', 10),
    'request_timeout' => env('TWO_FACTOR_REQUEST_TIMEOUT', 30),
],
```

## Security Configuration

### Rate Limiting Configuration

```php
// config/two-factor.php
'rate_limiting' => [
    'enabled' => env('TWO_FACTOR_RATE_LIMITING_ENABLED', true),
    'max_attempts' => env('TWO_FACTOR_RATE_LIMIT_MAX_ATTEMPTS', 5),
    'decay_minutes' => env('TWO_FACTOR_RATE_LIMIT_DECAY_MINUTES', 15),
    'key_prefix' => env('TWO_FACTOR_RATE_LIMIT_KEY_PREFIX', '2fa'),

    // Multi-layer rate limiting
    'layers' => [
        'global' => [
            'max_attempts' => 1000,
            'decay_minutes' => 60,
            'enabled' => true,
        ],
        'per_user' => [
            'max_attempts' => 10,
            'decay_minutes' => 60,
            'enabled' => true,
        ],
        'per_ip' => [
            'max_attempts' => 50,
            'decay_minutes' => 60,
            'enabled' => true,
        ],
        'per_device' => [
            'max_attempts' => 20,
            'decay_minutes' => 120,
            'enabled' => false,
        ],
    ],
],
```

### Device Trust Configuration

```php
// config/two-factor.php
'session' => [
    'key' => env('TWO_FACTOR_SESSION_KEY', 'two_factor'),
    'timeout_minutes' => env('TWO_FACTOR_SESSION_TIMEOUT_MINUTES', 60),
    'remember_device_days' => env('TWO_FACTOR_REMEMBER_DEVICE_DAYS', 30),

    'device_trust' => [
        'enabled' => env('TWO_FACTOR_DEVICE_TRUST_ENABLED', true),
        'default_expiry_days' => env('TWO_FACTOR_DEVICE_TRUST_EXPIRY', 30),
        'max_trusted_devices' => env('TWO_FACTOR_MAX_TRUSTED_DEVICES', 10),
        'require_confirmation' => env('TWO_FACTOR_DEVICE_TRUST_CONFIRM', true),

        'fingerprint_algorithm' => 'sha256',
        'include_user_agent' => true,
        'include_ip_address' => true,
        'include_screen_resolution' => false, // Client-side only
    ],
],
```

### Encryption Configuration

```php
// config/two-factor.php
'encryption' => [
    'enabled' => env('TWO_FACTOR_ENCRYPTION_ENABLED', true),
    'key' => env('TWO_FACTOR_ENCRYPTION_KEY', null), // null = use APP_KEY
    'algorithm' => 'AES-256-CBC',

    // What to encrypt
    'encrypt_secrets' => true,
    'encrypt_recovery_codes' => true,
    'encrypt_phone_numbers' => true,
    'encrypt_device_info' => true,
],
```

### Audit Logging Configuration

```php
// config/two-factor.php
'logging' => [
    'enabled' => env('TWO_FACTOR_LOGGING_ENABLED', true),
    'channel' => env('TWO_FACTOR_LOG_CHANNEL', 'stack'),

    'events' => [
        'enabled' => env('TWO_FACTOR_LOG_ENABLED_EVENT', true),
        'disabled' => env('TWO_FACTOR_LOG_DISABLED_EVENT', true),
        'verified' => env('TWO_FACTOR_LOG_VERIFIED_EVENT', true),
        'failed' => env('TWO_FACTOR_LOG_FAILED_EVENT', true),
        'recovery_used' => env('TWO_FACTOR_LOG_RECOVERY_USED_EVENT', true),
        'device_trusted' => env('TWO_FACTOR_LOG_DEVICE_TRUSTED_EVENT', true),
        'suspicious_activity' => env('TWO_FACTOR_LOG_SUSPICIOUS_EVENT', true),
        'provider_fallback' => env('TWO_FACTOR_LOG_PROVIDER_FALLBACK', true),
        'rate_limit_exceeded' => env('TWO_FACTOR_LOG_RATE_LIMIT', true),
    ],

    // Log detailed information
    'include_user_agent' => env('TWO_FACTOR_LOG_USER_AGENT', true),
    'include_ip_address' => env('TWO_FACTOR_LOG_IP_ADDRESS', true),
    'include_session_id' => env('TWO_FACTOR_LOG_SESSION_ID', false),

    // Data retention
    'retention_days' => env('TWO_FACTOR_LOG_RETENTION_DAYS', 90),
    'auto_cleanup' => env('TWO_FACTOR_LOG_AUTO_CLEANUP', true),
],
```

## Advanced Configuration

### Database Configuration

```php
// config/two-factor.php
'database' => [
    'connection' => env('TWO_FACTOR_DB_CONNECTION', null), // null = default
    'table' => env('TWO_FACTOR_DB_TABLE', 'two_factor_auth'),
    'load_migrations' => env('TWO_FACTOR_LOAD_MIGRATIONS', true),

    // Table prefixes for multi-tenant applications
    'table_prefix' => env('TWO_FACTOR_TABLE_PREFIX', ''),

    // Indexes for performance
    'indexes' => [
        'user_method' => ['user_id', 'user_type', 'method'],
        'expires_at' => ['expires_at'],
        'challenge_id' => ['challenge_id'],
        'created_at' => ['created_at'],
    ],
],
```

### Routes Configuration

```php
// config/two-factor.php
'routes' => [
    'enabled' => env('TWO_FACTOR_ROUTES_ENABLED', true),
    'prefix' => env('TWO_FACTOR_ROUTES_PREFIX', 'two-factor'),
    'middleware' => ['web', 'auth'],
    'name_prefix' => 'two-factor.',

    // API routes
    'api' => [
        'enabled' => env('TWO_FACTOR_API_ROUTES_ENABLED', true),
        'prefix' => env('TWO_FACTOR_API_PREFIX', 'api/two-factor'),
        'middleware' => ['api', 'auth:sanctum'],
        'name_prefix' => 'api.two-factor.',
    ],

    // Custom route definitions
    'custom_routes' => [
        // Override default routes
        'challenge' => '/custom-2fa-challenge',
        'verify' => '/custom-2fa-verify',
    ],
],
```

### Monitoring Configuration

```php
// config/performance.php
'monitoring' => [
    'enabled' => env('TWO_FACTOR_MONITORING_ENABLED', true),
    'collect_metrics' => env('TWO_FACTOR_COLLECT_METRICS', true),
    'metrics_interval' => env('TWO_FACTOR_METRICS_INTERVAL', 60), // seconds

    'thresholds' => [
        'response_time_ms' => env('TWO_FACTOR_THRESHOLD_RESPONSE_TIME', 1000),
        'error_rate_percent' => env('TWO_FACTOR_THRESHOLD_ERROR_RATE', 5),
        'memory_usage_mb' => env('TWO_FACTOR_THRESHOLD_MEMORY_USAGE', 100),
    ],

    'collect' => [
        'response_times' => env('TWO_FACTOR_COLLECT_RESPONSE_TIMES', true),
        'error_rates' => env('TWO_FACTOR_COLLECT_ERROR_RATES', true),
        'memory_usage' => env('TWO_FACTOR_COLLECT_MEMORY_USAGE', true),
        'cache_hit_rates' => env('TWO_FACTOR_COLLECT_CACHE_HIT_RATES', true),
        'provider_performance' => env('TWO_FACTOR_COLLECT_PROVIDER_METRICS', true),
    ],

    // Integration with monitoring services
    'integrations' => [
        'datadog' => [
            'enabled' => env('TWO_FACTOR_DATADOG_ENABLED', false),
            'api_key' => env('DATADOG_API_KEY'),
            'tags' => ['service:laravel-2fa', 'env:' . env('APP_ENV')],
        ],
        'prometheus' => [
            'enabled' => env('TWO_FACTOR_PROMETHEUS_ENABLED', false),
            'endpoint' => env('PROMETHEUS_PUSHGATEWAY_URL'),
        ],
    ],
],
```

## Testing Configuration

### Test Mode Configuration

```php
// config/two-factor.php
'testing' => [
    'enabled' => env('TWO_FACTOR_TESTING_ENABLED', false),

    // Test codes
    'default_test_code' => env('TWO_FACTOR_TEST_CODE', '123456'),
    'test_codes' => [
        'email' => '111111',
        'sms' => '222222',
        'whatsapp' => '333333',
        'voice' => '444444',
        'push' => '555555', // Auto-approve for testing
    ],

    // Provider testing
    'mock_providers' => env('TWO_FACTOR_MOCK_PROVIDERS', true),
    'fake_provider_responses' => env('TWO_FACTOR_FAKE_RESPONSES', true),
    'simulate_provider_failures' => env('TWO_FACTOR_SIMULATE_FAILURES', false),

    // Rate limiting bypass for testing
    'bypass_rate_limits' => env('TWO_FACTOR_BYPASS_RATE_LIMITS', false),
    'bypass_device_trust' => env('TWO_FACTOR_BYPASS_DEVICE_TRUST', false),

    // Test phone numbers that always succeed
    'test_phone_numbers' => env('TWO_FACTOR_TEST_PHONE_NUMBERS', [
        '+15555551234', // Twilio test number
        '+15555555678', // Another test number
    ]),

    // Test device tokens for push notifications
    'test_device_tokens' => [
        'fcm' => 'test_fcm_token_123',
        'apns' => 'test_apns_token_456',
    ],
],
```

### Development Configuration

```php
// config/two-factor.php (for local development)
'development' => [
    'log_all_codes' => env('TWO_FACTOR_LOG_CODES', true),
    'display_codes_in_ui' => env('TWO_FACTOR_SHOW_CODES', true),
    'skip_real_providers' => env('TWO_FACTOR_SKIP_PROVIDERS', true),
    'mock_external_apis' => env('TWO_FACTOR_MOCK_APIS', true),
],
```

**Development .env Settings:**

```env
# Development-only settings
TWO_FACTOR_TESTING_ENABLED=true
TWO_FACTOR_LOG_CODES=true
TWO_FACTOR_SHOW_CODES=true
TWO_FACTOR_SKIP_PROVIDERS=true
TWO_FACTOR_MOCK_APIS=true
TWO_FACTOR_BYPASS_RATE_LIMITS=true

# Use test codes
TWO_FACTOR_TEST_CODE=123456
```

## Configuration Profiles

### Production Profile

```env
# Production optimized configuration
APP_ENV=production
APP_DEBUG=false

# Core 2FA
TWO_FACTOR_EMAIL_ENABLED=true
TWO_FACTOR_SMS_ENABLED=true
TWO_FACTOR_WHATSAPP_ENABLED=true
TWO_FACTOR_VOICE_ENABLED=true
TWO_FACTOR_PUSH_ENABLED=true
TWO_FACTOR_TOTP_ENABLED=true

# Performance optimizations
TWO_FACTOR_CACHE_ENABLED=true
TWO_FACTOR_CACHE_STORE=redis
TWO_FACTOR_CIRCUIT_BREAKER_ENABLED=true
TWO_FACTOR_BATCH_ENABLED=true
TWO_FACTOR_CONNECTION_POOLING_ENABLED=true

# Security
TWO_FACTOR_RATE_LIMITING_ENABLED=true
TWO_FACTOR_ENCRYPTION_ENABLED=true
TWO_FACTOR_LOGGING_ENABLED=true
TWO_FACTOR_DEVICE_TRUST_ENABLED=true

# Monitoring
TWO_FACTOR_MONITORING_ENABLED=true
TWO_FACTOR_COLLECT_METRICS=true

# Disable testing features
TWO_FACTOR_TESTING_ENABLED=false
TWO_FACTOR_LOG_CODES=false
TWO_FACTOR_SHOW_CODES=false
```

### Development Profile

```env
# Development configuration
APP_ENV=local
APP_DEBUG=true

# Basic 2FA methods only
TWO_FACTOR_EMAIL_ENABLED=true
TWO_FACTOR_SMS_ENABLED=false
TWO_FACTOR_TOTP_ENABLED=true

# Testing features
TWO_FACTOR_TESTING_ENABLED=true
TWO_FACTOR_LOG_CODES=true
TWO_FACTOR_SKIP_PROVIDERS=true
TWO_FACTOR_BYPASS_RATE_LIMITS=true

# Performance (less aggressive)
TWO_FACTOR_CACHE_ENABLED=true
TWO_FACTOR_CACHE_STORE=file
TWO_FACTOR_CIRCUIT_BREAKER_ENABLED=false
TWO_FACTOR_MONITORING_ENABLED=false
```

### Staging Profile

```env
# Staging configuration
APP_ENV=staging
APP_DEBUG=false

# All methods enabled for testing
TWO_FACTOR_EMAIL_ENABLED=true
TWO_FACTOR_SMS_ENABLED=true
TWO_FACTOR_WHATSAPP_ENABLED=true
TWO_FACTOR_VOICE_ENABLED=true
TWO_FACTOR_PUSH_ENABLED=true
TWO_FACTOR_TOTP_ENABLED=true

# Production-like performance
TWO_FACTOR_CACHE_ENABLED=true
TWO_FACTOR_CIRCUIT_BREAKER_ENABLED=true
TWO_FACTOR_BATCH_ENABLED=true

# Enhanced monitoring for testing
TWO_FACTOR_MONITORING_ENABLED=true
TWO_FACTOR_COLLECT_METRICS=true
TWO_FACTOR_LOGGING_ENABLED=true

# Some testing features for debugging
TWO_FACTOR_LOG_CODES=true
TWO_FACTOR_TESTING_ENABLED=false
```

## Troubleshooting

### Configuration Validation

```bash
# Check configuration validity
php artisan two-factor:config-check

# Test provider configurations
php artisan two-factor:test-providers

# Validate environment variables
php artisan two-factor:env-check
```

### Common Configuration Issues

#### 1. Cache Configuration Errors

**Issue**: Cache-related errors in production

**Solution**:
```env
# Ensure cache store exists
TWO_FACTOR_CACHE_STORE=redis

# Check Redis connection
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
```

#### 2. Queue Configuration Issues

**Issue**: Async operations not working

**Solution**:
```env
# Ensure queue driver is configured
QUEUE_CONNECTION=redis

# Configure 2FA queues
TWO_FACTOR_SMS_QUEUE_NAME=sms
TWO_FACTOR_EMAIL_QUEUE=notifications
```

#### 3. Provider Configuration Errors

**Issue**: SMS/WhatsApp/Voice not working

**Solution**:
```bash
# Test individual providers
php artisan two-factor:test-provider twilio_sms
php artisan two-factor:test-provider twilio_whatsapp

# Check configuration
php artisan config:show two-factor.sms.drivers.twilio
```

#### 4. Database Configuration Issues

**Issue**: Migration or table issues

**Solution**:
```bash
# Check migrations
php artisan migrate:status

# Recreate tables if needed
php artisan migrate:refresh --path=database/migrations/*two_factor*

# Check table structure
php artisan db:show two_factor_auth
```

#### 5. Route Configuration Conflicts

**Issue**: Route conflicts or 404 errors

**Solution**:
```bash
# Check routes
php artisan route:list | grep two-factor

# Clear route cache
php artisan route:cache

# Check middleware registration
php artisan route:list --name=two-factor
```

### Performance Troubleshooting

#### 1. Slow Response Times

```env
# Enable performance profiling
TWO_FACTOR_PROFILING_ENABLED=true
TWO_FACTOR_LOG_SLOW_OPERATIONS=true
TWO_FACTOR_SLOW_THRESHOLD=500

# Check performance metrics
TWO_FACTOR_MONITORING_ENABLED=true
TWO_FACTOR_COLLECT_RESPONSE_TIMES=true
```

#### 2. Memory Issues

```env
# Enable memory optimization
TWO_FACTOR_MEMORY_OPTIMIZATION_ENABLED=true
TWO_FACTOR_GC_PROBABILITY=10
TWO_FACTOR_MAX_PROVIDER_INSTANCES=5
```

#### 3. Circuit Breaker Issues

```env
# Debug circuit breaker
TWO_FACTOR_CIRCUIT_BREAKER_ENABLED=true
TWO_FACTOR_CIRCUIT_BREAKER_THRESHOLD=3
TWO_FACTOR_LOG_CIRCUIT_BREAKER_EVENTS=true
```

### Configuration Best Practices

1. **Environment-Specific**: Use different configurations for dev/staging/production
2. **Security First**: Always enable encryption and logging in production
3. **Performance Tuning**: Enable caching and batch processing for high-volume applications
4. **Monitoring**: Set up comprehensive monitoring and alerting
5. **Testing**: Use test modes and mock providers for development
6. **Documentation**: Document custom configurations for your team
7. **Validation**: Regularly validate configurations and test providers
8. **Backup**: Keep configuration backups and version control settings

This comprehensive configuration guide covers all aspects of Laravel 2FA v1.1 configuration, from basic setup to advanced enterprise features.