<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Broadcaster
    |--------------------------------------------------------------------------
    |
    | This option controls the default broadcaster that will be used by the
    | framework when an event needs to be broadcast. You may set this to
    | any of the connections defined in the "connections" array below.
    |
    */

    'default' => env('BROADCAST_DRIVER', 'pusher'),

    /*
    |--------------------------------------------------------------------------
    | Broadcast Connections
    |--------------------------------------------------------------------------
    |
    | Here you may define all of the broadcast connections that will be used
    | to broadcast events to other systems or over websockets. Samples of
    | each available type of connection are provided inside this array.
    |
    */

    'connections' => [

        'pusher' => [
            'driver' => 'pusher',
            'key' => env('PUSHER_APP_KEY'),
            'secret' => env('PUSHER_APP_SECRET'),
            'app_id' => env('PUSHER_APP_ID'),
            'options' => [
                'cluster' => env('PUSHER_APP_CLUSTER'),
                'encrypted' => env('PUSHER_ENCRYPTED', true),
                'host' => env('PUSHER_HOST', 'api.pusherapp.com'),
                'port' => env('PUSHER_PORT', 443),
                'scheme' => env('PUSHER_SCHEME', 'https'),
                'curl_options' => [
                    CURLOPT_SSL_VERIFYHOST => 0,
                    CURLOPT_SSL_VERIFYPEER => 0,
                ],
            ],
            'client_options' => [
                // Guzzle client options: https://docs.guzzlephp.org/en/stable/request-options.html
            ],
        ],

        'ably' => [
            'driver' => 'ably',
            'key' => env('ABLY_KEY'),
        ],

        'redis' => [
            'driver' => 'redis',
            'connection' => 'default',
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

        // Custom WebMonks 2FA WebSocket configuration
        'websocket' => [
            'driver' => 'pusher',
            'key' => env('WM2FA_WEBSOCKET_KEY', env('PUSHER_APP_KEY')),
            'secret' => env('WM2FA_WEBSOCKET_SECRET', env('PUSHER_APP_SECRET')),
            'app_id' => env('WM2FA_WEBSOCKET_APP_ID', env('PUSHER_APP_ID')),
            'options' => [
                'cluster' => env('WM2FA_WEBSOCKET_CLUSTER', env('PUSHER_APP_CLUSTER', 'mt1')),
                'encrypted' => env('WM2FA_WEBSOCKET_ENCRYPTED', true),
                'host' => env('WM2FA_WEBSOCKET_HOST', env('PUSHER_HOST', 'api.pusherapp.com')),
                'port' => env('WM2FA_WEBSOCKET_PORT', env('PUSHER_PORT', 443)),
                'scheme' => env('WM2FA_WEBSOCKET_SCHEME', env('PUSHER_SCHEME', 'https')),
                'timeout' => 30,
                'curl_options' => [
                    CURLOPT_SSL_VERIFYHOST => 0,
                    CURLOPT_SSL_VERIFYPEER => 0,
                    CURLOPT_TIMEOUT => 30,
                    CURLOPT_CONNECTTIMEOUT => 10,
                ],
            ],
            // Channel prefix for tenant isolation
            'channel_prefix' => env('WM2FA_CHANNEL_PREFIX', 'wm2fa'),
            // Maximum concurrent connections per tenant
            'max_connections_per_tenant' => env('WM2FA_MAX_CONNECTIONS_PER_TENANT', 100),
            // Authentication timeout
            'auth_timeout' => env('WM2FA_WEBSOCKET_AUTH_TIMEOUT', 10),
        ],

        // Server-Sent Events fallback
        'sse' => [
            'driver' => 'sse',
            'endpoint' => '/api/v2/events/stream',
            'max_connections' => env('WM2FA_SSE_MAX_CONNECTIONS', 1000),
            'keepalive_interval' => env('WM2FA_SSE_KEEPALIVE_INTERVAL', 30),
            'reconnect_time' => env('WM2FA_SSE_RECONNECT_TIME', 3000),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | WebMonks 2FA Broadcasting Channels
    |--------------------------------------------------------------------------
    |
    | Define the channels used for broadcasting 2FA events
    |
    */

    'channels' => [
        'two_factor_events' => [
            'private' => true,
            'tenant_isolated' => true,
            'auth_required' => true,
            'rate_limited' => true,
            'max_listeners' => 10, // per user
        ],
        'audit_events' => [
            'private' => true,
            'tenant_isolated' => true,
            'auth_required' => true,
            'role_required' => ['admin', 'audit-viewer'],
            'rate_limited' => true,
            'max_listeners' => 5,
        ],
        'webhook_events' => [
            'private' => true,
            'tenant_isolated' => true,
            'auth_required' => true,
            'role_required' => ['admin', 'webhook-manager'],
            'rate_limited' => true,
            'max_listeners' => 3,
        ],
        'analytics_events' => [
            'private' => true,
            'tenant_isolated' => true,
            'auth_required' => true,
            'role_required' => ['admin', 'analytics-viewer'],
            'rate_limited' => true,
            'max_listeners' => 5,
        ],
        'system_status' => [
            'public' => true,
            'tenant_isolated' => false,
            'auth_required' => false,
            'rate_limited' => true,
            'max_listeners' => 1000,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Broadcasting Security
    |--------------------------------------------------------------------------
    |
    | Security settings for WebSocket broadcasting
    |
    */

    'security' => [
        // Enable channel authentication
        'authenticate_channels' => env('WM2FA_AUTHENTICATE_CHANNELS', true),

        // JWT token expiry for WebSocket authentication (seconds)
        'websocket_token_ttl' => env('WM2FA_WEBSOCKET_TOKEN_TTL', 3600),

        // Maximum message size (bytes)
        'max_message_size' => env('WM2FA_MAX_MESSAGE_SIZE', 65536),

        // Rate limiting for WebSocket connections
        'rate_limit' => [
            'connections_per_minute' => env('WM2FA_WS_CONNECTIONS_PER_MINUTE', 60),
            'messages_per_minute' => env('WM2FA_WS_MESSAGES_PER_MINUTE', 120),
            'subscriptions_per_user' => env('WM2FA_WS_SUBSCRIPTIONS_PER_USER', 20),
        ],

        // CORS settings for WebSocket
        'cors' => [
            'allowed_origins' => env('WM2FA_WS_ALLOWED_ORIGINS', '*'),
            'allowed_methods' => ['GET', 'POST', 'OPTIONS'],
            'allowed_headers' => ['Content-Type', 'Authorization', 'X-Requested-With', 'X-Tenant-ID'],
            'allow_credentials' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Event Filtering
    |--------------------------------------------------------------------------
    |
    | Configuration for event filtering and routing
    |
    */

    'event_filtering' => [
        // Enable event filtering based on user permissions
        'filter_by_permissions' => env('WM2FA_FILTER_BY_PERMISSIONS', true),

        // Enable tenant isolation for all events
        'enforce_tenant_isolation' => env('WM2FA_ENFORCE_TENANT_ISOLATION', true),

        // Log filtered events for debugging
        'log_filtered_events' => env('WM2FA_LOG_FILTERED_EVENTS', false),

        // Event priority levels
        'priority_levels' => [
            'critical' => ['two_factor_failed', 'api_key_revoked', 'security_breach'],
            'high' => ['two_factor_verified', 'webhook_triggered', 'rate_limit_exceeded'],
            'medium' => ['two_factor_enabled', 'two_factor_disabled', 'api_key_created'],
            'low' => ['analytics_updated', 'usage_tracked', 'report_generated'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Performance Settings
    |--------------------------------------------------------------------------
    |
    | Performance and scaling configuration
    |
    */

    'performance' => [
        // Enable message batching
        'batch_messages' => env('WM2FA_BATCH_MESSAGES', true),

        // Batch size (number of messages)
        'batch_size' => env('WM2FA_BATCH_SIZE', 10),

        // Batch timeout (milliseconds)
        'batch_timeout' => env('WM2FA_BATCH_TIMEOUT', 100),

        // Enable message compression
        'compress_messages' => env('WM2FA_COMPRESS_MESSAGES', true),

        // Connection pooling
        'connection_pool_size' => env('WM2FA_CONNECTION_POOL_SIZE', 20),

        // Keep-alive interval (seconds)
        'keepalive_interval' => env('WM2FA_KEEPALIVE_INTERVAL', 30),

        // Message queue settings
        'queue' => [
            'connection' => env('WM2FA_BROADCAST_QUEUE_CONNECTION', 'redis'),
            'queue' => env('WM2FA_BROADCAST_QUEUE', 'broadcasting'),
            'retry_after' => env('WM2FA_BROADCAST_RETRY_AFTER', 90),
            'block_for' => env('WM2FA_BROADCAST_BLOCK_FOR', 0),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Monitoring and Metrics
    |--------------------------------------------------------------------------
    |
    | Broadcasting monitoring configuration
    |
    */

    'monitoring' => [
        // Enable metrics collection
        'collect_metrics' => env('WM2FA_COLLECT_BROADCAST_METRICS', true),

        // Metrics retention (days)
        'metrics_retention_days' => env('WM2FA_METRICS_RETENTION_DAYS', 30),

        // Alert thresholds
        'alerts' => [
            'connection_threshold' => env('WM2FA_CONNECTION_ALERT_THRESHOLD', 1000),
            'error_rate_threshold' => env('WM2FA_ERROR_RATE_THRESHOLD', 5), // percentage
            'response_time_threshold' => env('WM2FA_RESPONSE_TIME_THRESHOLD', 1000), // milliseconds
        ],

        // Health check endpoint
        'health_check_endpoint' => '/api/v2/broadcasting/health',

        // Status dashboard
        'status_dashboard' => env('WM2FA_BROADCAST_STATUS_DASHBOARD', true),
    ],

];