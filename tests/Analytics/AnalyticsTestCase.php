<?php

declare(strict_types=1);

namespace WebMonks\LaravelTwoFA\Tests\Analytics;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use WebMonks\LaravelTwoFA\Events\AnalyticsEventRecorded;
use WebMonks\LaravelTwoFA\Models\AnalyticsEvent;
use WebMonks\LaravelTwoFA\Models\User;
use WebMonks\LaravelTwoFA\Services\AnalyticsService;
use WebMonks\LaravelTwoFA\Tests\TestCase;

/**
 * Base test case for Analytics testing with real-time data processing
 */
abstract class AnalyticsTestCase extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected AnalyticsService $analyticsService;
    protected User $testUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->analyticsService = app(AnalyticsService::class);
        $this->testUser = User::factory()->create();

        $this->configureAnalytics();
        $this->setupRedisForTesting();
        $this->setupQueueForTesting();
    }

    /**
     * Configure analytics testing environment
     */
    protected function configureAnalytics(): void
    {
        Config::set([
            'two-factor-auth.analytics.enabled' => true,
            'two-factor-auth.analytics.real_time' => true,
            'two-factor-auth.analytics.batch_size' => 100,
            'two-factor-auth.analytics.retention_days' => 90,
            'two-factor-auth.analytics.aggregation_interval' => 'hourly',
            'two-factor-auth.analytics.channels' => [
                'websockets' => true,
                'server_sent_events' => true,
                'polling' => true,
            ],
            'broadcasting.default' => 'redis',
            'broadcasting.connections.redis.driver' => 'redis',
        ]);
    }

    /**
     * Set up Redis for real-time analytics testing
     */
    protected function setupRedisForTesting(): void
    {
        if (!extension_loaded('redis')) {
            $this->markTestSkipped('Redis extension not available');
        }

        // Clear Redis test database
        Redis::flushDB();

        // Set up test data structures
        Redis::set('analytics:test:setup', 'ready');
    }

    /**
     * Set up queue for analytics job testing
     */
    protected function setupQueueForTesting(): void
    {
        Queue::fake();
    }

    /**
     * Create analytics event data
     */
    protected function createAnalyticsEvent(array $attributes = []): AnalyticsEvent
    {
        return AnalyticsEvent::factory()->create(array_merge([
            'user_id' => $this->testUser->id,
            'event_type' => 'two_factor_enabled',
            'event_data' => [
                'method' => 'totp',
                'timestamp' => now()->toISOString(),
                'ip_address' => $this->faker->ipv4,
                'user_agent' => $this->faker->userAgent,
            ],
            'recorded_at' => now(),
        ], $attributes));
    }

    /**
     * Create multiple analytics events for testing
     */
    protected function createAnalyticsEvents(int $count, array $attributes = []): array
    {
        $events = [];

        for ($i = 0; $i < $count; $i++) {
            $events[] = $this->createAnalyticsEvent(array_merge($attributes, [
                'recorded_at' => now()->subMinutes($i * 10),
            ]));
        }

        return $events;
    }

    /**
     * Create time-series analytics data
     */
    protected function createTimeSeriesData(string $eventType, int $hours = 24): array
    {
        $data = [];
        $baseTime = now()->startOfHour();

        for ($i = 0; $i < $hours; $i++) {
            $timestamp = $baseTime->copy()->subHours($i);
            $count = $this->faker->numberBetween(1, 50);

            for ($j = 0; $j < $count; $j++) {
                $this->createAnalyticsEvent([
                    'event_type' => $eventType,
                    'recorded_at' => $timestamp->copy()->addMinutes($this->faker->numberBetween(0, 59)),
                ]);
            }

            $data[] = [
                'timestamp' => $timestamp->toISOString(),
                'count' => $count,
            ];
        }

        return array_reverse($data);
    }

    /**
     * Simulate real-time analytics data stream
     */
    protected function simulateRealTimeDataStream(int $eventCount = 10, int $intervalSeconds = 1): array
    {
        $events = [];
        $eventTypes = [
            'two_factor_enabled',
            'two_factor_disabled',
            'authentication_successful',
            'authentication_failed',
            'backup_code_used',
        ];

        for ($i = 0; $i < $eventCount; $i++) {
            $event = [
                'type' => $this->faker->randomElement($eventTypes),
                'timestamp' => now()->addSeconds($i * $intervalSeconds)->toISOString(),
                'user_id' => $this->faker->randomElement([$this->testUser->id, null]),
                'data' => [
                    'method' => $this->faker->randomElement(['totp', 'sms', 'email', 'webauthn']),
                    'ip_address' => $this->faker->ipv4,
                    'success' => $this->faker->boolean(80),
                ],
            ];

            $events[] = $event;

            // Store in Redis for real-time processing
            Redis::lpush('analytics:stream:events', json_encode($event));
        }

        return $events;
    }

    /**
     * Assert analytics event structure
     */
    protected function assertAnalyticsEventStructure(array $event): void
    {
        $this->assertArrayHasKey('id', $event);
        $this->assertArrayHasKey('event_type', $event);
        $this->assertArrayHasKey('event_data', $event);
        $this->assertArrayHasKey('recorded_at', $event);
        $this->assertArrayHasKey('user_id', $event);
    }

    /**
     * Assert real-time dashboard data structure
     */
    protected function assertDashboardDataStructure(array $data): void
    {
        $this->assertArrayHasKey('metrics', $data);
        $this->assertArrayHasKey('charts', $data);
        $this->assertArrayHasKey('alerts', $data);
        $this->assertArrayHasKey('timestamp', $data);

        // Verify metrics structure
        $metrics = $data['metrics'];
        $this->assertArrayHasKey('total_users', $metrics);
        $this->assertArrayHasKey('active_sessions', $metrics);
        $this->assertArrayHasKey('authentication_rate', $metrics);
        $this->assertArrayHasKey('success_rate', $metrics);

        // Verify charts structure
        $charts = $data['charts'];
        $this->assertArrayHasKey('authentication_timeline', $charts);
        $this->assertArrayHasKey('method_distribution', $charts);
        $this->assertArrayHasKey('geographic_distribution', $charts);
    }

    /**
     * Mock WebSocket connection for real-time testing
     */
    protected function mockWebSocketConnection(): void
    {
        // Mock WebSocket events
        $this->expectsEvents([
            'analytics.dashboard.updated',
            'analytics.alert.triggered',
        ]);
    }

    /**
     * Create aggregated analytics data
     */
    protected function createAggregatedData(string $period = 'hourly', int $intervals = 24): array
    {
        $data = [];
        $intervalMinutes = $period === 'hourly' ? 60 : ($period === 'daily' ? 1440 : 10080);

        for ($i = 0; $i < $intervals; $i++) {
            $timestamp = now()->subMinutes($i * $intervalMinutes)->startOfHour();

            DB::table('analytics_aggregates')->insert([
                'period' => $period,
                'timestamp' => $timestamp,
                'metrics' => json_encode([
                    'total_authentications' => $this->faker->numberBetween(50, 500),
                    'successful_authentications' => $this->faker->numberBetween(40, 450),
                    'failed_authentications' => $this->faker->numberBetween(5, 50),
                    'unique_users' => $this->faker->numberBetween(20, 200),
                    'method_breakdown' => [
                        'totp' => $this->faker->numberBetween(20, 200),
                        'sms' => $this->faker->numberBetween(10, 100),
                        'email' => $this->faker->numberBetween(5, 50),
                        'webauthn' => $this->faker->numberBetween(15, 150),
                    ],
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $data[] = [
                'period' => $period,
                'timestamp' => $timestamp->toISOString(),
            ];
        }

        return $data;
    }

    /**
     * Assert chart data format
     */
    protected function assertChartDataFormat(array $chartData, string $type): void
    {
        $this->assertArrayHasKey('type', $chartData);
        $this->assertArrayHasKey('data', $chartData);
        $this->assertArrayHasKey('labels', $chartData);
        $this->assertEquals($type, $chartData['type']);

        switch ($type) {
            case 'line':
                $this->assertArrayHasKey('datasets', $chartData['data']);
                break;
            case 'pie':
            case 'doughnut':
                $this->assertArrayHasKey('datasets', $chartData['data']);
                $this->assertArrayHasKey('backgroundColor', $chartData['data']['datasets'][0]);
                break;
            case 'bar':
                $this->assertArrayHasKey('datasets', $chartData['data']);
                break;
        }
    }

    /**
     * Create performance metrics data
     */
    protected function createPerformanceMetrics(): array
    {
        return [
            'response_time' => [
                'avg' => $this->faker->numberBetween(50, 200),
                'p95' => $this->faker->numberBetween(200, 500),
                'p99' => $this->faker->numberBetween(500, 1000),
            ],
            'throughput' => [
                'requests_per_second' => $this->faker->numberBetween(100, 1000),
                'events_per_second' => $this->faker->numberBetween(50, 500),
            ],
            'error_rates' => [
                'authentication_errors' => $this->faker->randomFloat(2, 0, 5),
                'system_errors' => $this->faker->randomFloat(2, 0, 1),
                'validation_errors' => $this->faker->randomFloat(2, 0, 3),
            ],
            'resource_usage' => [
                'memory_usage' => $this->faker->numberBetween(100, 500),
                'cpu_usage' => $this->faker->randomFloat(1, 10, 80),
                'redis_memory' => $this->faker->numberBetween(50, 200),
            ],
        ];
    }

    /**
     * Simulate analytics dashboard export data
     */
    protected function createExportData(string $format = 'csv', array $filters = []): array
    {
        $data = [];
        $headers = [
            'timestamp',
            'event_type',
            'user_id',
            'ip_address',
            'user_agent',
            'method',
            'success',
            'response_time',
        ];

        // Add headers if CSV
        if ($format === 'csv') {
            $data[] = $headers;
        }

        // Generate sample data
        for ($i = 0; $i < 1000; $i++) {
            $row = [
                now()->subMinutes($i)->toISOString(),
                $this->faker->randomElement(['authentication', 'registration', 'password_reset']),
                $this->faker->randomElement([$this->testUser->id, null]),
                $this->faker->ipv4,
                $this->faker->userAgent,
                $this->faker->randomElement(['totp', 'sms', 'email', 'webauthn']),
                $this->faker->boolean(85),
                $this->faker->numberBetween(50, 500),
            ];

            $data[] = $format === 'json' ? array_combine($headers, $row) : $row;
        }

        return $data;
    }

    /**
     * Assert export data quality
     */
    protected function assertExportDataQuality(array $data, string $format): void
    {
        $this->assertNotEmpty($data);

        if ($format === 'csv') {
            // First row should be headers
            $this->assertContains('timestamp', $data[0]);
            $this->assertContains('event_type', $data[0]);

            // Check data rows
            $this->assertGreaterThan(1, count($data));
        } elseif ($format === 'json') {
            // Each item should have required fields
            foreach (array_slice($data, 0, 10) as $item) {
                $this->assertArrayHasKey('timestamp', $item);
                $this->assertArrayHasKey('event_type', $item);
            }
        }
    }

    /**
     * Simulate geographic analytics data
     */
    protected function createGeographicData(): array
    {
        $countries = ['US', 'GB', 'CA', 'DE', 'FR', 'JP', 'AU', 'BR', 'IN', 'CN'];
        $data = [];

        foreach ($countries as $country) {
            $data[] = [
                'country_code' => $country,
                'country_name' => $this->getCountryName($country),
                'total_authentications' => $this->faker->numberBetween(100, 5000),
                'successful_authentications' => $this->faker->numberBetween(80, 4500),
                'unique_users' => $this->faker->numberBetween(50, 2000),
                'coordinates' => $this->getCountryCoordinates($country),
            ];
        }

        return $data;
    }

    /**
     * Get country name from code
     */
    protected function getCountryName(string $code): string
    {
        $countries = [
            'US' => 'United States',
            'GB' => 'United Kingdom',
            'CA' => 'Canada',
            'DE' => 'Germany',
            'FR' => 'France',
            'JP' => 'Japan',
            'AU' => 'Australia',
            'BR' => 'Brazil',
            'IN' => 'India',
            'CN' => 'China',
        ];

        return $countries[$code] ?? $code;
    }

    /**
     * Get country coordinates for mapping
     */
    protected function getCountryCoordinates(string $code): array
    {
        $coordinates = [
            'US' => [39.8283, -98.5795],
            'GB' => [55.3781, -3.4360],
            'CA' => [56.1304, -106.3468],
            'DE' => [51.1657, 10.4515],
            'FR' => [46.2276, 2.2137],
            'JP' => [36.2048, 138.2529],
            'AU' => [-25.2744, 133.7751],
            'BR' => [-14.2350, -51.9253],
            'IN' => [20.5937, 78.9629],
            'CN' => [35.8617, 104.1954],
        ];

        return $coordinates[$code] ?? [0, 0];
    }
}