<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\Carbon;

/**
 * SSO Session Model
 *
 * This model represents an SSO authentication session with all
 * necessary security attributes and metadata for tracking
 * user authentication across different providers.
 *
 * @property string $id Session UUID
 * @property string $provider SSO provider name
 * @property string $external_id External user identifier
 * @property string $session_id Provider session identifier
 * @property array $attributes User attributes from provider
 * @property \DateTimeInterface|null $valid_until Session expiry time
 * @property array $metadata Additional session metadata
 * @property int|null $user_id Associated local user ID
 * @property string|null $ip_address Client IP address
 * @property string|null $user_agent Client user agent
 * @property \DateTimeInterface $created_at Creation timestamp
 * @property \DateTimeInterface $updated_at Update timestamp
 * @property \DateTimeInterface|null $last_used_at Last usage timestamp
 */
class SsoSession extends Model
{
    use HasUuids;

    protected $table = 'sso_sessions';

    protected $fillable = [
        'provider',
        'external_id',
        'session_id',
        'attributes',
        'valid_until',
        'metadata',
        'user_id',
        'ip_address',
        'user_agent',
        'last_used_at',
    ];

    protected $casts = [
        'attributes' => 'array',
        'metadata' => 'array',
        'valid_until' => 'datetime',
        'last_used_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $hidden = [
        'metadata', // May contain sensitive tokens
    ];

    /**
     * Get the user associated with this SSO session
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'));
    }

    /**
     * Check if the SSO session is still valid
     *
     * @return bool True if session is valid
     */
    public function isValid(): bool
    {
        if ($this->valid_until === null) {
            return true; // No expiry set
        }

        return Carbon::now()->isBefore($this->valid_until);
    }

    /**
     * Check if the session has expired
     *
     * @return bool True if session has expired
     */
    public function isExpired(): bool
    {
        return !$this->isValid();
    }

    /**
     * Get the time until session expires
     *
     * @return int|null Minutes until expiry, null if no expiry set
     */
    public function minutesUntilExpiry(): ?int
    {
        if ($this->valid_until === null) {
            return null;
        }

        $diff = Carbon::now()->diffInMinutes($this->valid_until, false);
        return $diff > 0 ? $diff : 0;
    }

    /**
     * Extend the session validity
     *
     * @param int $minutes Minutes to extend
     * @return bool True if extension successful
     */
    public function extend(int $minutes): bool
    {
        if ($this->valid_until === null) {
            $this->valid_until = Carbon::now()->addMinutes($minutes);
        } else {
            $this->valid_until = $this->valid_until->addMinutes($minutes);
        }

        return $this->save();
    }

    /**
     * Update last used timestamp
     *
     * @return bool True if update successful
     */
    public function touch(): bool
    {
        $this->last_used_at = Carbon::now();
        return $this->save();
    }

    /**
     * Get user attribute by key
     *
     * @param string $key Attribute key
     * @param mixed $default Default value
     * @return mixed Attribute value
     */
    public function getAttribute(string $key, $default = null)
    {
        return $this->attributes[$key] ?? $default;
    }

    /**
     * Set user attribute
     *
     * @param string $key Attribute key
     * @param mixed $value Attribute value
     * @return void
     */
    public function setAttribute(string $key, $value): void
    {
        $attributes = $this->attributes ?? [];
        $attributes[$key] = $value;
        $this->attributes = $attributes;
    }

    /**
     * Get metadata by key
     *
     * @param string $key Metadata key
     * @param mixed $default Default value
     * @return mixed Metadata value
     */
    public function getMetadata(string $key, $default = null)
    {
        return $this->metadata[$key] ?? $default;
    }

    /**
     * Set metadata
     *
     * @param string $key Metadata key
     * @param mixed $value Metadata value
     * @return void
     */
    public function setMetadata(string $key, $value): void
    {
        $metadata = $this->metadata ?? [];
        $metadata[$key] = $value;
        $this->metadata = $metadata;
    }

    /**
     * Get user's display name
     *
     * @return string Display name
     */
    public function getDisplayName(): string
    {
        return $this->getAttribute('name') ??
               $this->getAttribute('displayName') ??
               $this->getAttribute('email') ??
               $this->external_id;
    }

    /**
     * Get user's email address
     *
     * @return string|null Email address
     */
    public function getEmail(): ?string
    {
        return $this->getAttribute('email') ?? $this->getAttribute('mail');
    }

    /**
     * Get user's groups/roles
     *
     * @return array<string> Groups/roles
     */
    public function getGroups(): array
    {
        $groups = $this->getAttribute('groups', []);
        return is_array($groups) ? $groups : [$groups];
    }

    /**
     * Check if user has specific group/role
     *
     * @param string $group Group name
     * @return bool True if user has group
     */
    public function hasGroup(string $group): bool
    {
        return in_array($group, $this->getGroups(), true);
    }

    /**
     * Get session summary for logging
     *
     * @return array<string, mixed> Session summary
     */
    public function getSummary(): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'external_id' => $this->external_id,
            'user_id' => $this->user_id,
            'display_name' => $this->getDisplayName(),
            'email' => $this->getEmail(),
            'groups' => $this->getGroups(),
            'valid_until' => $this->valid_until?->toISOString(),
            'minutes_until_expiry' => $this->minutesUntilExpiry(),
            'is_valid' => $this->isValid(),
            'last_used_at' => $this->last_used_at?->toISOString(),
            'created_at' => $this->created_at->toISOString(),
        ];
    }

    /**
     * Scope to get active sessions
     */
    public function scopeActive($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('valid_until')
              ->orWhere('valid_until', '>', Carbon::now());
        });
    }

    /**
     * Scope to get expired sessions
     */
    public function scopeExpired($query)
    {
        return $query->whereNotNull('valid_until')
                    ->where('valid_until', '<=', Carbon::now());
    }

    /**
     * Scope to get sessions for a specific provider
     */
    public function scopeForProvider($query, string $provider)
    {
        return $query->where('provider', $provider);
    }

    /**
     * Scope to get sessions for a specific user
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope to get sessions created within timeframe
     */
    public function scopeCreatedWithin($query, int $minutes)
    {
        return $query->where('created_at', '>=', Carbon::now()->subMinutes($minutes));
    }

    /**
     * Scope to get recently used sessions
     */
    public function scopeRecentlyUsed($query, int $minutes = 30)
    {
        return $query->where('last_used_at', '>=', Carbon::now()->subMinutes($minutes));
    }

    /**
     * Convert to array for API responses
     *
     * @return array<string, mixed> Session array
     */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'display_name' => $this->getDisplayName(),
            'email' => $this->getEmail(),
            'groups' => $this->getGroups(),
            'valid_until' => $this->valid_until?->toISOString(),
            'is_valid' => $this->isValid(),
            'last_used_at' => $this->last_used_at?->toISOString(),
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}