# Laravel 2FA v1.2 Enterprise Configuration Reference

This comprehensive guide covers all configuration options available in Laravel 2FA v1.2 Enterprise edition, including best practices and enterprise-specific settings.

## Table of Contents

- [Core Configuration](#core-configuration)
- [Authentication Methods](#authentication-methods)
- [Enterprise Features](#enterprise-features)
- [Multi-Tenancy Configuration](#multi-tenancy-configuration)
- [SSO Configuration](#sso-configuration)
- [WebAuthn Configuration](#webauthn-configuration)
- [Analytics Configuration](#analytics-configuration)
- [Security Configuration](#security-configuration)
- [Performance Configuration](#performance-configuration)
- [Monitoring Configuration](#monitoring-configuration)
- [Environment Variables Reference](#environment-variables-reference)

## Core Configuration

### Main Configuration File

The primary configuration file is located at `config/two-factor.php`. Here are the core settings:

```php
<?php
// config/two-factor.php

return [
    // Default 2FA method when enabling for users
    'default_method' => env('TWO_FACTOR_DEFAULT_METHOD', 'email'),

    // Enabled authentication methods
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

    // Authentication guard configuration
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
];
```

### Enterprise License Configuration

```env
# Enterprise License
TWO_FACTOR_LICENSE_KEY=your-enterprise-license-key
TWO_FACTOR_ENTERPRISE_MODE=true
TWO_FACTOR_LICENSE_VALIDATION_URL=https://license.webmonks.in/validate
TWO_FACTOR_LICENSE_CHECK_INTERVAL=24 # hours
```

## Authentication Methods

### Email OTP Configuration

```php
'email' => [
    'enabled' => env('TWO_FACTOR_EMAIL_ENABLED', true),
    'length' => env('TWO_FACTOR_EMAIL_OTP_LENGTH', 6),
    'expire_minutes' => env('TWO_FACTOR_EMAIL_EXPIRE_MINUTES', 10),
    'throttle_minutes' => env('TWO_FACTOR_EMAIL_THROTTLE_MINUTES', 1),
    'max_attempts' => env('TWO_FACTOR_EMAIL_MAX_ATTEMPTS', 5),
    'mailable' => \WebMonks\Laravel2FA\Mail\TwoFactorCodeMail::class,
    'queue' => env('TWO_FACTOR_EMAIL_QUEUE', 'default'),

    // Enterprise features
    'template_customization' => [
        'enabled' => true,
        'tenant_templates' => true,
        'brand_customization' => true,
    ],

    'advanced_delivery' => [
        'priority_routing' => true,
        'failover_providers' => ['sendgrid', 'ses', 'mailgun'],
        'delivery_tracking' => true,
    ],
],
```

### SMS Configuration

```php
'sms' => [
    'enabled' => env('TWO_FACTOR_SMS_ENABLED', false),
    'length' => env('TWO_FACTOR_SMS_OTP_LENGTH', 6),
    'expire_minutes' => env('TWO_FACTOR_SMS_EXPIRE_MINUTES', 10),
    'driver' => env('TWO_FACTOR_SMS_DRIVER', 'twilio'),

    'drivers' => [
        'twilio' => [
            'sid' => env('TWILIO_SID'),
            'token' => env('TWILIO_TOKEN'),
            'from' => env('TWILIO_FROM'),
            'region' => env('TWILIO_REGION', 'us1'),
            'messaging_service_sid' => env('TWILIO_MESSAGING_SERVICE_SID'),
            'webhook_url' => env('TWILIO_WEBHOOK_URL'),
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

    'fallback_drivers' => env('TWO_FACTOR_SMS_FALLBACK_DRIVERS', []),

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

    // Enterprise cost management
    'cost_management' => [
        'enabled' => env('TWO_FACTOR_SMS_COST_TRACKING', false),
        'monthly_limit' => env('TWO_FACTOR_SMS_MONTHLY_LIMIT', 1000),
        'cost_per_sms' => env('TWO_FACTOR_SMS_COST_PER_SMS', 0.0075),
        'alert_threshold' => env('TWO_FACTOR_SMS_COST_ALERT_THRESHOLD', 0.8),
    ],
],
```

### TOTP Configuration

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
        'error_correction' => 'M', // L, M, Q, H
    ],

    // Enterprise features
    'backup_codes_integration' => true,
    'device_naming' => true,
    'secret_rotation' => [
        'enabled' => false,
        'rotation_days' => 90,
    ],
],
```

## Enterprise Features

### WebAuthn/FIDO2 Configuration

```php
'webauthn' => [
    'enabled' => env('TWO_FACTOR_WEBAUTHN_ENABLED', true),

    'relying_party' => [
        'name' => env('TWO_FACTOR_WEBAUTHN_RP_NAME', env('APP_NAME', 'Laravel')),
        'id' => env('TWO_FACTOR_WEBAUTHN_RP_ID', null), // auto-detect from APP_URL
        'icon' => env('TWO_FACTOR_WEBAUTHN_RP_ICON', null),
    ],

    'challenge' => [
        'length' => env('TWO_FACTOR_WEBAUTHN_CHALLENGE_LENGTH', 32),
        'expire_minutes' => env('TWO_FACTOR_WEBAUTHN_CHALLENGE_EXPIRE_MINUTES', 5),
    ],

    'timeout' => env('TWO_FACTOR_WEBAUTHN_TIMEOUT', 60000), // milliseconds
    'user_verification' => env('TWO_FACTOR_WEBAUTHN_USER_VERIFICATION', 'preferred'),
    'authenticator_attachment' => env('TWO_FACTOR_WEBAUTHN_AUTHENTICATOR_ATTACHMENT', null),
    'attestation' => env('TWO_FACTOR_WEBAUTHN_ATTESTATION', 'none'),

    // Enterprise security features
    'security' => [
        'enforce_origin_validation' => env('TWO_FACTOR_WEBAUTHN_ENFORCE_ORIGIN', true),
        'allowed_origins' => env('TWO_FACTOR_WEBAUTHN_ALLOWED_ORIGINS', null),
        'enforce_https' => env('TWO_FACTOR_WEBAUTHN_ENFORCE_HTTPS', true),
        'verify_certificates' => env('TWO_FACTOR_WEBAUTHN_VERIFY_CERTIFICATES', true),
    ],

    'features' => [
        'resident_key' => env('TWO_FACTOR_WEBAUTHN_RESIDENT_KEY', 'preferred'),
        'backup_eligibility' => env('TWO_FACTOR_WEBAUTHN_BACKUP_ELIGIBILITY', true),
        'device_binding' => env('TWO_FACTOR_WEBAUTHN_DEVICE_BINDING', false),
    ],

    'ui' => [
        'registration_timeout' => env('TWO_FACTOR_WEBAUTHN_UI_REGISTRATION_TIMEOUT', 300000),
        'authentication_timeout' => env('TWO_FACTOR_WEBAUTHN_UI_AUTH_TIMEOUT', 120000),
        'show_fallback_after_timeout' => env('TWO_FACTOR_WEBAUTHN_SHOW_FALLBACK', true),
        'enable_conditional_ui' => env('TWO_FACTOR_WEBAUTHN_CONDITIONAL_UI', true),
    ],
],
```

### Push Notification Configuration

```php
'push' => [
    'enabled' => env('TWO_FACTOR_PUSH_ENABLED', false),
    'expire_minutes' => env('TWO_FACTOR_PUSH_EXPIRE_MINUTES', 5),
    'driver' => env('TWO_FACTOR_PUSH_DRIVER', 'fcm'),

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

## Multi-Tenancy Configuration

### Multi-Tenant Settings

```php
// config/multi-tenant.php

return [
    'enabled' => env('TWO_FACTOR_MULTI_TENANT_ENABLED', false),

    'identification' => [
        'strategy' => env('TWO_FACTOR_TENANT_STRATEGY', 'subdomain'), // subdomain, domain, header, path
        'resolve_tenant_callback' => null,
        'cache_resolution' => true,
        'cache_ttl' => 3600, // 1 hour
    ],

    'database' => [
        'strategy' => env('TWO_FACTOR_DB_STRATEGY', 'single_database'), // single_database, separate_databases
        'tenant_column' => 'tenant_id',
        'connection_template' => 'tenant_%s',
        'auto_create_connections' => true,
    ],

    'isolation' => [
        'level' => env('TWO_FACTOR_ISOLATION_LEVEL', 'strict'), // strict, shared, none
        'enforce_tenant_scope' => true,
        'validate_tenant_access' => true,
    ],

    'features' => [
        'tenant_specific_config' => true,
        'tenant_analytics' => true,
        'tenant_branding' => true,
        'tenant_sso' => true,
    ],

    'billing' => [
        'enabled' => env('TWO_FACTOR_TENANT_BILLING', false),
        'usage_tracking' => true,
        'cost_allocation' => true,
        'billing_metrics' => [
            'active_users',
            'sms_sent',
            'email_sent',
            'push_notifications',
            'webauthn_authentications',
        ],
    ],
];
```

### Tenant-Specific Configuration

```php
// Per-tenant configuration overrides
'tenant_overrides' => [
    'tenant_123' => [
        'enabled_methods' => ['email', 'totp', 'webauthn'],
        'sms' => ['driver' => 'vonage'],
        'rate_limiting' => ['max_attempts' => 10],
    ],
    'tenant_456' => [
        'enabled_methods' => ['email', 'sms', 'push'],
        'push' => ['require_biometric' => true],
        'webauthn' => ['enabled' => false],
    ],
],
```

## SSO Configuration

### SAML 2.0 Configuration

```php
// config/sso.php

'providers' => [
    'azure_ad_saml' => [
        'driver' => 'saml2',
        'enabled' => env('SSO_AZURE_AD_SAML_ENABLED', false),
        'priority' => env('SSO_AZURE_AD_SAML_PRIORITY', 10),

        'sp' => [
            'entity_id' => env('SSO_AZURE_AD_SAML_SP_ENTITY_ID'),
            'assertion_consumer_service' => [
                'url' => env('SSO_AZURE_AD_SAML_ACS_URL'),
                'binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
            ],
            'x509cert' => env('SSO_AZURE_AD_SAML_SP_CERT'),
            'private_key' => env('SSO_AZURE_AD_SAML_SP_PRIVATE_KEY'),
        ],

        'idp' => [
            'entity_id' => env('SSO_AZURE_AD_SAML_IDP_ENTITY_ID'),
            'single_sign_on_service' => [
                'url' => env('SSO_AZURE_AD_SAML_SSO_URL'),
                'binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
            ],
            'x509cert' => env('SSO_AZURE_AD_SAML_IDP_CERT'),
        ],

        'security' => [
            'authn_requests_signed' => env('SSO_AZURE_AD_SAML_AUTHN_REQUESTS_SIGNED', true),
            'want_assertions_signed' => env('SSO_AZURE_AD_SAML_WANT_ASSERTIONS_SIGNED', true),
            'signature_algorithm' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256',
            'digest_algorithm' => 'http://www.w3.org/2001/04/xmlenc#sha256',
        ],

        'attribute_mapping' => [
            'user_id' => 'http://schemas.microsoft.com/identity/claims/objectidentifier',
            'email' => 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress',
            'name' => 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name',
            'groups' => 'http://schemas.microsoft.com/ws/2008/06/identity/claims/groups',
        ],
    ],
],
```

### OAuth2/OpenID Connect Configuration

```php
'azure_ad_oidc' => [
    'driver' => 'oidc',
    'enabled' => env('SSO_AZURE_AD_OIDC_ENABLED', false),

    'client_id' => env('SSO_AZURE_AD_OIDC_CLIENT_ID'),
    'client_secret' => env('SSO_AZURE_AD_OIDC_CLIENT_SECRET'),
    'tenant_id' => env('SSO_AZURE_AD_OIDC_TENANT_ID'),
    'issuer' => env('SSO_AZURE_AD_OIDC_ISSUER'),
    'redirect_uri' => env('SSO_AZURE_AD_OIDC_REDIRECT_URI'),

    'scopes' => env('SSO_AZURE_AD_OIDC_SCOPES', 'openid profile email'),
    'discovery_url' => env('SSO_AZURE_AD_OIDC_DISCOVERY_URL'),

    'security' => [
        'validate_issuer' => true,
        'validate_audience' => true,
        'validate_expiry' => true,
        'clock_skew' => 300, // 5 minutes
    ],
],
```

### Active Directory/LDAP Configuration

```php
'active_directory' => [
    'driver' => 'active_directory',
    'enabled' => env('SSO_ACTIVE_DIRECTORY_ENABLED', false),

    'domain' => env('SSO_AD_DOMAIN'),
    'servers' => explode(',', env('SSO_AD_SERVERS')),
    'port' => env('SSO_AD_PORT', 389),
    'base_dn' => env('SSO_AD_BASE_DN'),
    'bind_dn' => env('SSO_AD_BIND_DN'),
    'bind_password' => env('SSO_AD_BIND_PASSWORD'),

    'ldap_version' => 3,
    'use_ssl' => env('SSO_AD_USE_SSL', false),
    'use_tls' => env('SSO_AD_USE_TLS', true),
    'timeout' => env('SSO_AD_TIMEOUT', 10),

    'ssl_verify_cert' => env('SSO_AD_SSL_VERIFY_CERT', true),
    'ssl_ca_file' => env('SSO_AD_SSL_CA_FILE'),

    'attribute_mapping' => [
        'user_id' => 'samaccountname',
        'username' => 'samaccountname',
        'email' => 'mail',
        'name' => 'displayname',
        'groups' => 'memberof',
    ],

    'kerberos' => [
        'enabled' => env('SSO_AD_KERBEROS_ENABLED', false),
        'realm' => env('SSO_AD_KERBEROS_REALM'),
        'kdc' => env('SSO_AD_KERBEROS_KDC'),
        'service_principal' => env('SSO_AD_KERBEROS_SERVICE_PRINCIPAL'),
    ],
],
```

## Analytics Configuration

### Analytics Dashboard Settings

```php
// config/analytics.php

return [
    'enabled' => env('TWO_FACTOR_ANALYTICS_ENABLED', true),

    'database' => [
        'connection' => env('TWO_FACTOR_ANALYTICS_CONNECTION', null),
        'events_table' => 'two_factor_analytics_events',
        'aggregates_table' => 'two_factor_analytics_aggregates',
    ],

    'realtime' => [
        'enabled' => env('TWO_FACTOR_ANALYTICS_REALTIME', true),
        'broadcast_driver' => env('BROADCAST_DRIVER', 'pusher'),
        'channels' => [
            'analytics' => 'analytics',
            'dashboard' => 'analytics.dashboard',
            'tenant_prefix' => 'analytics.tenant.',
        ],
    ],

    'retention' => [
        'raw_events_days' => env('TWO_FACTOR_ANALYTICS_RAW_RETENTION', 90),
        'aggregates_days' => env('TWO_FACTOR_ANALYTICS_AGGREGATE_RETENTION', 365),
        'security_events_days' => env('TWO_FACTOR_ANALYTICS_SECURITY_RETENTION', 180),
    ],

    'aggregation' => [
        'enabled' => env('TWO_FACTOR_ANALYTICS_AGGREGATION', true),
        'batch_size' => 1000,
        'queue' => env('TWO_FACTOR_ANALYTICS_QUEUE', 'analytics'),
        'schedule' => [
            'hourly' => '0 * * * *',
            'daily' => '0 2 * * *',
            'weekly' => '0 3 * * 0',
            'monthly' => '0 4 1 * *',
        ],
    ],
];
```

### Security Analytics

```php
'security' => [
    'risk_scoring' => [
        'enabled' => true,
        'thresholds' => [
            'low' => 0.3,
            'medium' => 0.5,
            'high' => 0.7,
            'critical' => 0.9,
        ],
        'factors' => [
            'failed_attempts' => 0.3,
            'unusual_location' => 0.2,
            'suspicious_user_agent' => 0.1,
            'tor_network' => 0.2,
            'vpn_connection' => 0.1,
            'multiple_devices' => 0.1,
        ],
    ],

    'alerts' => [
        'enabled' => env('TWO_FACTOR_SECURITY_ALERTS', true),
        'channels' => ['mail', 'slack'],
        'thresholds' => [
            'incident_count' => 5,
            'risk_score' => 0.8,
            'failure_rate' => 50,
        ],
    ],

    'geo_ip' => [
        'enabled' => env('TWO_FACTOR_GEOIP_ENABLED', false),
        'provider' => env('TWO_FACTOR_GEOIP_PROVIDER', 'maxmind'),
        'database_path' => env('TWO_FACTOR_GEOIP_DATABASE'),
        'api_key' => env('TWO_FACTOR_GEOIP_API_KEY'),
    ],
],
```

## Security Configuration

### Core Security Settings

```php
'security' => [
    // Encryption settings
    'encryption' => [
        'enabled' => env('SSO_ENCRYPTION_ENABLED', true),
        'algorithm' => env('SSO_ENCRYPTION_ALGORITHM', 'AES-256-GCM'),
        'key_rotation_days' => env('SSO_KEY_ROTATION_DAYS', 90),
    ],

    // Certificate validation
    'certificates' => [
        'validate_chain' => env('SSO_VALIDATE_CERT_CHAIN', true),
        'validate_expiry' => env('SSO_VALIDATE_CERT_EXPIRY', true),
        'validate_hostname' => env('SSO_VALIDATE_CERT_HOSTNAME', true),
        'allow_self_signed' => env('SSO_ALLOW_SELF_SIGNED', false),
        'minimum_key_size' => env('SSO_MIN_KEY_SIZE', 2048),
    ],

    // Rate limiting
    'rate_limiting' => [
        'enabled' => env('TWO_FACTOR_RATE_LIMITING_ENABLED', true),
        'max_attempts' => env('TWO_FACTOR_RATE_LIMIT_MAX_ATTEMPTS', 5),
        'decay_minutes' => env('TWO_FACTOR_RATE_LIMIT_DECAY_MINUTES', 15),
        'key_prefix' => env('TWO_FACTOR_RATE_LIMIT_KEY_PREFIX', '2fa'),
    ],

    // Attack prevention
    'attack_prevention' => [
        'block_suspicious_ips' => env('SSO_BLOCK_SUSPICIOUS_IPS', true),
        'max_failures_per_ip' => env('SSO_MAX_FAILURES_PER_IP', 20),
        'block_duration_minutes' => env('SSO_BLOCK_DURATION', 60),
        'detect_user_enumeration' => env('SSO_DETECT_USER_ENUM', true),
    ],
],
```

## Performance Configuration

### Caching Configuration

```php
'performance' => [
    'caching' => [
        'enabled' => env('TWO_FACTOR_ANALYTICS_CACHE', true),
        'driver' => env('TWO_FACTOR_ANALYTICS_CACHE_DRIVER', 'redis'),
        'ttl' => 300, // 5 minutes
        'prefix' => '2fa_analytics',
    ],

    'indexing' => [
        'strategy' => 'time_based', // time_based, tenant_based, hybrid
        'partition_by' => 'month', // day, week, month
    ],

    'sampling' => [
        'enabled' => false,
        'rate' => 0.1, // 10% sampling for very high-volume scenarios
    ],
],
```

### Queue Configuration

```php
'queue' => [
    'connection' => env('QUEUE_CONNECTION', 'redis'),
    'queues' => [
        'default' => 'default',
        'high' => 'high-priority',
        'low' => 'low-priority',
        'analytics' => 'analytics',
        'notifications' => 'notifications',
    ],
    'retry_after' => 90,
    'block_for' => 0,
],
```

## Monitoring Configuration

### Health Check Configuration

```php
// config/monitoring.php

return [
    'health_checks' => [
        'enabled' => env('TWO_FACTOR_HEALTH_MONITORING', true),
        'check_interval_minutes' => env('TWO_FACTOR_HEALTH_CHECK_INTERVAL', 5),
        'cache_ttl_minutes' => env('TWO_FACTOR_HEALTH_CACHE_TTL', 5),
        'alert_threshold' => env('TWO_FACTOR_HEALTH_ALERT_THRESHOLD', 3),

        'checks' => [
            'database' => true,
            'redis' => true,
            'sms_providers' => true,
            'email_providers' => true,
            'webauthn' => true,
            'sso_providers' => true,
        ],

        'endpoints' => [
            'public' => '/health/2fa',
            'detailed' => '/health/2fa/detailed',
            'metrics' => '/health/2fa/metrics',
        ],
    ],

    'metrics' => [
        'enabled' => env('TWO_FACTOR_METRICS_ENABLED', true),
        'driver' => env('TWO_FACTOR_METRICS_DRIVER', 'prometheus'),
        'prefix' => 'laravel_2fa_',
        'collectors' => [
            'authentication_attempts',
            'method_usage',
            'success_rates',
            'response_times',
            'error_rates',
        ],
    ],

    'alerting' => [
        'enabled' => env('TWO_FACTOR_ALERTING_ENABLED', true),
        'channels' => ['mail', 'slack', 'pagerduty'],
        'escalation_rules' => [
            'critical' => ['immediate' => true, 'channels' => ['pagerduty', 'slack']],
            'warning' => ['delay_minutes' => 5, 'channels' => ['slack']],
            'info' => ['delay_minutes' => 15, 'channels' => ['mail']],
        ],
    ],
];
```

## Environment Variables Reference

### Complete Environment Configuration

```env
# Enterprise License
TWO_FACTOR_LICENSE_KEY=your-enterprise-license-key
TWO_FACTOR_ENTERPRISE_MODE=true

# Core Features
TWO_FACTOR_EMAIL_ENABLED=true
TWO_FACTOR_SMS_ENABLED=true
TWO_FACTOR_TOTP_ENABLED=true
TWO_FACTOR_WEBAUTHN_ENABLED=true
TWO_FACTOR_RECOVERY_CODES_ENABLED=true

# Enterprise Features
TWO_FACTOR_ANALYTICS_ENABLED=true
TWO_FACTOR_MULTI_TENANT_ENABLED=false
TWO_FACTOR_SSO_ENABLED=false
TWO_FACTOR_GRAPHQL_ENABLED=true

# Database Configuration
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=laravel_2fa_enterprise
DB_USERNAME=your_username
DB_PASSWORD=your_secure_password

# Redis Configuration
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=your_redis_password
REDIS_PORT=6379
REDIS_DB=0

# Email Configuration
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-smtp-username
MAIL_PASSWORD=your-smtp-password
MAIL_ENCRYPTION=tls

# SMS Configuration (Twilio)
TWILIO_SID=your_twilio_sid
TWILIO_TOKEN=your_twilio_token
TWILIO_FROM=+1234567890

# WebAuthn Configuration
TWO_FACTOR_WEBAUTHN_RP_NAME="Your App Name"
TWO_FACTOR_WEBAUTHN_RP_ID=yourapp.com
TWO_FACTOR_WEBAUTHN_TIMEOUT=60000

# SSO Configuration (Azure AD SAML)
SSO_AZURE_AD_SAML_ENABLED=false
SSO_AZURE_AD_SAML_IDP_ENTITY_ID=https://sts.windows.net/your-tenant-id/
SSO_AZURE_AD_SAML_SSO_URL=https://login.microsoftonline.com/your-tenant-id/saml2
SSO_AZURE_AD_SAML_IDP_CERT="-----BEGIN CERTIFICATE-----...-----END CERTIFICATE-----"

# Analytics Configuration
TWO_FACTOR_ANALYTICS_REALTIME=true
TWO_FACTOR_ANALYTICS_RAW_RETENTION=90
TWO_FACTOR_ANALYTICS_AGGREGATE_RETENTION=365

# Broadcasting (for real-time features)
BROADCAST_DRIVER=pusher
PUSHER_APP_ID=your_pusher_app_id
PUSHER_APP_KEY=your_pusher_key
PUSHER_APP_SECRET=your_pusher_secret
PUSHER_APP_CLUSTER=us2

# Security Configuration
TWO_FACTOR_ENCRYPTION_ENABLED=true
TWO_FACTOR_RATE_LIMITING_ENABLED=true
TWO_FACTOR_AUDIT_LOGGING_ENABLED=true

# Monitoring Configuration
TWO_FACTOR_HEALTH_MONITORING=true
TWO_FACTOR_METRICS_ENABLED=true
TWO_FACTOR_ALERTING_ENABLED=true

# Performance Configuration
TWO_FACTOR_CACHE_DRIVER=redis
TWO_FACTOR_QUEUE_CONNECTION=redis
```

## Configuration Validation

### Validate Configuration

```bash
# Validate all configuration
php artisan two-factor:config:validate

# Validate specific components
php artisan two-factor:config:validate --component=sms
php artisan two-factor:config:validate --component=webauthn
php artisan two-factor:config:validate --component=sso

# Generate configuration report
php artisan two-factor:config:report --output=config-report.html
```

### Configuration Best Practices

1. **Security First**: Always enable encryption and audit logging in production
2. **Performance**: Use Redis for caching and sessions in production
3. **Reliability**: Configure fallback providers for SMS and email
4. **Monitoring**: Enable health checks and metrics collection
5. **Compliance**: Configure appropriate data retention periods
6. **Multi-tenancy**: Use strict isolation levels for multi-tenant deployments

## Next Steps

After configuration:

1. **Test Configuration**: Run `php artisan two-factor:test` to verify setup
2. **Review Security**: Check [Security Best Practices](../best-practices/security.md)
3. **Set Up Monitoring**: Configure [Monitoring & Alerting](../operations/monitoring.md)
4. **Deploy**: Follow [Deployment Guide](../operations/deployment.md)

---

**Configuration Complete!** 🎉

Your Laravel 2FA Enterprise is now properly configured. Review the [Administrator Guide](./admin-guide.md) for user management and ongoing operations.