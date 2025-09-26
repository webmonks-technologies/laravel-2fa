<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DemoProspect extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'email',
        'company',
        'title',
        'phone',
        'company_size',
        'use_case',
        'timeline',
        'preferred_time',
        'source',
        'status',
        'notes',
        'assigned_to',
        'follow_up_date',
        'created_at',
        'updated_at'
    ];

    protected $casts = [
        'follow_up_date' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    /**
     * Scope for new prospects
     */
    public function scopeNew($query)
    {
        return $query->where('status', 'new');
    }

    /**
     * Scope for qualified prospects
     */
    public function scopeQualified($query)
    {
        return $query->where('status', 'qualified');
    }

    /**
     * Get company size label
     */
    public function getCompanySizeLabelAttribute(): string
    {
        return match ($this->company_size) {
            '1-50' => 'Small (1-50 employees)',
            '51-200' => 'Medium (51-200 employees)',
            '201-1000' => 'Large (201-1000 employees)',
            '1000+' => 'Enterprise (1000+ employees)',
            default => 'Unknown'
        };
    }

    /**
     * Get timeline label
     */
    public function getTimelineLabelAttribute(): string
    {
        return match ($this->timeline) {
            'immediate' => 'Immediate (< 1 month)',
            '1-3months' => '1-3 months',
            '3-6months' => '3-6 months',
            '6-12months' => '6-12 months',
            default => 'Unknown'
        };
    }
}