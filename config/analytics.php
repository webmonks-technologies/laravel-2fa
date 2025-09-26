<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Analytics Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for the Laravel 2FA Analytics Dashboard.
    |
    */

    'enabled' => env('TWO_FACTOR_ANALYTICS_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Database Configuration
    |--------------------------------------------------------------------------
    |
    | Database connection and table names for analytics data storage.
    |
    */

    'database' => [
        'connection' => env('TWO_FACTOR_ANALYTICS_CONNECTION', null),
        'events_table' => 'two_factor_analytics_events',
        'aggregates_table' => 'two_factor_analytics_aggregates',
    ],

    /*
    |--------------------------------------------------------------------------
    | Real-time Configuration
    |--------------------------------------------------------------------------
    |
    | WebSocket and broadcasting configuration for real-time updates.
    |
    */

    'realtime' => [
        'enabled' => env('TWO_FACTOR_ANALYTICS_REALTIME', true),
        'broadcast_driver' => env('BROADCAST_DRIVER', 'pusher'),
        'channels' => [
            'analytics' => 'analytics',
            'dashboard' => 'analytics.dashboard',
            'tenant_prefix' => 'analytics.tenant.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Data Retention
    |--------------------------------------------------------------------------
    |
    | Configure how long analytics data should be retained.
    |
    */

    'retention' => [
        'raw_events_days' => env('TWO_FACTOR_ANALYTICS_RAW_RETENTION', 90),
        'aggregates_days' => env('TWO_FACTOR_ANALYTICS_AGGREGATE_RETENTION', 365),
        'security_events_days' => env('TWO_FACTOR_ANALYTICS_SECURITY_RETENTION', 180),
    ],

    /*
    |--------------------------------------------------------------------------
    | Aggregation Settings
    |--------------------------------------------------------------------------
    |
    | Configuration for data aggregation and processing.
    |
    */

    'aggregation' => [
        'enabled' => env('TWO_FACTOR_ANALYTICS_AGGREGATION', true),
        'batch_size' => 1000,
        'queue' => env('TWO_FACTOR_ANALYTICS_QUEUE', 'analytics'),
        'schedule' => [
            'hourly' => '0 * * * *',   // Every hour at minute 0
            'daily' => '0 2 * * *',    // Every day at 2:00 AM
            'weekly' => '0 3 * * 0',   // Every Sunday at 3:00 AM
            'monthly' => '0 4 1 * *',  // First day of month at 4:00 AM
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Security Configuration
    |--------------------------------------------------------------------------
    |
    | Security monitoring and threat detection settings.
    |
    */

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
                'incident_count' => 5,    // Alert when 5+ incidents in 1 hour
                'risk_score' => 0.8,      // Alert on high risk score
                'failure_rate' => 50,     // Alert when failure rate > 50%
            ],
        ],

        'geo_ip' => [
            'enabled' => env('TWO_FACTOR_GEOIP_ENABLED', false),
            'provider' => env('TWO_FACTOR_GEOIP_PROVIDER', 'maxmind'),
            'database_path' => env('TWO_FACTOR_GEOIP_DATABASE'),
            'api_key' => env('TWO_FACTOR_GEOIP_API_KEY'),
        ],

        'threat_intelligence' => [
            'enabled' => false,
            'providers' => [
                'tor_exit_nodes' => 'https://check.torproject.org/torbulkexitlist',
                'malicious_ips' => null,
            ],
            'cache_duration' => 3600, // 1 hour
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Export Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for data export functionality.
    |
    */

    'export' => [
        'enabled' => env('TWO_FACTOR_ANALYTICS_EXPORT', true),
        'formats' => ['csv', 'excel', 'pdf'],
        'max_records' => 10000,
        'timeout' => 300, // 5 minutes
        'storage_disk' => env('TWO_FACTOR_EXPORT_DISK', 'local'),
        'temp_directory' => 'analytics-exports',
    ],

    /*
    |--------------------------------------------------------------------------
    | Dashboard Configuration
    |--------------------------------------------------------------------------
    |
    | Frontend dashboard settings and customization options.
    |
    */

    'dashboard' => [
        'enabled' => env('TWO_FACTOR_DASHBOARD_ENABLED', true),
        'route_prefix' => '2fa/analytics',
        'middleware' => ['web', 'auth'],
        'permissions' => [
            'view' => 'view-analytics',
            'export' => 'export-analytics',
            'manage' => 'manage-analytics',
        ],
        'refresh_interval' => 30, // seconds
        'chart_colors' => [
            'primary' => '#3B82F6',
            'success' => '#10B981',
            'warning' => '#F59E0B',
            'danger' => '#EF4444',
            'info' => '#6366F1',
            'dark' => '#374151',
        ],
        'widgets' => [
            'overview' => true,
            'security' => true,
            'methods' => true,
            'geographic' => true,
            'providers' => true,
            'realtime' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Multi-tenancy Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for multi-tenant analytics data segregation.
    |
    */

    'tenancy' => [
        'enabled' => env('TWO_FACTOR_ANALYTICS_TENANCY', false),
        'tenant_resolver' => null, // Callback to resolve current tenant ID
        'tenant_column' => 'tenant_id',
        'isolation_level' => 'strict', // 'strict', 'shared', 'none'
    ],

    /*
    |--------------------------------------------------------------------------
    | Performance Optimization
    |--------------------------------------------------------------------------
    |
    | Settings for optimizing analytics performance.
    |
    */

    'performance' => [
        'caching' => [
            'enabled' => env('TWO_FACTOR_ANALYTICS_CACHE', true),
            'driver' => env('TWO_FACTOR_ANALYTICS_CACHE_DRIVER', 'redis'),
            'ttl' => 300, // 5 minutes
            'prefix' => '2fa_analytics',
        ],

        'indexing' => [
            'strategy' => 'time_based', // 'time_based', 'tenant_based', 'hybrid'
            'partition_by' => 'month', // 'day', 'week', 'month'
        ],

        'sampling' => [
            'enabled' => false,
            'rate' => 0.1, // 10% sampling for very high-volume scenarios
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Compliance and Privacy
    |--------------------------------------------------------------------------
    |
    | Settings for data compliance and privacy protection.
    |
    */

    'privacy' => [
        'ip_anonymization' => [
            'enabled' => env('TWO_FACTOR_ANALYTICS_ANONYMIZE_IP', true),
            'method' => 'mask_last_octet', // 'mask_last_octet', 'hash', 'remove'
        ],

        'data_minimization' => [
            'enabled' => true,
            'exclude_fields' => [
                // 'user_agent',
                // 'metadata',
            ],
        ],

        'consent_required' => env('TWO_FACTOR_ANALYTICS_CONSENT', false),
        'gdpr_compliant' => env('TWO_FACTOR_GDPR_MODE', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Monitoring and Alerting
    |--------------------------------------------------------------------------
    |
    | System health monitoring and alerting configuration.
    |
    */

    'monitoring' => [
        'health_checks' => [
            'enabled' => true,
            'endpoints' => [
                'database' => true,
                'redis' => true,
                'websocket' => true,
            ],
        ],

        'metrics' => [
            'enabled' => env('TWO_FACTOR_METRICS_ENABLED', false),
            'driver' => env('TWO_FACTOR_METRICS_DRIVER', 'prometheus'),
            'prefix' => 'laravel_2fa_',
        ],

        'logging' => [
            'enabled' => true,
            'level' => env('TWO_FACTOR_ANALYTICS_LOG_LEVEL', 'info'),
            'channel' => env('TWO_FACTOR_ANALYTICS_LOG_CHANNEL', 'single'),
        ],
    ],
];