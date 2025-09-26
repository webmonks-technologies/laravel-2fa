<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DemoAnalytics extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'date',
        'authentications_count',
        'successful_authentications',
        'failed_authentications',
        'unique_users',
        'new_users',
        'authentication_methods',
        'geographic_distribution',
        'device_types',
        'peak_hours',
        'created_at',
        'updated_at'
    ];

    protected $casts = [
        'date' => 'date',
        'authentications_count' => 'integer',
        'successful_authentications' => 'integer',
        'failed_authentications' => 'integer',
        'unique_users' => 'integer',
        'new_users' => 'integer',
        'authentication_methods' => 'array',
        'geographic_distribution' => 'array',
        'device_types' => 'array',
        'peak_hours' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    /**
     * Get the tenant that owns the analytics
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(DemoTenant::class, 'tenant_id');
    }

    /**
     * Get success rate percentage
     */
    public function getSuccessRateAttribute(): float
    {
        if ($this->authentications_count === 0) {
            return 0.0;
        }

        return round(($this->successful_authentications / $this->authentications_count) * 100, 2);
    }

    /**
     * Get failure rate percentage
     */
    public function getFailureRateAttribute(): float
    {
        if ($this->authentications_count === 0) {
            return 0.0;
        }

        return round(($this->failed_authentications / $this->authentications_count) * 100, 2);
    }
}