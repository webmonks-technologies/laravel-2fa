<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Commands;

use Illuminate\Console\Command;
use WebMonks\Laravel2FA\Testing\PerformanceBenchmark;
use WebMonks\Laravel2FA\Managers\SmsProviderManager;

class PerformanceTestCommand extends Command
{
    protected $signature = 'two-factor:performance
                          {--suite=basic : Test suite to run (basic|full|memory|batch)}
                          {--iterations=100 : Number of iterations for each test}
                          {--export : Export results to file}
                          {--quiet : Reduce output verbosity}';

    protected $description = 'Run performance tests for Laravel 2FA package';

    public function handle(PerformanceBenchmark $benchmark): int
    {
        $suite = $this->option('suite');
        $iterations = (int) $this->option('iterations');
        $export = $this->option('export');
        $quiet = $this->option('quiet');

        if (!$quiet) {
            $this->info('Laravel 2FA Performance Testing Suite');
            $this->newLine();
        }

        try {
            $results = match ($suite) {
                'basic' => $this->runBasicSuite($benchmark, $iterations, $quiet),
                'full' => $this->runFullSuite($benchmark, $quiet),
                'memory' => $this->runMemorySuite($benchmark, $iterations, $quiet),
                'batch' => $this->runBatchSuite($benchmark, $quiet),
                default => $this->runBasicSuite($benchmark, $iterations, $quiet)
            };

            if ($export) {
                $filepath = $benchmark->exportResults($results);
                $this->info("Results exported to: {$filepath}");
            }

            if (!$quiet) {
                $this->displaySummary($results);
            }

            return Command::SUCCESS;

        } catch (\Throwable $e) {
            $this->error("Performance test failed: {$e->getMessage()}");
            return Command::FAILURE;
        }
    }

    protected function runBasicSuite(PerformanceBenchmark $benchmark, int $iterations, bool $quiet): array
    {
        if (!$quiet) {
            $this->info("Running basic performance tests ({$iterations} iterations)...");
            $this->newLine();
        }

        $results = [];

        // Provider instantiation test
        if (!$quiet) $this->task('Testing provider instantiation', function () use ($benchmark, $iterations, &$results) {
            $results['provider_instantiation'] = $benchmark->benchmarkProviderInstantiation($iterations);
        });

        // Notification channel test
        if (!$quiet) $this->task('Testing notification channel', function () use ($benchmark, $iterations, &$results) {
            $results['notification_channel'] = $benchmark->benchmarkNotificationChannel($iterations);
        });

        return $results;
    }

    protected function runFullSuite(PerformanceBenchmark $benchmark, bool $quiet): array
    {
        if (!$quiet) {
            $this->info('Running comprehensive performance benchmark suite...');
            $this->newLine();

            $progressBar = $this->output->createProgressBar(5);
            $progressBar->start();
        }

        $results = $benchmark->runFullBenchmarkSuite();

        if (!$quiet) {
            $progressBar->finish();
            $this->newLine(2);
        }

        return $results;
    }

    protected function runMemorySuite(PerformanceBenchmark $benchmark, int $iterations, bool $quiet): array
    {
        if (!$quiet) {
            $this->info("Running memory usage tests ({$iterations} iterations)...");
            $this->newLine();
        }

        return ['memory_usage' => $benchmark->benchmarkMemoryUsage($iterations)];
    }

    protected function runBatchSuite(PerformanceBenchmark $benchmark, bool $quiet): array
    {
        if (!$quiet) {
            $this->info('Running batch processing tests...');
            $this->newLine();
        }

        return ['batch_processing' => $benchmark->benchmarkBatchProcessing([10, 50, 100, 500])];
    }

    protected function displaySummary(array $results): void
    {
        $this->newLine();
        $this->info('=== Performance Test Results ===');
        $this->newLine();

        foreach ($results as $testName => $data) {
            if (is_array($data) && isset($data['name'])) {
                $this->displayTestResult($data);
            } elseif (is_array($data)) {
                foreach ($data as $subTestName => $subData) {
                    if (is_array($subData) && isset($subData['name'])) {
                        $this->displayTestResult($subData);
                    }
                }
            }
        }

        // Display performance score if available
        if (isset($results['performance_score'])) {
            $this->newLine();
            $score = $results['performance_score'];
            $color = $score >= 80 ? 'green' : ($score >= 60 ? 'yellow' : 'red');
            $this->line("Overall Performance Score: <fg={$color}>{$score}/100</>");
        }

        // Display provider health if available
        if (app()->bound(SmsProviderManager::class)) {
            $this->displayProviderHealth();
        }
    }

    protected function displayTestResult(array $result): void
    {
        $name = ucwords(str_replace('_', ' ', $result['name']));
        $this->line("<fg=cyan>{$name}:</>");

        $this->line("  Average Time: <fg=yellow>{$result['average_time_ms']}ms</>");
        $this->line("  95th Percentile: <fg=yellow>{$result['p95_time_ms']}ms</>");
        $this->line("  Throughput: <fg=green>{$result['throughput_per_second']}/sec</>");
        $this->line("  Memory Used: <fg=blue>{$result['memory_used_mb']}MB</>");

        // Performance assessment
        $avgTime = $result['average_time_ms'];
        if ($avgTime < 10) {
            $this->line("  <fg=green>✓ Excellent performance</>");
        } elseif ($avgTime < 50) {
            $this->line("  <fg=yellow>⚠ Good performance</>");
        } else {
            $this->line("  <fg=red>✗ Needs optimization</>");
        }

        $this->newLine();
    }

    protected function displayProviderHealth(): void
    {
        try {
            $manager = app(SmsProviderManager::class);
            $healthStats = $manager->getHealthStats();

            $this->line('<fg=cyan>Provider Health Status:</>', 'verbosity');
            foreach ($healthStats as $provider => $stats) {
                $health = $stats['health_score'] ?? 0;
                $state = $stats['circuit_state'] ?? 'unknown';
                $configured = $stats['is_configured'] ? 'Yes' : 'No';

                $healthColor = $health >= 80 ? 'green' : ($health >= 50 ? 'yellow' : 'red');
                $stateColor = $state === 'closed' ? 'green' : 'red';

                $this->line("  {$provider}:");
                $this->line("    Health: <fg={$healthColor}>{$health}/100</>");
                $this->line("    Circuit: <fg={$stateColor}>{$state}</>");
                $this->line("    Configured: {$configured}");
            }
            $this->newLine();

        } catch (\Throwable $e) {
            $this->warn("Could not retrieve provider health: {$e->getMessage()}");
        }
    }
}