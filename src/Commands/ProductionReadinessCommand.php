<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Commands;

use Illuminate\Console\Command;
use WebMonks\Laravel2FA\Tests\Performance\ComprehensivePerformanceBenchmark;
use Illuminate\Support\Facades\File;
use Carbon\Carbon;

class ProductionReadinessCommand extends Command
{
    protected $signature = 'two-factor:production-readiness
                          {--export : Export results to JSON file}
                          {--html : Generate HTML report}
                          {--detailed : Include detailed metrics in output}
                          {--quiet : Reduce output verbosity}';

    protected $description = 'Run comprehensive production readiness validation for Laravel 2FA v1.1';

    public function handle(): int
    {
        $export = $this->option('export');
        $html = $this->option('html');
        $detailed = $this->option('detailed');
        $quiet = $this->option('quiet');

        if (!$quiet) {
            $this->displayHeader();
        }

        try {
            $benchmark = new ComprehensivePerformanceBenchmark();

            if (!$quiet) {
                $this->info('Executing comprehensive performance validation...');
                $progressBar = $this->output->createProgressBar(9);
                $progressBar->start();
            }

            $results = $benchmark->runProductionReadinessValidation();

            if (!$quiet) {
                $progressBar->finish();
                $this->newLine(2);
                $this->displayResults($results, $detailed);
            }

            if ($export) {
                $this->exportResults($results);
            }

            if ($html) {
                $this->generateHtmlReport($results);
            }

            // Return appropriate exit code
            return $results['production_readiness']['production_ready'] ?
                Command::SUCCESS : Command::FAILURE;

        } catch (\Throwable $e) {
            $this->error("Performance validation failed: {$e->getMessage()}");
            if (!$quiet) {
                $this->error("Stack trace: {$e->getTraceAsString()}");
            }
            return Command::FAILURE;
        }
    }

    protected function displayHeader(): void
    {
        $this->newLine();
        $this->line('  ╔══════════════════════════════════════════════════════════════╗');
        $this->line('  ║             Laravel 2FA v1.1 Production Readiness           ║');
        $this->line('  ║                Performance Validation Suite                  ║');
        $this->line('  ╚══════════════════════════════════════════════════════════════╝');
        $this->newLine();
    }

    protected function displayResults(array $results, bool $detailed): void
    {
        $this->info('=== PERFORMANCE VALIDATION RESULTS ===');
        $this->newLine();

        // Overall Assessment
        $assessment = $results['performance_assessment'];
        $readiness = $results['production_readiness'];

        $scoreColor = $assessment['overall_score'] >= 80 ? 'green' :
                     ($assessment['overall_score'] >= 60 ? 'yellow' : 'red');

        $this->line("Overall Performance Score: <fg={$scoreColor}>{$assessment['overall_score']}/100 (Grade: {$assessment['grade']})</>");
        $this->line("Tests Passed: <fg=green>{$assessment['tests_passed']}</fg=green>/{$assessment['total_tests']}");

        // Production Readiness
        $this->newLine();
        $readyColor = $readiness['production_ready'] ? 'green' : 'red';
        $readyStatus = $readiness['production_ready'] ? 'READY' : 'NOT READY';

        $this->line("Production Status: <fg={$readyColor}>{$readyStatus}</>");
        $this->line("Deployment Recommendation: <fg={$readyColor}>{$readiness['deployment_recommendation']}</>");
        $this->line("Confidence Score: {$readiness['confidence_score']}/100");

        // Performance Targets vs Results
        if ($detailed) {
            $this->displayDetailedMetrics($results);
        }

        // Issues and Blockers
        if (!empty($assessment['performance_issues'])) {
            $this->newLine();
            $this->warn('Performance Issues Found:');
            foreach ($assessment['performance_issues'] as $issue) {
                $this->line("  • {$issue}");
            }
        }

        if (!empty($readiness['blockers'])) {
            $this->newLine();
            $this->error('Production Blockers:');
            foreach ($readiness['blockers'] as $blocker) {
                $this->line("  ✗ {$blocker}");
            }
        }

        // Recommendations
        if (!empty($readiness['recommendations'])) {
            $this->newLine();
            $this->info('Recommendations:');
            foreach ($readiness['recommendations'] as $recommendation) {
                $this->line("  • {$recommendation}");
            }
        }

        // Next Steps
        if (!empty($readiness['next_steps'])) {
            $this->newLine();
            $this->info('Next Steps:');
            foreach ($readiness['next_steps'] as $step) {
                $this->line("  1. {$step}");
            }
        }

        $this->newLine();
        $this->line("Total Execution Time: {$results['total_execution_time']} seconds");
    }

    protected function displayDetailedMetrics(array $results): void
    {
        $this->newLine();
        $this->info('=== DETAILED PERFORMANCE METRICS ===');

        // Provider Performance
        if (isset($results['provider_benchmarks'])) {
            $this->displayProviderMetrics($results['provider_benchmarks']);
        }

        // System Performance
        $this->displaySystemMetrics($results);

        // Performance Targets Comparison
        $this->displayTargetsComparison($results);
    }

    protected function displayProviderMetrics(array $providerBenchmarks): void
    {
        $this->newLine();
        $this->line('<fg=cyan>Provider Performance Results:</fg=cyan>');

        foreach ($providerBenchmarks as $type => $providers) {
            if (isset($providers['error'])) {
                $this->line("  {$type}: <fg=red>Not Available</fg=red> ({$providers['error']})");
                continue;
            }

            $this->line("  <fg=yellow>" . ucfirst(str_replace('_', ' ', $type)) . ":</fg=yellow>");

            foreach ($providers as $provider => $metrics) {
                $status = $metrics['meets_target'] ? '✓' : '✗';
                $color = $metrics['meets_target'] ? 'green' : 'red';

                $this->line("    {$provider}: <fg={$color}>{$status}</fg={$color}> {$metrics['average_time_ms']}ms " .
                           "(Success: {$metrics['success_rate']}%)");
            }
        }
    }

    protected function displaySystemMetrics(array $results): void
    {
        $this->newLine();
        $this->line('<fg=cyan>System Performance Metrics:</fg=cyan>');

        // Memory Analysis
        if (isset($results['memory_analysis'])) {
            $memory = $results['memory_analysis'];
            $this->line("  Memory Usage: Peak {$memory['memory_peak_mb']}MB, Average {$memory['memory_average_mb']}MB");
            $this->line("  Memory Efficiency: {$memory['memory_efficiency']}%");
        }

        // Cache Performance
        if (isset($results['cache_performance'])) {
            $cache = $results['cache_performance'];
            $this->line("  Cache Hit Rate: {$cache['cache_hit_rate']}%");
            $this->line("  Cache Read Time: {$cache['average_read_time_ms']}ms");
        }

        // Fallback Performance
        if (isset($results['fallback_performance'])) {
            $fallback = $results['fallback_performance'];
            $this->line("  Fallback Chain: {$fallback['average_time_ms']}ms (Success: {$fallback['fallback_success_rate']}%)");
        }
    }

    protected function displayTargetsComparison(array $results): void
    {
        $this->newLine();
        $this->line('<fg=cyan>Performance Targets vs Results:</fg=cyan>');

        $targets = $results['performance_targets'];

        // Create comparison table data
        $comparisons = [
            ['Metric', 'Target', 'Result', 'Status'],
            ['Provider Response Time', $targets['provider_response_time_ms'] . 'ms', 'Varies by provider', ''],
            ['Batch Processing', $targets['batch_processing_per_second'] . '/sec', 'Varies by size', ''],
            ['Cache Hit Rate', $targets['cache_hit_rate_percent'] . '%',
             $results['cache_performance']['cache_hit_rate'] ?? 'N/A' . '%',
             ($results['cache_performance']['meets_target'] ?? false) ? '✓' : '✗'],
            ['Memory Usage', $targets['memory_usage_max_mb'] . 'MB',
             $results['memory_analysis']['memory_peak_mb'] ?? 'N/A' . 'MB',
             ($results['memory_analysis']['meets_target'] ?? false) ? '✓' : '✗'],
            ['Queue Throughput', $targets['queue_throughput_per_minute'] . '/min', 'Varies by load', ''],
            ['Database Query Time', $targets['database_query_time_ms'] . 'ms', 'Varies by operation', ''],
            ['Fallback Chain Time', $targets['fallback_chain_time_ms'] . 'ms',
             $results['fallback_performance']['average_time_ms'] ?? 'N/A' . 'ms',
             ($results['fallback_performance']['meets_target'] ?? false) ? '✓' : '✗']
        ];

        $this->table($comparisons[0], array_slice($comparisons, 1));
    }

    protected function exportResults(array $results): void
    {
        $timestamp = Carbon::now()->format('Y-m-d_H-i-s');
        $filename = "laravel_2fa_v1.1_production_readiness_{$timestamp}.json";
        $filepath = storage_path('app/' . $filename);

        File::put($filepath, json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $this->info("Results exported to: {$filepath}");
    }

    protected function generateHtmlReport(array $results): void
    {
        $timestamp = Carbon::now()->format('Y-m-d_H-i-s');
        $filename = "laravel_2fa_v1.1_performance_report_{$timestamp}.html";
        $filepath = storage_path('app/' . $filename);

        $html = $this->generateHtmlContent($results);
        File::put($filepath, $html);

        $this->info("HTML report generated: {$filepath}");
    }

    protected function generateHtmlContent(array $results): string
    {
        $assessment = $results['performance_assessment'];
        $readiness = $results['production_readiness'];
        $timestamp = $results['timestamp'];

        $scoreColor = $assessment['overall_score'] >= 80 ? '#28a745' :
                     ($assessment['overall_score'] >= 60 ? '#ffc107' : '#dc3545');

        $statusClass = $readiness['production_ready'] ? 'ready' : 'not-ready';

        $successRate = round(($assessment['tests_passed'] / $assessment['total_tests']) * 100, 1);
        $memoryPeak = $results['memory_analysis']['memory_peak_mb'] ?? 'N/A';
        $memoryAverage = $results['memory_analysis']['memory_average_mb'] ?? 'N/A';
        $cacheHitRate = $results['cache_performance']['cache_hit_rate'] ?? 'N/A';
        $averageReadTime = $results['cache_performance']['average_read_time_ms'] ?? 'N/A';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laravel 2FA v1.1 Performance Report</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 40px; background: #f8f9fa; }
        .container { max-width: 1200px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
        .header { text-align: center; border-bottom: 3px solid #007bff; padding-bottom: 20px; margin-bottom: 30px; }
        .score { font-size: 48px; font-weight: bold; color: {$scoreColor}; }
        .grade { font-size: 24px; color: #666; }
        .status { padding: 10px 20px; border-radius: 5px; font-weight: bold; margin: 10px 0; }
        .status.ready { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .status.not-ready { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin: 20px 0; }
        .metric { background: #f8f9fa; padding: 20px; border-radius: 5px; border-left: 4px solid #007bff; }
        .metric h3 { margin-top: 0; color: #007bff; }
        .issues { background: #fff3cd; padding: 15px; border-radius: 5px; border-left: 4px solid #ffc107; margin: 20px 0; }
        .blockers { background: #f8d7da; padding: 15px; border-radius: 5px; border-left: 4px solid #dc3545; margin: 20px 0; }
        .recommendations { background: #d4edda; padding: 15px; border-radius: 5px; border-left: 4px solid #28a745; margin: 20px 0; }
        ul { padding-left: 20px; }
        .timestamp { color: #666; font-size: 12px; text-align: right; margin-top: 30px; }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        th, td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #007bff; color: white; }
        .success { color: #28a745; }
        .danger { color: #dc3545; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Laravel 2FA v1.1 Performance Report</h1>
            <div class="score">{$assessment['overall_score']}/100</div>
            <div class="grade">Grade: {$assessment['grade']}</div>
        </div>

        <div class="status {$statusClass}">
            Production Status: {$readiness['deployment_recommendation']}
            (Confidence: {$readiness['confidence_score']}/100)
        </div>

        <div class="metrics">
            <div class="metric">
                <h3>Test Results</h3>
                <p>Passed: {$assessment['tests_passed']}/{$assessment['total_tests']}</p>
                <p>Success Rate: {$successRate}%</p>
            </div>
            <div class="metric">
                <h3>Memory Usage</h3>
                <p>Peak: {$memoryPeak}MB</p>
                <p>Average: {$memoryAverage}MB</p>
            </div>
            <div class="metric">
                <h3>Cache Performance</h3>
                <p>Hit Rate: {$cacheHitRate}%</p>
                <p>Read Time: {$averageReadTime}ms</p>
            </div>
            <div class="metric">
                <h3>Execution Time</h3>
                <p>Total: {$results['total_execution_time']}s</p>
                <p>Environment: {$results['environment']['test_environment']}</p>
            </div>
        </div>
HTML;

        if (!empty($assessment['performance_issues'])) {
            $html .= '<div class="issues"><h3>Performance Issues</h3><ul>';
            foreach ($assessment['performance_issues'] as $issue) {
                $html .= "<li>{$issue}</li>";
            }
            $html .= '</ul></div>';
        }

        if (!empty($readiness['blockers'])) {
            $html .= '<div class="blockers"><h3>Production Blockers</h3><ul>';
            foreach ($readiness['blockers'] as $blocker) {
                $html .= "<li>{$blocker}</li>";
            }
            $html .= '</ul></div>';
        }

        if (!empty($readiness['recommendations'])) {
            $html .= '<div class="recommendations"><h3>Recommendations</h3><ul>';
            foreach ($readiness['recommendations'] as $recommendation) {
                $html .= "<li>{$recommendation}</li>";
            }
            $html .= '</ul></div>';
        }

        $html .= <<<HTML
        <div class="timestamp">
            Report generated on {$timestamp}<br>
            Laravel 2FA Package v1.1.0 Performance Validation
        </div>
    </div>
</body>
</html>
HTML;

        return $html;
    }
}