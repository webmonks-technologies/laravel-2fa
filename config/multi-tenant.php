<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Multi-Tenant Enabled
    |--------------------------------------------------------------------------
    |
    | Enable or disable multi-tenant functionality. When enabled, the package
    | will automatically register all multi-tenant services and middleware.
    |
    */

    'enabled' => env('MULTI_TENANT_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Multi-Tenant Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for the multi-tenant SaaS architecture.
    | This enables database-per-tenant isolation with comprehensive
    | resource management and billing integration.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Tenant Resolution
    |--------------------------------------------------------------------------
    |
    | Configure how tenants are identified and resolved from requests.
    |
    */

    'resolution' => [
        'default_method' => env('TENANT_RESOLUTION_METHOD', 'domain'),
        'base_domain' => env('TENANT_BASE_DOMAIN'), // e.g., 'yoursaas.com'
        'tenant_header' => env('TENANT_HEADER', 'X-Tenant-ID'),
        'tenant_parameter' => env('TENANT_PARAMETER', 'tenant_id'),
        'fallback_url' => env('TENANT_FALLBACK_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Configuration
    |--------------------------------------------------------------------------
    |
    | Database settings for tenant isolation using database-per-tenant strategy.
    |
    */

    'database' => [
        'driver' => env('TENANT_DB_DRIVER', env('DB_CONNECTION', 'mysql')),
        'host' => env('TENANT_DB_HOST', env('DB_HOST', '127.0.0.1')),
        'port' => env('TENANT_DB_PORT', env('DB_PORT', '3306')),
        'username' => env('TENANT_DB_USERNAME', env('DB_USERNAME')),
        'password' => env('TENANT_DB_PASSWORD', env('DB_PASSWORD')),
        'charset' => env('TENANT_DB_CHARSET', 'utf8mb4'),
        'collation' => env('TENANT_DB_COLLATION', 'utf8mb4_unicode_ci'),
        'prefix' => env('TENANT_DB_PREFIX', ''),
        'strict' => env('TENANT_DB_STRICT', true),
        'engine' => env('TENANT_DB_ENGINE', null),
        'options' => [],
        'tenant_prefix' => env('TENANT_DB_PREFIX', 'tenant_'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Master Database Connection
    |--------------------------------------------------------------------------
    |
    | The master database connection used for tenant management.
    |
    */

    'master_connection' => env('TENANT_MASTER_CONNECTION', 'mysql'),

    /*
    |--------------------------------------------------------------------------
    | Migration Settings
    |--------------------------------------------------------------------------
    |
    | Configure which migrations to run for new tenants.
    |
    */

    'migrations' => [
        'run_core_migrations' => env('TENANT_RUN_CORE_MIGRATIONS', false),
        'migrations_path' => env('TENANT_MIGRATIONS_PATH', database_path('migrations/tenant')),
        'auto_migrate_on_create' => env('TENANT_AUTO_MIGRATE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Caching Configuration
    |--------------------------------------------------------------------------
    |
    | Configure caching for tenant data and configurations.
    |
    */

    'cache' => [
        'ttl' => env('TENANT_CACHE_TTL', 3600), // 1 hour
        'prefix' => env('TENANT_CACHE_PREFIX', 'tenant:'),
        'driver' => env('TENANT_CACHE_DRIVER'), // null = use default
    ],

    /*
    |--------------------------------------------------------------------------
    | Resource Limits and Rate Limiting
    |--------------------------------------------------------------------------
    |
    | Default resource limits for new tenants and rate limiting configuration.
    |
    */

    'default_limits' => [
        'users' => env('TENANT_DEFAULT_USER_LIMIT', 10),
        'api_requests_per_day' => env('TENANT_DEFAULT_API_LIMIT', 1000),
        'sms_per_month' => env('TENANT_DEFAULT_SMS_LIMIT', 100),
        'storage_mb' => env('TENANT_DEFAULT_STORAGE_LIMIT', 100),
        'two_factor_methods' => ['email', 'totp', 'recovery_codes'],
        'backup_retention_days' => env('TENANT_DEFAULT_BACKUP_RETENTION', 7),
        'webhook_endpoints' => env('TENANT_DEFAULT_WEBHOOK_LIMIT', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Feature Access Control
    |--------------------------------------------------------------------------
    |
    | Default features available to new tenants.
    |
    */

    'default_features' => [
        'email_2fa',
        'totp_2fa',
        'recovery_codes',
        'basic_analytics',
        'standard_support',
    ],

    /*
    |--------------------------------------------------------------------------
    | Billing Plans and Features
    |--------------------------------------------------------------------------
    |
    | Configure available billing plans and their features.
    |
    */

    'available_plans' => [
        'basic' => [
            'name' => 'Basic',
            'price' => 19.00,
            'currency' => 'USD',
            'billing_period' => 'monthly',
            'limits' => [
                'users' => 25,
                'api_requests_per_day' => 5000,
                'sms_per_month' => 500,
                'storage_mb' => 500,
                'two_factor_methods' => ['email', 'totp', 'recovery_codes'],
                'webhook_endpoints' => 3,
            ],
            'features' => [
                'email_2fa',
                'totp_2fa',
                'recovery_codes',
                'basic_analytics',
                'standard_support',
            ],
        ],
        'professional' => [
            'name' => 'Professional',
            'price' => 49.00,
            'currency' => 'USD',
            'billing_period' => 'monthly',
            'limits' => [
                'users' => 100,
                'api_requests_per_day' => 25000,
                'sms_per_month' => 2500,
                'storage_mb' => 2000,
                'two_factor_methods' => ['email', 'sms', 'totp', 'webauthn', 'recovery_codes'],
                'webhook_endpoints' => 10,
            ],
            'features' => [
                'email_2fa',
                'sms_2fa',
                'totp_2fa',
                'webauthn_2fa',
                'recovery_codes',
                'analytics',
                'bulk_operations',
                'advanced_settings',
                'priority_support',
            ],
        ],
        'enterprise' => [
            'name' => 'Enterprise',
            'price' => 199.00,
            'currency' => 'USD',
            'billing_period' => 'monthly',
            'limits' => [
                'users' => -1, // Unlimited
                'api_requests_per_day' => -1,
                'sms_per_month' => -1,
                'storage_mb' => -1,
                'two_factor_methods' => ['email', 'sms', 'whatsapp', 'voice', 'push', 'totp', 'webauthn', 'recovery_codes'],
                'webhook_endpoints' => -1,
            ],
            'features' => [
                'email_2fa',
                'sms_2fa',
                'whatsapp_2fa',
                'voice_2fa',
                'push_2fa',
                'totp_2fa',
                'webauthn_2fa',
                'recovery_codes',
                'advanced_analytics',
                'bulk_operations',
                'advanced_settings',
                'webhooks',
                'backup_restore',
                'audit_logs',
                'custom_branding',
                'sso_integration',
                'dedicated_support',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Feature to Plan Mapping
    |--------------------------------------------------------------------------
    |
    | Maps features to the minimum required plan.
    |
    */

    'feature_plans' => [
        'analytics' => 'professional',
        'bulk_operations' => 'professional',
        'advanced_settings' => 'professional',
        'webhooks' => 'enterprise',
        'backup_restore' => 'enterprise',
        'audit_logs' => 'enterprise',
        'custom_branding' => 'enterprise',
        'sso_integration' => 'enterprise',
        'advanced_analytics' => 'enterprise',
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for tenant-specific rate limiting.
    |
    */

    'rate_limiting' => [
        'use_redis_for_limits' => env('TENANT_USE_REDIS_LIMITS', false),
        'add_limit_headers' => env('TENANT_ADD_LIMIT_HEADERS', true),
        'limit_exceeded_view' => 'two-factor::tenant.limit-exceeded',
    ],

    /*
    |--------------------------------------------------------------------------
    | Response Headers
    |--------------------------------------------------------------------------
    |
    | Configure tenant information in response headers.
    |
    */

    'headers' => [
        'add_tenant_headers' => env('TENANT_ADD_HEADERS', true),
        'add_usage_headers' => env('TENANT_ADD_USAGE_HEADERS', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Security Configuration
    |--------------------------------------------------------------------------
    |
    | Security settings for multi-tenant operations.
    |
    */

    'security' => [
        'use_https' => env('TENANT_USE_HTTPS', true),
        'enforce_domain_validation' => env('TENANT_ENFORCE_DOMAIN_VALIDATION', true),
        'maintenance_bypass_token' => env('TENANT_MAINTENANCE_BYPASS_TOKEN'),
        'allowed_ips_for_management' => env('TENANT_ALLOWED_MANAGEMENT_IPS', []),
    ],

    /*
    |--------------------------------------------------------------------------
    | Billing Integration
    |--------------------------------------------------------------------------
    |
    | Configuration for billing system integration.
    |
    */

    'billing' => [
        'enabled' => env('TENANT_BILLING_ENABLED', false),
        'provider' => env('TENANT_BILLING_PROVIDER', 'stripe'), // stripe, paddle, etc.
        'webhook_secret' => env('TENANT_BILLING_WEBHOOK_SECRET'),
        'trial_days' => env('TENANT_TRIAL_DAYS', 14),
        'grace_period_days' => env('TENANT_GRACE_PERIOD_DAYS', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Monitoring and Alerting
    |--------------------------------------------------------------------------
    |
    | Configuration for tenant monitoring and alerting.
    |
    */

    'monitoring' => [
        'enabled' => env('TENANT_MONITORING_ENABLED', true),
        'usage_alert_threshold' => env('TENANT_USAGE_ALERT_THRESHOLD', 0.8), // 80%
        'storage_alert_threshold' => env('TENANT_STORAGE_ALERT_THRESHOLD', 0.9), // 90%
        'alert_channels' => env('TENANT_ALERT_CHANNELS', ['mail', 'slack']),
        'health_check_interval' => env('TENANT_HEALTH_CHECK_INTERVAL', 300), // 5 minutes
    ],

    /*
    |--------------------------------------------------------------------------
    | Backup and Restore
    |--------------------------------------------------------------------------
    |
    | Configuration for tenant backup and restore functionality.
    |
    */

    'backup' => [
        'enabled' => env('TENANT_BACKUP_ENABLED', false),
        'storage_disk' => env('TENANT_BACKUP_DISK', 's3'),
        'schedule' => env('TENANT_BACKUP_SCHEDULE', 'daily'),
        'retention_days' => env('TENANT_BACKUP_RETENTION_DAYS', 30),
        'compression' => env('TENANT_BACKUP_COMPRESSION', true),
        'encryption' => env('TENANT_BACKUP_ENCRYPTION', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue Configuration
    |--------------------------------------------------------------------------
    |
    | Queue settings for tenant-specific operations.
    |
    */

    'queue' => [
        'tenant_aware' => env('TENANT_QUEUE_AWARE', true),
        'provisioning_queue' => env('TENANT_PROVISIONING_QUEUE', 'tenant-provisioning'),
        'billing_queue' => env('TENANT_BILLING_QUEUE', 'tenant-billing'),
        'monitoring_queue' => env('TENANT_MONITORING_QUEUE', 'tenant-monitoring'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Development and Testing
    |--------------------------------------------------------------------------
    |
    | Settings for development and testing environments.
    |
    */

    'development' => [
        'auto_create_test_tenants' => env('TENANT_AUTO_CREATE_TEST', false),
        'seed_test_data' => env('TENANT_SEED_TEST_DATA', false),
        'bypass_limits_in_dev' => env('TENANT_BYPASS_LIMITS_DEV', false),
        'mock_billing' => env('TENANT_MOCK_BILLING', false),
    ],

];