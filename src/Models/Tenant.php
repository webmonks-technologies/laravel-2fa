<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Tenant Model
 *
 * Represents a tenant in the multi-tenant SaaS architecture.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $domain
 * @property string|null $subdomain
 * @property string $database_name
 * @property string $status
 * @property array $settings
 * @property array $limits
 * @property array $features
 * @property string $billing_plan
 * @property array $billing_config
 * @property Carbon|null $provisioned_at
 * @property Carbon|null $suspended_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Tenant extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'tenants';

    protected $fillable = [
        'name',
        'slug',
        'domain',
        'subdomain',
        'database_name',
        'status',
        'settings',
        'limits',
        'features',
        'billing_plan',
        'billing_config',
        'provisioned_at',
        'suspended_at',
    ];

    protected $casts = [
        'settings' => 'array',
        'limits' => 'array',
        'features' => 'array',
        'billing_config' => 'array',
        'provisioned_at' => 'datetime',
        'suspended_at' => 'datetime',
    ];

    protected $dates = [
        'provisioned_at',
        'suspended_at',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'database_name',
        'billing_config',
    ];

    /**
     * Status constants
     */
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_PROVISIONING = 'provisioning';
    public const STATUS_DEPROVISIONING = 'deprovisioning';
    public const STATUS_MAINTENANCE = 'maintenance';

    /**
     * Billing plan constants
     */
    public const PLAN_BASIC = 'basic';
    public const PLAN_PROFESSIONAL = 'professional';
    public const PLAN_ENTERPRISE = 'enterprise';
    public const PLAN_CUSTOM = 'custom';

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($tenant) {
            if (empty($tenant->slug)) {
                $tenant->slug = \Str::slug($tenant->name);
            }

            if (empty($tenant->database_name)) {
                $tenant->database_name = 'tenant_' . $tenant->slug . '_' . substr(md5(uniqid()), 0, 8);
            }
        });
    }

    /**
     * Scope: Active tenants only.
     */
    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    /**
     * Scope: Suspended tenants only.
     */
    public function scopeSuspended($query)
    {
        return $query->where('status', self::STATUS_SUSPENDED);
    }

    /**
     * Scope: By billing plan.
     */
    public function scopeByPlan($query, string $plan)
    {
        return $query->where('billing_plan', $plan);
    }

    /**
     * Check if tenant is active.
     */
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Check if tenant is suspended.
     */
    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }

    /**
     * Check if tenant is in provisioning state.
     */
    public function isProvisioning(): bool
    {
        return $this->status === self::STATUS_PROVISIONING;
    }

    /**
     * Check if tenant is in maintenance mode.
     */
    public function isMaintenance(): bool
    {
        return $this->status === self::STATUS_MAINTENANCE;
    }

    /**
     * Check if tenant has a specific feature.
     */
    public function hasFeature(string $feature): bool
    {
        return in_array($feature, $this->features ?? []);
    }

    /**
     * Get tenant limit for a specific resource.
     */
    public function getLimit(string $resource, $default = null)
    {
        return data_get($this->limits, $resource, $default);
    }

    /**
     * Check if tenant is within limit for a resource.
     */
    public function isWithinLimit(string $resource, int $currentUsage): bool
    {
        $limit = $this->getLimit($resource);

        if ($limit === null || $limit === -1) {
            return true; // No limit or unlimited
        }

        return $currentUsage < $limit;
    }

    /**
     * Get tenant setting.
     */
    public function getSetting(string $key, $default = null)
    {
        return data_get($this->settings, $key, $default);
    }

    /**
     * Set tenant setting.
     */
    public function setSetting(string $key, $value): void
    {
        $settings = $this->settings ?? [];
        data_set($settings, $key, $value);
        $this->settings = $settings;
    }

    /**
     * Get billing configuration.
     */
    public function getBillingConfig(string $key, $default = null)
    {
        return data_get($this->billing_config, $key, $default);
    }

    /**
     * Get the tenant's primary domain or subdomain.
     */
    public function getPrimaryDomain(): string
    {
        if ($this->domain) {
            return $this->domain;
        }

        if ($this->subdomain) {
            $baseDomain = config('multi-tenant.base_domain', 'example.com');
            return "{$this->subdomain}.{$baseDomain}";
        }

        return 'unknown';
    }

    /**
     * Get tenant URL.
     */
    public function getUrl(string $path = ''): string
    {
        $protocol = config('multi-tenant.use_https', true) ? 'https' : 'http';
        $domain = $this->getPrimaryDomain();

        return rtrim("{$protocol}://{$domain}/{$path}", '/');
    }

    /**
     * Suspend the tenant.
     */
    public function suspend(?string $reason = null): bool
    {
        return $this->update([
            'status' => self::STATUS_SUSPENDED,
            'suspended_at' => now(),
            'settings' => array_merge($this->settings ?? [], [
                'suspension_reason' => $reason,
            ]),
        ]);
    }

    /**
     * Activate the tenant.
     */
    public function activate(): bool
    {
        $settings = $this->settings ?? [];
        unset($settings['suspension_reason']);

        return $this->update([
            'status' => self::STATUS_ACTIVE,
            'suspended_at' => null,
            'settings' => $settings,
        ]);
    }

    /**
     * Put tenant in maintenance mode.
     */
    public function enterMaintenance(?string $reason = null): bool
    {
        return $this->update([
            'status' => self::STATUS_MAINTENANCE,
            'settings' => array_merge($this->settings ?? [], [
                'maintenance_reason' => $reason,
                'maintenance_started_at' => now(),
            ]),
        ]);
    }

    /**
     * Exit maintenance mode.
     */
    public function exitMaintenance(): bool
    {
        $settings = $this->settings ?? [];
        unset($settings['maintenance_reason'], $settings['maintenance_started_at']);

        return $this->update([
            'status' => self::STATUS_ACTIVE,
            'settings' => $settings,
        ]);
    }

    /**
     * Get tenant statistics.
     */
    public function getStatistics(): array
    {
        return app('tenant.manager')->getTenantUsage($this);
    }

    /**
     * Check if tenant can use a specific 2FA method.
     */
    public function canUse2FAMethod(string $method): bool
    {
        $allowedMethods = $this->getLimit('two_factor_methods', []);

        if (empty($allowedMethods)) {
            return true; // No restrictions
        }

        return in_array($method, $allowedMethods);
    }

    /**
     * Get available 2FA methods for this tenant.
     */
    public function getAvailable2FAMethods(): array
    {
        $allMethods = ['email', 'sms', 'whatsapp', 'voice', 'push', 'totp', 'webauthn', 'recovery_codes'];
        $allowedMethods = $this->getLimit('two_factor_methods');

        if ($allowedMethods === null || empty($allowedMethods)) {
            return $allMethods;
        }

        return array_intersect($allMethods, $allowedMethods);
    }

    /**
     * Get tenant resource usage percentage for a specific resource.
     */
    public function getUsagePercentage(string $resource): float
    {
        $statistics = $this->getStatistics();
        $currentUsage = $statistics[$resource] ?? 0;
        $limit = $this->getLimit($resource);

        if ($limit === null || $limit === -1 || $limit === 0) {
            return 0.0; // Unlimited or no limit
        }

        return min(100.0, ($currentUsage / $limit) * 100);
    }

    /**
     * Check if tenant is approaching limit for a resource.
     */
    public function isApproachingLimit(string $resource, float $threshold = 80.0): bool
    {
        return $this->getUsagePercentage($resource) >= $threshold;
    }

    /**
     * Get tenant age in days.
     */
    public function getAgeInDays(): int
    {
        return (int) $this->created_at->diffInDays(now());
    }

    /**
     * Check if tenant is trial period.
     */
    public function isInTrial(): bool
    {
        $trialDays = $this->getBillingConfig('trial_days', 0);
        return $trialDays > 0 && $this->getAgeInDays() <= $trialDays;
    }

    /**
     * Get days remaining in trial.
     */
    public function getTrialDaysRemaining(): int
    {
        if (!$this->isInTrial()) {
            return 0;
        }

        $trialDays = $this->getBillingConfig('trial_days', 0);
        return max(0, $trialDays - $this->getAgeInDays());
    }

    /**
     * Convert tenant to array for API responses.
     */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'domain' => $this->domain,
            'subdomain' => $this->subdomain,
            'primary_domain' => $this->getPrimaryDomain(),
            'status' => $this->status,
            'billing_plan' => $this->billing_plan,
            'features' => $this->features,
            'is_active' => $this->isActive(),
            'is_suspended' => $this->isSuspended(),
            'is_in_trial' => $this->isInTrial(),
            'trial_days_remaining' => $this->getTrialDaysRemaining(),
            'created_at' => $this->created_at,
            'provisioned_at' => $this->provisioned_at,
        ];
    }
}