<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Controllers\Api\V2;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use WebMonks\Laravel2FA\Services\AnalyticsService;
use WebMonks\Laravel2FA\Models\TwoFactorAnalyticsEvent;
use WebMonks\Laravel2FA\Models\TwoFactorAnalyticsAggregate;

class AnalyticsController extends Controller
{
    public function __construct(protected AnalyticsService $analyticsService)
    {
        $this->middleware('auth:api');
        $this->middleware('role:admin,analytics-viewer');
    }

    /**
     * Get analytics overview
     *
     * @group Analytics & Monitoring
     * @authenticated
     */
    public function overview(Request $request): JsonResponse
    {
        $user = $request->attributes->get('user');
        $tenant = $request->attributes->get('tenant');

        $timeframe = $request->get('timeframe', '7d');
        $period = $this->parsePeriod($timeframe);

        try {
            $overview = $this->analyticsService->getOverview($tenant->id, $period);

            return response()->json([
                'data' => $overview,
                'meta' => [
                    'timeframe' => $timeframe,
                    'period' => [
                        'start' => $period['start']->toISOString(),
                        'end' => $period['end']->toISOString(),
                    ],
                    'generated_at' => now()->toISOString(),
                ],
                'links' => $this->buildLinks($request, 'overview'),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to fetch analytics overview',
                'details' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Get two-factor authentication metrics
     *
     * @group Analytics & Monitoring
     * @authenticated
     */
    public function twoFactorMetrics(Request $request): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');
        $timeframe = $request->get('timeframe', '30d');
        $granularity = $request->get('granularity', 'daily');
        $period = $this->parsePeriod($timeframe);

        try {
            $metrics = $this->analyticsService->getTwoFactorMetrics(
                $tenant->id,
                $period,
                $granularity
            );

            return response()->json([
                'data' => $metrics,
                'meta' => [
                    'timeframe' => $timeframe,
                    'granularity' => $granularity,
                    'period' => [
                        'start' => $period['start']->toISOString(),
                        'end' => $period['end']->toISOString(),
                    ],
                ],
                'links' => $this->buildLinks($request, 'two-factor-metrics'),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to fetch two-factor metrics',
                'details' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Get authentication success/failure rates
     *
     * @group Analytics & Monitoring
     * @authenticated
     */
    public function authenticationRates(Request $request): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');
        $timeframe = $request->get('timeframe', '7d');
        $method = $request->get('method'); // Optional filter by 2FA method
        $period = $this->parsePeriod($timeframe);

        try {
            $rates = $this->analyticsService->getAuthenticationRates(
                $tenant->id,
                $period,
                $method
            );

            return response()->json([
                'data' => $rates,
                'meta' => [
                    'timeframe' => $timeframe,
                    'method_filter' => $method,
                    'period' => [
                        'start' => $period['start']->toISOString(),
                        'end' => $period['end']->toISOString(),
                    ],
                ],
                'links' => $this->buildLinks($request, 'authentication-rates'),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to fetch authentication rates',
                'details' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Get method adoption statistics
     *
     * @group Analytics & Monitoring
     * @authenticated
     */
    public function methodAdoption(Request $request): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');
        $timeframe = $request->get('timeframe', '30d');
        $period = $this->parsePeriod($timeframe);

        try {
            $adoption = $this->analyticsService->getMethodAdoption($tenant->id, $period);

            return response()->json([
                'data' => $adoption,
                'meta' => [
                    'timeframe' => $timeframe,
                    'total_users_with_2fa' => $adoption['total_enabled_users'] ?? 0,
                    'adoption_rate' => $adoption['adoption_rate'] ?? 0,
                ],
                'links' => $this->buildLinks($request, 'method-adoption'),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to fetch method adoption statistics',
                'details' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Get API usage statistics
     *
     * @group Analytics & Monitoring
     * @authenticated
     */
    public function apiUsage(Request $request): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');
        $timeframe = $request->get('timeframe', '7d');
        $granularity = $request->get('granularity', 'hourly');
        $endpoint = $request->get('endpoint'); // Optional filter by endpoint
        $period = $this->parsePeriod($timeframe);

        try {
            $usage = $this->analyticsService->getApiUsage(
                $tenant->id,
                $period,
                $granularity,
                $endpoint
            );

            return response()->json([
                'data' => $usage,
                'meta' => [
                    'timeframe' => $timeframe,
                    'granularity' => $granularity,
                    'endpoint_filter' => $endpoint,
                    'period' => [
                        'start' => $period['start']->toISOString(),
                        'end' => $period['end']->toISOString(),
                    ],
                ],
                'links' => $this->buildLinks($request, 'api-usage'),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to fetch API usage statistics',
                'details' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Get security events and alerts
     *
     * @group Analytics & Monitoring
     * @authenticated
     */
    public function securityEvents(Request $request): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');
        $timeframe = $request->get('timeframe', '24h');
        $severity = $request->get('severity'); // Optional filter by severity
        $type = $request->get('type'); // Optional filter by event type
        $period = $this->parsePeriod($timeframe);

        try {
            $events = $this->analyticsService->getSecurityEvents(
                $tenant->id,
                $period,
                $severity,
                $type
            );

            return response()->json([
                'data' => $events,
                'meta' => [
                    'timeframe' => $timeframe,
                    'severity_filter' => $severity,
                    'type_filter' => $type,
                    'total_events' => count($events),
                    'high_severity_count' => collect($events)->where('severity', 'high')->count(),
                ],
                'links' => $this->buildLinks($request, 'security-events'),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to fetch security events',
                'details' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Get performance metrics
     *
     * @group Analytics & Monitoring
     * @authenticated
     */
    public function performance(Request $request): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');
        $timeframe = $request->get('timeframe', '1h');
        $metric = $request->get('metric', 'response_time'); // response_time, throughput, error_rate
        $period = $this->parsePeriod($timeframe);

        try {
            $performance = $this->analyticsService->getPerformanceMetrics(
                $tenant->id,
                $period,
                $metric
            );

            return response()->json([
                'data' => $performance,
                'meta' => [
                    'timeframe' => $timeframe,
                    'metric' => $metric,
                    'period' => [
                        'start' => $period['start']->toISOString(),
                        'end' => $period['end']->toISOString(),
                    ],
                ],
                'links' => $this->buildLinks($request, 'performance'),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to fetch performance metrics',
                'details' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Get real-time dashboard data
     *
     * @group Analytics & Monitoring
     * @authenticated
     */
    public function realtime(Request $request): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');

        try {
            $realtime = $this->analyticsService->getRealtimeData($tenant->id);

            return response()->json([
                'data' => $realtime,
                'meta' => [
                    'generated_at' => now()->toISOString(),
                    'refresh_interval' => 30, // seconds
                ],
                'links' => $this->buildLinks($request, 'realtime'),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to fetch real-time data',
                'details' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Export analytics data
     *
     * @group Analytics & Monitoring
     * @authenticated
     */
    public function export(Request $request): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');
        $format = $request->get('format', 'json'); // json, csv, xlsx
        $timeframe = $request->get('timeframe', '30d');
        $metrics = $request->get('metrics', ['two_factor', 'api_usage', 'security']);
        $period = $this->parsePeriod($timeframe);

        if (!in_array($format, ['json', 'csv', 'xlsx'])) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Invalid export format. Supported formats: json, csv, xlsx',
            ], 400);
        }

        try {
            $exportData = $this->analyticsService->exportData(
                $tenant->id,
                $period,
                $metrics,
                $format
            );

            if ($format === 'json') {
                return response()->json([
                    'data' => $exportData,
                    'meta' => [
                        'format' => $format,
                        'timeframe' => $timeframe,
                        'metrics' => $metrics,
                        'exported_at' => now()->toISOString(),
                    ],
                ]);
            }

            // For CSV/XLSX, return download information
            return response()->json([
                'data' => [
                    'download_url' => $exportData['download_url'],
                    'file_name' => $exportData['file_name'],
                    'file_size' => $exportData['file_size'],
                    'expires_at' => $exportData['expires_at'],
                ],
                'meta' => [
                    'format' => $format,
                    'timeframe' => $timeframe,
                    'metrics' => $metrics,
                    'generated_at' => now()->toISOString(),
                ],
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to export analytics data',
                'details' => $e->getMessage(),
            ], 400);
        }
    }

    protected function parsePeriod(string $timeframe): array
    {
        $end = Carbon::now();
        $start = match ($timeframe) {
            '1h' => $end->copy()->subHour(),
            '24h', '1d' => $end->copy()->subDay(),
            '7d' => $end->copy()->subDays(7),
            '30d' => $end->copy()->subDays(30),
            '90d' => $end->copy()->subDays(90),
            '1y' => $end->copy()->subYear(),
            default => $end->copy()->subDays(7),
        };

        return ['start' => $start, 'end' => $end];
    }

    protected function buildLinks(Request $request, string $action): array
    {
        $baseUrl = $request->getSchemeAndHttpHost() . '/api/v2/analytics';

        return [
            'self' => $baseUrl . '/' . str_replace('_', '-', $action),
            'overview' => $baseUrl . '/overview',
            'two-factor-metrics' => $baseUrl . '/two-factor-metrics',
            'authentication-rates' => $baseUrl . '/authentication-rates',
            'method-adoption' => $baseUrl . '/method-adoption',
            'api-usage' => $baseUrl . '/api-usage',
            'security-events' => $baseUrl . '/security-events',
            'performance' => $baseUrl . '/performance',
            'realtime' => $baseUrl . '/realtime',
            'export' => $baseUrl . '/export',
        ];
    }
}