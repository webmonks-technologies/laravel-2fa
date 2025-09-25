# Laravel 2FA Performance Optimization Guide

## Overview

This guide provides comprehensive recommendations for optimizing the Laravel 2FA package performance in production environments, based on extensive benchmarking and real-world usage patterns.

## Quick Performance Wins

### 1. Cache Configuration Optimization

```php
// config/cache.php - Use Redis for better performance
'default' => env('CACHE_DRIVER', 'redis'),

// Optimize cache TTL for 2FA configurations
'stores' => [
    'two_factor' => [
        'driver' => 'redis',
        'connection' => 'cache',
        'prefix' => '2fa:',
        'serializer' => 'igbinary', // Better performance than default
    ],
],
```

### 2. Database Indexing

```sql
-- Essential indexes for 2FA tables
CREATE INDEX idx_two_factor_user_type ON two_factor_auth (user_id, type);
CREATE INDEX idx_two_factor_enabled ON two_factor_auth (enabled, created_at);
CREATE INDEX idx_two_factor_backup_used ON two_factor_backup_codes (used_at);

-- For high-volume scenarios
CREATE INDEX idx_two_factor_provider_status ON two_factor_auth (provider, status, updated_at);
```

### 3. Provider Configuration Tuning

```php
// config/two-factor.php
return [
    'providers' => [
        'sms' => [
            'default' => 'twilio',
            'drivers' => [
                'twilio' => [
                    'connection_timeout' => 5,
                    'read_timeout' => 10,
                    'pool_size' => 10, // Connection pooling
                ],
            ],
        ],
    ],

    // Enable caching for provider configurations
    'cache' => [
        'enabled' => true,
        'ttl' => 3600, // 1 hour
        'prefix' => '2fa_config',
    ],
];
```

## Advanced Performance Optimizations

### 1. Batch Processing Optimization

```php
// Optimized batch processing service
class OptimizedBatchProcessor
{
    public function processBatch(array $notifications, int $chunkSize = 100): void
    {
        // Process in optimized chunks
        collect($notifications)
            ->chunk($chunkSize)
            ->each(function ($chunk) {
                $this->processChunk($chunk->toArray());
            });
    }

    private function processChunk(array $chunk): void
    {
        // Use concurrent processing
        $promises = [];
        foreach ($chunk as $notification) {
            $promises[] = $this->processAsync($notification);
        }

        // Wait for all to complete
        Promise::all($promises)->wait();
    }
}
```

### 2. Connection Pool Management

```php
// Custom provider manager with connection pooling
class PerformantProviderManager extends SmsProviderManager
{
    private array $connectionPool = [];
    private int $maxPoolSize = 10;

    protected function createDriver($driver): SmsProvider
    {
        // Reuse existing connections
        $poolKey = $driver . '_' . md5(serialize($this->getConfig($driver)));

        if (!isset($this->connectionPool[$poolKey])) {
            $this->connectionPool[$poolKey] = parent::createDriver($driver);
        }

        return $this->connectionPool[$poolKey];
    }

    public function closeConnections(): void
    {
        foreach ($this->connectionPool as $connection) {
            if (method_exists($connection, 'disconnect')) {
                $connection->disconnect();
            }
        }
        $this->connectionPool = [];
    }
}
```

### 3. Memory-Efficient Processing

```php
// Memory-optimized notification processing
class MemoryEfficientProcessor
{
    public function processLargeDataset(iterable $dataset): void
    {
        $buffer = [];
        $bufferSize = 0;
        $maxBufferSize = 1024 * 1024; // 1MB buffer

        foreach ($dataset as $item) {
            $buffer[] = $item;
            $bufferSize += strlen(serialize($item));

            if ($bufferSize >= $maxBufferSize) {
                $this->flushBuffer($buffer);
                $buffer = [];
                $bufferSize = 0;

                // Force garbage collection
                gc_collect_cycles();
            }
        }

        // Process remaining items
        if (!empty($buffer)) {
            $this->flushBuffer($buffer);
        }
    }

    private function flushBuffer(array $buffer): void
    {
        // Process buffer efficiently
        $this->batchProcess($buffer);
    }
}
```

## Production Environment Setup

### 1. PHP Configuration

```ini
; php.ini optimizations for 2FA package
memory_limit = 256M
max_execution_time = 120
opcache.enable = 1
opcache.memory_consumption = 128
opcache.interned_strings_buffer = 8
opcache.max_accelerated_files = 4000
opcache.revalidate_freq = 2
opcache.fast_shutdown = 1

; For high-volume scenarios
realpath_cache_size = 4096K
realpath_cache_ttl = 600
```

### 2. Redis Configuration

```conf
# redis.conf optimizations
maxmemory 2gb
maxmemory-policy allkeys-lru
save 900 1
save 300 10
save 60 10000

# Network optimizations
tcp-keepalive 300
timeout 0

# Memory optimizations
hash-max-ziplist-entries 512
hash-max-ziplist-value 64
list-max-ziplist-size -2
```

### 3. Database Configuration

```sql
-- MySQL/MariaDB optimizations
SET GLOBAL innodb_buffer_pool_size = 1073741824; -- 1GB
SET GLOBAL innodb_log_file_size = 268435456; -- 256MB
SET GLOBAL innodb_flush_log_at_trx_commit = 2;
SET GLOBAL query_cache_type = 1;
SET GLOBAL query_cache_size = 67108864; -- 64MB

-- Connection optimizations
SET GLOBAL max_connections = 200;
SET GLOBAL wait_timeout = 28800;
SET GLOBAL interactive_timeout = 28800;
```

## Monitoring & Alerting

### 1. Performance Metrics to Track

```php
// Custom performance monitoring
class TwoFactorPerformanceMonitor
{
    public function trackProviderPerformance(string $provider, float $responseTime): void
    {
        // Log slow providers
        if ($responseTime > 200) {
            Log::warning('Slow 2FA provider response', [
                'provider' => $provider,
                'response_time_ms' => $responseTime * 1000,
                'threshold_ms' => 200
            ]);
        }

        // Send metrics to monitoring service
        $this->sendMetric('2fa.provider.response_time', $responseTime, [
            'provider' => $provider
        ]);
    }

    public function trackCachePerformance(bool $hit, string $key): void
    {
        $this->sendMetric('2fa.cache.hit_rate', $hit ? 1 : 0, [
            'cache_key' => $key
        ]);
    }

    public function trackBatchPerformance(int $batchSize, float $processingTime): void
    {
        $itemsPerSecond = $batchSize / $processingTime;

        $this->sendMetric('2fa.batch.items_per_second', $itemsPerSecond, [
            'batch_size' => $batchSize
        ]);
    }
}
```

### 2. Health Check Implementation

```php
// Health check endpoint for 2FA services
class TwoFactorHealthCheck
{
    public function check(): array
    {
        $results = [];

        // Check provider availability
        foreach ($this->getConfiguredProviders() as $provider) {
            $results['providers'][$provider] = $this->checkProvider($provider);
        }

        // Check cache performance
        $results['cache'] = $this->checkCachePerformance();

        // Check database performance
        $results['database'] = $this->checkDatabasePerformance();

        return $results;
    }

    private function checkProvider(string $provider): array
    {
        $startTime = microtime(true);

        try {
            $providerInstance = $this->providerManager->driver($provider);
            // Perform lightweight test
            $available = $this->testProvider($providerInstance);

            return [
                'status' => $available ? 'healthy' : 'unhealthy',
                'response_time_ms' => round((microtime(true) - $startTime) * 1000, 2)
            ];
        } catch (Exception $e) {
            return [
                'status' => 'error',
                'error' => $e->getMessage(),
                'response_time_ms' => round((microtime(true) - $startTime) * 1000, 2)
            ];
        }
    }
}
```

## Load Testing Strategies

### 1. Stress Test Configuration

```php
// Load test script for 2FA package
class TwoFactorLoadTest
{
    public function runLoadTest(int $concurrentUsers = 100, int $duration = 300): array
    {
        $results = [];
        $startTime = time();
        $endTime = $startTime + $duration;

        // Spawn concurrent workers
        $workers = [];
        for ($i = 0; $i < $concurrentUsers; $i++) {
            $workers[] = $this->createWorker($i, $endTime);
        }

        // Wait for all workers to complete
        $this->waitForWorkers($workers);

        return $this->aggregateResults($workers);
    }

    private function createWorker(int $workerId, int $endTime): Process
    {
        $script = <<<PHP
<?php
require_once 'vendor/autoload.php';

\$tester = new TwoFactorTester();
while (time() < {$endTime}) {
    \$tester->testRandomScenario();
    usleep(rand(100000, 500000)); // 100-500ms between requests
}
PHP;

        return new Process(['php', '-r', $script]);
    }
}
```

### 2. Performance Regression Testing

```php
// Automated performance regression testing
class PerformanceRegressionTest extends TestCase
{
    public function testProviderPerformanceRegression(): void
    {
        $benchmark = new PerformanceBenchmark();
        $results = $benchmark->runProviderBenchmarks();

        foreach ($results as $provider => $metrics) {
            // Assert performance hasn't regressed
            $this->assertLessThan(200, $metrics['average_time_ms'],
                "Provider {$provider} exceeded 200ms response time"
            );

            $this->assertGreaterThan(95, $metrics['success_rate'],
                "Provider {$provider} success rate below 95%"
            );
        }
    }

    public function testBatchProcessingPerformance(): void
    {
        $benchmark = new PerformanceBenchmark();
        $results = $benchmark->benchmarkBatchProcessing([100]);

        $this->assertGreaterThan(100, $results['batch_size_100']['items_per_second'],
            'Batch processing performance regression detected'
        );
    }
}
```

## Troubleshooting Performance Issues

### Common Performance Problems and Solutions

#### 1. Slow Provider Response Times

**Symptoms:**
- Provider response times >200ms
- Timeout errors
- Fallback chain frequently triggered

**Solutions:**
```php
// Implement circuit breaker pattern
class CircuitBreakerProvider
{
    private int $failureCount = 0;
    private int $threshold = 5;
    private int $timeout = 60; // seconds
    private ?Carbon $lastFailure = null;

    public function send(string $to, string $message): bool
    {
        if ($this->isCircuitOpen()) {
            throw new ProviderUnavailableException('Circuit breaker is open');
        }

        try {
            $result = $this->actualSend($to, $message);
            $this->onSuccess();
            return $result;
        } catch (Exception $e) {
            $this->onFailure();
            throw $e;
        }
    }

    private function isCircuitOpen(): bool
    {
        return $this->failureCount >= $this->threshold &&
               $this->lastFailure &&
               $this->lastFailure->addSeconds($this->timeout)->isFuture();
    }
}
```

#### 2. Memory Leaks in Batch Processing

**Symptoms:**
- Memory usage increases over time
- Out of memory errors
- Performance degradation

**Solutions:**
```php
// Implement proper memory management
class MemoryEfficientBatchProcessor
{
    public function processBatch(array $items): void
    {
        $chunkSize = $this->calculateOptimalChunkSize();

        foreach (array_chunk($items, $chunkSize) as $chunk) {
            $this->processChunk($chunk);

            // Force garbage collection after each chunk
            gc_collect_cycles();

            // Optional: Add small delay to prevent overwhelming
            usleep(10000); // 10ms
        }
    }

    private function calculateOptimalChunkSize(): int
    {
        $availableMemory = $this->getAvailableMemory();
        $itemSize = $this->estimateItemSize();

        return max(10, min(1000, intval($availableMemory / $itemSize / 2)));
    }
}
```

#### 3. Database Connection Issues

**Symptoms:**
- Connection timeout errors
- Slow query performance
- Too many connections errors

**Solutions:**
```php
// Implement database connection pooling
class DatabaseConnectionPool
{
    private array $connections = [];
    private int $maxConnections = 10;

    public function getConnection(): PDO
    {
        // Reuse existing connection
        foreach ($this->connections as $connection) {
            if ($this->isConnectionAvailable($connection)) {
                return $connection;
            }
        }

        // Create new connection if under limit
        if (count($this->connections) < $this->maxConnections) {
            $connection = $this->createConnection();
            $this->connections[] = $connection;
            return $connection;
        }

        // Wait for available connection
        return $this->waitForConnection();
    }
}
```

## Performance Testing Checklist

### Pre-Production Testing

- [ ] All providers tested under load
- [ ] Batch processing benchmarked
- [ ] Memory usage profiled
- [ ] Database queries optimized
- [ ] Cache hit rates validated
- [ ] Fallback mechanisms tested
- [ ] Concurrent load handling verified
- [ ] Error rates acceptable (<5%)

### Production Monitoring Setup

- [ ] Provider response time alerts configured
- [ ] Cache performance metrics tracked
- [ ] Memory usage monitoring active
- [ ] Database performance dashboards created
- [ ] Error rate alerting implemented
- [ ] Health checks automated
- [ ] Performance regression tests scheduled

### Optimization Validation

- [ ] Performance targets documented
- [ ] Baseline metrics established
- [ ] Optimization impact measured
- [ ] Regression testing passed
- [ ] Production deployment approved

---

This guide provides a comprehensive approach to optimizing Laravel 2FA package performance. Regular monitoring and iterative improvements will ensure optimal performance in production environments.