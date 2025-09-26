<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DemoSecurityEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'event_type',
        'description',
        'ip_address',
        'user_agent',
        'location',
        'risk_level',
        'status',
        'metadata',
        'created_at'
    ];

    protected $casts = [
        'metadata' => 'array',
        'created_at' => 'datetime',
        'risk_level' => 'integer'
    ];

    /**
     * Get the tenant that owns the event
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(DemoTenant::class, 'tenant_id');
    }

    /**
     * Get the user that triggered the event
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(DemoUser::class, 'user_id');
    }

    /**
     * Scope for high risk events
     */
    public function scopeHighRisk($query)
    {
        return $query->where('risk_level', '>=', 7);
    }

    /**
     * Scope for events in date range
     */
    public function scopeDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    /**
     * Get risk level label
     */
    public function getRiskLevelLabelAttribute(): string
    {
        return match (true) {
            $this->risk_level >= 8 => 'Critical',
            $this->risk_level >= 6 => 'High',
            $this->risk_level >= 4 => 'Medium',
            $this->risk_level >= 2 => 'Low',
            default => 'Info'
        };
    }

    /**
     * Get event type label
     */
    public function getEventTypeLabelAttribute(): string
    {
        return match ($this->event_type) {
            'successful_auth' => 'Successful Authentication',
            'failed_auth' => 'Failed Authentication',
            'blocked_login' => 'Blocked Login Attempt',
            'suspicious_activity' => 'Suspicious Activity',
            'account_lockout' => 'Account Lockout',
            'password_reset' => 'Password Reset',
            'device_registration' => 'Device Registration',
            'compliance_check' => 'Compliance Check',
            default => ucwords(str_replace('_', ' ', $this->event_type))
        };
    }
}