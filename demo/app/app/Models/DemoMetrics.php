<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DemoMetrics extends Model
{
    use HasFactory;

    protected $fillable = [
        'feature',
        'session_id',
        'user_agent',
        'ip_address',
        'timestamp'
    ];

    protected $casts = [
        'timestamp' => 'datetime'
    ];

    /**
     * Get popular features
     */
    public static function popularFeatures(int $limit = 10)
    {
        return static::selectRaw('feature, COUNT(*) as views')
            ->groupBy('feature')
            ->orderByDesc('views')
            ->limit($limit)
            ->get();
    }

    /**
     * Get unique sessions count
     */
    public static function uniqueSessions()
    {
        return static::distinct('session_id')->count();
    }

    /**
     * Get metrics for date range
     */
    public static function forDateRange($startDate, $endDate)
    {
        return static::whereBetween('timestamp', [$startDate, $endDate]);
    }
}