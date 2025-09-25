<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use WebMonks\Laravel2FA\Models\TwoFactorAuth;
use WebMonks\Laravel2FA\Services\TwoFactorAuthenticationService;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\User;

class PerformanceIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected TwoFactorAuthenticationService $twoFactorService;
    protected array $performanceMetrics = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->twoFactorService = app(TwoFactorAuthenticationService::class);
        $this->configurePerformanceEnvironment();
        $this->initializePerformanceMetrics();
    }

    protected function configurePerformanceEnvironment(): void
    {
        // Enable all providers for comprehensive testing
        Config::set('two-factor.sms.enabled', true);
        Config::set('two-factor.whatsapp.enabled', true);
        Config::set('two-factor.voice.enabled', true);
        Config::set('two-factor.push.enabled', true);

        // Configure for performance testing
        Config::set('two-factor.performance.batch_processing', true);
        Config::set('two-factor.performance.concurrent_connections', 10);
        Config::set('two-factor.performance.queue_processing', true);
        Config::set('two-factor.performance.caching.enabled', true);
        Config::set('two-factor.performance.connection_pooling', true);

        // Configure fallback for load testing
        Config::set('two-factor.fallback.enabled', true);
        Config::set('two-factor.fallback.strategy', 'parallel');
        Config::set('two-factor.fallback.concurrent_attempts', 5);
    }

    protected function initializePerformanceMetrics(): void
    {
        $this->performanceMetrics = [
            'single_request_times' => [],
            'batch_request_times' => [],
            'concurrent_request_times' => [],
            'memory_usage' => [],
            'provider_response_times' => [],
            'database_query_counts' => [],
            'cache_hit_rates' => [],
        ];
    }

    // ========== SINGLE PROVIDER PERFORMANCE TESTS ==========

    public function test_single_sms_request_performance(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response(['sid' => 'SMS123', 'status' => 'sent'], 201),
        ]);

        $user = User::factory()->create(['phone_number' => '+15551234567']);
        Config::set('two-factor.sms.default', 'twilio');

        $startTime = microtime(true);
        $startMemory = memory_get_usage(true);

        $result = $this->twoFactorService->generateAndSendCode($user, 'sms');

        $endTime = microtime(true);
        $endMemory = memory_get_usage(true);

        $this->assertTrue($result);

        $responseTime = ($endTime - $startTime) * 1000; // Convert to milliseconds
        $memoryUsed = $endMemory - $startMemory;

        $this->performanceMetrics['single_request_times'][] = $responseTime;
        $this->performanceMetrics['memory_usage'][] = $memoryUsed;

        // Performance assertions
        $this->assertLessThan(500, $responseTime, 'SMS request took longer than 500ms');
        $this->assertLessThan(1024 * 1024, $memoryUsed, 'SMS request used more than 1MB memory');

        // Verify database efficiency
        $queryCount = count(\DB::getQueryLog());
        $this->assertLessThan(5, $queryCount, 'Too many database queries for single SMS');
    }

    public function test_single_push_request_performance(): void
    {
        Http::fake([
            'fcm.googleapis.com/*' => Http::response(['success' => 1, 'message_id' => 'FCM123'], 200),
        ]);

        $user = User::factory()->create(['push_device_token' => 'device_token_123']);
        Config::set('two-factor.push.default', 'fcm');

        $startTime = microtime(true);

        $result = $this->twoFactorService->generateAndSendCode($user, 'push');

        $endTime = microtime(true);
        $responseTime = ($endTime - $startTime) * 1000;

        $this->assertTrue($result);
        $this->performanceMetrics['single_request_times'][] = $responseTime;

        // Push notifications should be faster than SMS
        $this->assertLessThan(300, $responseTime, 'Push notification took longer than 300ms');
    }

    // ========== BATCH PROCESSING PERFORMANCE TESTS ==========

    public function test_batch_sms_processing_performance(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response(['sid' => 'SMS_BATCH', 'status' => 'sent'], 201),
        ]);

        // Create 50 users for batch testing
        $users = User::factory()->count(50)->create([
            'phone_number' => '+15551234567'
        ]);

        Config::set('two-factor.sms.default', 'twilio');
        Config::set('two-factor.batch_processing.enabled', true);
        Config::set('two-factor.batch_processing.batch_size', 10);

        $startTime = microtime(true);
        $startMemory = memory_get_usage(true);

        $results = [];
        foreach ($users as $user) {
            $results[] = $this->twoFactorService->generateAndSendCode($user, 'sms');
        }

        $endTime = microtime(true);
        $endMemory = memory_get_usage(true);

        $totalTime = ($endTime - $startTime) * 1000;
        $memoryUsed = $endMemory - $startMemory;
        $averageTimePerUser = $totalTime / count($users);

        $this->performanceMetrics['batch_request_times'][] = $totalTime;
        $this->performanceMetrics['memory_usage'][] = $memoryUsed;

        // All requests should succeed
        $this->assertCount(50, array_filter($results));

        // Batch processing should be efficient
        $this->assertLessThan(100, $averageTimePerUser, 'Batch processing average time per user > 100ms');
        $this->assertLessThan(10 * 1024 * 1024, $memoryUsed, 'Batch processing used more than 10MB memory');

        // Verify database records
        $this->assertEquals(50, TwoFactorAuth::count());
    }

    public function test_concurrent_provider_performance(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response(['sid' => 'CONCURRENT', 'status' => 'sent'], 201)->delay(100),
            'fcm.googleapis.com/*' => Http::response(['success' => 1], 200)->delay(50),
        ]);

        $users = User::factory()->count(20)->create([
            'phone_number' => '+15551234567',
            'push_device_token' => 'concurrent_token_123',
        ]);

        $startTime = microtime(true);

        // Simulate concurrent requests across different providers
        $promises = [];
        foreach ($users as $index => $user) {
            $method = $index % 2 === 0 ? 'sms' : 'push'; // Alternate between SMS and Push
            $promises[] = $this->twoFactorService->generateAndSendCodeAsync($user, $method);
        }

        // Wait for all promises to complete
        $results = array_map(fn($promise) => $promise->wait(), $promises);

        $endTime = microtime(true);
        $totalTime = ($endTime - $startTime) * 1000;

        $this->performanceMetrics['concurrent_request_times'][] = $totalTime;

        // All concurrent requests should succeed
        $this->assertCount(20, array_filter($results));

        // Concurrent processing should be faster than sequential
        $this->assertLessThan(3000, $totalTime, 'Concurrent processing took longer than 3 seconds');

        // Verify both providers were used
        $smsCount = TwoFactorAuth::where('method', 'sms')->count();
        $pushCount = TwoFactorAuth::where('method', 'push')->count();

        $this->assertEquals(10, $smsCount);
        $this->assertEquals(10, $pushCount);
    }

    // ========== LOAD TESTING SCENARIOS ==========

    public function test_high_load_scenario_100_concurrent_users(): void
    {
        Http::fake([
            '*' => Http::response(['success' => true], 200)->delay(mt_rand(50, 200)),
        ]);

        $users = User::factory()->count(100)->create([
            'phone_number' => '+15551234567',
        ]);

        $startTime = microtime(true);
        $startMemory = memory_get_usage(true);

        Queue::fake(); // Use queue for high load

        $results = [];
        foreach ($users as $user) {
            $results[] = $this->twoFactorService->generateAndSendCode($user, 'sms');
        }

        $endTime = microtime(true);
        $endMemory = memory_get_usage(true);

        $totalTime = ($endTime - $startTime) * 1000;
        $memoryUsed = $endMemory - $startMemory;
        $averageTime = $totalTime / count($users);

        // Performance thresholds for high load
        $this->assertLessThan(50, $averageTime, 'High load average time per user > 50ms');
        $this->assertLessThan(50 * 1024 * 1024, $memoryUsed, 'High load used more than 50MB memory');

        // All users should be processed
        $this->assertCount(100, array_filter($results));

        // Verify queue usage for efficiency
        Queue::assertPushedOn('two-factor', \WebMonks\Laravel2FA\Jobs\SendTwoFactorCodeJob::class);
    }

    public function test_stress_test_500_users_mixed_providers(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response(['success' => true], 200)->delay(mt_rand(100, 300)),
            'fcm.googleapis.com/*' => Http::response(['success' => 1], 200)->delay(mt_rand(50, 150)),
            'rest.nexmo.com/*' => Http::response(['message-count' => '1'], 200)->delay(mt_rand(80, 250)),
        ]);

        $users = User::factory()->count(500)->create([
            'phone_number' => '+15551234567',
            'push_device_token' => 'stress_test_token',
        ]);

        $providers = ['sms', 'push', 'whatsapp'];
        $startTime = microtime(true);
        $peakMemory = 0;

        Queue::fake();

        foreach ($users as $index => $user) {
            $provider = $providers[$index % count($providers)];
            $this->twoFactorService->generateAndSendCode($user, $provider);

            // Monitor memory usage during stress test
            $currentMemory = memory_get_usage(true);
            $peakMemory = max($peakMemory, $currentMemory);
        }

        $endTime = microtime(true);
        $totalTime = ($endTime - $startTime) * 1000;

        $this->performanceMetrics['stress_test_time'] = $totalTime;
        $this->performanceMetrics['stress_test_peak_memory'] = $peakMemory;

        // Stress test thresholds
        $this->assertLessThan(30000, $totalTime, 'Stress test took longer than 30 seconds');
        $this->assertLessThan(100 * 1024 * 1024, $peakMemory, 'Stress test peak memory > 100MB');

        // Verify distribution across providers
        $distribution = [
            'sms' => TwoFactorAuth::where('method', 'sms')->count(),
            'push' => TwoFactorAuth::where('method', 'push')->count(),
            'whatsapp' => TwoFactorAuth::where('method', 'whatsapp')->count(),
        ];

        foreach ($distribution as $method => $count) {
            $this->assertGreaterThan(150, $count, "Too few {$method} requests processed");
        }
    }

    // ========== FALLBACK PERFORMANCE TESTS ==========

    public function test_fallback_chain_performance_under_load(): void
    {
        // Mock primary provider failures, secondary success
        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/*/Messages.json' => Http::sequence()
                ->push(['error' => 'Service unavailable'], 503, ['X-Response-Time' => '200'])
                ->push(['sid' => 'FALLBACK_SUCCESS'], 201, ['X-Response-Time' => '150']),
            'fcm.googleapis.com/*' => Http::response(['success' => 1], 200, ['X-Response-Time' => '100']),
        ]);

        Config::set('two-factor.fallback.enabled', true);
        Config::set('two-factor.fallback.chain', ['sms', 'push']);

        $users = User::factory()->count(50)->create([
            'phone_number' => '+15551234567',
            'push_device_token' => 'fallback_token',
        ]);

        $startTime = microtime(true);
        $fallbackSuccesses = 0;

        foreach ($users as $user) {
            $result = $this->twoFactorService->generateAndSendCodeWithFallback($user);
            if ($result) {
                $fallbackSuccesses++;
            }
        }

        $endTime = microtime(true);
        $totalTime = ($endTime - $startTime) * 1000;
        $averageTimeWithFallback = $totalTime / count($users);

        // Fallback should still be performant
        $this->assertLessThan(200, $averageTimeWithFallback, 'Fallback average time > 200ms');
        $this->assertGreaterThan(45, $fallbackSuccesses, 'Too many fallback failures');

        // Verify fallback was actually used (push notifications sent)
        $pushCount = TwoFactorAuth::where('method', 'push')->count();
        $this->assertGreaterThan(40, $pushCount, 'Fallback to push not working');
    }

    // ========== MEMORY AND RESOURCE OPTIMIZATION TESTS ==========

    public function test_memory_efficiency_during_sustained_load(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $initialMemory = memory_get_usage(true);
        $memoryReadings = [];

        // Simulate sustained load over time
        for ($batch = 0; $batch < 10; $batch++) {
            $users = User::factory()->count(20)->create([
                'phone_number' => '+15551234567',
            ]);

            foreach ($users as $user) {
                $this->twoFactorService->generateAndSendCode($user, 'sms');
            }

            $currentMemory = memory_get_usage(true);
            $memoryReadings[] = $currentMemory - $initialMemory;

            // Force garbage collection
            gc_collect_cycles();
        }

        $peakMemoryIncrease = max($memoryReadings);
        $finalMemoryIncrease = end($memoryReadings);

        // Memory should not continuously grow
        $this->assertLessThan(20 * 1024 * 1024, $peakMemoryIncrease, 'Memory usage increased by more than 20MB');
        $this->assertLessThan($peakMemoryIncrease * 0.8, $finalMemoryIncrease, 'Memory not being released properly');
    }

    public function test_database_connection_efficiency(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        \DB::enableQueryLog();

        $users = User::factory()->count(100)->create([
            'phone_number' => '+15551234567',
        ]);

        foreach ($users as $user) {
            $this->twoFactorService->generateAndSendCode($user, 'sms');
        }

        $queries = \DB::getQueryLog();
        $queryCount = count($queries);
        $duplicateQueries = $this->countDuplicateQueries($queries);

        // Database efficiency assertions
        $this->assertLessThan(250, $queryCount, 'Too many database queries for 100 users');
        $this->assertLessThan(10, $duplicateQueries, 'Too many duplicate queries (poor caching)');

        // Verify connection pooling efficiency
        $this->assertLessThan(5, \DB::getConnections()->count(), 'Too many database connections');
    }

    // ========== CACHING PERFORMANCE TESTS ==========

    public function test_caching_improves_performance(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $user = User::factory()->create(['phone_number' => '+15551234567']);

        // First request (cold cache)
        $startTime = microtime(true);
        $result1 = $this->twoFactorService->generateAndSendCode($user, 'sms');
        $coldCacheTime = (microtime(true) - $startTime) * 1000;

        $this->assertTrue($result1);

        // Second request (warm cache)
        $startTime = microtime(true);
        $result2 = $this->twoFactorService->generateAndSendCode($user, 'sms');
        $warmCacheTime = (microtime(true) - $startTime) * 1000;

        $this->assertTrue($result2);

        // Cached request should be faster (or similar due to rate limiting)
        $performanceImprovement = $coldCacheTime - $warmCacheTime;

        // Cache should provide some benefit or at least not slow things down
        $this->assertGreaterThanOrEqual(-50, $performanceImprovement, 'Caching significantly slowed down requests');

        // Test cache hit rate
        $cacheStats = app('cache')->getStore()->stats();
        if ($cacheStats) {
            $hitRate = $cacheStats['hits'] / ($cacheStats['hits'] + $cacheStats['misses']);
            $this->assertGreaterThan(0.5, $hitRate, 'Cache hit rate too low');
        }
    }

    // ========== NETWORK PERFORMANCE TESTS ==========

    public function test_network_timeout_handling_performance(): void
    {
        // Mock slow and timeout responses
        Http::fake([
            'api.twilio.com/*' => Http::response(['success' => true], 200)->delay(5000), // 5 second delay
            'fcm.googleapis.com/*' => Http::response(['success' => 1], 200)->delay(100),
        ]);

        Config::set('two-factor.network.timeout', 3); // 3 second timeout
        Config::set('two-factor.fallback.enabled', true);
        Config::set('two-factor.fallback.chain', ['sms', 'push']);

        $user = User::factory()->create([
            'phone_number' => '+15551234567',
            'push_device_token' => 'timeout_test_token',
        ]);

        $startTime = microtime(true);

        $result = $this->twoFactorService->generateAndSendCodeWithFallback($user);

        $endTime = microtime(true);
        $totalTime = ($endTime - $startTime) * 1000;

        $this->assertTrue($result);

        // Should timeout on SMS and fallback to push quickly
        $this->assertLessThan(4000, $totalTime, 'Timeout handling took too long');

        // Verify fallback to push was used
        $this->assertDatabaseHas('two_factor_auth', [
            'authenticatable_id' => $user->id,
            'method' => 'push',
        ]);
    }

    // ========== PERFORMANCE REPORTING ==========

    public function test_performance_metrics_collection(): void
    {
        $metricsCollector = app('two-factor.performance-metrics');

        Http::fake(['*' => Http::response(['success' => true], 200)->delay(150)]);

        $user = User::factory()->create(['phone_number' => '+15551234567']);

        // Generate various requests to collect metrics
        foreach (['sms', 'push', 'whatsapp'] as $method) {
            for ($i = 0; $i < 5; $i++) {
                $this->twoFactorService->generateAndSendCode($user, $method);
            }
        }

        $metrics = $metricsCollector->getMetrics();

        // Verify comprehensive metrics collection
        $this->assertArrayHasKey('average_response_time', $metrics);
        $this->assertArrayHasKey('peak_memory_usage', $metrics);
        $this->assertArrayHasKey('provider_performance', $metrics);
        $this->assertArrayHasKey('cache_statistics', $metrics);
        $this->assertArrayHasKey('database_efficiency', $metrics);

        // Verify provider-specific metrics
        foreach (['sms', 'push', 'whatsapp'] as $method) {
            $this->assertArrayHasKey($method, $metrics['provider_performance']);
            $this->assertArrayHasKey('avg_response_time', $metrics['provider_performance'][$method]);
            $this->assertArrayHasKey('success_rate', $metrics['provider_performance'][$method]);
        }
    }

    protected function countDuplicateQueries(array $queries): int
    {
        $queryHashes = [];
        $duplicates = 0;

        foreach ($queries as $query) {
            $hash = md5($query['query'] . serialize($query['bindings']));
            if (isset($queryHashes[$hash])) {
                $duplicates++;
            } else {
                $queryHashes[$hash] = true;
            }
        }

        return $duplicates;
    }

    public function generatePerformanceReport(): array
    {
        return [
            'single_request_performance' => [
                'average_time_ms' => array_sum($this->performanceMetrics['single_request_times']) / count($this->performanceMetrics['single_request_times']),
                'max_time_ms' => max($this->performanceMetrics['single_request_times']),
                'min_time_ms' => min($this->performanceMetrics['single_request_times']),
            ],
            'batch_performance' => [
                'total_time_ms' => array_sum($this->performanceMetrics['batch_request_times']),
                'average_batch_time_ms' => array_sum($this->performanceMetrics['batch_request_times']) / count($this->performanceMetrics['batch_request_times']),
            ],
            'concurrent_performance' => [
                'total_time_ms' => array_sum($this->performanceMetrics['concurrent_request_times']),
                'average_concurrent_time_ms' => array_sum($this->performanceMetrics['concurrent_request_times']) / count($this->performanceMetrics['concurrent_request_times']),
            ],
            'memory_usage' => [
                'average_mb' => (array_sum($this->performanceMetrics['memory_usage']) / count($this->performanceMetrics['memory_usage'])) / (1024 * 1024),
                'peak_mb' => max($this->performanceMetrics['memory_usage']) / (1024 * 1024),
            ],
        ];
    }

    protected function tearDown(): void
    {
        // Generate and log performance report
        $report = $this->generatePerformanceReport();
        \Log::info('Performance Integration Test Report', $report);

        Http::assertNothingPending();
        parent::tearDown();
    }
}