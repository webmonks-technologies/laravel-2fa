<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DemoPresentation extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',
        'session_id',
        'user_agent',
        'ip_address',
        'timestamp'
    ];

    protected $casts = [
        'timestamp' => 'datetime'
    ];

    /**
     * Get popular presentations
     */
    public static function popularPresentations(int $limit = 10)
    {
        return static::selectRaw('type, COUNT(*) as views')
            ->groupBy('type')
            ->orderByDesc('views')
            ->limit($limit)
            ->get();
    }

    /**
     * Get presentation type label
     */
    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'executive-overview' => 'Executive Overview',
            'technical-deep-dive' => 'Technical Deep Dive',
            'security-compliance' => 'Security & Compliance',
            'competitive-analysis' => 'Competitive Analysis',
            'testimonials' => 'Customer Testimonials',
            'roi-calculator' => 'ROI Calculator',
            default => ucwords(str_replace('-', ' ', $this->type))
        };
    }
}