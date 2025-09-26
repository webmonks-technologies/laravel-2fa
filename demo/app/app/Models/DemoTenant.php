<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DemoTenant extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'domain',
        'tier',
        'status',
        'settings',
        'created_at',
        'updated_at'
    ];

    protected $casts = [
        'settings' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    /**
     * Get users for this tenant
     */
    public function users(): HasMany
    {
        return $this->hasMany(DemoUser::class, 'tenant_id');
    }

    /**
     * Get security events for this tenant
     */
    public function securityEvents(): HasMany
    {
        return $this->hasMany(DemoSecurityEvent::class, 'tenant_id');
    }

    /**
     * Get analytics for this tenant
     */
    public function analytics(): HasMany
    {
        return $this->hasMany(DemoAnalytics::class, 'tenant_id');
    }

    /**
     * Get latest activity
     */
    public function latestActivity()
    {
        return $this->hasOne(DemoSecurityEvent::class, 'tenant_id')->latest();
    }

    /**
     * Scope for active tenants
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Get compliance score
     */
    public function getComplianceScoreAttribute()
    {
        // Simplified compliance calculation
        $baseScore = 90;
        $twoFactorUsers = $this->users()->where('two_factor_enabled', true)->count();
        $totalUsers = $this->users()->count();

        if ($totalUsers > 0) {
            $twoFactorBonus = ($twoFactorUsers / $totalUsers) * 10;
            return min(100, $baseScore + $twoFactorBonus);
        }

        return $baseScore;
    }
}