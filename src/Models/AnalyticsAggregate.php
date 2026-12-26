<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class AnalyticsAggregate extends Model
{
    /**
     * The table associated with the model.
     */
    protected $table = 'two_factor_analytics_aggregates';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'tenant_id',
        'period_type',
        'period_date',
        'period_hour',
        'dimension_type',
        'dimension_value',
        'total_events',
        'success_count',
        'failure_count',
        'success_rate',
        'unique_users',
        'new_users',
        'avg_duration_ms',
        'p95_duration_ms',
        'security_incidents',
        'avg_risk_score',
        'email_otp_count',
        'sms_otp_count',
        'totp_count',
        'webauthn_count',
        'recovery_code_count',
        'country_code',
        'country_name',
        'device_type',
        'browser',
        'os',
        'last_updated_at',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'period_date' => 'date',
        'period_hour' => 'datetime:H:i:s',
        'total_events' => 'integer',
        'success_count' => 'integer',
        'failure_count' => 'integer',
        'success_rate' => 'decimal:2',
        'unique_users' => 'integer',
        'new_users' => 'integer',
        'avg_duration_ms' => 'decimal:2',
        'p95_duration_ms' => 'decimal:2',
        'security_incidents' => 'integer',
        'avg_risk_score' => 'decimal:2',
        'email_otp_count' => 'integer',
        'sms_otp_count' => 'integer',
        'totp_count' => 'integer',
        'webauthn_count' => 'integer',
        'recovery_code_count' => 'integer',
        'last_updated_at' => 'datetime',
    ];

    /**
     * Get the table name from configuration.
     */
    public function getTable(): string
    {
        return config('two-factor.analytics.aggregates_table', parent::getTable());
    }

    /**
     * Get the database connection from configuration.
     */
    public function getConnectionName(): ?string
    {
        return config('two-factor.analytics.connection') ?? parent::getConnectionName();
    }

    /**
     * Scope aggregates by tenant.
     */
    public function scopeForTenant($query, ?string $tenantId = null)
    {
        if ($tenantId) {
            return $query->where('tenant_id', $tenantId);
        }

        return $query;
    }

    /**
     * Scope aggregates by period type.
     */
    public function scopeByPeriod($query, string $periodType)
    {
        return $query->where('period_type', $periodType);
    }

    /**
     * Scope aggregates by date range.
     */
    public function scopeDateRange($query, Carbon $start, Carbon $end)
    {
        return $query->whereBetween('period_date', [$start->toDateString(), $end->toDateString()]);
    }

    /**
     * Scope aggregates by dimension.
     */
    public function scopeByDimension($query, string $dimensionType, ?string $dimensionValue = null)
    {
        $query = $query->where('dimension_type', $dimensionType);

        if ($dimensionValue) {
            $query = $query->where('dimension_value', $dimensionValue);
        }

        return $query;
    }

    /**
     * Scope overall aggregates (no specific dimension).
     */
    public function scopeOverall($query)
    {
        return $query->where('dimension_type', 'overall');
    }

    /**
     * Get total authentication attempts.
     */
    public function getTotalAttempts(): int
    {
        return $this->success_count + $this->failure_count;
    }

    /**
     * Get failure rate percentage.
     */
    public function getFailureRate(): float
    {
        return 100 - $this->success_rate;
    }

    /**
     * Get the most popular authentication method.
     */
    public function getPopularMethod(): string
    {
        $methods = [
            'email_otp' => $this->email_otp_count,
            'sms_otp' => $this->sms_otp_count,
            'totp' => $this->totp_count,
            'webauthn' => $this->webauthn_count,
            'recovery_code' => $this->recovery_code_count,
        ];

        return array_keys($methods, max($methods))[0];
    }

    /**
     * Get method distribution as percentages.
     */
    public function getMethodDistribution(): array
    {
        $total = $this->total_events ?: 1;

        return [
            'email_otp' => round(($this->email_otp_count / $total) * 100, 1),
            'sms_otp' => round(($this->sms_otp_count / $total) * 100, 1),
            'totp' => round(($this->totp_count / $total) * 100, 1),
            'webauthn' => round(($this->webauthn_count / $total) * 100, 1),
            'recovery_code' => round(($this->recovery_code_count / $total) * 100, 1),
        ];
    }

    /**
     * Check if this is a high-risk period.
     */
    public function isHighRisk(float $threshold = 0.5): bool
    {
        return $this->avg_risk_score >= $threshold || $this->security_incidents > 0;
    }

    /**
     * Get performance status based on success rate.
     */
    public function getPerformanceStatus(): string
    {
        if ($this->success_rate >= 95) {
            return 'excellent';
        } elseif ($this->success_rate >= 90) {
            return 'good';
        } elseif ($this->success_rate >= 80) {
            return 'fair';
        } else {
            return 'poor';
        }
    }

    /**
     * Get performance color for UI display.
     */
    public function getPerformanceColor(): string
    {
        return match ($this->getPerformanceStatus()) {
            'excellent' => '#10B981', // green
            'good' => '#3B82F6',      // blue
            'fair' => '#F59E0B',      // yellow
            'poor' => '#EF4444',      // red
        };
    }

    /**
     * Get duration performance status.
     */
    public function getDurationStatus(): string
    {
        if ($this->avg_duration_ms <= 1000) {
            return 'fast';
        } elseif ($this->avg_duration_ms <= 3000) {
            return 'moderate';
        } else {
            return 'slow';
        }
    }

    /**
     * Get formatted period label for display.
     */
    public function getPeriodLabel(): string
    {
        return match ($this->period_type) {
            'hour' => $this->period_date->format('M j') . ' ' . $this->period_hour?->format('H:i'),
            'day' => $this->period_date->format('M j, Y'),
            'week' => 'Week of ' . $this->period_date->format('M j, Y'),
            'month' => $this->period_date->format('F Y'),
            default => $this->period_date->format('M j, Y'),
        };
    }

    /**
     * Get chart-friendly data array.
     */
    public function toChartData(): array
    {
        return [
            'period' => $this->getPeriodLabel(),
            'date' => $this->period_date->toDateString(),
            'total_events' => $this->total_events,
            'success_count' => $this->success_count,
            'failure_count' => $this->failure_count,
            'success_rate' => $this->success_rate,
            'avg_duration' => $this->avg_duration_ms,
            'security_incidents' => $this->security_incidents,
            'methods' => $this->getMethodDistribution(),
        ];
    }
}