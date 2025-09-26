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
        'whatsapp' => env('TWO_FACTOR_WHATSAPP_ENABLED', false),
        'voice' => env('TWO_FACTOR_VOICE_ENABLED', false),
        'push' => env('TWO_FACTOR_PUSH_ENABLED', false),
        'totp' => env('TWO_FACTOR_TOTP_ENABLED', true),
        'webauthn' => env('TWO_FACTOR_WEBAUTHN_ENABLED', true),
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
    | WhatsApp OTP Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for WhatsApp-based one-time passwords.
    |
    */

    'whatsapp' => [
        'enabled' => env('TWO_FACTOR_WHATSAPP_ENABLED', false),
        'length' => env('TWO_FACTOR_WHATSAPP_OTP_LENGTH', 6),
        'expire_minutes' => env('TWO_FACTOR_WHATSAPP_EXPIRE_MINUTES', 10),
        'throttle_minutes' => env('TWO_FACTOR_WHATSAPP_THROTTLE_MINUTES', 1),
        'max_attempts' => env('TWO_FACTOR_WHATSAPP_MAX_ATTEMPTS', 5),
        'queue' => env('TWO_FACTOR_WHATSAPP_QUEUE', true),
        'queue_name' => env('TWO_FACTOR_WHATSAPP_QUEUE_NAME', 'default'),
        'throw_exceptions' => env('TWO_FACTOR_WHATSAPP_THROW_EXCEPTIONS', false),

        'driver' => env('TWO_FACTOR_WHATSAPP_DRIVER', 'twilio'),

        'message_template' => env('TWO_FACTOR_WHATSAPP_MESSAGE_TEMPLATE',
            'Your {app_name} verification code is: *{code}*\n\nThis code expires in {expiry_minutes} minutes. Do not share this code with anyone.'
        ),

        'drivers' => [
            'twilio' => [
                'sid' => env('TWILIO_SID'),
                'token' => env('TWILIO_TOKEN'),
                'from' => env('TWILIO_WHATSAPP_FROM', 'whatsapp:+14155238886'),
                'debug' => env('TWILIO_WHATSAPP_DEBUG', false),
            ],
            'whatsapp_business' => [
                'access_token' => env('WHATSAPP_BUSINESS_ACCESS_TOKEN'),
                'phone_number_id' => env('WHATSAPP_BUSINESS_PHONE_NUMBER_ID'),
                'version' => env('WHATSAPP_BUSINESS_API_VERSION', 'v18.0'),
                'debug' => env('WHATSAPP_BUSINESS_DEBUG', false),
            ],
        ],

        'rate_limiting' => [
            'per_phone_number' => [
                'max_attempts' => env('TWO_FACTOR_WHATSAPP_RATE_LIMIT_PER_PHONE', 5),
                'decay_minutes' => env('TWO_FACTOR_WHATSAPP_RATE_LIMIT_DECAY', 60),
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Voice Call OTP Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for voice call-based one-time passwords.
    |
    */

    'voice' => [
        'enabled' => env('TWO_FACTOR_VOICE_ENABLED', false),
        'length' => env('TWO_FACTOR_VOICE_OTP_LENGTH', 6),
        'expire_minutes' => env('TWO_FACTOR_VOICE_EXPIRE_MINUTES', 10),
        'throttle_minutes' => env('TWO_FACTOR_VOICE_THROTTLE_MINUTES', 2),
        'max_attempts' => env('TWO_FACTOR_VOICE_MAX_ATTEMPTS', 3),
        'queue' => env('TWO_FACTOR_VOICE_QUEUE', true),
        'queue_name' => env('TWO_FACTOR_VOICE_QUEUE_NAME', 'default'),
        'throw_exceptions' => env('TWO_FACTOR_VOICE_THROW_EXCEPTIONS', false),

        'driver' => env('TWO_FACTOR_VOICE_DRIVER', 'twilio'),

        'message_template' => env('TWO_FACTOR_VOICE_MESSAGE_TEMPLATE',
            'Hello, your {app_name} verification code is: {code}. I repeat, your verification code is: {code}. This code expires in {expiry_minutes} minutes.'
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
                'debug' => env('TWILIO_VOICE_DEBUG', false),
            ],
        ],

        'rate_limiting' => [
            'per_phone_number' => [
                'max_attempts' => env('TWO_FACTOR_VOICE_RATE_LIMIT_PER_PHONE', 3),
                'decay_minutes' => env('TWO_FACTOR_VOICE_RATE_LIMIT_DECAY', 120),
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Push Notification Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for push notification-based authentication.
    |
    */

    'push' => [
        'enabled' => env('TWO_FACTOR_PUSH_ENABLED', false),
        'expire_minutes' => env('TWO_FACTOR_PUSH_EXPIRE_MINUTES', 5),
        'throttle_minutes' => env('TWO_FACTOR_PUSH_THROTTLE_MINUTES', 1),
        'max_attempts' => env('TWO_FACTOR_PUSH_MAX_ATTEMPTS', 5),
        'queue' => env('TWO_FACTOR_PUSH_QUEUE', true),
        'queue_name' => env('TWO_FACTOR_PUSH_QUEUE_NAME', 'default'),
        'throw_exceptions' => env('TWO_FACTOR_PUSH_THROW_EXCEPTIONS', false),

        'driver' => env('TWO_FACTOR_PUSH_DRIVER', 'fcm'),

        'notification_title' => env('TWO_FACTOR_PUSH_TITLE', '{app_name} Authentication'),
        'notification_body' => env('TWO_FACTOR_PUSH_BODY', 'Tap to approve sign-in attempt'),

        'drivers' => [
            'fcm' => [
                'server_key' => env('FCM_SERVER_KEY'),
                'sender_id' => env('FCM_SENDER_ID'),
                'project_id' => env('FCM_PROJECT_ID'),
                'credentials_file' => env('FCM_CREDENTIALS_FILE'),
                'debug' => env('FCM_DEBUG', false),
            ],
            'apns' => [
                'key_id' => env('APNS_KEY_ID'),
                'team_id' => env('APNS_TEAM_ID'),
                'app_bundle_id' => env('APNS_APP_BUNDLE_ID'),
                'private_key_path' => env('APNS_PRIVATE_KEY_PATH'),
                'production' => env('APNS_PRODUCTION', false),
                'debug' => env('APNS_DEBUG', false),
            ],
        ],

        'approval_settings' => [
            'require_biometric' => env('TWO_FACTOR_PUSH_REQUIRE_BIOMETRIC', false),
            'include_location' => env('TWO_FACTOR_PUSH_INCLUDE_LOCATION', true),
            'include_device_info' => env('TWO_FACTOR_PUSH_INCLUDE_DEVICE_INFO', true),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom OTP Delivery Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for custom OTP delivery methods. This allows you to
    | define your own delivery providers for any method (email, SMS, etc.)
    |
    */

    'custom_delivery' => [
        'enabled' => env('TWO_FACTOR_CUSTOM_DELIVERY_ENABLED', false),

        'providers' => [
            // Example: Custom email provider
            'custom_email' => [
                'driver' => env('TWO_FACTOR_CUSTOM_EMAIL_DRIVER', 'sendgrid'),
                'api_key' => env('SENDGRID_API_KEY'),
                'from_email' => env('SENDGRID_FROM_EMAIL'),
                'from_name' => env('SENDGRID_FROM_NAME'),
                'template_id' => env('SENDGRID_2FA_TEMPLATE_ID'),
            ],

            // Example: Custom SMS provider
            'custom_sms' => [
                'driver' => env('TWO_FACTOR_CUSTOM_SMS_DRIVER', 'messagebird'),
                'api_key' => env('MESSAGEBIRD_API_KEY'),
                'originator' => env('MESSAGEBIRD_ORIGINATOR'),
            ],

            // Example: Slack notifications
            'slack' => [
                'webhook_url' => env('SLACK_2FA_WEBHOOK_URL'),
                'channel' => env('SLACK_2FA_CHANNEL', '#security'),
                'username' => env('SLACK_2FA_USERNAME', '2FA Bot'),
            ],

            // Example: Discord notifications
            'discord' => [
                'webhook_url' => env('DISCORD_2FA_WEBHOOK_URL'),
                'username' => env('DISCORD_2FA_USERNAME', '2FA Bot'),
            ],

            // Example: Telegram bot
            'telegram' => [
                'bot_token' => env('TELEGRAM_BOT_TOKEN'),
                'chat_id' => env('TELEGRAM_CHAT_ID'),
            ],
        ],

        'fallback_chain' => [
            'enabled' => env('TWO_FACTOR_FALLBACK_CHAIN_ENABLED', false),
            'primary_to_fallback_delay' => env('TWO_FACTOR_FALLBACK_DELAY', 30), // seconds
            'chains' => [
                'sms_fallback' => ['sms', 'whatsapp', 'voice', 'email'],
                'email_fallback' => ['email', 'push'],
                'push_fallback' => ['push', 'sms', 'email'],
            ],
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
    | WebAuthn/FIDO2 Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for WebAuthn/FIDO2 hardware key authentication.
    |
    */

    'webauthn' => [
        'enabled' => env('TWO_FACTOR_WEBAUTHN_ENABLED', true),
        'relying_party' => [
            'name' => env('TWO_FACTOR_WEBAUTHN_RP_NAME', env('APP_NAME', 'Laravel')),
            'id' => env('TWO_FACTOR_WEBAUTHN_RP_ID', null), // null = auto-detect from APP_URL
            'icon' => env('TWO_FACTOR_WEBAUTHN_RP_ICON', null),
        ],
        'challenge' => [
            'length' => env('TWO_FACTOR_WEBAUTHN_CHALLENGE_LENGTH', 32),
            'expire_minutes' => env('TWO_FACTOR_WEBAUTHN_CHALLENGE_EXPIRE_MINUTES', 5),
        ],
        'timeout' => env('TWO_FACTOR_WEBAUTHN_TIMEOUT', 60000), // milliseconds
        'user_verification' => env('TWO_FACTOR_WEBAUTHN_USER_VERIFICATION', 'preferred'), // required, preferred, discouraged
        'authenticator_attachment' => env('TWO_FACTOR_WEBAUTHN_AUTHENTICATOR_ATTACHMENT', null), // platform, cross-platform, null (both)
        'attestation' => env('TWO_FACTOR_WEBAUTHN_ATTESTATION', 'none'), // none, indirect, direct, enterprise
        'public_key_credential_parameters' => [
            // Algorithm identifiers for supported key types (COSE Algorithm Identifiers)
            -7,   // ES256 (Elliptic Curve Digital Signature Algorithm using P-256 curve and SHA-256)
            -35,  // ES384 (ECDSA using P-384 curve and SHA-384)
            -36,  // ES512 (ECDSA using P-521 curve and SHA-512)
            -257, // RS256 (RSASSA-PKCS1-v1_5 using SHA-256)
            -258, // RS384 (RSASSA-PKCS1-v1_5 using SHA-384)
            -259, // RS512 (RSASSA-PKCS1-v1_5 using SHA-512)
            -37,  // PS256 (RSASSA-PSS using SHA-256 and MGF1 with SHA-256)
            -38,  // PS384 (RSASSA-PSS using SHA-384 and MGF1 with SHA-384)
            -39,  // PS512 (RSASSA-PSS using SHA-512 and MGF1 with SHA-512)
        ],
        'credential_sources_repository' => [
            'table' => env('TWO_FACTOR_WEBAUTHN_CREDENTIALS_TABLE', 'webauthn_credentials'),
            'cleanup_expired_challenges' => env('TWO_FACTOR_WEBAUTHN_CLEANUP_EXPIRED', true),
            'cleanup_interval_hours' => env('TWO_FACTOR_WEBAUTHN_CLEANUP_INTERVAL', 24),
        ],
        'security' => [
            'enforce_origin_validation' => env('TWO_FACTOR_WEBAUTHN_ENFORCE_ORIGIN', true),
            'allowed_origins' => env('TWO_FACTOR_WEBAUTHN_ALLOWED_ORIGINS', null), // null = use APP_URL
            'enforce_https' => env('TWO_FACTOR_WEBAUTHN_ENFORCE_HTTPS', true),
            'verify_certificates' => env('TWO_FACTOR_WEBAUTHN_VERIFY_CERTIFICATES', true),
        ],
        'features' => [
            'resident_key' => env('TWO_FACTOR_WEBAUTHN_RESIDENT_KEY', 'preferred'), // required, preferred, discouraged
            'backup_eligibility' => env('TWO_FACTOR_WEBAUTHN_BACKUP_ELIGIBILITY', true),
            'device_binding' => env('TWO_FACTOR_WEBAUTHN_DEVICE_BINDING', false),
        ],
        'ui' => [
            'registration_timeout' => env('TWO_FACTOR_WEBAUTHN_UI_REGISTRATION_TIMEOUT', 300000), // 5 minutes in milliseconds
            'authentication_timeout' => env('TWO_FACTOR_WEBAUTHN_UI_AUTH_TIMEOUT', 120000), // 2 minutes in milliseconds
            'show_fallback_after_timeout' => env('TWO_FACTOR_WEBAUTHN_SHOW_FALLBACK', true),
            'enable_conditional_ui' => env('TWO_FACTOR_WEBAUTHN_CONDITIONAL_UI', true),
        ],
        'browser_support' => [
            'minimum_versions' => [
                'chrome' => 67,
                'firefox' => 60,
                'safari' => 14,
                'edge' => 18,
            ],
            'enable_polyfill' => env('TWO_FACTOR_WEBAUTHN_POLYFILL', false),
            'fallback_methods' => ['totp', 'email'], // Fallback 2FA methods if WebAuthn not supported
        ],
        'rate_limiting' => [
            'max_registration_attempts' => env('TWO_FACTOR_WEBAUTHN_MAX_REG_ATTEMPTS', 5),
            'max_authentication_attempts' => env('TWO_FACTOR_WEBAUTHN_MAX_AUTH_ATTEMPTS', 10),
            'rate_limit_window_minutes' => env('TWO_FACTOR_WEBAUTHN_RATE_LIMIT_WINDOW', 15),
        ],
        'logging' => [
            'log_registrations' => env('TWO_FACTOR_WEBAUTHN_LOG_REGISTRATIONS', true),
            'log_authentications' => env('TWO_FACTOR_WEBAUTHN_LOG_AUTH', true),
            'log_failures' => env('TWO_FACTOR_WEBAUTHN_LOG_FAILURES', true),
            'log_level' => env('TWO_FACTOR_WEBAUTHN_LOG_LEVEL', 'info'),
        ],
        'testing' => [
            'enabled' => env('TWO_FACTOR_WEBAUTHN_TESTING', false),
            'mock_authenticator' => env('TWO_FACTOR_WEBAUTHN_MOCK_AUTH', false),
            'bypass_origin_check' => env('TWO_FACTOR_WEBAUTHN_BYPASS_ORIGIN', false),
            'test_credentials' => env('TWO_FACTOR_WEBAUTHN_TEST_CREDENTIALS', []),
        ],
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