<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DemoUser extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'status',
        'two_factor_enabled',
        'authentication_methods',
        'last_activity',
        'created_at',
        'updated_at'
    ];

    protected $casts = [
        'two_factor_enabled' => 'boolean',
        'authentication_methods' => 'array',
        'last_activity' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    /**
     * Get the tenant that owns the user
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(DemoTenant::class, 'tenant_id');
    }

    /**
     * Get security events for this user
     */
    public function securityEvents(): HasMany
    {
        return $this->hasMany(DemoSecurityEvent::class, 'user_id');
    }

    /**
     * Get WebAuthn keys for this user
     */
    public function webAuthnKeys(): HasMany
    {
        return $this->hasMany(DemoWebAuthnKey::class, 'user_id');
    }

    /**
     * Scope for active users
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope for users with 2FA enabled
     */
    public function scopeWith2FA($query)
    {
        return $query->where('two_factor_enabled', true);
    }

    /**
     * Check if user has specific authentication method
     */
    public function hasAuthenticationMethod(string $method): bool
    {
        return in_array($method, $this->authentication_methods ?? []);
    }

    /**
     * Get user's primary authentication method
     */
    public function getPrimaryAuthMethodAttribute(): string
    {
        $methods = $this->authentication_methods ?? [];

        // Priority order: webauthn > biometric > totp > sms > email
        $priority = ['webauthn', 'biometric', 'totp', 'sms', 'email'];

        foreach ($priority as $method) {
            if (in_array($method, $methods)) {
                return $method;
            }
        }

        return 'email';
    }
}