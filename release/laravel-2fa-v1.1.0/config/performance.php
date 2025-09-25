<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Performance Configuration
    |--------------------------------------------------------------------------
    |
    | This configuration file contains performance-related settings for the
    | Laravel 2FA package. These settings can significantly impact the
    | performance of your application.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Caching Configuration
    |--------------------------------------------------------------------------
    |
    | Configure caching behavior for provider configurations, validation
    | results, and other frequently accessed data.
    |
    */
    'caching' => [
        'enabled' => env('TWO_FACTOR_CACHE_ENABLED', true),
        'store' => env('TWO_FACTOR_CACHE_STORE', null), // null = default cache store
        'prefix' => env('TWO_FACTOR_CACHE_PREFIX', 'laravel_2fa'),

        // Cache TTL in seconds
        'ttl' => [
            'provider_config' => env('TWO_FACTOR_CACHE_CONFIG_TTL', 300), // 5 minutes
            'phone_validation' => env('TWO_FACTOR_CACHE_PHONE_TTL', 300), // 5 minutes
            'template' => env('TWO_FACTOR_CACHE_TEMPLATE_TTL', 3600), // 1 hour
            'health_check' => env('TWO_FACTOR_CACHE_HEALTH_TTL', 60), // 1 minute
        ],

        // Template caching for notifications
        'cache_templates' => env('TWO_FACTOR_CACHE_TEMPLATES', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Circuit Breaker Configuration
    |--------------------------------------------------------------------------
    |
    | Circuit breaker settings help prevent cascading failures by temporarily
    | disabling failing providers.
    |
    */
    'circuit_breaker' => [
        'enabled' => env('TWO_FACTOR_CIRCUIT_BREAKER_ENABLED', true),
        'failure_threshold' => env('TWO_FACTOR_CIRCUIT_BREAKER_THRESHOLD', 5),
        'timeout_seconds' => env('TWO_FACTOR_CIRCUIT_BREAKER_TIMEOUT', 300), // 5 minutes
        'half_open_max_calls' => env('TWO_FACTOR_CIRCUIT_BREAKER_HALF_OPEN', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Batch Processing Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for optimizing batch operations and bulk message sending.
    |
    */
    'batch_processing' => [
        'enabled' => env('TWO_FACTOR_BATCH_ENABLED', true),
        'default_size' => env('TWO_FACTOR_BATCH_SIZE', 10),
        'max_size' => env('TWO_FACTOR_BATCH_MAX_SIZE', 100),
        'rate_limit_ms' => env('TWO_FACTOR_BATCH_RATE_LIMIT', 100), // milliseconds between batches
        'timeout_seconds' => env('TWO_FACTOR_BATCH_TIMEOUT', 300), // 5 minutes

        // Queue configuration for batch jobs
        'queue' => [
            'connection' => env('TWO_FACTOR_BATCH_QUEUE_CONNECTION', null),
            'name' => env('TWO_FACTOR_BATCH_QUEUE_NAME', 'sms'),
            'retry_after' => env('TWO_FACTOR_BATCH_RETRY_AFTER', 90),
            'max_tries' => env('TWO_FACTOR_BATCH_MAX_TRIES', 3),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Connection Pooling Configuration
    |--------------------------------------------------------------------------
    |
    | HTTP client connection pooling settings for improved performance
    | when sending multiple requests to provider APIs.
    |
    */
    'connection_pooling' => [
        'enabled' => env('TWO_FACTOR_CONNECTION_POOLING_ENABLED', true),
        'max_connections' => env('TWO_FACTOR_MAX_CONNECTIONS', 10),
        'max_idle_time' => env('TWO_FACTOR_MAX_IDLE_TIME', 30), // seconds
        'connection_timeout' => env('TWO_FACTOR_CONNECTION_TIMEOUT', 10), // seconds
        'request_timeout' => env('TWO_FACTOR_REQUEST_TIMEOUT', 30), // seconds
    ],

    /*
    |--------------------------------------------------------------------------
    | Async Processing Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for asynchronous processing of notifications and logging.
    |
    */
    'async_processing' => [
        'enabled' => env('TWO_FACTOR_ASYNC_ENABLED', true),
        'logging_queue' => env('TWO_FACTOR_LOGGING_QUEUE', 'logging'),
        'notification_queue' => env('TWO_FACTOR_NOTIFICATION_QUEUE', 'notifications'),

        // Defer non-critical operations
        'defer_logging' => env('TWO_FACTOR_DEFER_LOGGING', true),
        'defer_metrics' => env('TWO_FACTOR_DEFER_METRICS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Memory Optimization Configuration
    |--------------------------------------------------------------------------
    |
    | Settings to optimize memory usage and prevent memory leaks.
    |
    */
    'memory_optimization' => [
        'enabled' => env('TWO_FACTOR_MEMORY_OPTIMIZATION_ENABLED', true),
        'gc_probability' => env('TWO_FACTOR_GC_PROBABILITY', 10), // 10% chance
        'max_provider_instances' => env('TWO_FACTOR_MAX_PROVIDER_INSTANCES', 5),
        'clear_cache_threshold' => env('TWO_FACTOR_CLEAR_CACHE_THRESHOLD', 1000), // operations
    ],

    /*
    |--------------------------------------------------------------------------
    | Monitoring and Metrics Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for performance monitoring and metrics collection.
    |
    */
    'monitoring' => [
        'enabled' => env('TWO_FACTOR_MONITORING_ENABLED', true),
        'collect_metrics' => env('TWO_FACTOR_COLLECT_METRICS', true),
        'metrics_interval' => env('TWO_FACTOR_METRICS_INTERVAL', 60), // seconds

        // Performance thresholds for alerting
        'thresholds' => [
            'response_time_ms' => env('TWO_FACTOR_THRESHOLD_RESPONSE_TIME', 1000),
            'error_rate_percent' => env('TWO_FACTOR_THRESHOLD_ERROR_RATE', 5),
            'memory_usage_mb' => env('TWO_FACTOR_THRESHOLD_MEMORY_USAGE', 100),
        ],

        // Metrics to collect
        'collect' => [
            'response_times' => env('TWO_FACTOR_COLLECT_RESPONSE_TIMES', true),
            'error_rates' => env('TWO_FACTOR_COLLECT_ERROR_RATES', true),
            'memory_usage' => env('TWO_FACTOR_COLLECT_MEMORY_USAGE', true),
            'cache_hit_rates' => env('TWO_FACTOR_COLLECT_CACHE_HIT_RATES', true),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Debug and Profiling Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for debugging and profiling performance issues.
    |
    */
    'profiling' => [
        'enabled' => env('TWO_FACTOR_PROFILING_ENABLED', false),
        'sample_rate' => env('TWO_FACTOR_PROFILING_SAMPLE_RATE', 0.01), // 1% of requests
        'log_slow_operations' => env('TWO_FACTOR_LOG_SLOW_OPERATIONS', true),
        'slow_operation_threshold_ms' => env('TWO_FACTOR_SLOW_THRESHOLD', 500),
    ],

    /*
    |--------------------------------------------------------------------------
    | Provider-Specific Performance Settings
    |--------------------------------------------------------------------------
    |
    | Performance settings that can be applied per provider.
    |
    */
    'providers' => [
        'twilio' => [
            'connection_timeout' => env('TWO_FACTOR_TWILIO_CONNECTION_TIMEOUT', 10),
            'request_timeout' => env('TWO_FACTOR_TWILIO_REQUEST_TIMEOUT', 30),
            'max_retries' => env('TWO_FACTOR_TWILIO_MAX_RETRIES', 3),
            'retry_delay_ms' => env('TWO_FACTOR_TWILIO_RETRY_DELAY', 1000),
        ],

        'vonage' => [
            'connection_timeout' => env('TWO_FACTOR_VONAGE_CONNECTION_TIMEOUT', 10),
            'request_timeout' => env('TWO_FACTOR_VONAGE_REQUEST_TIMEOUT', 30),
            'max_retries' => env('TWO_FACTOR_VONAGE_MAX_RETRIES', 3),
            'retry_delay_ms' => env('TWO_FACTOR_VONAGE_RETRY_DELAY', 1000),
        ],

        'aws_sns' => [
            'connection_timeout' => env('TWO_FACTOR_AWS_SNS_CONNECTION_TIMEOUT', 10),
            'request_timeout' => env('TWO_FACTOR_AWS_SNS_REQUEST_TIMEOUT', 30),
            'max_retries' => env('TWO_FACTOR_AWS_SNS_MAX_RETRIES', 3),
            'retry_delay_ms' => env('TWO_FACTOR_AWS_SNS_RETRY_DELAY', 1000),
        ],
    ],
];