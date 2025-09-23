<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Two-Factor Authentication Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains the configuration options for the two-factor
    | authentication package. You can customize the behavior and settings
    | to match your application's requirements.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Default Two-Factor Authentication Method
    |--------------------------------------------------------------------------
    |
    | This option controls the default two-factor authentication method that
    | will be used when enabling 2FA for users. Supported methods: "email",
    | "sms", "totp", "recovery_codes".
    |
    */

    'default_method' => env('TWO_FACTOR_DEFAULT_METHOD', 'email'),

    /*
    |--------------------------------------------------------------------------
    | Enabled Methods
    |--------------------------------------------------------------------------
    |
    | Define which two-factor authentication methods are enabled in your
    | application. You can enable or disable methods as needed.
    |
    */

    'enabled_methods' => [
        'email' => env('TWO_FACTOR_EMAIL_ENABLED', true),
        'sms' => env('TWO_FACTOR_SMS_ENABLED', false),
        'totp' => env('TWO_FACTOR_TOTP_ENABLED', true),
        'recovery_codes' => env('TWO_FACTOR_RECOVERY_CODES_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Define which authentication guards should support two-factor
    | authentication. Each guard can have its own configuration.
    |
    */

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
            'stateless' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Email OTP Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for email-based one-time passwords.
    |
    */

    'email' => [
        'enabled' => env('TWO_FACTOR_EMAIL_ENABLED', true),
        'length' => env('TWO_FACTOR_EMAIL_OTP_LENGTH', 6),
        'expire_minutes' => env('TWO_FACTOR_EMAIL_EXPIRE_MINUTES', 10),
        'throttle_minutes' => env('TWO_FACTOR_EMAIL_THROTTLE_MINUTES', 1),
        'max_attempts' => env('TWO_FACTOR_EMAIL_MAX_ATTEMPTS', 5),
        'mailable' => \WebMonks\Laravel2FA\Mail\TwoFactorCodeMail::class,
        'queue' => env('TWO_FACTOR_EMAIL_QUEUE', 'default'),
    ],

    /*
    |--------------------------------------------------------------------------
    | SMS OTP Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for SMS-based one-time passwords.
    |
    */

    'sms' => [
        'enabled' => env('TWO_FACTOR_SMS_ENABLED', false),
        'length' => env('TWO_FACTOR_SMS_OTP_LENGTH', 6),
        'expire_minutes' => env('TWO_FACTOR_SMS_EXPIRE_MINUTES', 10),
        'throttle_minutes' => env('TWO_FACTOR_SMS_THROTTLE_MINUTES', 1),
        'max_attempts' => env('TWO_FACTOR_SMS_MAX_ATTEMPTS', 5),
        'queue' => env('TWO_FACTOR_SMS_QUEUE', true),
        'queue_name' => env('TWO_FACTOR_SMS_QUEUE_NAME', 'default'),
        'throw_exceptions' => env('TWO_FACTOR_SMS_THROW_EXCEPTIONS', false),

        /*
        |--------------------------------------------------------------------------
        | SMS Provider Configuration
        |--------------------------------------------------------------------------
        |
        | Configure your SMS provider. Supported providers: twilio, nexmo, vonage,
        | aws-sns, or create your own by implementing the SmsProvider contract.
        |
        */

        'driver' => env('TWO_FACTOR_SMS_DRIVER', 'twilio'),

        /*
        |--------------------------------------------------------------------------
        | SMS Message Template
        |--------------------------------------------------------------------------
        |
        | The message template for SMS codes. Available placeholders:
        | {code} - The verification code
        | {app_name} - Application name
        | {expiry_minutes} - Code expiry time in minutes
        |
        */

        'message_template' => env('TWO_FACTOR_SMS_MESSAGE_TEMPLATE',
            'Your {app_name} verification code is: {code}. This code expires in {expiry_minutes} minutes. Do not share this code with anyone.'
        ),

        /*
        |--------------------------------------------------------------------------
        | Phone Number Configuration
        |--------------------------------------------------------------------------
        */

        'phone_number' => [
            'default_country_code' => env('TWO_FACTOR_SMS_DEFAULT_COUNTRY', 'US'),
            'require_verification' => env('TWO_FACTOR_SMS_REQUIRE_PHONE_VERIFICATION', false),
            'allowed_countries' => env('TWO_FACTOR_SMS_ALLOWED_COUNTRIES', null), // null = all, array of country codes
        ],

        /*
        |--------------------------------------------------------------------------
        | SMS Provider Drivers
        |--------------------------------------------------------------------------
        */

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

                // Advanced Twilio options
                'messaging_service_sid' => env('TWILIO_MESSAGING_SERVICE_SID'),
                'webhook_url' => env('TWILIO_WEBHOOK_URL'),
                'smart_encoding' => env('TWILIO_SMART_ENCODING', true),
                'validity_period' => env('TWILIO_VALIDITY_PERIOD', 600), // seconds
                'attempt_timeout' => env('TWILIO_ATTEMPT_TIMEOUT', 30), // seconds
            ],

            'nexmo' => [
                'key' => env('NEXMO_KEY'),
                'secret' => env('NEXMO_SECRET'),
                'from' => env('NEXMO_FROM'),
                'debug' => env('NEXMO_DEBUG', false),
                'default_country_code' => env('NEXMO_DEFAULT_COUNTRY_CODE', 'US'),
                'max_message_length' => env('NEXMO_MAX_MESSAGE_LENGTH', 160),
            ],

            'vonage' => [
                'api_key' => env('VONAGE_API_KEY'),
                'api_secret' => env('VONAGE_API_SECRET'),
                'from' => env('VONAGE_FROM'),
                'debug' => env('VONAGE_DEBUG', false),
                'default_country_code' => env('VONAGE_DEFAULT_COUNTRY_CODE', 'US'),
                'max_message_length' => env('VONAGE_MAX_MESSAGE_LENGTH', 160),
            ],

            'aws-sns' => [
                'access_key_id' => env('AWS_ACCESS_KEY_ID'),
                'secret_access_key' => env('AWS_SECRET_ACCESS_KEY'),
                'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
                'sender_id' => env('AWS_SNS_SENDER_ID'),
                'debug' => env('AWS_SNS_DEBUG', false),
                'default_country_code' => env('AWS_SNS_DEFAULT_COUNTRY_CODE', 'US'),
                'max_message_length' => env('AWS_SNS_MAX_MESSAGE_LENGTH', 160),
            ],
        ],

        /*
        |--------------------------------------------------------------------------
        | SMS Provider Fallback
        |--------------------------------------------------------------------------
        |
        | Configure fallback providers in case the primary provider fails.
        | The system will try providers in the order specified.
        |
        */

        'fallback_drivers' => env('TWO_FACTOR_SMS_FALLBACK_DRIVERS', []),

        /*
        |--------------------------------------------------------------------------
        | Rate Limiting
        |--------------------------------------------------------------------------
        |
        | Additional rate limiting specific to SMS (beyond general 2FA rate limiting)
        |
        */

        'rate_limiting' => [
            'per_phone_number' => [
                'max_attempts' => env('TWO_FACTOR_SMS_RATE_LIMIT_PER_PHONE', 10),
                'decay_minutes' => env('TWO_FACTOR_SMS_RATE_LIMIT_DECAY', 60),
            ],
            'global' => [
                'max_attempts' => env('TWO_FACTOR_SMS_RATE_LIMIT_GLOBAL', 1000),
                'decay_minutes' => env('TWO_FACTOR_SMS_RATE_LIMIT_GLOBAL_DECAY', 60),
            ],
        ],

        /*
        |--------------------------------------------------------------------------
        | Cost Management
        |--------------------------------------------------------------------------
        |
        | Monitor and control SMS costs
        |
        */

        'cost_management' => [
            'enabled' => env('TWO_FACTOR_SMS_COST_TRACKING', false),
            'monthly_limit' => env('TWO_FACTOR_SMS_MONTHLY_LIMIT', 1000), // max SMS per month
            'cost_per_sms' => env('TWO_FACTOR_SMS_COST_PER_SMS', 0.0075), // USD
            'alert_threshold' => env('TWO_FACTOR_SMS_COST_ALERT_THRESHOLD', 0.8), // 80% of monthly limit
        ],

        /*
        |--------------------------------------------------------------------------
        | Testing Configuration
        |--------------------------------------------------------------------------
        |
        | Configuration for testing SMS functionality
        |
        */

        'testing' => [
            'enabled' => env('TWO_FACTOR_SMS_TESTING', false),
            'fake_provider' => env('TWO_FACTOR_SMS_FAKE_PROVIDER', false),
            'test_phone_numbers' => env('TWO_FACTOR_SMS_TEST_NUMBERS', []), // Array of test numbers
            'bypass_verification' => env('TWO_FACTOR_SMS_BYPASS_VERIFICATION', false),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | TOTP Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for Time-based One-Time Passwords (TOTP).
    |
    */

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

    /*
    |--------------------------------------------------------------------------
    | Recovery Codes Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for recovery codes.
    |
    */

    'recovery_codes' => [
        'enabled' => env('TWO_FACTOR_RECOVERY_CODES_ENABLED', true),
        'count' => env('TWO_FACTOR_RECOVERY_CODES_COUNT', 8),
        'length' => env('TWO_FACTOR_RECOVERY_CODES_LENGTH', 10),
        'regenerate_threshold' => env('TWO_FACTOR_RECOVERY_CODES_REGENERATE_THRESHOLD', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Session Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for session handling.
    |
    */

    'session' => [
        'key' => env('TWO_FACTOR_SESSION_KEY', 'two_factor'),
        'timeout_minutes' => env('TWO_FACTOR_SESSION_TIMEOUT_MINUTES', 60),
        'remember_device_days' => env('TWO_FACTOR_REMEMBER_DEVICE_DAYS', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting
    |--------------------------------------------------------------------------
    |
    | Configuration options for rate limiting two-factor authentication
    | attempts to prevent brute force attacks.
    |
    */

    'rate_limiting' => [
        'enabled' => env('TWO_FACTOR_RATE_LIMITING_ENABLED', true),
        'max_attempts' => env('TWO_FACTOR_RATE_LIMIT_MAX_ATTEMPTS', 5),
        'decay_minutes' => env('TWO_FACTOR_RATE_LIMIT_DECAY_MINUTES', 15),
        'key_prefix' => env('TWO_FACTOR_RATE_LIMIT_KEY_PREFIX', '2fa'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for package routes.
    |
    */

    'routes' => [
        'enabled' => env('TWO_FACTOR_ROUTES_ENABLED', true),
        'prefix' => env('TWO_FACTOR_ROUTES_PREFIX', 'two-factor'),
        'middleware' => ['web', 'auth'],
        'name_prefix' => 'two-factor.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for database storage.
    |
    */

    'database' => [
        'connection' => env('TWO_FACTOR_DB_CONNECTION', null),
        'table' => env('TWO_FACTOR_DB_TABLE', 'two_factor_auth'),
        'load_migrations' => env('TWO_FACTOR_LOAD_MIGRATIONS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Encryption Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for encryption of sensitive data.
    |
    */

    'encryption' => [
        'enabled' => env('TWO_FACTOR_ENCRYPTION_ENABLED', true),
        'key' => env('TWO_FACTOR_ENCRYPTION_KEY', null),
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for logging two-factor authentication events.
    |
    */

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

];