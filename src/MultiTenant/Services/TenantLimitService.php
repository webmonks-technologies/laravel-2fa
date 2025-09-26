<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use WebMonks\Laravel2FA\Models\Tenant;
use WebMonks\Laravel2FA\MultiTenant\Contracts\TenantManagerInterface;

/**
 * Tenant Limit Service
 *
 * Manages resource limits and usage tracking for tenants.
 */
class TenantLimitService
{
    protected TenantManagerInterface $tenantManager;

    public function __construct(TenantManagerInterface $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Check API request limit for tenant.
     */
    public function checkApiRequestLimit(Tenant $tenant): array
    {
        $limit = $tenant->getLimit('api_requests_per_day', 1000);
        $currentUsage = $this->getApiRequestsToday($tenant);

        if ($limit === -1) {
            return [
                'allowed' => true,
                'message' => 'Unlimited API requests',
                'limit' => 'unlimited',
                'current_usage' => $currentUsage,
            ];
        }

        $allowed = $currentUsage < $limit;

        return [
            'allowed' => $allowed,
            'message' => $allowed
                ? "API requests within limit ({$currentUsage}/{$limit})"
                : "Daily API request limit exceeded ({$currentUsage}/{$limit})",
            'limit_type' => 'api_requests',
            'limit' => $limit,
            'current_usage' => $currentUsage,
            'remaining' => max(0, $limit - $currentUsage),
            'reset' => strtotime('tomorrow midnight'),
            'upgrade_required' => !$allowed,
        ];
    }

    /**
     * Check SMS limit for tenant.
     */
    public function checkSmsLimit(Tenant $tenant): array
    {
        $limit = $tenant->getLimit('sms_per_month', 100);
        $currentUsage = $this->getSmsUsageThisMonth($tenant);

        if ($limit === -1) {
            return [
                'allowed' => true,
                'message' => 'Unlimited SMS',
                'limit' => 'unlimited',
                'current_usage' => $currentUsage,
            ];
        }

        $allowed = $currentUsage < $limit;

        return [
            'allowed' => $allowed,
            'message' => $allowed
                ? "SMS usage within limit ({$currentUsage}/{$limit})"
                : "Monthly SMS limit exceeded ({$currentUsage}/{$limit})",
            'limit_type' => 'sms_monthly',
            'limit' => $limit,
            'current_usage' => $currentUsage,
            'remaining' => max(0, $limit - $currentUsage),
            'reset' => strtotime('first day of next month midnight'),
            'upgrade_required' => !$allowed,
        ];
    }

    /**
     * Check user limit for tenant.
     */
    public function checkUserLimit(Tenant $tenant): array
    {
        $limit = $tenant->getLimit('users', 10);
        $currentUsage = $this->getUserCount($tenant);

        if ($limit === -1) {
            return [
                'allowed' => true,
                'message' => 'Unlimited users',
                'limit' => 'unlimited',
                'current_usage' => $currentUsage,
            ];
        }

        $allowed = $currentUsage < $limit;

        return [
            'allowed' => $allowed,
            'message' => $allowed
                ? "User count within limit ({$currentUsage}/{$limit})"
                : "User limit exceeded ({$currentUsage}/{$limit})",
            'limit_type' => 'users',
            'limit' => $limit,
            'current_usage' => $currentUsage,
            'remaining' => max(0, $limit - $currentUsage),
            'upgrade_required' => !$allowed,
        ];
    }

    /**
     * Check storage limit for tenant.
     */
    public function checkStorageLimit(Tenant $tenant): array
    {
        $limit = $tenant->getLimit('storage_mb', 100);
        $currentUsage = $this->getStorageUsageMB($tenant);

        if ($limit === -1) {
            return [
                'allowed' => true,
                'message' => 'Unlimited storage',
                'limit' => 'unlimited',
                'current_usage' => $currentUsage,
            ];
        }

        $allowed = $currentUsage < $limit;

        return [
            'allowed' => $allowed,
            'message' => $allowed
                ? "Storage usage within limit ({$currentUsage}MB/{$limit}MB)"
                : "Storage limit exceeded ({$currentUsage}MB/{$limit}MB)",
            'limit_type' => 'storage',
            'limit' => $limit,
            'current_usage' => $currentUsage,
            'remaining' => max(0, $limit - $currentUsage),
            'upgrade_required' => !$allowed,
        ];
    }

    /**
     * Increment API request counter for tenant.
     */
    public function incrementApiRequests(Tenant $tenant): void
    {
        $key = "tenant:{$tenant->id}:api_requests:" . date('Y-m-d');

        if ($this->useRedis()) {
            Redis::incr($key);
            Redis::expire($key, 86400); // 24 hours
        } else {
            $current = Cache::get($key, 0);
            Cache::put($key, $current + 1, now()->endOfDay());
        }
    }

    /**
     * Increment SMS usage counter for tenant.
     */
    public function incrementSmsUsage(Tenant $tenant): void
    {
        $key = "tenant:{$tenant->id}:sms_usage:" . date('Y-m');

        if ($this->useRedis()) {
            Redis::incr($key);
            Redis::expire($key, strtotime('first day of next month') - time());
        } else {
            $current = Cache::get($key, 0);
            Cache::put($key, $current + 1, now()->endOfMonth());
        }
    }

    /**
     * Get API request limit info for headers.
     */
    public function getApiLimitInfo(Tenant $tenant): array
    {
        $limit = $tenant->getLimit('api_requests_per_day', 1000);
        $currentUsage = $this->getApiRequestsToday($tenant);

        return [
            'limit' => $limit === -1 ? 'unlimited' : $limit,
            'remaining' => $limit === -1 ? 'unlimited' : max(0, $limit - $currentUsage),
            'reset' => strtotime('tomorrow midnight'),
        ];
    }

    /**
     * Get SMS limit info for headers.
     */
    public function getSmsLimitInfo(Tenant $tenant): array
    {
        $limit = $tenant->getLimit('sms_per_month', 100);
        $currentUsage = $this->getSmsUsageThisMonth($tenant);

        return [
            'limit' => $limit === -1 ? 'unlimited' : $limit,
            'remaining' => $limit === -1 ? 'unlimited' : max(0, $limit - $currentUsage),
            'reset' => strtotime('first day of next month midnight'),
        ];
    }

    /**
     * Get API requests for today.
     */
    protected function getApiRequestsToday(Tenant $tenant): int
    {
        $key = "tenant:{$tenant->id}:api_requests:" . date('Y-m-d');

        if ($this->useRedis()) {
            return (int) Redis::get($key) ?: 0;
        }

        return (int) Cache::get($key, 0);
    }

    /**
     * Get SMS usage for this month.
     */
    protected function getSmsUsageThisMonth(Tenant $tenant): int
    {
        $key = "tenant:{$tenant->id}:sms_usage:" . date('Y-m');

        if ($this->useRedis()) {
            return (int) Redis::get($key) ?: 0;
        }

        return (int) Cache::get($key, 0);
    }

    /**
     * Get user count for tenant.
     */
    protected function getUserCount(Tenant $tenant): int
    {
        $cacheKey = "tenant:{$tenant->id}:user_count";

        return Cache::remember($cacheKey, 300, function() use ($tenant) {
            $connection = $this->tenantManager->getTenantConnection($tenant);
            return $connection->table('users')->count();
        });
    }

    /**
     * Get storage usage in MB for tenant.
     */
    protected function getStorageUsageMB(Tenant $tenant): float
    {
        $cacheKey = "tenant:{$tenant->id}:storage_usage";

        return Cache::remember($cacheKey, 3600, function() use ($tenant) {
            try {
                $connection = $this->tenantManager->getTenantConnection($tenant);

                $result = $connection->select(
                    "SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size_mb
                     FROM information_schema.tables
                     WHERE table_schema = ?",
                    [$tenant->database_name]
                );

                return $result[0]->size_mb ?? 0.0;
            } catch (\Throwable $e) {
                \Log::warning("Failed to calculate storage for tenant {$tenant->id}: {$e->getMessage()}");
                return 0.0;
            }
        });
    }

    /**
     * Check if Redis is available and configured.
     */
    protected function useRedis(): bool
    {
        return config('multi-tenant.use_redis_for_limits', false) &&
               extension_loaded('redis') &&
               config('database.redis.default');
    }

    /**
     * Get usage statistics for all limits.
     */
    public function getAllUsageStats(Tenant $tenant): array
    {
        return [
            'api_requests' => [
                'daily' => $this->getApiRequestsToday($tenant),
                'limit' => $tenant->getLimit('api_requests_per_day', 1000),
            ],
            'sms' => [
                'monthly' => $this->getSmsUsageThisMonth($tenant),
                'limit' => $tenant->getLimit('sms_per_month', 100),
            ],
            'users' => [
                'current' => $this->getUserCount($tenant),
                'limit' => $tenant->getLimit('users', 10),
            ],
            'storage' => [
                'current_mb' => $this->getStorageUsageMB($tenant),
                'limit_mb' => $tenant->getLimit('storage_mb', 100),
            ],
        ];
    }

    /**
     * Reset usage counters (useful for testing or manual resets).
     */
    public function resetUsage(Tenant $tenant, string $type = 'all'): void
    {
        if ($type === 'all' || $type === 'api_requests') {
            $key = "tenant:{$tenant->id}:api_requests:" . date('Y-m-d');
            if ($this->useRedis()) {
                Redis::del($key);
            } else {
                Cache::forget($key);
            }
        }

        if ($type === 'all' || $type === 'sms') {
            $key = "tenant:{$tenant->id}:sms_usage:" . date('Y-m');
            if ($this->useRedis()) {
                Redis::del($key);
            } else {
                Cache::forget($key);
            }
        }

        // Clear cached counts
        Cache::forget("tenant:{$tenant->id}:user_count");
        Cache::forget("tenant:{$tenant->id}:storage_usage");
    }

    /**
     * Get usage trends for analytics.
     */
    public function getUsageTrends(Tenant $tenant, int $days = 30): array
    {
        $trends = [];

        for ($i = 0; $i < $days; $i++) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $key = "tenant:{$tenant->id}:api_requests:{$date}";

            $apiRequests = $this->useRedis()
                ? (int) Redis::get($key) ?: 0
                : (int) Cache::get($key, 0);

            $trends[] = [
                'date' => $date,
                'api_requests' => $apiRequests,
            ];
        }

        return array_reverse($trends);
    }

    /**
     * Check if tenant is approaching any limits.
     */
    public function getApproachingLimits(Tenant $tenant, float $threshold = 0.8): array
    {
        $approaching = [];
        $stats = $this->getAllUsageStats($tenant);

        foreach ($stats as $resource => $data) {
            $limit = $data['limit'];
            $current = $data['daily'] ?? $data['monthly'] ?? $data['current'] ?? $data['current_mb'] ?? 0;

            if ($limit !== -1 && $limit > 0) {
                $percentage = $current / $limit;

                if ($percentage >= $threshold) {
                    $approaching[] = [
                        'resource' => $resource,
                        'current' => $current,
                        'limit' => $limit,
                        'percentage' => round($percentage * 100, 2),
                        'is_exceeded' => $percentage >= 1.0,
                    ];
                }
            }
        }

        return $approaching;
    }
}