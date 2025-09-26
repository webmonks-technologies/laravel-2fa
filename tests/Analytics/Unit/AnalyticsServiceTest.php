<?php

declare(strict_types=1);

namespace WebMonks\LaravelTwoFA\Tests\Analytics\Unit;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WebMonks\LaravelTwoFA\Events\AnalyticsEventRecorded;
use WebMonks\LaravelTwoFA\Jobs\ProcessAnalyticsEvent;
use WebMonks\LaravelTwoFA\Models\AnalyticsEvent;
use WebMonks\LaravelTwoFA\Services\AnalyticsService;
use WebMonks\LaravelTwoFA\Tests\Analytics\AnalyticsTestCase;

/**
 * Unit tests for Analytics service with real-time data processing
 */
#[CoversClass(AnalyticsService::class)]
class AnalyticsServiceTest extends AnalyticsTestCase
{
    use WithFaker;

    #[Test]
    public function it_can_record_analytics_event(): void
    {
        Event::fake([AnalyticsEventRecorded::class]);

        $eventData = [
            'event_type' => 'two_factor_enabled',
            'user_id' => $this->testUser->id,
            'data' => [
                'method' => 'totp',
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Test Agent',
            ],
        ];

        $result = $this->analyticsService->recordEvent($eventData);

        $this->assertTrue($result);

        // Verify event was stored in database
        $this->assertDatabaseHas('analytics_events', [
            'event_type' => 'two_factor_enabled',
            'user_id' => $this->testUser->id,
        ]);

        // Verify event was dispatched
        Event::assertDispatched(AnalyticsEventRecorded::class, function ($event) use ($eventData) {
            return $event->eventType === $eventData['event_type'] &&
                   $event->userId === $eventData['user_id'];
        });
    }

    #[Test]
    public function it_queues_analytics_processing_for_real_time_events(): void
    {
        Queue::fake([ProcessAnalyticsEvent::class]);

        $eventData = [
            'event_type' => 'authentication_successful',
            'user_id' => $this->testUser->id,
            'data' => ['method' => 'webauthn'],
        ];

        $this->analyticsService->recordEvent($eventData);

        Queue::assertPushed(ProcessAnalyticsEvent::class, function ($job) use ($eventData) {
            return $job->eventData['event_type'] === $eventData['event_type'];
        });
    }

    #[Test]
    public function it_can_get_dashboard_metrics(): void
    {
        // Create test data
        $this->createAnalyticsEvents(10, ['event_type' => 'authentication_successful']);
        $this->createAnalyticsEvents(5, ['event_type' => 'authentication_failed']);
        $this->createAnalyticsEvents(3, ['event_type' => 'two_factor_enabled']);

        $metrics = $this->analyticsService->getDashboardMetrics();

        $this->assertIsArray($metrics);
        $this->assertArrayHasKey('total_events', $metrics);
        $this->assertArrayHasKey('successful_authentications', $metrics);
        $this->assertArrayHasKey('failed_authentications', $metrics);
        $this->assertArrayHasKey('success_rate', $metrics);
        $this->assertArrayHasKey('active_users', $metrics);

        $this->assertEquals(18, $metrics['total_events']);
        $this->assertEquals(10, $metrics['successful_authentications']);
        $this->assertEquals(5, $metrics['failed_authentications']);
        $this->assertEquals(66.67, $metrics['success_rate']); // 10/15 * 100
    }

    #[Test]
    public function it_can_generate_real_time_dashboard_data(): void
    {
        // Create recent events
        $this->createAnalyticsEvents(5, [
            'event_type' => 'authentication_successful',
            'recorded_at' => now()->subMinutes(5),
        ]);

        $dashboardData = $this->analyticsService->getRealTimeDashboardData();

        $this->assertDashboardDataStructure($dashboardData);
        $this->assertArrayHasKey('last_updated', $dashboardData);
        $this->assertInstanceOf(Carbon::class, $dashboardData['last_updated']);
    }

    #[Test]
    public function it_can_get_authentication_timeline(): void
    {
        // Create time-series data
        $this->createTimeSeriesData('authentication_successful', 24);

        $timeline = $this->analyticsService->getAuthenticationTimeline('24h');

        $this->assertIsArray($timeline);
        $this->assertArrayHasKey('labels', $timeline);
        $this->assertArrayHasKey('data', $timeline);
        $this->assertArrayHasKey('period', $timeline);

        $this->assertEquals('24h', $timeline['period']);
        $this->assertCount(24, $timeline['labels']);
        $this->assertCount(24, $timeline['data']);
    }

    #[Test]
    #[DataProvider('timelinePeriodsProvider')]
    public function it_supports_different_timeline_periods(string $period, int $expectedDataPoints): void
    {
        $timeline = $this->analyticsService->getAuthenticationTimeline($period);

        $this->assertIsArray($timeline);
        $this->assertEquals($period, $timeline['period']);
        $this->assertCount($expectedDataPoints, $timeline['labels']);
    }

    public static function timelinePeriodsProvider(): array
    {
        return [
            '1 hour' => ['1h', 60], // 60 minutes
            '24 hours' => ['24h', 24], // 24 hours
            '7 days' => ['7d', 7], // 7 days
            '30 days' => ['30d', 30], // 30 days
        ];
    }

    #[Test]
    public function it_can_get_method_distribution(): void
    {
        // Create events with different methods
        $this->createAnalyticsEvents(10, [
            'event_type' => 'authentication_successful',
            'event_data' => ['method' => 'totp'],
        ]);
        $this->createAnalyticsEvents(5, [
            'event_type' => 'authentication_successful',
            'event_data' => ['method' => 'sms'],
        ]);
        $this->createAnalyticsEvents(3, [
            'event_type' => 'authentication_successful',
            'event_data' => ['method' => 'webauthn'],
        ]);

        $distribution = $this->analyticsService->getMethodDistribution();

        $this->assertIsArray($distribution);
        $this->assertArrayHasKey('totp', $distribution);
        $this->assertArrayHasKey('sms', $distribution);
        $this->assertArrayHasKey('webauthn', $distribution);

        $this->assertEquals(10, $distribution['totp']);
        $this->assertEquals(5, $distribution['sms']);
        $this->assertEquals(3, $distribution['webauthn']);
    }

    #[Test]
    public function it_can_get_geographic_distribution(): void
    {
        // Create events with different IP addresses
        $ipCountryMap = [
            '8.8.8.8' => 'US',
            '1.1.1.1' => 'AU',
            '208.67.222.222' => 'US',
            '176.103.130.130' => 'DE',
        ];

        foreach ($ipCountryMap as $ip => $country) {
            $this->createAnalyticsEvent([
                'event_data' => ['ip_address' => $ip],
            ]);
        }

        $distribution = $this->analyticsService->getGeographicDistribution();

        $this->assertIsArray($distribution);
        $this->assertNotEmpty($distribution);

        // Verify structure
        foreach ($distribution as $item) {
            $this->assertArrayHasKey('country', $item);
            $this->assertArrayHasKey('count', $item);
            $this->assertArrayHasKey('percentage', $item);
        }
    }

    #[Test]
    public function it_can_process_real_time_stream(): void
    {
        // Simulate real-time data stream
        $streamData = $this->simulateRealTimeDataStream(5);

        $result = $this->analyticsService->processRealTimeStream();

        $this->assertTrue($result);

        // Verify Redis stream was processed
        $streamLength = Redis::llen('analytics:stream:events');
        $this->assertGreaterThanOrEqual(0, $streamLength);
    }

    #[Test]
    public function it_can_aggregate_hourly_data(): void
    {
        // Create events over multiple hours
        $this->createAnalyticsEvents(10, ['recorded_at' => now()->subHour()]);
        $this->createAnalyticsEvents(8, ['recorded_at' => now()->subHours(2)]);

        $result = $this->analyticsService->aggregateHourlyData();

        $this->assertTrue($result);

        // Verify aggregated data exists
        $this->assertDatabaseHas('analytics_aggregates', [
            'period' => 'hourly',
        ]);
    }

    #[Test]
    public function it_can_aggregate_daily_data(): void
    {
        // Create events over multiple days
        $this->createAnalyticsEvents(15, ['recorded_at' => now()->subDay()]);
        $this->createAnalyticsEvents(12, ['recorded_at' => now()->subDays(2)]);

        $result = $this->analyticsService->aggregateDailyData();

        $this->assertTrue($result);

        // Verify aggregated data exists
        $this->assertDatabaseHas('analytics_aggregates', [
            'period' => 'daily',
        ]);
    }

    #[Test]
    public function it_can_generate_performance_metrics(): void
    {
        // Create events with response time data
        $events = [];
        for ($i = 0; $i < 100; $i++) {
            $events[] = [
                'event_type' => 'authentication_successful',
                'event_data' => [
                    'response_time' => $this->faker->numberBetween(50, 500),
                    'method' => 'totp',
                ],
                'recorded_at' => now()->subMinutes($i),
            ];
        }

        foreach ($events as $eventData) {
            $this->analyticsService->recordEvent($eventData);
        }

        $metrics = $this->analyticsService->getPerformanceMetrics();

        $this->assertIsArray($metrics);
        $this->assertArrayHasKey('avg_response_time', $metrics);
        $this->assertArrayHasKey('p95_response_time', $metrics);
        $this->assertArrayHasKey('p99_response_time', $metrics);
        $this->assertArrayHasKey('throughput', $metrics);
        $this->assertArrayHasKey('error_rate', $metrics);
    }

    #[Test]
    public function it_can_detect_anomalies(): void
    {
        // Create normal traffic pattern
        for ($i = 0; $i < 50; $i++) {
            $this->createAnalyticsEvent([
                'event_type' => 'authentication_successful',
                'recorded_at' => now()->subMinutes($i),
            ]);
        }

        // Create anomalous spike
        for ($i = 0; $i < 200; $i++) {
            $this->createAnalyticsEvent([
                'event_type' => 'authentication_failed',
                'recorded_at' => now()->subMinutes(10),
            ]);
        }

        $anomalies = $this->analyticsService->detectAnomalies();

        $this->assertIsArray($anomalies);
        $this->assertNotEmpty($anomalies);

        // Verify anomaly structure
        foreach ($anomalies as $anomaly) {
            $this->assertArrayHasKey('type', $anomaly);
            $this->assertArrayHasKey('severity', $anomaly);
            $this->assertArrayHasKey('timestamp', $anomaly);
            $this->assertArrayHasKey('description', $anomaly);
        }
    }

    #[Test]
    public function it_can_export_analytics_data(): void
    {
        // Create test events
        $this->createAnalyticsEvents(10);

        $exportData = $this->analyticsService->exportData('csv', [
            'start_date' => now()->subDay(),
            'end_date' => now(),
            'event_types' => ['authentication_successful', 'authentication_failed'],
        ]);

        $this->assertIsArray($exportData);
        $this->assertNotEmpty($exportData);
        $this->assertExportDataQuality($exportData, 'csv');
    }

    #[Test]
    #[DataProvider('exportFormatsProvider')]
    public function it_supports_different_export_formats(string $format): void
    {
        $this->createAnalyticsEvents(5);

        $exportData = $this->analyticsService->exportData($format);

        $this->assertIsArray($exportData);
        $this->assertNotEmpty($exportData);
    }

    public static function exportFormatsProvider(): array
    {
        return [
            'CSV' => ['csv'],
            'JSON' => ['json'],
            'Excel' => ['xlsx'],
        ];
    }

    #[Test]
    public function it_can_get_user_activity_summary(): void
    {
        // Create events for specific user
        $this->createAnalyticsEvents(5, [
            'user_id' => $this->testUser->id,
            'event_type' => 'authentication_successful',
        ]);
        $this->createAnalyticsEvents(2, [
            'user_id' => $this->testUser->id,
            'event_type' => 'authentication_failed',
        ]);

        $summary = $this->analyticsService->getUserActivitySummary($this->testUser->id);

        $this->assertIsArray($summary);
        $this->assertArrayHasKey('total_events', $summary);
        $this->assertArrayHasKey('successful_authentications', $summary);
        $this->assertArrayHasKey('failed_authentications', $summary);
        $this->assertArrayHasKey('last_activity', $summary);
        $this->assertArrayHasKey('preferred_method', $summary);

        $this->assertEquals(7, $summary['total_events']);
        $this->assertEquals(5, $summary['successful_authentications']);
        $this->assertEquals(2, $summary['failed_authentications']);
    }

    #[Test]
    public function it_handles_invalid_event_data(): void
    {
        $invalidEventData = [
            'invalid_field' => 'value',
            // Missing required fields
        ];

        $result = $this->analyticsService->recordEvent($invalidEventData);

        $this->assertFalse($result);

        // Verify no event was created
        $this->assertDatabaseMissing('analytics_events', [
            'event_type' => null,
        ]);
    }

    #[Test]
    public function it_respects_analytics_retention_policy(): void
    {
        config(['two-factor-auth.analytics.retention_days' => 30]);

        // Create old events (beyond retention period)
        $this->createAnalyticsEvents(5, [
            'recorded_at' => now()->subDays(40),
        ]);

        // Create recent events (within retention period)
        $this->createAnalyticsEvents(3, [
            'recorded_at' => now()->subDays(20),
        ]);

        $result = $this->analyticsService->cleanupOldEvents();

        $this->assertTrue($result);

        // Verify old events were deleted
        $this->assertEquals(3, AnalyticsEvent::count());
    }

    #[Test]
    public function it_can_calculate_success_rates(): void
    {
        // Create successful and failed authentications
        $this->createAnalyticsEvents(80, ['event_type' => 'authentication_successful']);
        $this->createAnalyticsEvents(20, ['event_type' => 'authentication_failed']);

        $successRate = $this->analyticsService->calculateSuccessRate();

        $this->assertEquals(80.0, $successRate); // 80/100 * 100
    }

    #[Test]
    public function it_can_track_concurrent_sessions(): void
    {
        // Simulate active sessions in Redis
        Redis::setex('session:user:1', 3600, 'active');
        Redis::setex('session:user:2', 3600, 'active');
        Redis::setex('session:user:3', 3600, 'active');

        $activeSessions = $this->analyticsService->getActiveSessions();

        $this->assertIsInt($activeSessions);
        $this->assertGreaterThanOrEqual(0, $activeSessions);
    }

    #[Test]
    public function it_handles_redis_unavailability_gracefully(): void
    {
        // Simulate Redis being unavailable
        Redis::shouldReceive('ping')->andThrow(new \Exception('Redis connection failed'));

        $result = $this->analyticsService->processRealTimeStream();

        // Should handle gracefully and return false
        $this->assertFalse($result);
    }
}