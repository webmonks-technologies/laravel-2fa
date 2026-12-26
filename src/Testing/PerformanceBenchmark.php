<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Testing;

use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Managers\SmsProviderManager;
use WebMonks\Laravel2FA\Channels\PerformantSmsChannel;

/**
 * Performance benchmarking utilities for the 2FA package.
 */
class PerformanceBenchmark
{
    protected array $results = [];
    protected float $startTime;
    protected int $startMemory;

    /**
     * Benchmark provider instantiation performance.
     */
    public function benchmarkProviderInstantiation(int $iterations = 100): array
    {
        $this->startBenchmark();

        $times = [];
        for ($i = 0; $i < $iterations; $i++) {
            $startTime = microtime(true);

            // Test provider instantiation
            $manager = app(SmsProviderManager::class);
            $provider = $manager->driver();

            $times[] = microtime(true) - $startTime;

            // Force garbage collection every 10 iterations
            if ($i % 10 === 0) {
                gc_collect_cycles();
            }
        }

        return $this->finalizeBenchmark('provider_instantiation', $times, $iterations);
    }

    /**
     * Benchmark fallback chain performance.
     */
    public function benchmarkFallbackChain(int $iterations = 50): array
    {
        $this->startBenchmark();

        $manager = app(SmsProviderManager::class);
        $times = [];

        for ($i = 0; $i < $iterations; $i++) {
            $startTime = microtime(true);

            // Test fallback chain (will fail but we measure the time)
            $manager->sendWithFallback('+1234567890', 'Test message', []);

            $times[] = microtime(true) - $startTime;

            if ($i % 5 === 0) {
                gc_collect_cycles();
            }
        }

        return $this->finalizeBenchmark('fallback_chain', $times, $iterations);
    }

    /**
     * Benchmark notification channel performance.
     */
    public function benchmarkNotificationChannel(int $iterations = 100): array
    {
        $this->startBenchmark();

        $channel = new PerformantSmsChannel(
            app(SmsProviderManager::class),
            app('config'),
            app('cache.store')
        );

        $notification = $this->createMockNotification();
        $notifiable = $this->createMockNotifiable();

        $times = [];
        for ($i = 0; $i < $iterations; $i++) {
            $startTime = microtime(true);

            $channel->send($notifiable, $notification);

            $times[] = microtime(true) - $startTime;

            if ($i % 10 === 0) {
                gc_collect_cycles();
            }
        }

        return $this->finalizeBenchmark('notification_channel', $times, $iterations);
    }

    /**
     * Benchmark batch processing performance.
     */
    public function benchmarkBatchProcessing(array $batchSizes = [10, 50, 100, 500]): array
    {
        $results = [];
        $manager = app(SmsProviderManager::class);

        foreach ($batchSizes as $size) {
            $this->startBenchmark();

            $batch = $this->createBatchData($size);
            $times = [];

            for ($i = 0; $i < 5; $i++) { // 5 iterations per batch size
                $startTime = microtime(true);

                $manager->sendBatch($batch);

                $times[] = microtime(true) - $startTime;
                gc_collect_cycles();
            }

            $results["batch_size_{$size}"] = $this->finalizeBenchmark("batch_{$size}", $times, 5);
        }

        return $results;
    }

    /**
     * Benchmark memory usage patterns.
     */
    public function benchmarkMemoryUsage(int $iterations = 1000): array
    {
        $this->startBenchmark();

        $manager = app(SmsProviderManager::class);
        $memoryReadings = [];
        $baseMemory = memory_get_usage(true);

        for ($i = 0; $i < $iterations; $i++) {
            $provider = $manager->driver();
            $memoryReadings[] = memory_get_usage(true) - $baseMemory;

            // Force cleanup every 100 iterations
            if ($i % 100 === 0) {
                gc_collect_cycles();
            }
        }

        return [
            'memory_baseline_mb' => round($baseMemory / 1024 / 1024, 2),
            'memory_peak_mb' => round(max($memoryReadings) / 1024 / 1024, 2),
            'memory_average_mb' => round(array_sum($memoryReadings) / count($memoryReadings) / 1024 / 1024, 2),
            'memory_final_mb' => round(end($memoryReadings) / 1024 / 1024, 2),
            'iterations' => $iterations
        ];
    }

    /**
     * Run comprehensive performance suite.
     */
    public function runFullBenchmarkSuite(): array
    {
        Log::info('Starting comprehensive performance benchmark suite');

        $results = [
            'timestamp' => now()->toISOString(),
            'environment' => [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'memory_limit' => ini_get('memory_limit'),
                'max_execution_time' => ini_get('max_execution_time')
            ]
        ];

        // Run all benchmarks
        $results['provider_instantiation'] = $this->benchmarkProviderInstantiation(100);
        $results['fallback_chain'] = $this->benchmarkFallbackChain(50);
        $results['notification_channel'] = $this->benchmarkNotificationChannel(100);
        $results['batch_processing'] = $this->benchmarkBatchProcessing([10, 50, 100]);
        $results['memory_usage'] = $this->benchmarkMemoryUsage(500);

        // Calculate overall performance score
        $results['performance_score'] = $this->calculatePerformanceScore($results);

        Log::info('Performance benchmark suite completed', [
            'performance_score' => $results['performance_score'],
            'duration_seconds' => microtime(true) - $this->startTime
        ]);

        return $results;
    }

    /**
     * Start benchmark timing and memory measurement.
     */
    protected function startBenchmark(): void
    {
        gc_collect_cycles();
        $this->startTime = microtime(true);
        $this->startMemory = memory_get_usage(true);
    }

    /**
     * Finalize benchmark with statistical analysis.
     */
    protected function finalizeBenchmark(string $name, array $times, int $iterations): array
    {
        $totalTime = microtime(true) - $this->startTime;
        $memoryUsed = memory_get_usage(true) - $this->startMemory;

        sort($times);
        $count = count($times);

        return [
            'name' => $name,
            'iterations' => $iterations,
            'total_time_seconds' => round($totalTime, 4),
            'average_time_ms' => round((array_sum($times) / $count) * 1000, 3),
            'min_time_ms' => round(min($times) * 1000, 3),
            'max_time_ms' => round(max($times) * 1000, 3),
            'median_time_ms' => round($times[intval($count / 2)] * 1000, 3),
            'p95_time_ms' => round($times[intval($count * 0.95)] * 1000, 3),
            'p99_time_ms' => round($times[intval($count * 0.99)] * 1000, 3),
            'throughput_per_second' => round($iterations / $totalTime, 2),
            'memory_used_mb' => round($memoryUsed / 1024 / 1024, 2),
            'memory_peak_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2)
        ];
    }

    /**
     * Calculate overall performance score (0-100).
     */
    protected function calculatePerformanceScore(array $results): int
    {
        $score = 100;

        // Deduct points based on performance thresholds
        $instantiationTime = $results['provider_instantiation']['average_time_ms'] ?? 0;
        if ($instantiationTime > 50) $score -= 20;
        elseif ($instantiationTime > 20) $score -= 10;

        $fallbackTime = $results['fallback_chain']['average_time_ms'] ?? 0;
        if ($fallbackTime > 200) $score -= 20;
        elseif ($fallbackTime > 100) $score -= 10;

        $channelTime = $results['notification_channel']['average_time_ms'] ?? 0;
        if ($channelTime > 100) $score -= 20;
        elseif ($channelTime > 50) $score -= 10;

        $memoryUsage = $results['memory_usage']['memory_peak_mb'] ?? 0;
        if ($memoryUsage > 50) $score -= 20;
        elseif ($memoryUsage > 25) $score -= 10;

        return max(0, $score);
    }

    /**
     * Create mock notification for testing.
     */
    protected function createMockNotification()
    {
        return new class {
            public function toSms($notifiable): array
            {
                return [
                    'to' => '+1234567890',
                    'message' => 'Test message',
                    'options' => []
                ];
            }
        };
    }

    /**
     * Create mock notifiable for testing.
     */
    protected function createMockNotifiable()
    {
        return new class {
            public function getKey()
            {
                return 1;
            }

            public function getTwoFactorPhoneNumber(): string
            {
                return '+1234567890';
            }
        };
    }

    /**
     * Create batch data for testing.
     */
    protected function createBatchData(int $size): array
    {
        $batch = [];
        for ($i = 0; $i < $size; $i++) {
            $batch[] = [
                'to' => '+123456789' . $i,
                'message' => "Test message {$i}",
                'options' => []
            ];
        }
        return $batch;
    }

    /**
     * Export benchmark results to file.
     */
    public function exportResults(array $results, ?string $filename = null): string
    {
        $filename = $filename ?: 'laravel_2fa_benchmark_' . date('Y-m-d_H-i-s') . '.json';
        $filepath = storage_path('app/' . $filename);

        file_put_contents($filepath, json_encode($results, JSON_PRETTY_PRINT));

        return $filepath;
    }
}