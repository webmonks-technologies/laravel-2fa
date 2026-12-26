<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use WebMonks\Laravel2FA\Models\AnalyticsEvent;
use WebMonks\Laravel2FA\Models\AnalyticsAggregate;
use WebMonks\Laravel2FA\Events\AnalyticsEventRecorded;

class AnalyticsService
{
    /**
     * Record an analytics event.
     */
    public function recordEvent(
        string $eventType,
        $user = null,
        ?string $authMethod = null,
        array $context = []
    ): AnalyticsEvent {
        $event = AnalyticsEvent::create([
            'tenant_id' => $this->getCurrentTenantId(),
            'user_type' => $user ? get_class($user) : null,
            'user_id' => $user?->getKey(),
            'guard_name' => $context['guard_name'] ?? config('auth.defaults.guard', 'web'),
            'event_type' => $eventType,
            'auth_method' => $authMethod,
            'provider' => $context['provider'] ?? null,
            'success' => $context['success'] ?? false,
            'failure_reason' => $context['failure_reason'] ?? null,
            'ip_address' => $this->getClientIp(),
            'country_code' => $this->getCountryCode(),
            'city' => $this->getCity(),
            'latitude' => $context['latitude'] ?? null,
            'longitude' => $context['longitude'] ?? null,
            'user_agent' => Request::userAgent(),
            'device_type' => $this->getDeviceType(),
            'browser' => $this->getBrowser(),
            'os' => $this->getOperatingSystem(),
            'attempt_count' => $context['attempt_count'] ?? 1,
            'duration_ms' => $context['duration_ms'] ?? null,
            'metadata' => $context['metadata'] ?? [],
            'security_context' => $this->buildSecurityContext($context),
        ]);

        // Broadcast real-time event for dashboard
        if (config('two-factor.analytics.realtime_enabled', true)) {
            broadcast(new AnalyticsEventRecorded($event))->toOthers();
        }

        return $event;
    }

    /**
     * Record authentication attempt.
     */
    public function recordAuthAttempt(
        $user,
        string $authMethod,
        bool $success,
        array $context = []
    ): AnalyticsEvent {
        return $this->recordEvent(
            $success ? 'auth_success' : 'auth_failure',
            $user,
            $authMethod,
            array_merge($context, ['success' => $success])
        );
    }

    /**
     * Record method enabled/disabled.
     */
    public function recordMethodToggle(
        $user,
        string $authMethod,
        bool $enabled,
        array $context = []
    ): AnalyticsEvent {
        return $this->recordEvent(
            $enabled ? 'method_enabled' : 'method_disabled',
            $user,
            $authMethod,
            array_merge($context, ['success' => true])
        );
    }

    /**
     * Record security incident.
     */
    public function recordSecurityIncident(
        $user,
        string $incidentType,
        array $context = []
    ): AnalyticsEvent {
        return $this->recordEvent(
            'security_incident',
            $user,
            null,
            array_merge($context, [
                'success' => false,
                'failure_reason' => $incidentType,
                'metadata' => array_merge($context['metadata'] ?? [], [
                    'incident_type' => $incidentType,
                    'severity' => $context['severity'] ?? 'medium',
                ])
            ])
        );
    }

    /**
     * Get dashboard metrics for a date range.
     */
    public function getDashboardMetrics(
        Carbon $startDate,
        Carbon $endDate,
        ?string $tenantId = null,
        string $granularity = 'day'
    ): Collection {
        return AnalyticsAggregate::forTenant($tenantId)
            ->byPeriod($granularity)
            ->dateRange($startDate, $endDate)
            ->overall()
            ->orderBy('period_date')
            ->orderBy('period_hour')
            ->get();
    }

    /**
     * Get method usage statistics.
     */
    public function getMethodUsageStats(
        Carbon $startDate,
        Carbon $endDate,
        ?string $tenantId = null
    ): Collection {
        return AnalyticsAggregate::forTenant($tenantId)
            ->byDimension('method')
            ->dateRange($startDate, $endDate)
            ->selectRaw('
                dimension_value as method,
                SUM(total_events) as total_usage,
                AVG(success_rate) as avg_success_rate,
                SUM(security_incidents) as total_incidents
            ')
            ->groupBy('dimension_value')
            ->orderByDesc('total_usage')
            ->get();
    }

    /**
     * Get geographic usage distribution.
     */
    public function getGeographicDistribution(
        Carbon $startDate,
        Carbon $endDate,
        ?string $tenantId = null
    ): Collection {
        return AnalyticsAggregate::forTenant($tenantId)
            ->byDimension('country')
            ->dateRange($startDate, $endDate)
            ->selectRaw('
                country_code,
                country_name,
                SUM(total_events) as total_events,
                SUM(unique_users) as unique_users,
                AVG(success_rate) as success_rate,
                SUM(security_incidents) as security_incidents
            ')
            ->groupBy('country_code', 'country_name')
            ->orderByDesc('total_events')
            ->get();
    }

    /**
     * Get security threats and incidents.
     */
    public function getSecurityThreats(
        Carbon $startDate,
        Carbon $endDate,
        ?string $tenantId = null
    ): Collection {
        return AnalyticsEvent::forTenant($tenantId)
            ->dateRange($startDate, $endDate)
            ->securityIncidents()
            ->selectRaw('
                DATE(created_at) as date,
                COUNT(*) as incident_count,
                AVG(JSON_EXTRACT(security_context, "$.risk_score")) as avg_risk_score,
                failure_reason,
                COUNT(DISTINCT ip_address) as unique_ips,
                COUNT(DISTINCT user_id) as affected_users
            ')
            ->groupBy('date', 'failure_reason')
            ->orderByDesc('date')
            ->orderByDesc('incident_count')
            ->get();
    }

    /**
     * Get real-time activity stream.
     */
    public function getRealtimeActivity(
        ?string $tenantId = null,
        int $limit = 50
    ): Collection {
        return AnalyticsEvent::forTenant($tenantId)
            ->with('user')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Get provider performance metrics.
     */
    public function getProviderPerformance(
        Carbon $startDate,
        Carbon $endDate,
        ?string $tenantId = null
    ): Collection {
        return AnalyticsAggregate::forTenant($tenantId)
            ->byDimension('provider')
            ->dateRange($startDate, $endDate)
            ->selectRaw('
                dimension_value as provider,
                SUM(total_events) as total_requests,
                AVG(success_rate) as success_rate,
                AVG(avg_duration_ms) as avg_response_time,
                AVG(p95_duration_ms) as p95_response_time,
                SUM(failure_count) as total_failures
            ')
            ->groupBy('dimension_value')
            ->orderByDesc('total_requests')
            ->get();
    }

    /**
     * Aggregate raw events into time-series data.
     */
    public function aggregateEvents(
        Carbon $date,
        string $periodType = 'day',
        ?string $tenantId = null
    ): void {
        $periods = $this->getPeriods($date, $periodType);

        foreach ($periods as $period) {
            $this->aggregatePeriod($period, $periodType, $tenantId);
        }
    }

    /**
     * Build security context for events.
     */
    protected function buildSecurityContext(array $context): array
    {
        return [
            'risk_score' => $this->calculateRiskScore($context),
            'device_fingerprint' => $this->getDeviceFingerprint(),
            'session_id' => session()->getId(),
            'referrer' => Request::header('referer'),
            'is_tor' => $this->isTorNetwork(),
            'is_vpn' => $this->isVpnConnection(),
            'threat_indicators' => $this->getThreatIndicators($context),
        ];
    }

    /**
     * Calculate risk score based on various factors.
     */
    protected function calculateRiskScore(array $context): float
    {
        $score = 0.0;

        // Base score for failed attempts
        if (!($context['success'] ?? true)) {
            $score += 0.3;
        }

        // Unusual location
        if ($this->isUnusualLocation($context)) {
            $score += 0.2;
        }

        // High attempt count
        $attemptCount = $context['attempt_count'] ?? 1;
        if ($attemptCount > 3) {
            $score += min(0.3, $attemptCount * 0.1);
        }

        // Suspicious user agent or missing headers
        if ($this->hasSuspiciousUserAgent()) {
            $score += 0.1;
        }

        // Known threat indicators
        if ($this->isTorNetwork() || $this->isVpnConnection()) {
            $score += 0.2;
        }

        return min(1.0, $score);
    }

    /**
     * Get current tenant ID.
     */
    protected function getCurrentTenantId(): ?string
    {
        // This can be customized based on your multi-tenancy implementation
        return config('two-factor.analytics.tenant_resolver') ?
            app()->call(config('two-factor.analytics.tenant_resolver')) :
            null;
    }

    /**
     * Get client IP address.
     */
    protected function getClientIp(): string
    {
        return Request::ip();
    }

    /**
     * Get country code from IP.
     */
    protected function getCountryCode(): ?string
    {
        // This would integrate with a GeoIP service
        // For now, return null - you can integrate MaxMind, IPStack, etc.
        return null;
    }

    /**
     * Get city from IP.
     */
    protected function getCity(): ?string
    {
        // This would integrate with a GeoIP service
        return null;
    }

    /**
     * Get device type from user agent.
     */
    protected function getDeviceType(): ?string
    {
        $userAgent = Request::userAgent();
        if (!$userAgent) return null;

        if (preg_match('/Mobile|Android|iPhone|iPad/', $userAgent)) {
            return preg_match('/iPad/', $userAgent) ? 'tablet' : 'mobile';
        }

        return 'desktop';
    }

    /**
     * Get browser from user agent.
     */
    protected function getBrowser(): ?string
    {
        $userAgent = Request::userAgent();
        if (!$userAgent) return null;

        $browsers = [
            'Chrome' => '/Chrome/',
            'Firefox' => '/Firefox/',
            'Safari' => '/Safari/',
            'Edge' => '/Edge/',
            'Opera' => '/Opera|OPR/',
        ];

        foreach ($browsers as $browser => $pattern) {
            if (preg_match($pattern, $userAgent)) {
                return $browser;
            }
        }

        return 'Unknown';
    }

    /**
     * Get operating system from user agent.
     */
    protected function getOperatingSystem(): ?string
    {
        $userAgent = Request::userAgent();
        if (!$userAgent) return null;

        $systems = [
            'Windows' => '/Windows/',
            'macOS' => '/Mac OS X/',
            'Linux' => '/Linux/',
            'Android' => '/Android/',
            'iOS' => '/iPhone|iPad/',
        ];

        foreach ($systems as $os => $pattern) {
            if (preg_match($pattern, $userAgent)) {
                return $os;
            }
        }

        return 'Unknown';
    }

    /**
     * Get device fingerprint.
     */
    protected function getDeviceFingerprint(): string
    {
        return hash('sha256',
            Request::userAgent() .
            Request::ip() .
            Request::header('accept-language', '') .
            Request::header('accept-encoding', '')
        );
    }

    /**
     * Check if request is from Tor network.
     */
    protected function isTorNetwork(): bool
    {
        // This would check against Tor exit node lists
        return false;
    }

    /**
     * Check if request is from VPN.
     */
    protected function isVpnConnection(): bool
    {
        // This would check against VPN provider IP ranges
        return false;
    }

    /**
     * Check for suspicious user agent.
     */
    protected function hasSuspiciousUserAgent(): bool
    {
        $userAgent = Request::userAgent();
        if (!$userAgent) return true;

        $suspicious = [
            'curl', 'wget', 'python', 'bot', 'crawler', 'spider'
        ];

        foreach ($suspicious as $pattern) {
            if (stripos($userAgent, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check for unusual location.
     */
    protected function isUnusualLocation(array $context): bool
    {
        // This would compare against user's historical locations
        return false;
    }

    /**
     * Get threat indicators.
     */
    protected function getThreatIndicators(array $context): array
    {
        return [
            'suspicious_ua' => $this->hasSuspiciousUserAgent(),
            'tor_network' => $this->isTorNetwork(),
            'vpn_connection' => $this->isVpnConnection(),
            'multiple_failures' => ($context['attempt_count'] ?? 1) > 3,
        ];
    }

    /**
     * Get periods for aggregation.
     */
    protected function getPeriods(Carbon $date, string $periodType): array
    {
        switch ($periodType) {
            case 'hour':
                return collect(range(0, 23))->map(fn($hour) => [
                    'date' => $date->toDateString(),
                    'hour' => sprintf('%02d:00:00', $hour)
                ])->toArray();

            case 'day':
                return [['date' => $date->toDateString(), 'hour' => null]];

            default:
                return [['date' => $date->toDateString(), 'hour' => null]];
        }
    }

    /**
     * Aggregate events for a specific period.
     */
    protected function aggregatePeriod(array $period, string $periodType, ?string $tenantId = null): void
    {
        $query = AnalyticsEvent::forTenant($tenantId)
            ->whereDate('created_at', $period['date']);

        if ($period['hour']) {
            $query->whereTime('created_at', '>=', $period['hour'])
                  ->whereTime('created_at', '<',
                      Carbon::parse($period['hour'])->addHour()->format('H:i:s')
                  );
        }

        // Aggregate overall metrics
        $this->aggregateOverallMetrics($query, $period, $periodType, $tenantId);

        // Aggregate by method
        $this->aggregateByDimension($query, $period, $periodType, $tenantId, 'method', 'auth_method');

        // Aggregate by country
        $this->aggregateByDimension($query, $period, $periodType, $tenantId, 'country', 'country_code');

        // Aggregate by device
        $this->aggregateByDimension($query, $period, $periodType, $tenantId, 'device', 'device_type');
    }

    /**
     * Aggregate overall metrics.
     */
    protected function aggregateOverallMetrics($query, array $period, string $periodType, string $tenantId): void
    {
        $metrics = $query->selectRaw('
            COUNT(*) as total_events,
            SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as success_count,
            SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failure_count,
            COUNT(DISTINCT user_id) as unique_users,
            AVG(duration_ms) as avg_duration_ms,
            PERCENTILE_CONT(0.95) WITHIN GROUP (ORDER BY duration_ms) as p95_duration_ms,
            SUM(CASE WHEN JSON_EXTRACT(security_context, "$.risk_score") >= 0.7 THEN 1 ELSE 0 END) as security_incidents,
            AVG(JSON_EXTRACT(security_context, "$.risk_score")) as avg_risk_score,
            SUM(CASE WHEN auth_method = "email_otp" THEN 1 ELSE 0 END) as email_otp_count,
            SUM(CASE WHEN auth_method = "sms_otp" THEN 1 ELSE 0 END) as sms_otp_count,
            SUM(CASE WHEN auth_method = "totp" THEN 1 ELSE 0 END) as totp_count,
            SUM(CASE WHEN auth_method = "webauthn" THEN 1 ELSE 0 END) as webauthn_count,
            SUM(CASE WHEN auth_method = "recovery_code" THEN 1 ELSE 0 END) as recovery_code_count
        ')->first();

        if ($metrics && $metrics->total_events > 0) {
            AnalyticsAggregate::updateOrCreate([
                'tenant_id' => $tenantId,
                'period_type' => $periodType,
                'period_date' => $period['date'],
                'period_hour' => $period['hour'],
                'dimension_type' => 'overall',
                'dimension_value' => null,
            ], [
                'total_events' => $metrics->total_events,
                'success_count' => $metrics->success_count,
                'failure_count' => $metrics->failure_count,
                'success_rate' => $metrics->total_events > 0 ?
                    round(($metrics->success_count / $metrics->total_events) * 100, 2) : 0,
                'unique_users' => $metrics->unique_users,
                'avg_duration_ms' => $metrics->avg_duration_ms ?? 0,
                'p95_duration_ms' => $metrics->p95_duration_ms ?? 0,
                'security_incidents' => $metrics->security_incidents,
                'avg_risk_score' => $metrics->avg_risk_score ?? 0,
                'email_otp_count' => $metrics->email_otp_count,
                'sms_otp_count' => $metrics->sms_otp_count,
                'totp_count' => $metrics->totp_count,
                'webauthn_count' => $metrics->webauthn_count,
                'recovery_code_count' => $metrics->recovery_code_count,
                'last_updated_at' => now(),
            ]);
        }
    }

    /**
     * Aggregate metrics by dimension.
     */
    protected function aggregateByDimension(
        $baseQuery,
        array $period,
        string $periodType,
        string $tenantId,
        string $dimensionType,
        string $field
    ): void {
        $query = clone $baseQuery;

        $metrics = $query->selectRaw("
            {$field} as dimension_value,
            COUNT(*) as total_events,
            SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as success_count,
            SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failure_count,
            COUNT(DISTINCT user_id) as unique_users,
            AVG(duration_ms) as avg_duration_ms,
            SUM(CASE WHEN JSON_EXTRACT(security_context, \"$.risk_score\") >= 0.7 THEN 1 ELSE 0 END) as security_incidents,
            AVG(JSON_EXTRACT(security_context, \"$.risk_score\")) as avg_risk_score
        ")
        ->whereNotNull($field)
        ->groupBy($field)
        ->get();

        foreach ($metrics as $metric) {
            AnalyticsAggregate::updateOrCreate([
                'tenant_id' => $tenantId,
                'period_type' => $periodType,
                'period_date' => $period['date'],
                'period_hour' => $period['hour'],
                'dimension_type' => $dimensionType,
                'dimension_value' => $metric->dimension_value,
            ], [
                'total_events' => $metric->total_events,
                'success_count' => $metric->success_count,
                'failure_count' => $metric->failure_count,
                'success_rate' => $metric->total_events > 0 ?
                    round(($metric->success_count / $metric->total_events) * 100, 2) : 0,
                'unique_users' => $metric->unique_users,
                'avg_duration_ms' => $metric->avg_duration_ms ?? 0,
                'security_incidents' => $metric->security_incidents,
                'avg_risk_score' => $metric->avg_risk_score ?? 0,
                'last_updated_at' => now(),
            ]);
        }
    }
}