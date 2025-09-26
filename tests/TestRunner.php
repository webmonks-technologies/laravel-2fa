<?php

declare(strict_types=1);

namespace WebMonks\LaravelTwoFA\Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/**
 * Enterprise test runner for comprehensive test execution and reporting
 */
class TestRunner extends BaseTestCase
{
    /**
     * Run comprehensive test suite with coverage analysis
     */
    public function runEnterpriseSuite(): array
    {
        $results = [];

        // 1. Unit Tests
        $results['unit'] = $this->runTestSuite('Unit', [
            'tests/Unit',
            'tests/WebAuthn/Unit',
            'tests/Analytics/Unit',
            'tests/MultiTenant/Unit'
        ]);

        // 2. Feature Tests
        $results['feature'] = $this->runTestSuite('Feature', [
            'tests/Feature',
            'tests/WebAuthn/Feature',
            'tests/Analytics/Feature',
            'tests/MultiTenant/Feature'
        ]);

        // 3. Integration Tests
        $results['integration'] = $this->runTestSuite('Integration', [
            'tests/Integration',
            'tests/WebAuthn/Integration',
            'tests/Analytics/Integration',
            'tests/MultiTenant/Integration'
        ]);

        // 4. E2E Tests
        $results['e2e'] = $this->runTestSuite('E2E', ['tests/E2E']);

        // 5. Performance Tests
        $results['performance'] = $this->runTestSuite('Performance', ['tests/Performance']);

        // 6. Security Tests
        $results['security'] = $this->runTestSuite('Security', ['tests/Security']);

        // 7. Contract Tests
        $results['contract'] = $this->runTestSuite('Contract', ['tests/Contract']);

        // Generate comprehensive coverage report
        $results['coverage'] = $this->generateCoverageReport();

        return $results;
    }

    /**
     * Run specific test suite
     */
    private function runTestSuite(string $name, array $paths): array
    {
        $startTime = microtime(true);
        $testCount = 0;
        $passCount = 0;
        $failCount = 0;

        foreach ($paths as $path) {
            if (File::exists(base_path($path))) {
                // Use PHPUnit to run tests
                $output = shell_exec("vendor/bin/phpunit {$path} --testdox --colors=never 2>&1");

                // Parse results
                if (preg_match('/(\d+) tests?, (\d+) assertions/', $output, $matches)) {
                    $testCount += (int) $matches[1];
                }

                if (strpos($output, 'FAILURES!') === false && strpos($output, 'ERRORS!') === false) {
                    $passCount += $testCount;
                } else {
                    $failCount += $testCount - $passCount;
                }
            }
        }

        return [
            'name' => $name,
            'execution_time' => microtime(true) - $startTime,
            'total_tests' => $testCount,
            'passed' => $passCount,
            'failed' => $failCount,
            'success_rate' => $testCount > 0 ? ($passCount / $testCount) * 100 : 0
        ];
    }

    /**
     * Generate comprehensive coverage report
     */
    private function generateCoverageReport(): array
    {
        $coverageFile = base_path('build/logs/clover.xml');

        if (!File::exists($coverageFile)) {
            return ['error' => 'Coverage file not found'];
        }

        $xml = simplexml_load_file($coverageFile);
        $metrics = $xml->project->metrics;

        return [
            'lines_covered' => (int) $metrics['coveredstatements'],
            'lines_total' => (int) $metrics['statements'],
            'coverage_percentage' => round(((int) $metrics['coveredstatements'] / (int) $metrics['statements']) * 100, 2),
            'methods_covered' => (int) $metrics['coveredmethods'],
            'methods_total' => (int) $metrics['methods'],
            'classes_covered' => (int) $metrics['coveredclasses'],
            'classes_total' => (int) $metrics['classes'],
        ];
    }

    /**
     * Validate enterprise quality gates
     */
    public function validateQualityGates(array $results): array
    {
        $gates = [
            'coverage_threshold' => 95.0,
            'test_success_rate' => 100.0,
            'performance_threshold' => 2.0, // seconds
            'security_issues' => 0,
        ];

        $violations = [];

        // Check coverage
        if ($results['coverage']['coverage_percentage'] < $gates['coverage_threshold']) {
            $violations[] = "Coverage {$results['coverage']['coverage_percentage']}% below threshold {$gates['coverage_threshold']}%";
        }

        // Check test success rates
        foreach (['unit', 'feature', 'integration'] as $suite) {
            if ($results[$suite]['success_rate'] < $gates['test_success_rate']) {
                $violations[] = "{$suite} test success rate {$results[$suite]['success_rate']}% below threshold";
            }
        }

        // Check performance
        if ($results['performance']['execution_time'] > $gates['performance_threshold']) {
            $violations[] = "Performance tests exceeded {$gates['performance_threshold']}s threshold";
        }

        return [
            'gates_passed' => empty($violations),
            'violations' => $violations,
            'quality_score' => $this->calculateQualityScore($results),
        ];
    }

    /**
     * Calculate overall quality score
     */
    private function calculateQualityScore(array $results): float
    {
        $weights = [
            'coverage' => 0.3,
            'unit_success' => 0.2,
            'feature_success' => 0.2,
            'integration_success' => 0.15,
            'security' => 0.15,
        ];

        $score = 0;

        // Coverage score
        $score += ($results['coverage']['coverage_percentage'] / 100) * $weights['coverage'];

        // Test success scores
        $score += ($results['unit']['success_rate'] / 100) * $weights['unit_success'];
        $score += ($results['feature']['success_rate'] / 100) * $weights['feature_success'];
        $score += ($results['integration']['success_rate'] / 100) * $weights['integration_success'];

        // Security score (inverse of issues)
        $securityScore = $results['security']['failed'] === 0 ? 1.0 : 0.5;
        $score += $securityScore * $weights['security'];

        return round($score * 100, 2);
    }
}