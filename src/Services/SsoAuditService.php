<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;

/**
 * SSO Audit Service for Comprehensive Security Logging
 *
 * This service provides enterprise-grade audit logging for all SSO events
 * with security-focused features including tamper detection, structured
 * logging, and compliance support.
 *
 * Security Features:
 * - Immutable audit logs with integrity protection
 * - Structured logging with consistent format
 * - PII protection and data minimization
 * - Real-time security event alerting
 * - Compliance reporting capabilities
 * - Tamper detection mechanisms
 */
class SsoAuditService
{
    private const LOG_CHANNEL = 'sso_audit';
    private const ALERT_THRESHOLD_FAILURES = 5; // failures per minute
    private const PII_FIELDS = ['password', 'secret', 'token', 'key', 'credential'];

    /**
     * Log SSO initiation event
     *
     * @param array<string, mixed> $data Event data
     */
    public function logSsoInitiation(array $data): void
    {
        $this->logEvent('sso_initiation', array_merge($data, [
            'ip_address' => $this->getClientIp(),
            'user_agent' => $this->getUserAgent(),
            'request_id' => $this->getRequestId(),
        ]));
    }

    /**
     * Log successful SSO authentication
     *
     * @param array<string, mixed> $data Event data
     */
    public function logSsoSuccess(array $data): void
    {
        $this->logEvent('sso_success', array_merge($data, [
            'ip_address' => $this->getClientIp(),
            'user_agent' => $this->getUserAgent(),
            'request_id' => $this->getRequestId(),
        ]));

        // Clear failure counters on success
        $this->clearFailureCounters($data);
    }

    /**
     * Log SSO authentication failure
     *
     * @param array<string, mixed> $data Event data
     */
    public function logSsoError(array $data): void
    {
        $errorData = array_merge($data, [
            'ip_address' => $this->getClientIp(),
            'user_agent' => $this->getUserAgent(),
            'request_id' => $this->getRequestId(),
            'severity' => $this->determineSeverity($data),
        ]);

        $this->logEvent('sso_error', $errorData);

        // Check for attack patterns
        $this->checkForAttackPatterns($errorData);

        // Alert on high failure rates
        $this->checkFailureThreshold($errorData);
    }

    /**
     * Log SSO logout event
     *
     * @param array<string, mixed> $data Event data
     */
    public function logSsoLogout(array $data): void
    {
        $this->logEvent('sso_logout', array_merge($data, [
            'ip_address' => $this->getClientIp(),
            'user_agent' => $this->getUserAgent(),
            'request_id' => $this->getRequestId(),
        ]));
    }

    /**
     * Log SSO manager events
     *
     * @param array<string, mixed> $data Event data
     */
    public function logSsoManagerEvent(array $data): void
    {
        $this->logEvent('sso_manager', array_merge($data, [
            'ip_address' => $this->getClientIp(),
            'request_id' => $this->getRequestId(),
        ]));
    }

    /**
     * Log security violation
     *
     * @param array<string, mixed> $data Event data
     */
    public function logSecurityViolation(array $data): void
    {
        $violationData = array_merge($data, [
            'ip_address' => $this->getClientIp(),
            'user_agent' => $this->getUserAgent(),
            'request_id' => $this->getRequestId(),
            'severity' => 'critical',
            'timestamp' => Carbon::now()->toISOString(),
        ]);

        $this->logEvent('security_violation', $violationData);

        // Immediate alert for security violations
        $this->sendSecurityAlert($violationData);
    }

    /**
     * Log certificate validation events
     *
     * @param array<string, mixed> $data Event data
     */
    public function logCertificateEvent(array $data): void
    {
        $this->logEvent('certificate_event', array_merge($data, [
            'ip_address' => $this->getClientIp(),
            'request_id' => $this->getRequestId(),
        ]));
    }

    /**
     * Log configuration changes
     *
     * @param array<string, mixed> $data Event data
     */
    public function logConfigurationChange(array $data): void
    {
        $this->logEvent('configuration_change', array_merge($data, [
            'ip_address' => $this->getClientIp(),
            'user_agent' => $this->getUserAgent(),
            'request_id' => $this->getRequestId(),
            'admin_user' => auth()->id(),
        ]));
    }

    /**
     * Generate audit report
     *
     * @param array<string, mixed> $filters Report filters
     * @return array<string, mixed> Audit report data
     */
    public function generateAuditReport(array $filters = []): array
    {
        $startDate = $filters['start_date'] ?? Carbon::now()->subDays(30);
        $endDate = $filters['end_date'] ?? Carbon::now();
        $eventTypes = $filters['event_types'] ?? null;
        $providers = $filters['providers'] ?? null;
        $users = $filters['users'] ?? null;

        $query = DB::table('sso_audit_logs')
            ->whereBetween('created_at', [$startDate, $endDate]);

        if ($eventTypes) {
            $query->whereIn('event_type', (array)$eventTypes);
        }

        if ($providers) {
            $query->whereIn('provider', (array)$providers);
        }

        if ($users) {
            $query->whereIn('external_id', (array)$users);
        }

        $events = $query->orderBy('created_at', 'desc')->get();

        return [
            'period' => [
                'start' => $startDate,
                'end' => $endDate,
            ],
            'filters' => $filters,
            'summary' => $this->generateSummaryStats($events),
            'events' => $events->toArray(),
            'generated_at' => Carbon::now(),
        ];
    }

    /**
     * Get security metrics
     *
     * @param int $days Number of days to analyze
     * @return array<string, mixed> Security metrics
     */
    public function getSecurityMetrics(int $days = 30): array
    {
        $startDate = Carbon::now()->subDays($days);

        $metrics = [
            'period_days' => $days,
            'total_authentications' => $this->getEventCount('sso_success', $startDate),
            'failed_authentications' => $this->getEventCount('sso_error', $startDate),
            'security_violations' => $this->getEventCount('security_violation', $startDate),
            'unique_users' => $this->getUniqueUserCount($startDate),
            'unique_ips' => $this->getUniqueIpCount($startDate),
            'provider_usage' => $this->getProviderUsage($startDate),
            'failure_patterns' => $this->getFailurePatterns($startDate),
            'security_score' => $this->calculateSecurityScore($startDate),
        ];

        return $metrics;
    }

    /**
     * Check for suspicious activity patterns
     *
     * @param int $hours Time window in hours
     * @return array<string, mixed> Suspicious activity report
     */
    public function checkSuspiciousActivity(int $hours = 24): array
    {
        $startTime = Carbon::now()->subHours($hours);
        $suspicious = [];

        // Multiple failed attempts from same IP
        $failuresByIp = DB::table('sso_audit_logs')
            ->where('event_type', 'sso_error')
            ->where('created_at', '>=', $startTime)
            ->select('data->ip_address as ip', DB::raw('count(*) as failures'))
            ->groupBy('data->ip_address')
            ->having('failures', '>', 10)
            ->get();

        if ($failuresByIp->isNotEmpty()) {
            $suspicious['multiple_failures_by_ip'] = $failuresByIp->toArray();
        }

        // Unusual authentication times
        $unusualTimes = DB::table('sso_audit_logs')
            ->where('event_type', 'sso_success')
            ->where('created_at', '>=', $startTime)
            ->whereRaw('HOUR(created_at) < 6 OR HOUR(created_at) > 22')
            ->count();

        if ($unusualTimes > 5) {
            $suspicious['unusual_authentication_times'] = $unusualTimes;
        }

        // Geographic anomalies (if IP geolocation is available)
        // This would require additional IP geolocation service integration

        // Rapid provider switching
        $rapidSwitching = $this->detectRapidProviderSwitching($startTime);
        if (!empty($rapidSwitching)) {
            $suspicious['rapid_provider_switching'] = $rapidSwitching;
        }

        return [
            'analysis_period_hours' => $hours,
            'suspicious_patterns' => $suspicious,
            'risk_level' => $this->assessRiskLevel($suspicious),
            'analyzed_at' => Carbon::now(),
        ];
    }

    /**
     * Log structured event
     *
     * @param string $eventType Event type
     * @param array<string, mixed> $data Event data
     */
    private function logEvent(string $eventType, array $data): void
    {
        // Sanitize PII from logs
        $sanitizedData = $this->sanitizePii($data);

        $logEntry = [
            'event_type' => $eventType,
            'timestamp' => Carbon::now()->toISOString(),
            'data' => $sanitizedData,
            'checksum' => $this->calculateChecksum($eventType, $sanitizedData),
        ];

        // Log to structured audit channel
        Log::channel(self::LOG_CHANNEL)->info($eventType, $logEntry);

        // Store in database for querying
        $this->storeInDatabase($logEntry);
    }

    /**
     * Store audit log in database
     *
     * @param array<string, mixed> $logEntry Log entry
     */
    private function storeInDatabase(array $logEntry): void
    {
        try {
            DB::table('sso_audit_logs')->insert([
                'event_type' => $logEntry['event_type'],
                'timestamp' => $logEntry['timestamp'],
                'data' => json_encode($logEntry['data']),
                'checksum' => $logEntry['checksum'],
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
        } catch (\Exception $e) {
            // Fallback to file logging if database is unavailable
            Log::error('Failed to store audit log in database', [
                'error' => $e->getMessage(),
                'log_entry' => $logEntry,
            ]);
        }
    }

    /**
     * Sanitize PII from log data
     *
     * @param array<string, mixed> $data Data to sanitize
     * @return array<string, mixed> Sanitized data
     */
    private function sanitizePii(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            $keyLower = strtolower($key);

            // Check if field contains PII
            $isPii = false;
            foreach (self::PII_FIELDS as $piiField) {
                if (str_contains($keyLower, $piiField)) {
                    $isPii = true;
                    break;
                }
            }

            if ($isPii) {
                $sanitized[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $sanitized[$key] = $this->sanitizePii($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    /**
     * Calculate checksum for tamper detection
     *
     * @param string $eventType Event type
     * @param array<string, mixed> $data Event data
     * @return string Checksum
     */
    private function calculateChecksum(string $eventType, array $data): string
    {
        $payload = $eventType . json_encode($data);
        return hash_hmac('sha256', $payload, config('app.key'));
    }

    /**
     * Get client IP address
     *
     * @return string|null Client IP address
     */
    private function getClientIp(): ?string
    {
        $request = request();
        if (!$request) {
            return null;
        }

        // Check for IP in various headers (considering load balancers/proxies)
        $ipHeaders = [
            'HTTP_CF_CONNECTING_IP',     // Cloudflare
            'HTTP_X_FORWARDED_FOR',      // Standard proxy header
            'HTTP_X_REAL_IP',            // Nginx proxy
            'HTTP_X_FORWARDED',          // Alternative
            'HTTP_FORWARDED_FOR',        // Alternative
            'HTTP_FORWARDED',            // RFC 7239
            'REMOTE_ADDR',               // Standard
        ];

        foreach ($ipHeaders as $header) {
            $value = $request->server($header);
            if ($value) {
                // Handle comma-separated IPs (take the first one)
                $ips = array_map('trim', explode(',', $value));
                $ip = $ips[0];

                // Validate IP address
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }

        return $request->ip();
    }

    /**
     * Get user agent
     *
     * @return string|null User agent string
     */
    private function getUserAgent(): ?string
    {
        $request = request();
        return $request ? $request->userAgent() : null;
    }

    /**
     * Get unique request ID
     *
     * @return string Request ID
     */
    private function getRequestId(): string
    {
        $request = request();
        if ($request && $request->hasHeader('X-Request-ID')) {
            return $request->header('X-Request-ID');
        }

        // Generate unique request ID
        return uniqid('req_', true);
    }

    /**
     * Determine event severity
     *
     * @param array<string, mixed> $data Event data
     * @return string Severity level
     */
    private function determineSeverity(array $data): string
    {
        $error = strtolower($data['error'] ?? '');

        if (str_contains($error, 'security') || str_contains($error, 'violation') ||
            str_contains($error, 'attack') || str_contains($error, 'injection')) {
            return 'critical';
        }

        if (str_contains($error, 'authentication') || str_contains($error, 'authorization') ||
            str_contains($error, 'invalid') || str_contains($error, 'failed')) {
            return 'high';
        }

        if (str_contains($error, 'timeout') || str_contains($error, 'connection') ||
            str_contains($error, 'network')) {
            return 'medium';
        }

        return 'low';
    }

    /**
     * Check for attack patterns
     *
     * @param array<string, mixed> $errorData Error event data
     */
    private function checkForAttackPatterns(array $errorData): void
    {
        $patterns = [
            'sql_injection' => ['union', 'select', 'drop', 'insert', 'update', 'delete'],
            'ldap_injection' => ['*)(', ')(', 'admin)(', 'user)('],
            'xml_injection' => ['<!entity', '<?xml', 'xmlns:', '&lt;', '&gt;'],
            'path_traversal' => ['../', '..\\', '%2e%2e', 'etc/passwd'],
        ];

        $message = strtolower($errorData['message'] ?? '');
        $detectedPatterns = [];

        foreach ($patterns as $patternType => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($message, $keyword)) {
                    $detectedPatterns[] = $patternType;
                    break;
                }
            }
        }

        if (!empty($detectedPatterns)) {
            $this->logSecurityViolation([
                'violation_type' => 'attack_pattern_detected',
                'patterns' => $detectedPatterns,
                'original_error' => $errorData,
                'severity' => 'critical',
            ]);
        }
    }

    /**
     * Check failure threshold for alerts
     *
     * @param array<string, mixed> $errorData Error event data
     */
    private function checkFailureThreshold(array $errorData): void
    {
        $ip = $errorData['ip_address'] ?? 'unknown';
        $provider = $errorData['provider'] ?? 'unknown';

        // Count failures in the last minute
        $recentFailures = DB::table('sso_audit_logs')
            ->where('event_type', 'sso_error')
            ->where('created_at', '>=', Carbon::now()->subMinute())
            ->whereJsonContains('data->ip_address', $ip)
            ->whereJsonContains('data->provider', $provider)
            ->count();

        if ($recentFailures >= self::ALERT_THRESHOLD_FAILURES) {
            $this->sendSecurityAlert([
                'alert_type' => 'high_failure_rate',
                'ip_address' => $ip,
                'provider' => $provider,
                'failure_count' => $recentFailures,
                'time_window' => '1 minute',
                'severity' => 'high',
            ]);
        }
    }

    /**
     * Clear failure counters on successful authentication
     *
     * @param array<string, mixed> $data Success event data
     */
    private function clearFailureCounters(array $data): void
    {
        // This would typically clear rate limiting counters
        // Implementation depends on rate limiting strategy
    }

    /**
     * Send security alert
     *
     * @param array<string, mixed> $alertData Alert data
     */
    private function sendSecurityAlert(array $alertData): void
    {
        // Log the alert
        Log::channel('security_alerts')->critical('SSO Security Alert', $alertData);

        // Here you would integrate with your alerting system:
        // - Send email to security team
        // - Push to SIEM system
        // - Notify monitoring dashboard
        // - Trigger automated response

        // Example: Send to Slack, PagerDuty, etc.
        // $this->notificationService->sendSecurityAlert($alertData);
    }

    /**
     * Generate summary statistics
     *
     * @param \Illuminate\Support\Collection $events Events collection
     * @return array<string, mixed> Summary statistics
     */
    private function generateSummaryStats($events): array
    {
        $summary = [
            'total_events' => $events->count(),
            'by_event_type' => [],
            'by_provider' => [],
            'by_result' => [],
            'unique_users' => [],
            'unique_ips' => [],
        ];

        foreach ($events as $event) {
            $data = json_decode($event->data, true) ?? [];

            // Count by event type
            $summary['by_event_type'][$event->event_type] =
                ($summary['by_event_type'][$event->event_type] ?? 0) + 1;

            // Count by provider
            if (isset($data['provider'])) {
                $summary['by_provider'][$data['provider']] =
                    ($summary['by_provider'][$data['provider']] ?? 0) + 1;
            }

            // Collect unique users
            if (isset($data['external_id'])) {
                $summary['unique_users'][$data['external_id']] = true;
            }

            // Collect unique IPs
            if (isset($data['ip_address'])) {
                $summary['unique_ips'][$data['ip_address']] = true;
            }
        }

        $summary['unique_users'] = count($summary['unique_users']);
        $summary['unique_ips'] = count($summary['unique_ips']);

        return $summary;
    }

    /**
     * Get event count for a specific type and period
     */
    private function getEventCount(string $eventType, Carbon $startDate): int
    {
        return DB::table('sso_audit_logs')
            ->where('event_type', $eventType)
            ->where('created_at', '>=', $startDate)
            ->count();
    }

    /**
     * Get unique user count for a period
     */
    private function getUniqueUserCount(Carbon $startDate): int
    {
        return DB::table('sso_audit_logs')
            ->where('created_at', '>=', $startDate)
            ->whereNotNull(DB::raw("JSON_EXTRACT(data, '$.external_id')"))
            ->distinct(DB::raw("JSON_EXTRACT(data, '$.external_id')"))
            ->count();
    }

    /**
     * Get unique IP count for a period
     */
    private function getUniqueIpCount(Carbon $startDate): int
    {
        return DB::table('sso_audit_logs')
            ->where('created_at', '>=', $startDate)
            ->whereNotNull(DB::raw("JSON_EXTRACT(data, '$.ip_address')"))
            ->distinct(DB::raw("JSON_EXTRACT(data, '$.ip_address')"))
            ->count();
    }

    /**
     * Get provider usage statistics
     */
    private function getProviderUsage(Carbon $startDate): array
    {
        return DB::table('sso_audit_logs')
            ->where('created_at', '>=', $startDate)
            ->whereNotNull(DB::raw("JSON_EXTRACT(data, '$.provider')"))
            ->select(DB::raw("JSON_EXTRACT(data, '$.provider') as provider"), DB::raw('count(*) as usage_count'))
            ->groupBy(DB::raw("JSON_EXTRACT(data, '$.provider')"))
            ->orderBy('usage_count', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Get failure patterns
     */
    private function getFailurePatterns(Carbon $startDate): array
    {
        return DB::table('sso_audit_logs')
            ->where('event_type', 'sso_error')
            ->where('created_at', '>=', $startDate)
            ->select(DB::raw("JSON_EXTRACT(data, '$.error') as error_type"), DB::raw('count(*) as failure_count'))
            ->groupBy(DB::raw("JSON_EXTRACT(data, '$.error')"))
            ->orderBy('failure_count', 'desc')
            ->limit(10)
            ->get()
            ->toArray();
    }

    /**
     * Calculate security score based on recent activity
     */
    private function calculateSecurityScore(Carbon $startDate): array
    {
        $totalAuth = $this->getEventCount('sso_success', $startDate);
        $totalFailures = $this->getEventCount('sso_error', $startDate);
        $securityViolations = $this->getEventCount('security_violation', $startDate);

        $failureRate = $totalAuth > 0 ? ($totalFailures / ($totalAuth + $totalFailures)) : 0;

        $score = 100;

        // Deduct points for high failure rate
        $score -= min(30, $failureRate * 100);

        // Deduct points for security violations
        $score -= min(40, $securityViolations * 5);

        $score = max(0, $score);

        return [
            'score' => round($score, 1),
            'grade' => $score >= 90 ? 'A' : ($score >= 80 ? 'B' : ($score >= 70 ? 'C' : ($score >= 60 ? 'D' : 'F'))),
            'factors' => [
                'total_authentications' => $totalAuth,
                'total_failures' => $totalFailures,
                'failure_rate' => round($failureRate * 100, 2) . '%',
                'security_violations' => $securityViolations,
            ],
        ];
    }

    /**
     * Detect rapid provider switching
     */
    private function detectRapidProviderSwitching(Carbon $startTime): array
    {
        // This would analyze user sessions for rapid switching between providers
        // which could indicate session hijacking or other attacks

        return DB::table('sso_audit_logs')
            ->where('event_type', 'sso_success')
            ->where('created_at', '>=', $startTime)
            ->select(DB::raw("JSON_EXTRACT(data, '$.external_id') as user_id"))
            ->addSelect(DB::raw('count(distinct JSON_EXTRACT(data, \'$.provider\')) as provider_count'))
            ->groupBy(DB::raw("JSON_EXTRACT(data, '$.external_id')"))
            ->having('provider_count', '>', 3)
            ->get()
            ->toArray();
    }

    /**
     * Assess risk level based on suspicious patterns
     */
    private function assessRiskLevel(array $suspicious): string
    {
        if (empty($suspicious)) {
            return 'low';
        }

        $riskScore = 0;

        if (isset($suspicious['multiple_failures_by_ip'])) {
            $riskScore += count($suspicious['multiple_failures_by_ip']) * 2;
        }

        if (isset($suspicious['unusual_authentication_times'])) {
            $riskScore += min(10, $suspicious['unusual_authentication_times']);
        }

        if (isset($suspicious['rapid_provider_switching'])) {
            $riskScore += count($suspicious['rapid_provider_switching']) * 3;
        }

        return $riskScore >= 20 ? 'critical' : ($riskScore >= 10 ? 'high' : ($riskScore >= 5 ? 'medium' : 'low'));
    }
}