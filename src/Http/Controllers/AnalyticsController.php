<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Response;
use WebMonks\Laravel2FA\Services\AnalyticsService;
use WebMonks\Laravel2FA\Http\Requests\AnalyticsExportRequest;

class AnalyticsController extends Controller
{
    public function __construct(
        protected AnalyticsService $analyticsService
    ) {}

    /**
     * Get dashboard overview metrics.
     */
    public function overview(Request $request): JsonResponse
    {
        $this->authorize('view-analytics');

        $startDate = Carbon::parse($request->get('start_date', now()->subDays(30)));
        $endDate = Carbon::parse($request->get('end_date', now()));
        $tenantId = $request->get('tenant_id');
        $granularity = $request->get('granularity', 'day');

        $metrics = $this->analyticsService->getDashboardMetrics(
            $startDate,
            $endDate,
            $tenantId,
            $granularity
        );

        // Calculate summary statistics
        $summary = $this->calculateSummary($metrics);

        return Response::json([
            'data' => $metrics->map->toChartData(),
            'summary' => $summary,
            'period' => [
                'start' => $startDate->toDateString(),
                'end' => $endDate->toDateString(),
                'granularity' => $granularity,
            ],
        ]);
    }

    /**
     * Get authentication method usage statistics.
     */
    public function methods(Request $request): JsonResponse
    {
        $this->authorize('view-analytics');

        $startDate = Carbon::parse($request->get('start_date', now()->subDays(30)));
        $endDate = Carbon::parse($request->get('end_date', now()));
        $tenantId = $request->get('tenant_id');

        $methods = $this->analyticsService->getMethodUsageStats(
            $startDate,
            $endDate,
            $tenantId
        );

        return Response::json([
            'data' => $methods->map(function ($method) {
                return [
                    'method' => $method->method,
                    'total_usage' => $method->total_usage,
                    'success_rate' => round($method->avg_success_rate, 1),
                    'security_incidents' => $method->total_incidents,
                    'icon' => $this->getMethodIcon($method->method),
                ];
            }),
            'total_usage' => $methods->sum('total_usage'),
            'most_popular' => $methods->first()?->method,
        ]);
    }

    /**
     * Get geographic usage distribution.
     */
    public function geographic(Request $request): JsonResponse
    {
        $this->authorize('view-analytics');

        $startDate = Carbon::parse($request->get('start_date', now()->subDays(30)));
        $endDate = Carbon::parse($request->get('end_date', now()));
        $tenantId = $request->get('tenant_id');

        $geographic = $this->analyticsService->getGeographicDistribution(
            $startDate,
            $endDate,
            $tenantId
        );

        return Response::json([
            'data' => $geographic->map(function ($country) {
                return [
                    'country_code' => $country->country_code,
                    'country_name' => $country->country_name,
                    'total_events' => $country->total_events,
                    'unique_users' => $country->unique_users,
                    'success_rate' => round($country->success_rate, 1),
                    'security_incidents' => $country->security_incidents,
                    'risk_level' => $this->calculateRiskLevel($country->security_incidents, $country->total_events),
                ];
            }),
            'total_countries' => $geographic->count(),
            'total_events' => $geographic->sum('total_events'),
        ]);
    }

    /**
     * Get security threats and incidents.
     */
    public function security(Request $request): JsonResponse
    {
        $this->authorize('view-analytics');

        $startDate = Carbon::parse($request->get('start_date', now()->subDays(7)));
        $endDate = Carbon::parse($request->get('end_date', now()));
        $tenantId = $request->get('tenant_id');

        $threats = $this->analyticsService->getSecurityThreats(
            $startDate,
            $endDate,
            $tenantId
        );

        return Response::json([
            'data' => $threats->map(function ($threat) {
                return [
                    'date' => $threat->date,
                    'incident_count' => $threat->incident_count,
                    'avg_risk_score' => round($threat->avg_risk_score, 2),
                    'failure_reason' => $threat->failure_reason,
                    'unique_ips' => $threat->unique_ips,
                    'affected_users' => $threat->affected_users,
                    'severity' => $this->calculateSeverity($threat->avg_risk_score, $threat->incident_count),
                ];
            }),
            'total_incidents' => $threats->sum('incident_count'),
            'peak_date' => $threats->sortByDesc('incident_count')->first()?->date,
        ]);
    }

    /**
     * Get real-time activity stream.
     */
    public function realtime(Request $request): JsonResponse
    {
        $this->authorize('view-analytics');

        $tenantId = $request->get('tenant_id');
        $limit = min((int) $request->get('limit', 50), 100);

        $activities = $this->analyticsService->getRealtimeActivity($tenantId, $limit);

        return Response::json([
            'data' => $activities->map(function ($activity) {
                return [
                    'id' => $activity->id,
                    'event_type' => $activity->event_type,
                    'auth_method' => $activity->auth_method,
                    'success' => $activity->success,
                    'user_display' => $this->getUserDisplay($activity->user),
                    'location' => $activity->location,
                    'device_type' => $activity->device_type,
                    'browser' => $activity->browser,
                    'risk_score' => $activity->getRiskScore(),
                    'timestamp' => $activity->created_at->toISOString(),
                    'relative_time' => $activity->created_at->diffForHumans(),
                    'event_icon' => $activity->getEventIcon(),
                    'method_icon' => $activity->getMethodIcon(),
                    'is_incident' => $activity->isSecurityIncident(),
                ];
            }),
            'last_updated' => now()->toISOString(),
        ]);
    }

    /**
     * Get provider performance metrics.
     */
    public function providers(Request $request): JsonResponse
    {
        $this->authorize('view-analytics');

        $startDate = Carbon::parse($request->get('start_date', now()->subDays(30)));
        $endDate = Carbon::parse($request->get('end_date', now()));
        $tenantId = $request->get('tenant_id');

        $providers = $this->analyticsService->getProviderPerformance(
            $startDate,
            $endDate,
            $tenantId
        );

        return Response::json([
            'data' => $providers->map(function ($provider) {
                return [
                    'provider' => $provider->provider,
                    'total_requests' => $provider->total_requests,
                    'success_rate' => round($provider->success_rate, 1),
                    'avg_response_time' => round($provider->avg_response_time, 2),
                    'p95_response_time' => round($provider->p95_response_time, 2),
                    'total_failures' => $provider->total_failures,
                    'performance_status' => $this->getPerformanceStatus($provider->success_rate, $provider->avg_response_time),
                ];
            }),
            'fastest_provider' => $providers->sortBy('avg_response_time')->first()?->provider,
            'most_reliable' => $providers->sortByDesc('success_rate')->first()?->provider,
        ]);
    }

    /**
     * Export analytics data.
     */
    public function export(AnalyticsExportRequest $request)
    {
        $this->authorize('export-analytics');

        $format = $request->get('format', 'csv');
        $type = $request->get('type', 'overview');
        $startDate = Carbon::parse($request->get('start_date'));
        $endDate = Carbon::parse($request->get('end_date'));
        $tenantId = $request->get('tenant_id');

        $data = match ($type) {
            'overview' => $this->analyticsService->getDashboardMetrics($startDate, $endDate, $tenantId),
            'methods' => $this->analyticsService->getMethodUsageStats($startDate, $endDate, $tenantId),
            'geographic' => $this->analyticsService->getGeographicDistribution($startDate, $endDate, $tenantId),
            'security' => $this->analyticsService->getSecurityThreats($startDate, $endDate, $tenantId),
            'providers' => $this->analyticsService->getProviderPerformance($startDate, $endDate, $tenantId),
            default => collect(),
        };

        return $this->generateExport($data, $format, $type, $startDate, $endDate);
    }

    /**
     * Get live dashboard statistics.
     */
    public function stats(Request $request): JsonResponse
    {
        $this->authorize('view-analytics');

        $tenantId = $request->get('tenant_id');
        $today = now()->startOfDay();

        // Get today's metrics
        $todayMetrics = $this->analyticsService->getDashboardMetrics(
            $today,
            now(),
            $tenantId,
            'hour'
        );

        // Get yesterday's metrics for comparison
        $yesterdayMetrics = $this->analyticsService->getDashboardMetrics(
            $today->copy()->subDay(),
            $today->copy()->subSecond(),
            $tenantId,
            'day'
        );

        $todayTotal = $todayMetrics->sum('total_events');
        $yesterdayTotal = $yesterdayMetrics->sum('total_events');

        return Response::json([
            'today' => [
                'total_events' => $todayTotal,
                'success_rate' => $todayMetrics->avg('success_rate') ?: 0,
                'security_incidents' => $todayMetrics->sum('security_incidents'),
                'unique_users' => $todayMetrics->max('unique_users') ?: 0,
            ],
            'comparison' => [
                'events_change' => $this->calculateChange($todayTotal, $yesterdayTotal),
                'success_rate_change' => $this->calculateChange(
                    $todayMetrics->avg('success_rate') ?: 0,
                    $yesterdayMetrics->avg('success_rate') ?: 0
                ),
            ],
            'live_metrics' => [
                'active_sessions' => $this->getActiveSessionsCount(),
                'recent_events_per_minute' => $this->getRecentEventsPerMinute($tenantId),
                'current_risk_level' => $this->getCurrentRiskLevel($tenantId),
            ],
        ]);
    }

    /**
     * Calculate summary statistics from metrics.
     */
    protected function calculateSummary($metrics): array
    {
        if ($metrics->isEmpty()) {
            return [
                'total_events' => 0,
                'success_rate' => 0,
                'avg_duration' => 0,
                'security_incidents' => 0,
            ];
        }

        return [
            'total_events' => $metrics->sum('total_events'),
            'success_rate' => round($metrics->avg('success_rate'), 1),
            'avg_duration' => round($metrics->avg('avg_duration_ms'), 2),
            'security_incidents' => $metrics->sum('security_incidents'),
            'unique_users' => $metrics->max('unique_users'),
            'peak_day' => $metrics->sortByDesc('total_events')->first()?->period,
        ];
    }

    /**
     * Get method icon for display.
     */
    protected function getMethodIcon(string $method): string
    {
        return match ($method) {
            'email_otp' => '📧',
            'sms_otp' => '📱',
            'totp' => '🔐',
            'webauthn' => '🔑',
            'recovery_code' => '🆘',
            default => '❓',
        };
    }

    /**
     * Calculate risk level based on incidents and events.
     */
    protected function calculateRiskLevel(int $incidents, int $totalEvents): string
    {
        if ($totalEvents === 0) return 'unknown';

        $incidentRate = ($incidents / $totalEvents) * 100;

        return match (true) {
            $incidentRate === 0 => 'low',
            $incidentRate < 1 => 'low',
            $incidentRate < 5 => 'medium',
            $incidentRate < 10 => 'high',
            default => 'critical',
        };
    }

    /**
     * Calculate threat severity.
     */
    protected function calculateSeverity(float $riskScore, int $incidentCount): string
    {
        if ($riskScore >= 0.8 || $incidentCount >= 10) {
            return 'critical';
        } elseif ($riskScore >= 0.6 || $incidentCount >= 5) {
            return 'high';
        } elseif ($riskScore >= 0.4 || $incidentCount >= 2) {
            return 'medium';
        } else {
            return 'low';
        }
    }

    /**
     * Get user display name for activity.
     */
    protected function getUserDisplay($user): string
    {
        if (!$user) return 'Anonymous';

        return $user->name ?? $user->email ?? "User #{$user->getKey()}";
    }

    /**
     * Get performance status for provider.
     */
    protected function getPerformanceStatus(float $successRate, float $responseTime): string
    {
        if ($successRate >= 99 && $responseTime <= 500) {
            return 'excellent';
        } elseif ($successRate >= 95 && $responseTime <= 1000) {
            return 'good';
        } elseif ($successRate >= 90 && $responseTime <= 2000) {
            return 'fair';
        } else {
            return 'poor';
        }
    }

    /**
     * Calculate percentage change.
     */
    protected function calculateChange(float $current, float $previous): float
    {
        if ($previous == 0) return $current > 0 ? 100 : 0;

        return round((($current - $previous) / $previous) * 100, 1);
    }

    /**
     * Get active sessions count.
     */
    protected function getActiveSessionsCount(): int
    {
        // This would integrate with your session storage
        return 0;
    }

    /**
     * Get recent events per minute.
     */
    protected function getRecentEventsPerMinute(?string $tenantId): int
    {
        return $this->analyticsService->getRealtimeActivity($tenantId, 1000)
            ->filter(fn($event) => $event->created_at->gt(now()->subMinute()))
            ->count();
    }

    /**
     * Get current risk level.
     */
    protected function getCurrentRiskLevel(?string $tenantId): string
    {
        $recentThreats = $this->analyticsService->getSecurityThreats(
            now()->subHour(),
            now(),
            $tenantId
        );

        $totalIncidents = $recentThreats->sum('incident_count');

        return match (true) {
            $totalIncidents === 0 => 'low',
            $totalIncidents < 5 => 'medium',
            $totalIncidents < 10 => 'high',
            default => 'critical',
        };
    }

    /**
     * Generate export file.
     */
    protected function generateExport($data, string $format, string $type, Carbon $start, Carbon $end)
    {
        $filename = "2fa-analytics-{$type}-{$start->format('Y-m-d')}-to-{$end->format('Y-m-d')}.{$format}";

        switch ($format) {
            case 'csv':
                return $this->generateCsvExport($data, $filename);
            case 'excel':
                return $this->generateExcelExport($data, $filename);
            case 'pdf':
                return $this->generatePdfExport($data, $filename, $type, $start, $end);
            default:
                return Response::json($data->toArray());
        }
    }

    /**
     * Generate CSV export.
     */
    protected function generateCsvExport($data, string $filename)
    {
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $csv = $data->map(function ($item) {
            return is_array($item) ? $item : $item->toArray();
        })->toArray();

        if (empty($csv)) {
            $csv = [['message' => 'No data available for the selected period']];
        }

        $output = fopen('php://temp', 'r+');

        // Write headers
        if (!empty($csv)) {
            fputcsv($output, array_keys($csv[0]));
        }

        // Write data
        foreach ($csv as $row) {
            fputcsv($output, $row);
        }

        rewind($output);
        $content = stream_get_contents($output);
        fclose($output);

        return Response::make($content, 200, $headers);
    }

    /**
     * Generate Excel export (placeholder).
     */
    protected function generateExcelExport($data, string $filename)
    {
        // This would use a library like PhpSpreadsheet
        return $this->generateCsvExport($data, str_replace('.excel', '.csv', $filename));
    }

    /**
     * Generate PDF export (placeholder).
     */
    protected function generatePdfExport($data, string $filename, string $type, Carbon $start, Carbon $end)
    {
        // This would use a library like DomPDF or wkhtmltopdf
        return Response::json([
            'message' => 'PDF export not yet implemented',
            'alternative' => 'Please use CSV or Excel format',
        ], 501);
    }
}