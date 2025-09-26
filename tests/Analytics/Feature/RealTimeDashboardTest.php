<?php

declare(strict_types=1);

namespace WebMonks\LaravelTwoFA\Tests\Analytics\Feature;

use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Redis;
use PHPUnit\Framework\Attributes\Test;
use WebMonks\LaravelTwoFA\Events\DashboardDataUpdated;
use WebMonks\LaravelTwoFA\Tests\Analytics\AnalyticsTestCase;

/**
 * Feature tests for real-time analytics dashboard
 */
class RealTimeDashboardTest extends AnalyticsTestCase
{
    use WithFaker;

    #[Test]
    public function it_can_load_dashboard_with_initial_data(): void
    {
        // Create test analytics data
        $this->createAnalyticsEvents(20);
        $this->createTimeSeriesData('authentication_successful', 24);

        $this->actingAs($this->testUser);

        $response = $this->getJson('/api/analytics/dashboard');

        $response->assertStatus(Response::HTTP_OK);
        $this->assertDashboardDataStructure($response->json());

        $data = $response->json();
        $this->assertArrayHasKey('real_time', $data);
        $this->assertTrue($data['real_time']);
    }

    #[Test]
    public function it_provides_real_time_metrics(): void
    {
        $this->createAnalyticsEvents(10, ['event_type' => 'authentication_successful']);
        $this->createAnalyticsEvents(2, ['event_type' => 'authentication_failed']);

        $this->actingAs($this->testUser);

        $response = $this->getJson('/api/analytics/dashboard/metrics');

        $response->assertStatus(Response::HTTP_OK);
        $response->assertJsonStructure([
            'total_users',
            'active_sessions',
            'authentication_rate',
            'success_rate',
            'failed_attempts',
            'response_time',
            'timestamp'
        ]);

        $metrics = $response->json();
        $this->assertEquals(83.33, $metrics['success_rate']); // 10/12 * 100
    }

    #[Test]
    public function it_streams_real_time_authentication_timeline(): void
    {
        $this->createTimeSeriesData('authentication_successful', 6);

        $this->actingAs($this->testUser);

        $response = $this->getJson('/api/analytics/dashboard/timeline?period=6h');

        $response->assertStatus(Response::HTTP_OK);

        $timeline = $response->json();
        $this->assertChartDataFormat($timeline, 'line');
        $this->assertCount(6, $timeline['data']['datasets'][0]['data']);
    }

    #[Test]
    public function it_provides_method_distribution_pie_chart(): void
    {
        // Create diverse method data
        $methods = ['totp', 'sms', 'email', 'webauthn', 'backup_codes'];
        foreach ($methods as $method) {
            $this->createAnalyticsEvents(rand(5, 20), [
                'event_type' => 'authentication_successful',
                'event_data' => ['method' => $method],
            ]);
        }

        $this->actingAs($this->testUser);

        $response = $this->getJson('/api/analytics/dashboard/method-distribution');

        $response->assertStatus(Response::HTTP_OK);

        $chart = $response->json();
        $this->assertChartDataFormat($chart, 'pie');
        $this->assertCount(5, $chart['data']['datasets'][0]['data']);
        $this->assertCount(5, $chart['labels']);
    }

    #[Test]
    public function it_displays_geographic_heat_map(): void
    {
        $geoData = $this->createGeographicData();

        $this->actingAs($this->testUser);

        $response = $this->getJson('/api/analytics/dashboard/geographic');

        $response->assertStatus(Response::HTTP_OK);

        $data = $response->json();
        $this->assertArrayHasKey('type', $data);
        $this->assertArrayHasKey('data', $data);
        $this->assertEquals('map', $data['type']);

        // Verify geographic data structure
        foreach ($data['data'] as $country) {
            $this->assertArrayHasKey('country_code', $country);
            $this->assertArrayHasKey('total_authentications', $country);
            $this->assertArrayHasKey('coordinates', $country);
        }
    }

    #[Test]
    public function it_supports_server_sent_events_for_real_time_updates(): void
    {
        $this->actingAs($this->testUser);

        $response = $this->get('/api/analytics/dashboard/stream');

        $response->assertStatus(Response::HTTP_OK);
        $response->assertHeader('Content-Type', 'text/event-stream');
        $response->assertHeader('Cache-Control', 'no-cache');
        $response->assertHeader('Connection', 'keep-alive');
    }

    #[Test]
    public function it_broadcasts_dashboard_updates_via_websockets(): void
    {
        Broadcast::shouldReceive('event')
            ->once()
            ->with(\Mockery::type(DashboardDataUpdated::class));

        // Trigger real-time update
        $this->analyticsService->recordEvent([
            'event_type' => 'authentication_successful',
            'user_id' => $this->testUser->id,
            'data' => ['method' => 'totp'],
        ]);

        // Process real-time updates
        $this->artisan('analytics:process-stream');
    }

    #[Test]
    public function it_handles_websocket_connection_failures_gracefully(): void
    {
        // Mock WebSocket connection failure
        config(['broadcasting.default' => 'null']);

        $this->actingAs($this->testUser);

        $response = $this->getJson('/api/analytics/dashboard');

        // Should still work with polling fallback
        $response->assertStatus(Response::HTTP_OK);
        $this->assertDashboardDataStructure($response->json());
    }

    #[Test]
    public function it_provides_performance_monitoring_dashboard(): void
    {
        // Create performance data
        $performanceMetrics = $this->createPerformanceMetrics();

        $this->actingAs($this->testUser);

        $response = $this->getJson('/api/analytics/dashboard/performance');

        $response->assertStatus(Response::HTTP_OK);

        $data = $response->json();
        $this->assertArrayHasKey('response_times', $data);
        $this->assertArrayHasKey('throughput', $data);
        $this->assertArrayHasKey('error_rates', $data);
        $this->assertArrayHasKey('resource_usage', $data);
    }

    #[Test]
    public function it_shows_alert_notifications_for_anomalies(): void
    {
        // Create anomalous traffic pattern
        $this->createAnalyticsEvents(100, [
            'event_type' => 'authentication_failed',
            'recorded_at' => now()->subMinutes(5),
        ]);

        $this->actingAs($this->testUser);

        $response = $this->getJson('/api/analytics/dashboard/alerts');

        $response->assertStatus(Response::HTTP_OK);

        $alerts = $response->json();
        $this->assertIsArray($alerts);

        if (!empty($alerts)) {
            foreach ($alerts as $alert) {
                $this->assertArrayHasKey('type', $alert);
                $this->assertArrayHasKey('severity', $alert);
                $this->assertArrayHasKey('message', $alert);
                $this->assertArrayHasKey('timestamp', $alert);
            }
        }
    }

    #[Test]
    public function it_supports_dashboard_customization(): void
    {
        $this->actingAs($this->testUser);

        $customization = [
            'widgets' => [
                ['type' => 'metrics', 'position' => 1],
                ['type' => 'timeline', 'position' => 2],
                ['type' => 'methods', 'position' => 3],
            ],
            'refresh_interval' => 30,
            'theme' => 'dark',
        ];

        $response = $this->postJson('/api/analytics/dashboard/customize', $customization);

        $response->assertStatus(Response::HTTP_OK);
        $response->assertJson(['success' => true]);

        // Verify customization was saved
        $getResponse = $this->getJson('/api/analytics/dashboard/customization');
        $getResponse->assertStatus(Response::HTTP_OK);
        $getResponse->assertJsonFragment(['theme' => 'dark']);
    }

    #[Test]
    public function it_supports_dashboard_export_functionality(): void
    {
        $this->createAnalyticsEvents(50);

        $this->actingAs($this->testUser);

        $response = $this->postJson('/api/analytics/dashboard/export', [
            'format' => 'pdf',
            'components' => ['metrics', 'timeline', 'methods'],
            'date_range' => [
                'start' => now()->subDays(7)->toDateString(),
                'end' => now()->toDateString(),
            ],
        ]);

        $response->assertStatus(Response::HTTP_OK);
        $response->assertJsonStructure([
            'download_url',
            'expires_at',
            'file_size',
        ]);
    }

    #[Test]
    public function it_provides_drill_down_analytics(): void
    {
        // Create detailed event data
        $this->createAnalyticsEvents(20, [
            'event_type' => 'authentication_failed',
            'event_data' => [
                'method' => 'totp',
                'error_code' => 'invalid_token',
                'ip_address' => '192.168.1.100',
            ],
        ]);

        $this->actingAs($this->testUser);

        $response = $this->getJson('/api/analytics/dashboard/drill-down?metric=failed_authentications&filter=method:totp');

        $response->assertStatus(Response::HTTP_OK);

        $data = $response->json();
        $this->assertArrayHasKey('events', $data);
        $this->assertArrayHasKey('breakdown', $data);
        $this->assertArrayHasKey('filters_applied', $data);

        // Verify filtered results
        $this->assertEquals(['method:totp'], $data['filters_applied']);
    }

    #[Test]
    public function it_handles_high_frequency_real_time_updates(): void
    {
        // Simulate high-frequency events
        $events = $this->simulateRealTimeDataStream(100, 0.1); // 100 events with 0.1s interval

        $this->actingAs($this->testUser);

        // Process the stream
        $this->artisan('analytics:process-stream --batch-size=50');

        $response = $this->getJson('/api/analytics/dashboard/metrics');
        $response->assertStatus(Response::HTTP_OK);

        // Verify metrics were updated
        $metrics = $response->json();
        $this->assertGreaterThan(0, $metrics['authentication_rate']);
    }

    #[Test]
    public function it_supports_multi_user_dashboard_sessions(): void
    {
        $user1 = $this->testUser;
        $user2 = User::factory()->create();

        // User 1 connects to dashboard
        $this->actingAs($user1);
        $response1 = $this->getJson('/api/analytics/dashboard');
        $response1->assertStatus(Response::HTTP_OK);

        // User 2 connects to dashboard
        $this->actingAs($user2);
        $response2 = $this->getJson('/api/analytics/dashboard');
        $response2->assertStatus(Response::HTTP_OK);

        // Both should receive the same data (system-wide analytics)
        $this->assertEquals(
            $response1->json('metrics.total_users'),
            $response2->json('metrics.total_users')
        );
    }

    #[Test]
    public function it_provides_api_rate_limiting_for_dashboard_endpoints(): void
    {
        $this->actingAs($this->testUser);

        // Make multiple rapid requests
        for ($i = 0; $i < 70; $i++) {
            $response = $this->getJson('/api/analytics/dashboard/metrics');

            if ($response->status() === Response::HTTP_TOO_MANY_REQUESTS) {
                $this->assertEquals(Response::HTTP_TOO_MANY_REQUESTS, $response->status());
                $response->assertHeader('X-RateLimit-Limit');
                $response->assertHeader('X-RateLimit-Remaining');
                break;
            }
        }
    }

    #[Test]
    public function it_handles_dashboard_data_caching(): void
    {
        $this->createAnalyticsEvents(10);

        $this->actingAs($this->testUser);

        // First request
        $start1 = microtime(true);
        $response1 = $this->getJson('/api/analytics/dashboard');
        $time1 = microtime(true) - $start1;

        // Second request (should be faster due to caching)
        $start2 = microtime(true);
        $response2 = $this->getJson('/api/analytics/dashboard');
        $time2 = microtime(true) - $start2;

        $response1->assertStatus(Response::HTTP_OK);
        $response2->assertStatus(Response::HTTP_OK);

        // Second request should be significantly faster
        $this->assertLessThan($time1, $time2);

        // Data should be identical
        $this->assertEquals($response1->json(), $response2->json());
    }

    #[Test]
    public function it_provides_mobile_optimized_dashboard_view(): void
    {
        $this->actingAs($this->testUser);

        $response = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 14_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/14.0 Mobile/15E148 Safari/604.1',
        ])->getJson('/api/analytics/dashboard?view=mobile');

        $response->assertStatus(Response::HTTP_OK);

        $data = $response->json();
        $this->assertArrayHasKey('mobile_optimized', $data);
        $this->assertTrue($data['mobile_optimized']);

        // Mobile view should have simplified metrics
        $this->assertArrayHasKey('simplified_metrics', $data);
    }

    #[Test]
    public function it_requires_proper_authentication_for_dashboard_access(): void
    {
        $response = $this->getJson('/api/analytics/dashboard');

        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
    }

    #[Test]
    public function it_enforces_dashboard_access_permissions(): void
    {
        // Create user without analytics permissions
        $unauthorizedUser = User::factory()->create();

        $this->actingAs($unauthorizedUser);

        $response = $this->getJson('/api/analytics/dashboard');

        $response->assertStatus(Response::HTTP_FORBIDDEN);
        $response->assertJson(['error' => 'Insufficient permissions to access analytics dashboard']);
    }

    #[Test]
    public function it_handles_dashboard_timezone_preferences(): void
    {
        $this->actingAs($this->testUser);

        // Set timezone preference
        $response = $this->postJson('/api/user/preferences', [
            'timezone' => 'America/New_York',
        ]);

        $response->assertStatus(Response::HTTP_OK);

        // Get dashboard data
        $dashboardResponse = $this->getJson('/api/analytics/dashboard/timeline');

        $dashboardResponse->assertStatus(Response::HTTP_OK);

        $timeline = $dashboardResponse->json();
        // Verify timestamps are in user's timezone
        $this->assertStringContains('-04:00', $timeline['labels'][0] ?? ''); // EST offset
    }
}