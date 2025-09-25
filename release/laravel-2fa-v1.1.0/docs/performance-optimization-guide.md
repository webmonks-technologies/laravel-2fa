# Laravel 2FA Performance Optimization Guide

## Database Optimization

### Recommended Indexes
```sql
-- 2FA authentication table
CREATE INDEX idx_2fa_user_enabled ON two_factor_authentications(user_id, enabled);
CREATE INDEX idx_2fa_methods ON two_factor_authentications(user_id, methods);

-- 2FA codes table
CREATE INDEX idx_2fa_codes_lookup ON two_factor_codes(user_id, expires_at);
CREATE INDEX idx_2fa_codes_cleanup ON two_factor_codes(expires_at);

-- Trusted devices table
CREATE INDEX idx_trusted_devices_lookup ON two_factor_trusted_devices(user_id, device_fingerprint);
CREATE INDEX idx_trusted_devices_cleanup ON two_factor_trusted_devices(expires_at);
```

### Query Optimization
- Use eager loading for related 2FA data
- Implement query result caching for frequently accessed data
- Regular cleanup of expired codes and sessions

## Cache Optimization

### Redis Configuration
```php
'redis' => [
    'client' => env('REDIS_CLIENT', 'phpredis'),
    'options' => [
        'cluster' => env('REDIS_CLUSTER', 'redis'),
        'prefix' => env('REDIS_PREFIX', Str::slug(env('APP_NAME', 'laravel'), '_').'_database_'),
    ],
    'default' => [
        'url' => env('REDIS_URL'),
        'host' => env('REDIS_HOST', '127.0.0.1'),
        'password' => env('REDIS_PASSWORD', null),
        'port' => env('REDIS_PORT', '6379'),
        'database' => env('REDIS_DB', '0'),
        'serializer' => Redis::SERIALIZER_IGBINARY,
        'compression' => Redis::COMPRESSION_LZ4,
    ],
],
```

### Cache Strategy
- Cache 2FA settings per user (TTL: 1 hour)
- Cache provider configurations (TTL: 24 hours)
- Cache rate limiting data (TTL: 15 minutes)

## Memory Optimization

### PHP Configuration
```ini
memory_limit = 256M
opcache.enable = 1
opcache.memory_consumption = 128
opcache.interned_strings_buffer = 8
opcache.max_accelerated_files = 4000
opcache.revalidate_freq = 2
opcache.fast_shutdown = 1
```

### Application Level
- Use lazy loading for 2FA components
- Implement object pooling for frequently used classes
- Regular garbage collection in long-running processes

## Queue Optimization

### Worker Configuration
```php
// Queue worker optimization
'queue' => [
    'connections' => [
        'redis' => [
            'driver' => 'redis',
            'connection' => 'default',
            'queue' => env('REDIS_QUEUE', 'default'),
            'retry_after' => 90,
            'block_for' => 5,
            'after_commit' => false,
        ],
    ],
],
```

### Horizon Configuration
```php
// config/horizon.php
'environments' => [
    'production' => [
        'supervisor-1' => [
            'connection' => 'redis',
            'queue' => ['default', '2fa-notifications'],
            'balance' => 'auto',
            'processes' => 10,
            'tries' => 3,
            'nice' => 0,
        ],
    ],
],
```

## Provider Optimization

### SMS Provider Configuration
```php
'providers' => [
    'sms' => [
        'twilio' => [
            'timeout' => 5,
            'connection_timeout' => 2,
            'retry_attempts' => 2,
        ],
    ],
],
```

### Connection Pooling
- Implement HTTP connection pooling for external providers
- Use persistent connections where available
- Configure appropriate timeouts

## Monitoring and Profiling

### Performance Monitoring
```php
// Enable performance monitoring
config(['laravel-2fa.monitoring.enabled' => true]);

// Custom performance middleware
class PerformanceMonitoringMiddleware
{
    public function handle($request, Closure $next)
    {
        $start = microtime(true);
        $response = $next($request);
        $duration = (microtime(true) - $start) * 1000;

        if ($duration > config('laravel-2fa.monitoring.threshold', 200)) {
            Log::warning('Slow 2FA operation detected', [
                'duration' => $duration,
                'route' => $request->route()->getName(),
            ]);
        }

        return $response;
    }
}
```

## Load Balancing

### Session Management
```php
// Configure session driver for load balancing
'session' => [
    'driver' => env('SESSION_DRIVER', 'redis'),
    'lifetime' => 120,
    'expire_on_close' => false,
    'encrypt' => false,
    'files' => storage_path('framework/sessions'),
    'connection' => null,
    'table' => 'sessions',
    'store' => null,
    'lottery' => [2, 100],
    'cookie' => env('SESSION_COOKIE', 'laravel_session'),
    'path' => '/',
    'domain' => env('SESSION_DOMAIN', null),
    'secure' => env('SESSION_SECURE_COOKIE', false),
    'http_only' => true,
    'same_site' => 'lax',
],
```

## Production Deployment

### Caching
```bash
# Optimize application caches
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Optimize Composer autoloader
composer install --optimize-autoloader --no-dev
```

### Environment Variables
```env
# Performance optimizations
APP_ENV=production
APP_DEBUG=false
LOG_LEVEL=error

# Cache configuration
CACHE_DRIVER=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis

# Database optimization
DB_SLOW_QUERY_TIME=1000
DB_LOG_QUERIES=false

# 2FA specific
LARAVEL_2FA_CACHE_TTL=3600
LARAVEL_2FA_RATE_LIMIT=5
LARAVEL_2FA_CODE_EXPIRY=300
```

## Performance Testing

### Regular Benchmarking
```bash
# Run performance benchmarks
php artisan test tests/Performance/ComprehensivePerformanceBenchmarkSuite.php

# Monitor performance over time
php artisan 2fa:performance-test --iterations=1000 --concurrent=50
```

### Continuous Monitoring
- Set up performance regression tests in CI/CD
- Monitor key metrics in production
- Alert on performance threshold breaches