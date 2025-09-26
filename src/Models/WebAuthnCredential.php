<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Carbon\Carbon;
use Webauthn\PublicKeyCredentialSource;
use Webauthn\TrustPath\EmptyTrustPath;

/**
 * WebAuthn Credential Model
 *
 * Represents a WebAuthn/FIDO2 credential registered to a user.
 *
 * @property int $id
 * @property string $authenticatable_type
 * @property int $authenticatable_id
 * @property string $guard_name
 * @property string $credential_id
 * @property string $credential_type
 * @property array|null $transports
 * @property string $public_key_credential_source
 * @property string $attestation_type
 * @property array|null $trust_path
 * @property string|null $aaguid
 * @property string|null $user_handle
 * @property string $relying_party_id
 * @property string|null $name
 * @property string|null $device_type
 * @property string|null $device_name
 * @property array|null $device_info
 * @property int $signature_counter
 * @property Carbon|null $last_used_at
 * @property string|null $last_used_ip
 * @property string|null $last_used_user_agent
 * @property int $usage_count
 * @property bool $backup_eligible
 * @property bool $backup_state
 * @property bool $user_verified
 * @property bool $is_discoverable
 * @property bool $is_active
 * @property Carbon $registered_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $revoked_at
 * @property string|null $revoke_reason
 * @property string|null $pending_challenge
 * @property Carbon|null $challenge_expires_at
 * @property array|null $challenge_options
 * @property int $failed_attempts
 * @property Carbon|null $locked_until
 * @property array|null $client_extensions
 * @property array|null $authenticator_extensions
 * @property array|null $metadata
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @property-read mixed $authenticatable
 */
class WebAuthnCredential extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     */
    protected $table;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'authenticatable_type',
        'authenticatable_id',
        'guard_name',
        'credential_id',
        'credential_type',
        'transports',
        'public_key_credential_source',
        'attestation_type',
        'trust_path',
        'aaguid',
        'user_handle',
        'relying_party_id',
        'name',
        'device_type',
        'device_name',
        'device_info',
        'signature_counter',
        'last_used_at',
        'last_used_ip',
        'last_used_user_agent',
        'usage_count',
        'backup_eligible',
        'backup_state',
        'user_verified',
        'is_discoverable',
        'is_active',
        'registered_at',
        'expires_at',
        'revoked_at',
        'revoke_reason',
        'pending_challenge',
        'challenge_expires_at',
        'challenge_options',
        'failed_attempts',
        'locked_until',
        'client_extensions',
        'authenticator_extensions',
        'metadata',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'transports' => 'array',
        'trust_path' => 'array',
        'device_info' => 'array',
        'signature_counter' => 'integer',
        'last_used_at' => 'datetime',
        'usage_count' => 'integer',
        'backup_eligible' => 'boolean',
        'backup_state' => 'boolean',
        'user_verified' => 'boolean',
        'is_discoverable' => 'boolean',
        'is_active' => 'boolean',
        'registered_at' => 'datetime',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'challenge_expires_at' => 'datetime',
        'challenge_options' => 'array',
        'failed_attempts' => 'integer',
        'locked_until' => 'datetime',
        'client_extensions' => 'array',
        'authenticator_extensions' => 'array',
        'metadata' => 'array',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'public_key_credential_source',
        'pending_challenge',
        'challenge_options',
    ];

    /**
     * Bootstrap the model.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (!$model->registered_at) {
                $model->registered_at = now();
            }
        });
    }

    /**
     * Create a new instance of the model.
     */
    public function __construct(array $attributes = [])
    {
        $this->table = config('two-factor.webauthn.credential_sources_repository.table', 'webauthn_credentials');
        parent::__construct($attributes);
    }

    /**
     * Get the authenticatable entity that owns the credential.
     */
    public function authenticatable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the PublicKeyCredentialSource object.
     */
    public function getCredentialSource(): PublicKeyCredentialSource
    {
        return PublicKeyCredentialSource::createFromJson($this->public_key_credential_source);
    }

    /**
     * Set the PublicKeyCredentialSource object.
     */
    public function setCredentialSource(PublicKeyCredentialSource $credentialSource): void
    {
        $this->public_key_credential_source = json_encode($credentialSource);
    }

    /**
     * Check if the credential is expired.
     */
    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    /**
     * Check if the credential is revoked.
     */
    public function isRevoked(): bool
    {
        return !is_null($this->revoked_at);
    }

    /**
     * Check if the credential is locked due to failed attempts.
     */
    public function isLocked(): bool
    {
        return $this->locked_until && $this->locked_until->isFuture();
    }

    /**
     * Check if the credential is usable.
     */
    public function isUsable(): bool
    {
        return $this->is_active
            && !$this->isExpired()
            && !$this->isRevoked()
            && !$this->isLocked();
    }

    /**
     * Revoke the credential.
     */
    public function revoke(string $reason = 'manual'): bool
    {
        $this->revoked_at = now();
        $this->revoke_reason = $reason;
        $this->is_active = false;

        return $this->save();
    }

    /**
     * Update usage tracking.
     */
    public function recordUsage(?string $ipAddress = null, ?string $userAgent = null): bool
    {
        $this->last_used_at = now();
        $this->usage_count++;

        if ($ipAddress) {
            $this->last_used_ip = $ipAddress;
        }

        if ($userAgent) {
            $this->last_used_user_agent = $userAgent;
        }

        return $this->save();
    }

    /**
     * Update signature counter.
     */
    public function updateCounter(int $counter): bool
    {
        $this->signature_counter = $counter;
        return $this->save();
    }

    /**
     * Lock the credential due to failed attempts.
     */
    public function lock(int $minutes = 15): bool
    {
        $this->locked_until = now()->addMinutes($minutes);
        return $this->save();
    }

    /**
     * Unlock the credential.
     */
    public function unlock(): bool
    {
        $this->locked_until = null;
        $this->failed_attempts = 0;
        return $this->save();
    }

    /**
     * Increment failed attempts.
     */
    public function incrementFailedAttempts(): bool
    {
        $this->failed_attempts++;

        // Auto-lock after certain number of failures
        $maxAttempts = config('two-factor.webauthn.rate_limiting.max_authentication_attempts', 10);
        if ($this->failed_attempts >= $maxAttempts) {
            $lockMinutes = config('two-factor.webauthn.rate_limiting.rate_limit_window_minutes', 15);
            $this->lock($lockMinutes);
        }

        return $this->save();
    }

    /**
     * Reset failed attempts.
     */
    public function resetFailedAttempts(): bool
    {
        $this->failed_attempts = 0;
        return $this->save();
    }

    /**
     * Get a user-friendly device description.
     */
    public function getDeviceDescription(): string
    {
        if ($this->device_name) {
            return $this->device_name;
        }

        if ($this->device_type) {
            return ucfirst(str_replace('_', ' ', $this->device_type));
        }

        // Determine device type from transports
        $transports = $this->transports ?? [];

        if (in_array('internal', $transports)) {
            return 'Platform Authenticator';
        }

        if (in_array('usb', $transports)) {
            return 'USB Security Key';
        }

        if (in_array('nfc', $transports)) {
            return 'NFC Security Key';
        }

        if (in_array('ble', $transports)) {
            return 'Bluetooth Security Key';
        }

        return 'Security Key';
    }

    /**
     * Get security level indicator.
     */
    public function getSecurityLevel(): string
    {
        if ($this->user_verified) {
            return 'high';
        }

        if ($this->attestation_type === 'basic' || $this->attestation_type === 'attca') {
            return 'medium';
        }

        return 'basic';
    }

    /**
     * Get transport icons for UI display.
     */
    public function getTransportIcons(): array
    {
        $transports = $this->transports ?? [];
        $icons = [];

        $iconMap = [
            'usb' => 'usb',
            'nfc' => 'wifi',
            'ble' => 'bluetooth',
            'internal' => 'fingerprint',
            'hybrid' => 'qr-code',
        ];

        foreach ($transports as $transport) {
            if (isset($iconMap[$transport])) {
                $icons[] = $iconMap[$transport];
            }
        }

        return $icons ?: ['key'];
    }

    /**
     * Scope query to active credentials.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)
                    ->where(function ($q) {
                        $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                    })
                    ->whereNull('revoked_at')
                    ->where(function ($q) {
                        $q->whereNull('locked_until')->orWhere('locked_until', '<=', now());
                    });
    }

    /**
     * Scope query to credentials for a specific guard.
     */
    public function scopeForGuard($query, string $guard)
    {
        return $query->where('guard_name', $guard);
    }

    /**
     * Scope query to recently used credentials.
     */
    public function scopeRecentlyUsed($query, int $days = 30)
    {
        return $query->where('last_used_at', '>=', now()->subDays($days));
    }

    /**
     * Scope query to discoverable credentials (resident keys).
     */
    public function scopeDiscoverable($query)
    {
        return $query->where('is_discoverable', true);
    }

    /**
     * Scope query to backup eligible credentials.
     */
    public function scopeBackupEligible($query)
    {
        return $query->where('backup_eligible', true);
    }
}