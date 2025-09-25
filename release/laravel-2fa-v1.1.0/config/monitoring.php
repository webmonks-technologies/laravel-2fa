<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Laravel 2FA Performance Monitoring Configuration
    |--------------------------------------------------------------------------
    |
    | This configuration defines performance thresholds and monitoring
    | settings for Laravel 2FA package.
    |
    */

    'performance' => [
        'response_time_threshold' => 200, // milliseconds
        'memory_threshold' => 50, // MB per 1000 operations
        'error_rate_threshold' => 1, // percentage
        'cache_hit_rate_threshold' => 80, // percentage
        'throughput_threshold' => 100, // operations per second
    ],

    'alerts' => [
        'critical' => [
            'response_time' => 500, // milliseconds
            'memory_usage' => 100, // MB
            'error_rate' => 5, // percentage
        ],
        'warning' => [
            'response_time' => 200, // milliseconds
            'memory_usage' => 50, // MB
            'error_rate' => 1, // percentage
        ],
    ],

    'metrics' => [
        'enabled' => env('LARAVEL_2FA_METRICS_ENABLED', true),
        'collection_interval' => 60, // seconds
        'retention_days' => 30,
    ],

    'logging' => [
        'performance_log' => env('LARAVEL_2FA_PERFORMANCE_LOG', true),
        'slow_query_threshold' => 100, // milliseconds
        'log_level' => env('LOG_LEVEL', 'info'),
    ],
];