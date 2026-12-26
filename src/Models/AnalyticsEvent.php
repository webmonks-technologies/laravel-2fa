<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

class AnalyticsEvent extends Model
{
    /**
     * The table associated with the model.
     */
    protected $table = 'two_factor_analytics_events';

    /**
     * Indicates if the model should be timestamped.
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'tenant_id',
        'user_type',
        'user_id',
        'guard_name',
        'event_type',
        'auth_method',
        'provider',
        'success',
        'failure_reason',
        'ip_address',
        'country_code',
        'city',
        'latitude',
        'longitude',
        'user_agent',
        'device_type',
        'browser',
        'os',
        'attempt_count',
        'duration_ms',
        'metadata',
        'security_context',
        'created_at',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'success' => 'boolean',
        'attempt_count' => 'integer',
        'duration_ms' => 'integer',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'metadata' => 'array',
        'security_context' => 'array',
        'created_at' => 'datetime',
    ];

    /**
     * Get the table name from configuration.
     */
    public function getTable(): string
    {
        return config('two-factor.analytics.events_table', parent::getTable());
    }

    /**
     * Get the database connection from configuration.
     */
    public function getConnectionName(): ?string
    {
        return config('two-factor.analytics.connection') ?? parent::getConnectionName();
    }

    /**
     * Boot the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $model) {
            if (is_null($model->created_at)) {
                $model->created_at = now();
            }
            if (is_null($model->guard_name)) {
                $model->guard_name = 'web';
            }
        });
    }

    /**
     * Get the user that owns this event.
     */
    public function user(): MorphTo
    {
        return $this->morphTo('user', 'user_type', 'user_id');
    }

    /**
     * Scope events by tenant.
     */
    public function scopeForTenant($query, ?string $tenantId = null)
    {
        if ($tenantId) {
            return $query->where('tenant_id', $tenantId);
        }

        return $query;
    }

    /**
     * Scope events by date range.
     */
    public function scopeDateRange($query, Carbon $start, Carbon $end)
    {
        return $query->whereBetween('created_at', [$start, $end]);
    }

    /**
     * Scope successful events.
     */
    public function scopeSuccessful($query)
    {
        return $query->where('success', true);
    }

    /**
     * Scope failed events.
     */
    public function scopeFailed($query)
    {
        return $query->where('success', false);
    }

    /**
     * Scope events by auth method.
     */
    public function scopeByMethod($query, string $method)
    {
        return $query->where('auth_method', $method);
    }

    /**
     * Scope events by event type.
     */
    public function scopeByEventType($query, string $eventType)
    {
        return $query->where('event_type', $eventType);
    }

    /**
     * Scope events by country.
     */
    public function scopeByCountry($query, string $countryCode)
    {
        return $query->where('country_code', $countryCode);
    }

    /**
     * Scope security incidents (high risk events).
     */
    public function scopeSecurityIncidents($query, float $riskThreshold = 0.7)
    {
        return $query->whereJsonPath('security_context->risk_score', '>=', $riskThreshold);
    }

    /**
     * Get risk score from security context.
     */
    public function getRiskScore(): float
    {
        return $this->security_context['risk_score'] ?? 0.0;
    }

    /**
     * Check if this is a security incident.
     */
    public function isSecurityIncident(float $threshold = 0.7): bool
    {
        return $this->getRiskScore() >= $threshold;
    }

    /**
     * Get device fingerprint from security context.
     */
    public function getDeviceFingerprint(): ?string
    {
        return $this->security_context['device_fingerprint'] ?? null;
    }

    /**
     * Get formatted location string.
     */
    public function getLocationAttribute(): ?string
    {
        if ($this->city && $this->country_code) {
            return "{$this->city}, {$this->country_code}";
        }

        return $this->country_code;
    }

    /**
     * Check if event has geographic data.
     */
    public function hasLocationData(): bool
    {
        return !is_null($this->latitude) && !is_null($this->longitude);
    }

    /**
     * Get duration in seconds.
     */
    public function getDurationSeconds(): ?float
    {
        return $this->duration_ms ? $this->duration_ms / 1000 : null;
    }

    /**
     * Determine if the event represents a successful authentication.
     */
    public function isAuthSuccess(): bool
    {
        return $this->event_type === 'auth_success' && $this->success;
    }

    /**
     * Determine if the event represents a failed authentication.
     */
    public function isAuthFailure(): bool
    {
        return $this->event_type === 'auth_failure' || !$this->success;
    }

    /**
     * Get the event icon for UI display.
     */
    public function getEventIcon(): string
    {
        return match ($this->event_type) {
            'auth_success' => '✅',
            'auth_failure' => '❌',
            'method_enabled' => '🔒',
            'method_disabled' => '🔓',
            'recovery_code_used' => '🆘',
            'device_trusted' => '📱',
            'security_incident' => '🚨',
            default => '📊',
        };
    }

    /**
     * Get the method icon for UI display.
     */
    public function getMethodIcon(): string
    {
        return match ($this->auth_method) {
            'email_otp' => '📧',
            'sms_otp' => '📱',
            'totp' => '🔐',
            'webauthn' => '🔑',
            'recovery_code' => '🆘',
            default => '❓',
        };
    }
}