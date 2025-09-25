# Analytics Dashboard Architecture Specification
## Laravel 2FA v1.2 Enterprise

## Overview

The Analytics Dashboard provides enterprise customers with comprehensive insights into 2FA usage, security events, performance metrics, and user behavior patterns. This specification details the complete analytics architecture, including real-time data processing, visualization components, and API design.

## Analytics Architecture

### High-Level Architecture

```mermaid
graph TB
    A[2FA Events] --> B[Event Collector]
    B --> C[Real-time Processor]
    B --> D[Batch Processor]

    C --> E[Redis Stream]
    E --> F[WebSocket Server]
    F --> G[Dashboard Frontend]

    D --> H[ClickHouse/TimeScale]
    H --> I[Analytics API]
    I --> G

    C --> J[Alert Engine]
    J --> K[Notification System]

    H --> L[Export Service]
    L --> M[Report Generation]
```

### Data Flow Architecture

```mermaid
sequenceDiagram
    participant User as User Action
    participant App as Laravel App
    participant Collector as Event Collector
    participant Stream as Redis Stream
    participant WS as WebSocket Server
    participant DB as Analytics DB
    participant Dashboard as Dashboard UI

    User->>App: 2FA Action
    App->>Collector: Emit Event

    par Real-time Processing
        Collector->>Stream: Push Event
        Stream->>WS: Stream Update
        WS->>Dashboard: Live Update
    and Batch Processing
        Collector->>DB: Store Event
        DB->>Dashboard: Historical Data
    end
```

## Event Collection System

### Event Collector Service
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Analytics;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use WebMonks\Laravel2FA\Models\Tenant;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;

class EventCollector
{
    public function __construct(
        protected AnalyticsRepository $repository,
        protected RealTimeProcessor $realTimeProcessor,
        protected AlertEngine $alertEngine,
        protected array $config
    ) {}

    /**
     * Collect and process a 2FA event.
     */
    public function collect(
        Tenant $tenant,
        string $eventType,
        array $data,
        ?TwoFactorAuthenticatable $user = null
    ): void {
        try {
            $event = $this->createEvent($tenant, $eventType, $data, $user);

            // Real-time processing (async)
            $this->realTimeProcessor->process($event);

            // Batch storage (async)
            $this->repository->store($event);

            // Alert processing (async)
            if ($this->isAlertableEvent($eventType)) {
                $this->alertEngine->process($event);
            }

            Log::info('Analytics event collected', [
                'tenant_id' => $tenant->id,
                'event_type' => $eventType,
                'user_id' => $user?->getTwoFactorAuthenticatableId(),
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to collect analytics event', [
                'tenant_id' => $tenant->id,
                'event_type' => $eventType,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Create standardized event object.
     */
    protected function createEvent(
        Tenant $tenant,
        string $eventType,
        array $data,
        ?TwoFactorAuthenticatable $user
    ): AnalyticsEvent {
        $context = $this->enrichContext($data);

        return new AnalyticsEvent([
            'id' => Str::uuid(),
            'tenant_id' => $tenant->id,
            'event_type' => $eventType,
            'timestamp' => now(),
            'user_id' => $user?->getTwoFactorAuthenticatableId(),
            'user_type' => $user ? get_class($user) : null,
            'session_id' => session()->getId(),
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
            'method' => $data['method'] ?? null,
            'success' => $data['success'] ?? false,
            'duration_ms' => $data['duration_ms'] ?? null,
            'error_code' => $data['error_code'] ?? null,
            'error_message' => $data['error_message'] ?? null,
            'context' => $context,
            'metadata' => $data['metadata'] ?? [],
        ]);
    }

    /**
     * Enrich event context with additional data.
     */
    protected function enrichContext(array $data): array
    {
        $request = request();

        return array_merge([
            'timestamp' => now()->toISOString(),
            'server_name' => config('app.name'),
            'environment' => config('app.env'),
            'version' => '1.2.0',
            'request_id' => $request?->header('X-Request-ID') ?? Str::uuid(),
            'tenant_subdomain' => $request?->header('X-Tenant-Subdomain'),
            'device_fingerprint' => $data['device_fingerprint'] ?? null,
            'geolocation' => $this->getGeolocation($request?->ip()),
        ], $data['context'] ?? []);
    }

    /**
     * Get geolocation from IP address.
     */
    protected function getGeolocation(?string $ip): ?array
    {
        if (!$ip || !$this->config['geolocation_enabled']) {
            return null;
        }

        try {
            // Use a geolocation service (e.g., MaxMind GeoIP2)
            return app('geolocation')->lookup($ip);
        } catch (\Exception $e) {
            Log::debug('Geolocation lookup failed', ['ip' => $ip, 'error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Check if event type should trigger alerts.
     */
    protected function isAlertableEvent(string $eventType): bool
    {
        return in_array($eventType, [
            '2fa_failed_attempts',
            '2fa_account_locked',
            '2fa_suspicious_activity',
            '2fa_security_incident',
            'webauthn_registration_failed',
            'sms_delivery_failed',
        ]);
    }
}
```

### Analytics Event Model
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Analytics;

use Illuminate\Support\Carbon;

class AnalyticsEvent
{
    public readonly string $id;
    public readonly int $tenant_id;
    public readonly string $event_type;
    public readonly Carbon $timestamp;
    public readonly ?int $user_id;
    public readonly ?string $user_type;
    public readonly ?string $session_id;
    public readonly ?string $ip_address;
    public readonly ?string $user_agent;
    public readonly ?string $method;
    public readonly bool $success;
    public readonly ?int $duration_ms;
    public readonly ?string $error_code;
    public readonly ?string $error_message;
    public readonly array $context;
    public readonly array $metadata;

    public function __construct(array $data)
    {
        $this->id = $data['id'];
        $this->tenant_id = $data['tenant_id'];
        $this->event_type = $data['event_type'];
        $this->timestamp = $data['timestamp'];
        $this->user_id = $data['user_id'];
        $this->user_type = $data['user_type'];
        $this->session_id = $data['session_id'];
        $this->ip_address = $data['ip_address'];
        $this->user_agent = $data['user_agent'];
        $this->method = $data['method'];
        $this->success = $data['success'];
        $this->duration_ms = $data['duration_ms'];
        $this->error_code = $data['error_code'];
        $this->error_message = $data['error_message'];
        $this->context = $data['context'];
        $this->metadata = $data['metadata'];
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'event_type' => $this->event_type,
            'timestamp' => $this->timestamp->toISOString(),
            'user_id' => $this->user_id,
            'user_type' => $this->user_type,
            'session_id' => $this->session_id,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'method' => $this->method,
            'success' => $this->success,
            'duration_ms' => $this->duration_ms,
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'context' => $this->context,
            'metadata' => $this->metadata,
        ];
    }
}
```

## Real-Time Processing

### Real-Time Processor
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Analytics;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Event;
use WebMonks\Laravel2FA\Events\RealTimeAnalyticsEvent;

class RealTimeProcessor
{
    public function __construct(
        protected string $streamName = '2fa:analytics:stream',
        protected int $maxStreamLength = 10000
    ) {}

    /**
     * Process event for real-time updates.
     */
    public function process(AnalyticsEvent $event): void
    {
        try {
            // Add to Redis stream for real-time consumption
            $this->addToStream($event);

            // Update real-time counters
            $this->updateCounters($event);

            // Broadcast to WebSocket clients
            $this->broadcastUpdate($event);

            // Update real-time dashboard metrics
            $this->updateDashboardMetrics($event);

        } catch (\Exception $e) {
            Log::error('Real-time processing failed', [
                'event_id' => $event->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Add event to Redis stream.
     */
    protected function addToStream(AnalyticsEvent $event): void
    {
        $streamKey = "{$this->streamName}:{$event->tenant_id}";

        Redis::xadd(
            $streamKey,
            '*', // Auto-generate ID
            $event->toArray()
        );

        // Trim stream to prevent memory issues
        Redis::xtrim($streamKey, 'MAXLEN', '~', $this->maxStreamLength);
    }

    /**
     * Update real-time counters.
     */
    protected function updateCounters(AnalyticsEvent $event): void
    {
        $tenantPrefix = "2fa:realtime:{$event->tenant_id}";
        $minute = $event->timestamp->format('Y-m-d:H:i');

        // Increment counters with expiration
        Redis::pipeline(function ($pipe) use ($tenantPrefix, $minute, $event) {
            // Total events per minute
            $pipe->incr("{$tenantPrefix}:events:{$minute}");
            $pipe->expire("{$tenantPrefix}:events:{$minute}", 3600); // 1 hour

            // Success/failure counters
            $status = $event->success ? 'success' : 'failure';
            $pipe->incr("{$tenantPrefix}:{$status}:{$minute}");
            $pipe->expire("{$tenantPrefix}:{$status}:{$minute}", 3600);

            // Method-specific counters
            if ($event->method) {
                $pipe->incr("{$tenantPrefix}:method:{$event->method}:{$minute}");
                $pipe->expire("{$tenantPrefix}:method:{$event->method}:{$minute}", 3600);
            }

            // Active users (using HyperLogLog for cardinality estimation)
            if ($event->user_id) {
                $pipe->pfadd("{$tenantPrefix}:active_users:{$minute}", $event->user_id);
                $pipe->expire("{$tenantPrefix}:active_users:{$minute}", 3600);
            }
        });
    }

    /**
     * Broadcast update to WebSocket clients.
     */
    protected function broadcastUpdate(AnalyticsEvent $event): void
    {
        Event::dispatch(new RealTimeAnalyticsEvent($event));
    }

    /**
     * Update dashboard metrics cache.
     */
    protected function updateDashboardMetrics(AnalyticsEvent $event): void
    {
        $cacheKey = "dashboard:metrics:{$event->tenant_id}";
        $metrics = Cache::get($cacheKey, []);

        // Update current metrics
        $metrics['last_updated'] = now()->toISOString();
        $metrics['total_events'] = ($metrics['total_events'] ?? 0) + 1;

        if ($event->success) {
            $metrics['successful_events'] = ($metrics['successful_events'] ?? 0) + 1;
        } else {
            $metrics['failed_events'] = ($metrics['failed_events'] ?? 0) + 1;
        }

        // Method distribution
        if ($event->method) {
            $metrics['method_distribution'][$event->method] =
                ($metrics['method_distribution'][$event->method] ?? 0) + 1;
        }

        // Performance metrics
        if ($event->duration_ms) {
            $metrics['performance']['total_duration'] =
                ($metrics['performance']['total_duration'] ?? 0) + $event->duration_ms;
            $metrics['performance']['count'] = ($metrics['performance']['count'] ?? 0) + 1;
            $metrics['performance']['average'] =
                $metrics['performance']['total_duration'] / $metrics['performance']['count'];
        }

        Cache::put($cacheKey, $metrics, 300); // 5 minutes
    }
}
```

## Database Schema Design

### ClickHouse Schema (Recommended for Analytics)
```sql
-- Events table (main analytics data)
CREATE TABLE two_factor_events (
    id String,
    tenant_id UInt32,
    event_type LowCardinality(String),
    timestamp DateTime64(3),
    date Date MATERIALIZED toDate(timestamp),
    hour UInt8 MATERIALIZED toHour(timestamp),

    -- User Information
    user_id Nullable(UInt64),
    user_type LowCardinality(Nullable(String)),
    session_id Nullable(String),

    -- Request Information
    ip_address Nullable(IPv4),
    user_agent Nullable(String),
    request_id Nullable(String),

    -- 2FA Specific
    method LowCardinality(Nullable(String)),
    success UInt8,
    duration_ms Nullable(UInt32),
    error_code LowCardinality(Nullable(String)),
    error_message Nullable(String),

    -- Context
    device_fingerprint Nullable(String),
    geolocation Nested(
        country LowCardinality(String),
        region LowCardinality(String),
        city LowCardinality(String),
        latitude Nullable(Float32),
        longitude Nullable(Float32)
    ),

    -- Metadata (JSON)
    metadata String DEFAULT '{}',
    context String DEFAULT '{}'

) ENGINE = MergeTree()
PARTITION BY toYYYYMM(timestamp)
ORDER BY (tenant_id, timestamp, event_type)
SETTINGS index_granularity = 8192;

-- Materialized views for common aggregations
CREATE MATERIALIZED VIEW two_factor_hourly_stats
ENGINE = SummingMergeTree()
PARTITION BY toYYYYMM(timestamp)
ORDER BY (tenant_id, date, hour, event_type, method)
AS SELECT
    tenant_id,
    date,
    hour,
    event_type,
    method,
    count() as total_events,
    sum(success) as successful_events,
    sum(duration_ms) as total_duration_ms,
    uniq(user_id) as unique_users,
    uniq(ip_address) as unique_ips,
    uniq(session_id) as unique_sessions
FROM two_factor_events
GROUP BY tenant_id, date, hour, event_type, method;

CREATE MATERIALIZED VIEW two_factor_daily_stats
ENGINE = SummingMergeTree()
PARTITION BY toYYYYMM(date)
ORDER BY (tenant_id, date, event_type, method)
AS SELECT
    tenant_id,
    date,
    event_type,
    method,
    count() as total_events,
    sum(success) as successful_events,
    sum(duration_ms) as total_duration_ms,
    uniq(user_id) as unique_users,
    uniq(ip_address) as unique_ips,
    avgIf(duration_ms, duration_ms > 0) as avg_duration_ms,
    quantileIf(0.5)(duration_ms, duration_ms > 0) as median_duration_ms,
    quantileIf(0.95)(duration_ms, duration_ms > 0) as p95_duration_ms
FROM two_factor_events
GROUP BY tenant_id, date, event_type, method;
```

### MySQL/PostgreSQL Alternative Schema
```sql
-- For customers without ClickHouse
CREATE TABLE two_factor_analytics (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    event_type VARCHAR(50) NOT NULL,
    event_timestamp TIMESTAMP(3) NOT NULL,

    -- User Information
    user_id BIGINT UNSIGNED NULL,
    user_type VARCHAR(255) NULL,
    session_id VARCHAR(255) NULL,

    -- Request Information
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,

    -- 2FA Specific
    method VARCHAR(50) NULL,
    success BOOLEAN DEFAULT FALSE,
    duration_ms INT UNSIGNED NULL,
    error_code VARCHAR(50) NULL,
    error_message TEXT NULL,

    -- Metadata
    metadata JSON NULL,

    -- Partitioning helper
    partition_date DATE GENERATED ALWAYS AS (DATE(event_timestamp)) STORED,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    -- Indexes
    INDEX idx_tenant_timestamp (tenant_id, event_timestamp),
    INDEX idx_partition_date (partition_date),
    INDEX idx_event_type (event_type),
    INDEX idx_method (method),
    INDEX idx_success (success),
    INDEX idx_user_id (user_id),

    -- Foreign Keys
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Partitioning by month (MySQL 8.0+)
ALTER TABLE two_factor_analytics
PARTITION BY RANGE (YEAR(event_timestamp) * 100 + MONTH(event_timestamp)) (
    PARTITION p202501 VALUES LESS THAN (202502),
    PARTITION p202502 VALUES LESS THAN (202503),
    -- ... add more partitions as needed
    PARTITION p202512 VALUES LESS THAN (202601),
    PARTITION pmax VALUES LESS THAN MAXVALUE
);
```

## Analytics Repository

### Analytics Repository Implementation
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Repositories;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use WebMonks\Laravel2FA\Analytics\AnalyticsEvent;
use WebMonks\Laravel2FA\Models\Tenant;

class AnalyticsRepository
{
    public function __construct(
        protected string $connectionName = 'analytics',
        protected bool $useClickHouse = false
    ) {}

    /**
     * Store analytics event.
     */
    public function store(AnalyticsEvent $event): void
    {
        if ($this->useClickHouse) {
            $this->storeToClickHouse($event);
        } else {
            $this->storeToSQL($event);
        }
    }

    /**
     * Get dashboard metrics for tenant.
     */
    public function getDashboardMetrics(Tenant $tenant, array $filters = []): array
    {
        $cacheKey = "dashboard:metrics:{$tenant->id}:" . md5(serialize($filters));

        return Cache::remember($cacheKey, 300, function () use ($tenant, $filters) {
            return [
                'overview' => $this->getOverviewMetrics($tenant, $filters),
                'usage_trends' => $this->getUsageTrends($tenant, $filters),
                'success_rates' => $this->getSuccessRates($tenant, $filters),
                'method_distribution' => $this->getMethodDistribution($tenant, $filters),
                'performance_metrics' => $this->getPerformanceMetrics($tenant, $filters),
                'security_events' => $this->getSecurityEvents($tenant, $filters),
                'geographic_distribution' => $this->getGeographicDistribution($tenant, $filters),
                'top_errors' => $this->getTopErrors($tenant, $filters),
            ];
        });
    }

    /**
     * Get overview metrics.
     */
    protected function getOverviewMetrics(Tenant $tenant, array $filters): array
    {
        $timeRange = $this->getTimeRange($filters);

        if ($this->useClickHouse) {
            return DB::connection($this->connectionName)
                ->selectOne("
                    SELECT
                        count() as total_events,
                        sum(success) as successful_events,
                        count() - sum(success) as failed_events,
                        round(sum(success) * 100.0 / count(), 2) as success_rate,
                        uniq(user_id) as unique_users,
                        uniq(ip_address) as unique_ips,
                        avgIf(duration_ms, duration_ms > 0) as avg_duration_ms
                    FROM two_factor_events
                    WHERE tenant_id = ?
                        AND timestamp >= ?
                        AND timestamp <= ?
                ", [$tenant->id, $timeRange['start'], $timeRange['end']]
            );
        } else {
            return DB::connection($this->connectionName)
                ->selectOne("
                    SELECT
                        COUNT(*) as total_events,
                        SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as successful_events,
                        SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failed_events,
                        ROUND(AVG(CASE WHEN success = 1 THEN 100.0 ELSE 0.0 END), 2) as success_rate,
                        COUNT(DISTINCT user_id) as unique_users,
                        COUNT(DISTINCT ip_address) as unique_ips,
                        AVG(CASE WHEN duration_ms > 0 THEN duration_ms END) as avg_duration_ms
                    FROM two_factor_analytics
                    WHERE tenant_id = ?
                        AND event_timestamp >= ?
                        AND event_timestamp <= ?
                ", [$tenant->id, $timeRange['start'], $timeRange['end']]
            );
        }
    }

    /**
     * Get usage trends over time.
     */
    protected function getUsageTrends(Tenant $tenant, array $filters): array
    {
        $timeRange = $this->getTimeRange($filters);
        $interval = $this->getInterval($filters);

        if ($this->useClickHouse) {
            $query = "
                SELECT
                    {$interval} as period,
                    count() as total_events,
                    sum(success) as successful_events,
                    uniq(user_id) as unique_users
                FROM two_factor_events
                WHERE tenant_id = ?
                    AND timestamp >= ?
                    AND timestamp <= ?
                GROUP BY period
                ORDER BY period
            ";
        } else {
            $mysqlInterval = $this->getMySQLInterval($interval);
            $query = "
                SELECT
                    {$mysqlInterval} as period,
                    COUNT(*) as total_events,
                    SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as successful_events,
                    COUNT(DISTINCT user_id) as unique_users
                FROM two_factor_analytics
                WHERE tenant_id = ?
                    AND event_timestamp >= ?
                    AND event_timestamp <= ?
                GROUP BY period
                ORDER BY period
            ";
        }

        return DB::connection($this->connectionName)
            ->select($query, [$tenant->id, $timeRange['start'], $timeRange['end']]);
    }

    /**
     * Get success rates by method.
     */
    protected function getSuccessRates(Tenant $tenant, array $filters): array
    {
        $timeRange = $this->getTimeRange($filters);

        if ($this->useClickHouse) {
            $query = "
                SELECT
                    method,
                    count() as total_attempts,
                    sum(success) as successful_attempts,
                    round(sum(success) * 100.0 / count(), 2) as success_rate
                FROM two_factor_events
                WHERE tenant_id = ?
                    AND timestamp >= ?
                    AND timestamp <= ?
                    AND method IS NOT NULL
                GROUP BY method
                ORDER BY total_attempts DESC
            ";
        } else {
            $query = "
                SELECT
                    method,
                    COUNT(*) as total_attempts,
                    SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as successful_attempts,
                    ROUND(AVG(CASE WHEN success = 1 THEN 100.0 ELSE 0.0 END), 2) as success_rate
                FROM two_factor_analytics
                WHERE tenant_id = ?
                    AND event_timestamp >= ?
                    AND event_timestamp <= ?
                    AND method IS NOT NULL
                GROUP BY method
                ORDER BY total_attempts DESC
            ";
        }

        return DB::connection($this->connectionName)
            ->select($query, [$tenant->id, $timeRange['start'], $timeRange['end']]);
    }

    /**
     * Store event to ClickHouse.
     */
    protected function storeToClickHouse(AnalyticsEvent $event): void
    {
        DB::connection($this->connectionName)->insert("
            INSERT INTO two_factor_events (
                id, tenant_id, event_type, timestamp,
                user_id, user_type, session_id,
                ip_address, user_agent,
                method, success, duration_ms, error_code, error_message,
                metadata, context
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $event->id,
            $event->tenant_id,
            $event->event_type,
            $event->timestamp->format('Y-m-d H:i:s.v'),
            $event->user_id,
            $event->user_type,
            $event->session_id,
            $event->ip_address,
            $event->user_agent,
            $event->method,
            $event->success ? 1 : 0,
            $event->duration_ms,
            $event->error_code,
            $event->error_message,
            json_encode($event->metadata),
            json_encode($event->context),
        ]);
    }

    /**
     * Store event to SQL database.
     */
    protected function storeToSQL(AnalyticsEvent $event): void
    {
        DB::connection($this->connectionName)->table('two_factor_analytics')->insert([
            'tenant_id' => $event->tenant_id,
            'event_type' => $event->event_type,
            'event_timestamp' => $event->timestamp,
            'user_id' => $event->user_id,
            'user_type' => $event->user_type,
            'session_id' => $event->session_id,
            'ip_address' => $event->ip_address,
            'user_agent' => $event->user_agent,
            'method' => $event->method,
            'success' => $event->success,
            'duration_ms' => $event->duration_ms,
            'error_code' => $event->error_code,
            'error_message' => $event->error_message,
            'metadata' => json_encode(array_merge($event->metadata, $event->context)),
        ]);
    }

    /**
     * Get time range from filters.
     */
    protected function getTimeRange(array $filters): array
    {
        $period = $filters['period'] ?? '24h';

        return match($period) {
            '1h' => ['start' => now()->subHour(), 'end' => now()],
            '24h' => ['start' => now()->subDay(), 'end' => now()],
            '7d' => ['start' => now()->subWeek(), 'end' => now()],
            '30d' => ['start' => now()->subMonth(), 'end' => now()],
            '90d' => ['start' => now()->subMonths(3), 'end' => now()],
            'custom' => [
                'start' => Carbon::parse($filters['start_date']),
                'end' => Carbon::parse($filters['end_date']),
            ],
            default => ['start' => now()->subDay(), 'end' => now()],
        };
    }
}
```

## API Design

### Analytics API Controller
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use WebMonks\Laravel2FA\Repositories\AnalyticsRepository;
use WebMonks\Laravel2FA\Services\TenantManager;

class AnalyticsController extends Controller
{
    public function __construct(
        protected AnalyticsRepository $analyticsRepository,
        protected TenantManager $tenantManager
    ) {}

    /**
     * Get dashboard overview metrics.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $tenant = $this->tenantManager->getCurrentTenant();

        $filters = $request->validate([
            'period' => 'sometimes|string|in:1h,24h,7d,30d,90d,custom',
            'start_date' => 'required_if:period,custom|date',
            'end_date' => 'required_if:period,custom|date|after:start_date',
            'methods' => 'sometimes|array',
            'methods.*' => 'string|in:email,sms,totp,webauthn,whatsapp,voice,push',
            'event_types' => 'sometimes|array',
            'event_types.*' => 'string',
        ]);

        $metrics = $this->analyticsRepository->getDashboardMetrics($tenant, $filters);

        return response()->json([
            'success' => true,
            'data' => $metrics,
            'meta' => [
                'tenant_id' => $tenant->id,
                'period' => $filters['period'] ?? '24h',
                'generated_at' => now()->toISOString(),
            ]
        ]);
    }

    /**
     * Get usage statistics.
     */
    public function usage(Request $request, string $period = '24h'): JsonResponse
    {
        $tenant = $this->tenantManager->getCurrentTenant();

        $filters = array_merge(['period' => $period], $request->validated());
        $usage = $this->analyticsRepository->getUsageStats($tenant, $filters);

        return response()->json([
            'success' => true,
            'data' => $usage
        ]);
    }

    /**
     * Get success rates by method.
     */
    public function successRates(Request $request, string $period = '24h'): JsonResponse
    {
        $tenant = $this->tenantManager->getCurrentTenant();

        $filters = array_merge(['period' => $period], $request->validated());
        $successRates = $this->analyticsRepository->getSuccessRates($tenant, $filters);

        return response()->json([
            'success' => true,
            'data' => $successRates
        ]);
    }

    /**
     * Get security events and alerts.
     */
    public function securityEvents(Request $request): JsonResponse
    {
        $tenant = $this->tenantManager->getCurrentTenant();

        $filters = $request->validate([
            'period' => 'sometimes|string|in:1h,24h,7d,30d',
            'severity' => 'sometimes|array',
            'severity.*' => 'string|in:low,medium,high,critical',
            'limit' => 'sometimes|integer|min:1|max:1000',
        ]);

        $events = $this->analyticsRepository->getSecurityEvents($tenant, $filters);

        return response()->json([
            'success' => true,
            'data' => $events
        ]);
    }

    /**
     * Get performance metrics.
     */
    public function performance(Request $request): JsonResponse
    {
        $tenant = $this->tenantManager->getCurrentTenant();

        $filters = $request->validated();
        $performance = $this->analyticsRepository->getPerformanceMetrics($tenant, $filters);

        return response()->json([
            'success' => true,
            'data' => $performance
        ]);
    }

    /**
     * Export analytics data.
     */
    public function export(Request $request, string $format = 'csv'): JsonResponse
    {
        $tenant = $this->tenantManager->getCurrentTenant();

        $request->validate([
            'format' => 'sometimes|string|in:csv,xlsx,json',
            'period' => 'sometimes|string|in:24h,7d,30d,90d',
            'include' => 'sometimes|array',
            'include.*' => 'string|in:events,metrics,security,performance',
        ]);

        $exportService = app(AnalyticsExportService::class);
        $export = $exportService->export($tenant, $request->validated());

        return response()->json([
            'success' => true,
            'data' => [
                'download_url' => $export['url'],
                'expires_at' => $export['expires_at'],
                'file_size' => $export['size'],
                'format' => $format,
            ]
        ]);
    }

    /**
     * Get real-time metrics.
     */
    public function realTime(Request $request): JsonResponse
    {
        $tenant = $this->tenantManager->getCurrentTenant();

        $realTimeMetrics = Cache::get("dashboard:metrics:{$tenant->id}", []);

        return response()->json([
            'success' => true,
            'data' => $realTimeMetrics,
            'meta' => [
                'last_updated' => $realTimeMetrics['last_updated'] ?? null,
                'refresh_interval' => 30, // seconds
            ]
        ]);
    }
}
```

## Frontend Dashboard Components

### Dashboard Main Component (Vue.js)
```vue
<template>
  <div class="analytics-dashboard">
    <!-- Header with filters -->
    <div class="dashboard-header">
      <h1>2FA Analytics Dashboard</h1>
      <div class="dashboard-filters">
        <select v-model="selectedPeriod" @change="refreshData">
          <option value="1h">Last Hour</option>
          <option value="24h">Last 24 Hours</option>
          <option value="7d">Last 7 Days</option>
          <option value="30d">Last 30 Days</option>
          <option value="90d">Last 90 Days</option>
        </select>

        <multi-select
          v-model="selectedMethods"
          :options="availableMethods"
          placeholder="Filter by methods"
          @change="refreshData"
        />

        <button @click="exportData" class="export-btn">
          <i class="icon-download"></i> Export
        </button>
      </div>
    </div>

    <!-- Overview Cards -->
    <div class="overview-cards">
      <metric-card
        title="Total Events"
        :value="metrics.overview?.total_events || 0"
        :change="getChangePercentage('total_events')"
        icon="activity"
      />

      <metric-card
        title="Success Rate"
        :value="`${metrics.overview?.success_rate || 0}%`"
        :change="getChangePercentage('success_rate')"
        icon="check-circle"
        :color="getSuccessRateColor(metrics.overview?.success_rate)"
      />

      <metric-card
        title="Unique Users"
        :value="metrics.overview?.unique_users || 0"
        :change="getChangePercentage('unique_users')"
        icon="users"
      />

      <metric-card
        title="Avg Response Time"
        :value="`${metrics.overview?.avg_duration_ms || 0}ms`"
        :change="getChangePercentage('avg_duration_ms')"
        icon="clock"
      />
    </div>

    <!-- Charts Row 1 -->
    <div class="charts-row">
      <div class="chart-container">
        <h3>Usage Trends</h3>
        <usage-trends-chart
          :data="metrics.usage_trends"
          :loading="loading"
        />
      </div>

      <div class="chart-container">
        <h3>Success Rates by Method</h3>
        <success-rates-chart
          :data="metrics.success_rates"
          :loading="loading"
        />
      </div>
    </div>

    <!-- Charts Row 2 -->
    <div class="charts-row">
      <div class="chart-container">
        <h3>Method Distribution</h3>
        <method-distribution-chart
          :data="metrics.method_distribution"
          :loading="loading"
        />
      </div>

      <div class="chart-container">
        <h3>Geographic Distribution</h3>
        <geographic-chart
          :data="metrics.geographic_distribution"
          :loading="loading"
        />
      </div>
    </div>

    <!-- Security Events -->
    <div class="security-section">
      <h3>Recent Security Events</h3>
      <security-events-table
        :events="metrics.security_events"
        :loading="loading"
        @refresh="refreshSecurityEvents"
      />
    </div>

    <!-- Performance Metrics -->
    <div class="performance-section">
      <h3>Performance Metrics</h3>
      <performance-metrics
        :data="metrics.performance_metrics"
        :loading="loading"
      />
    </div>
  </div>
</template>

<script>
import { ref, reactive, onMounted, onUnmounted } from 'vue'
import { analyticsApi } from '@/api/analytics'
import { useWebSocket } from '@/composables/useWebSocket'

export default {
  name: 'AnalyticsDashboard',
  setup() {
    const loading = ref(false)
    const metrics = reactive({})
    const selectedPeriod = ref('24h')
    const selectedMethods = ref([])
    const availableMethods = ['email', 'sms', 'totp', 'webauthn', 'whatsapp', 'voice', 'push']

    // WebSocket for real-time updates
    const { connect, disconnect, on } = useWebSocket()

    const refreshData = async () => {
      loading.value = true
      try {
        const filters = {
          period: selectedPeriod.value,
          methods: selectedMethods.value
        }

        const response = await analyticsApi.getDashboard(filters)
        Object.assign(metrics, response.data)
      } catch (error) {
        console.error('Failed to load analytics data:', error)
      } finally {
        loading.value = false
      }
    }

    const refreshSecurityEvents = async () => {
      try {
        const response = await analyticsApi.getSecurityEvents({
          period: selectedPeriod.value
        })
        metrics.security_events = response.data
      } catch (error) {
        console.error('Failed to load security events:', error)
      }
    }

    const exportData = async () => {
      try {
        const response = await analyticsApi.exportData({
          format: 'xlsx',
          period: selectedPeriod.value,
          methods: selectedMethods.value
        })

        // Trigger download
        window.open(response.data.download_url, '_blank')
      } catch (error) {
        console.error('Failed to export data:', error)
      }
    }

    const getChangePercentage = (metric) => {
      // Calculate change from previous period
      return metrics.changes?.[metric] || 0
    }

    const getSuccessRateColor = (rate) => {
      if (rate >= 95) return 'success'
      if (rate >= 85) return 'warning'
      return 'danger'
    }

    // Real-time updates
    const setupRealTimeUpdates = () => {
      connect()

      on('analytics.update', (data) => {
        // Update real-time metrics
        if (data.tenant_id === window.tenant.id) {
          updateRealTimeMetrics(data)
        }
      })
    }

    const updateRealTimeMetrics = (data) => {
      // Update overview cards with real-time data
      if (metrics.overview) {
        metrics.overview.total_events += 1
        if (data.success) {
          metrics.overview.successful_events += 1
        } else {
          metrics.overview.failed_events += 1
        }

        // Recalculate success rate
        metrics.overview.success_rate =
          (metrics.overview.successful_events / metrics.overview.total_events) * 100
      }
    }

    onMounted(() => {
      refreshData()
      setupRealTimeUpdates()

      // Refresh every 30 seconds
      const interval = setInterval(refreshData, 30000)

      // Cleanup
      onUnmounted(() => {
        clearInterval(interval)
        disconnect()
      })
    })

    return {
      loading,
      metrics,
      selectedPeriod,
      selectedMethods,
      availableMethods,
      refreshData,
      refreshSecurityEvents,
      exportData,
      getChangePercentage,
      getSuccessRateColor
    }
  }
}
</script>

<style scoped>
.analytics-dashboard {
  padding: 20px;
}

.dashboard-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 30px;
}

.dashboard-filters {
  display: flex;
  gap: 15px;
  align-items: center;
}

.overview-cards {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
  gap: 20px;
  margin-bottom: 30px;
}

.charts-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px;
  margin-bottom: 30px;
}

.chart-container {
  background: white;
  padding: 20px;
  border-radius: 8px;
  box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.security-section,
.performance-section {
  background: white;
  padding: 20px;
  border-radius: 8px;
  box-shadow: 0 2px 4px rgba(0,0,0,0.1);
  margin-bottom: 20px;
}

.export-btn {
  background: #007bff;
  color: white;
  border: none;
  padding: 8px 16px;
  border-radius: 4px;
  cursor: pointer;
  display: flex;
  align-items: center;
  gap: 8px;
}

.export-btn:hover {
  background: #0056b3;
}
</style>
```

### Usage Trends Chart Component
```vue
<template>
  <div class="usage-trends-chart">
    <canvas ref="chartCanvas" width="400" height="200"></canvas>
    <div v-if="loading" class="loading-overlay">
      <div class="spinner"></div>
    </div>
  </div>
</template>

<script>
import { ref, watch, onMounted } from 'vue'
import Chart from 'chart.js/auto'

export default {
  name: 'UsageTrendsChart',
  props: {
    data: {
      type: Array,
      default: () => []
    },
    loading: {
      type: Boolean,
      default: false
    }
  },
  setup(props) {
    const chartCanvas = ref(null)
    let chartInstance = null

    const initializeChart = () => {
      if (chartInstance) {
        chartInstance.destroy()
      }

      const ctx = chartCanvas.value.getContext('2d')

      chartInstance = new Chart(ctx, {
        type: 'line',
        data: {
          labels: props.data.map(item =>
            new Date(item.period).toLocaleDateString()
          ),
          datasets: [
            {
              label: 'Total Events',
              data: props.data.map(item => item.total_events),
              borderColor: '#007bff',
              backgroundColor: 'rgba(0, 123, 255, 0.1)',
              tension: 0.4,
              fill: true
            },
            {
              label: 'Successful Events',
              data: props.data.map(item => item.successful_events),
              borderColor: '#28a745',
              backgroundColor: 'rgba(40, 167, 69, 0.1)',
              tension: 0.4,
              fill: true
            }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          scales: {
            y: {
              beginAtZero: true,
              grid: {
                color: 'rgba(0,0,0,0.05)'
              }
            },
            x: {
              grid: {
                display: false
              }
            }
          },
          plugins: {
            legend: {
              position: 'top',
              align: 'end'
            },
            tooltip: {
              mode: 'index',
              intersect: false,
              callbacks: {
                footer: function(tooltipItems) {
                  const dataPoint = props.data[tooltipItems[0].dataIndex]
                  return `Unique Users: ${dataPoint.unique_users}`
                }
              }
            }
          },
          interaction: {
            mode: 'nearest',
            axis: 'x',
            intersect: false
          }
        }
      })
    }

    watch(() => props.data, () => {
      if (props.data.length > 0) {
        initializeChart()
      }
    }, { deep: true })

    onMounted(() => {
      if (props.data.length > 0) {
        initializeChart()
      }
    })

    return {
      chartCanvas
    }
  }
}
</script>

<style scoped>
.usage-trends-chart {
  position: relative;
  height: 300px;
}

.loading-overlay {
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  background: rgba(255, 255, 255, 0.8);
  display: flex;
  align-items: center;
  justify-content: center;
}

.spinner {
  width: 40px;
  height: 40px;
  border: 4px solid #f3f3f3;
  border-top: 4px solid #007bff;
  border-radius: 50%;
  animation: spin 1s linear infinite;
}

@keyframes spin {
  0% { transform: rotate(0deg); }
  100% { transform: rotate(360deg); }
}
</style>
```

## WebSocket Integration

### WebSocket Server (Node.js)
```javascript
// websocket-server.js
const WebSocket = require('ws');
const Redis = require('ioredis');

class AnalyticsWebSocketServer {
    constructor(port = 8080) {
        this.wss = new WebSocket.Server({ port });
        this.redis = new Redis();
        this.clients = new Map();

        this.setupWebSocketHandlers();
        this.setupRedisSubscription();
    }

    setupWebSocketHandlers() {
        this.wss.on('connection', (ws, req) => {
            console.log('New WebSocket connection');

            ws.on('message', (message) => {
                try {
                    const data = JSON.parse(message);
                    this.handleMessage(ws, data);
                } catch (error) {
                    console.error('Invalid WebSocket message:', error);
                }
            });

            ws.on('close', () => {
                this.removeClient(ws);
            });

            ws.on('error', (error) => {
                console.error('WebSocket error:', error);
                this.removeClient(ws);
            });
        });
    }

    setupRedisSubscription() {
        const subscriber = new Redis();

        // Subscribe to analytics events
        subscriber.subscribe('2fa:analytics:realtime');

        subscriber.on('message', (channel, message) => {
            if (channel === '2fa:analytics:realtime') {
                try {
                    const event = JSON.parse(message);
                    this.broadcastToTenant(event.tenant_id, event);
                } catch (error) {
                    console.error('Failed to process Redis message:', error);
                }
            }
        });
    }

    handleMessage(ws, data) {
        switch (data.type) {
            case 'subscribe':
                this.subscribeClient(ws, data.tenant_id, data.token);
                break;
            case 'unsubscribe':
                this.unsubscribeClient(ws);
                break;
            case 'ping':
                ws.send(JSON.stringify({ type: 'pong' }));
                break;
        }
    }

    async subscribeClient(ws, tenantId, token) {
        try {
            // Verify JWT token and tenant access
            const isValid = await this.verifyClientToken(token, tenantId);

            if (!isValid) {
                ws.send(JSON.stringify({
                    type: 'error',
                    message: 'Invalid token or unauthorized access'
                }));
                return;
            }

            // Store client with tenant association
            this.clients.set(ws, { tenantId, connectedAt: Date.now() });

            ws.send(JSON.stringify({
                type: 'subscribed',
                tenant_id: tenantId
            }));

            console.log(`Client subscribed to tenant ${tenantId}`);

        } catch (error) {
            console.error('Subscription error:', error);
            ws.send(JSON.stringify({
                type: 'error',
                message: 'Subscription failed'
            }));
        }
    }

    unsubscribeClient(ws) {
        this.clients.delete(ws);
    }

    removeClient(ws) {
        this.clients.delete(ws);
    }

    broadcastToTenant(tenantId, event) {
        const message = JSON.stringify({
            type: 'analytics.update',
            tenant_id: tenantId,
            data: event
        });

        for (const [ws, clientInfo] of this.clients.entries()) {
            if (clientInfo.tenantId === tenantId && ws.readyState === WebSocket.OPEN) {
                try {
                    ws.send(message);
                } catch (error) {
                    console.error('Failed to send message to client:', error);
                    this.removeClient(ws);
                }
            }
        }
    }

    async verifyClientToken(token, tenantId) {
        // Implement JWT verification and tenant access check
        // This would typically involve:
        // 1. Verify JWT signature
        // 2. Check token expiration
        // 3. Verify user has access to tenant
        // 4. Return boolean result

        return true; // Simplified for example
    }
}

// Start server
const server = new AnalyticsWebSocketServer(8080);
console.log('Analytics WebSocket server running on port 8080');
```

### Laravel WebSocket Integration
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use WebMonks\Laravel2FA\Analytics\AnalyticsEvent;

class RealTimeAnalyticsEvent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public AnalyticsEvent $event
    ) {}

    /**
     * Get the channels the event should broadcast on.
     */
    public function broadcastOn(): array
    {
        return [
            new Channel("analytics.tenant.{$this->event->tenant_id}")
        ];
    }

    /**
     * Get the data to broadcast.
     */
    public function broadcastWith(): array
    {
        return [
            'event_type' => $this->event->event_type,
            'timestamp' => $this->event->timestamp->toISOString(),
            'method' => $this->event->method,
            'success' => $this->event->success,
            'user_id' => $this->event->user_id,
            'duration_ms' => $this->event->duration_ms,
            'context' => $this->event->context,
        ];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'analytics.update';
    }
}
```

## Configuration

### Analytics Configuration
```php
// config/two-factor.php - Analytics section
'analytics' => [
    'enabled' => env('TWO_FACTOR_ANALYTICS_ENABLED', false),

    // Database Configuration
    'database' => [
        'connection' => env('TWO_FACTOR_ANALYTICS_DB_CONNECTION', 'analytics'),
        'use_clickhouse' => env('TWO_FACTOR_ANALYTICS_USE_CLICKHOUSE', false),
        'batch_size' => env('TWO_FACTOR_ANALYTICS_BATCH_SIZE', 1000),
    ],

    // Real-time Processing
    'realtime' => [
        'enabled' => env('TWO_FACTOR_ANALYTICS_REALTIME_ENABLED', true),
        'redis_stream' => env('TWO_FACTOR_ANALYTICS_REDIS_STREAM', '2fa:analytics:stream'),
        'websocket_url' => env('TWO_FACTOR_ANALYTICS_WEBSOCKET_URL', 'ws://localhost:8080'),
    ],

    // Data Retention
    'retention' => [
        'raw_events_days' => env('TWO_FACTOR_ANALYTICS_RAW_RETENTION_DAYS', 90),
        'aggregated_data_days' => env('TWO_FACTOR_ANALYTICS_AGGREGATED_RETENTION_DAYS', 365),
        'cleanup_enabled' => env('TWO_FACTOR_ANALYTICS_CLEANUP_ENABLED', true),
        'cleanup_schedule' => env('TWO_FACTOR_ANALYTICS_CLEANUP_SCHEDULE', '0 2 * * *'), // Daily at 2 AM
    ],

    // Caching
    'cache' => [
        'dashboard_ttl' => env('TWO_FACTOR_ANALYTICS_DASHBOARD_CACHE_TTL', 300), // 5 minutes
        'metrics_ttl' => env('TWO_FACTOR_ANALYTICS_METRICS_CACHE_TTL', 60), // 1 minute
        'export_ttl' => env('TWO_FACTOR_ANALYTICS_EXPORT_CACHE_TTL', 3600), // 1 hour
    ],

    // Export Settings
    'export' => [
        'enabled' => env('TWO_FACTOR_ANALYTICS_EXPORT_ENABLED', true),
        'max_records' => env('TWO_FACTOR_ANALYTICS_EXPORT_MAX_RECORDS', 100000),
        'formats' => ['csv', 'xlsx', 'json'],
        'storage_disk' => env('TWO_FACTOR_ANALYTICS_EXPORT_DISK', 's3'),
        'signed_url_ttl' => env('TWO_FACTOR_ANALYTICS_EXPORT_URL_TTL', 3600), // 1 hour
    ],

    // Alert Configuration
    'alerts' => [
        'enabled' => env('TWO_FACTOR_ANALYTICS_ALERTS_ENABLED', true),
        'channels' => ['email', 'slack', 'webhook'],
        'thresholds' => [
            'success_rate_low' => env('TWO_FACTOR_ANALYTICS_SUCCESS_RATE_THRESHOLD', 85),
            'failed_attempts_high' => env('TWO_FACTOR_ANALYTICS_FAILED_ATTEMPTS_THRESHOLD', 100),
            'response_time_high' => env('TWO_FACTOR_ANALYTICS_RESPONSE_TIME_THRESHOLD', 5000), // 5 seconds
        ],
    ],

    // Geolocation
    'geolocation' => [
        'enabled' => env('TWO_FACTOR_ANALYTICS_GEOLOCATION_ENABLED', false),
        'provider' => env('TWO_FACTOR_ANALYTICS_GEOLOCATION_PROVIDER', 'maxmind'),
        'database_path' => env('TWO_FACTOR_ANALYTICS_MAXMIND_DB_PATH', storage_path('app/geoip/GeoLite2-City.mmdb')),
    ],

    // Performance
    'performance' => [
        'async_processing' => env('TWO_FACTOR_ANALYTICS_ASYNC_PROCESSING', true),
        'queue_connection' => env('TWO_FACTOR_ANALYTICS_QUEUE_CONNECTION', 'redis'),
        'queue_name' => env('TWO_FACTOR_ANALYTICS_QUEUE_NAME', 'analytics'),
    ],
],
```

## Security Considerations

### Data Protection
1. **Tenant Isolation**: Strict tenant data segregation in queries and APIs
2. **PII Handling**: Hash or encrypt personally identifiable information
3. **Access Control**: Role-based access to analytics dashboards
4. **Data Retention**: Automatic cleanup of old analytics data

### Performance Optimization
1. **Database Indexing**: Proper indexing for time-series queries
2. **Caching Strategy**: Multi-layer caching for dashboard performance
3. **Query Optimization**: Efficient aggregation queries
4. **Data Partitioning**: Partition tables by date for better performance

### Monitoring & Alerting
1. **System Health**: Monitor analytics system performance
2. **Data Quality**: Validate data consistency and completeness
3. **Alert Fatigue**: Intelligent alert thresholds and grouping
4. **Incident Response**: Automated incident detection and response

## Conclusion

The Analytics Dashboard Architecture provides enterprise customers with comprehensive insights into their 2FA usage patterns, security events, and system performance. The architecture emphasizes real-time capabilities, scalability, and user experience while maintaining data security and tenant isolation.

Key architecture highlights:
- Real-time event processing with WebSocket updates
- Scalable data storage with ClickHouse or partitioned SQL
- Interactive dashboard with Vue.js components
- Comprehensive API design for headless integration
- Automated alerting and security monitoring
- Export capabilities for compliance and reporting

The modular design allows for independent scaling of different components while ensuring seamless integration with the existing Laravel 2FA ecosystem.