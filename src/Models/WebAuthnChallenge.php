<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Carbon\Carbon;

/**
 * WebAuthn Challenge Model
 *
 * Represents a temporary WebAuthn challenge for registration or authentication.
 *
 * @property int $id
 * @property string $authenticatable_type
 * @property int $authenticatable_id
 * @property string $guard_name
 * @property string $challenge
 * @property string $challenge_type
 * @property array $options
 * @property string|null $session_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $created_at
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 *
 * @property-read mixed $authenticatable
 */
class WebAuthnChallenge extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     */
    protected $table = 'webauthn_challenges';

    /**
     * Disable updated_at timestamp as we only track created_at and expires_at.
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'authenticatable_type',
        'authenticatable_id',
        'guard_name',
        'challenge',
        'challenge_type',
        'options',
        'session_id',
        'ip_address',
        'user_agent',
        'created_at',
        'expires_at',
        'used_at',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'options' => 'array',
        'created_at' => 'datetime',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'challenge',
        'options',
    ];

    /**
     * Challenge types.
     */
    const TYPE_REGISTRATION = 'registration';
    const TYPE_AUTHENTICATION = 'authentication';

    /**
     * Bootstrap the model.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (!$model->created_at) {
                $model->created_at = now();
            }

            if (!$model->expires_at) {
                $minutes = config('two-factor.webauthn.challenge.expire_minutes', 5);
                $model->expires_at = now()->addMinutes($minutes);
            }
        });
    }

    /**
     * Get the authenticatable entity that owns the challenge.
     */
    public function authenticatable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Check if the challenge is expired.
     */
    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    /**
     * Check if the challenge has been used.
     */
    public function isUsed(): bool
    {
        return !is_null($this->used_at);
    }

    /**
     * Check if the challenge is valid for use.
     */
    public function isValid(): bool
    {
        return !$this->isExpired() && !$this->isUsed();
    }

    /**
     * Mark the challenge as used.
     */
    public function markAsUsed(): bool
    {
        $this->used_at = now();
        return $this->save();
    }

    /**
     * Get the remaining time until expiration.
     */
    public function getRemainingTime(): int
    {
        if ($this->isExpired()) {
            return 0;
        }

        return (int) abs($this->expires_at->diffInSeconds(now()));
    }

    /**
     * Get a safe representation of options for client-side use.
     */
    public function getClientOptions(): array
    {
        $options = $this->options;

        // Remove any sensitive server-side data
        unset($options['server_data']);
        unset($options['internal']);

        return $options;
    }

    /**
     * Create a new registration challenge.
     */
    public static function createRegistrationChallenge(
        $user,
        string $challenge,
        array $options,
        string $guard = 'web',
        ?string $sessionId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): self {
        return static::create([
            'authenticatable_type' => get_class($user),
            'authenticatable_id' => $user->getKey(),
            'guard_name' => $guard,
            'challenge' => $challenge,
            'challenge_type' => self::TYPE_REGISTRATION,
            'options' => $options,
            'session_id' => $sessionId,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
        ]);
    }

    /**
     * Create a new authentication challenge.
     */
    public static function createAuthenticationChallenge(
        $user,
        string $challenge,
        array $options,
        string $guard = 'web',
        ?string $sessionId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): self {
        return static::create([
            'authenticatable_type' => get_class($user),
            'authenticatable_id' => $user->getKey(),
            'guard_name' => $guard,
            'challenge' => $challenge,
            'challenge_type' => self::TYPE_AUTHENTICATION,
            'options' => $options,
            'session_id' => $sessionId,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
        ]);
    }

    /**
     * Find a valid challenge by challenge string.
     */
    public static function findValidChallenge(string $challenge): ?self
    {
        return static::where('challenge', $challenge)
                    ->where('expires_at', '>', now())
                    ->whereNull('used_at')
                    ->first();
    }

    /**
     * Cleanup expired challenges.
     */
    public static function cleanup(): int
    {
        return static::where('expires_at', '<', now())->delete();
    }

    /**
     * Scope query to valid challenges.
     */
    public function scopeValid($query)
    {
        return $query->where('expires_at', '>', now())->whereNull('used_at');
    }

    /**
     * Scope query to expired challenges.
     */
    public function scopeExpired($query)
    {
        return $query->where('expires_at', '<=', now());
    }

    /**
     * Scope query to used challenges.
     */
    public function scopeUsed($query)
    {
        return $query->whereNotNull('used_at');
    }

    /**
     * Scope query to registration challenges.
     */
    public function scopeRegistration($query)
    {
        return $query->where('challenge_type', self::TYPE_REGISTRATION);
    }

    /**
     * Scope query to authentication challenges.
     */
    public function scopeAuthentication($query)
    {
        return $query->where('challenge_type', self::TYPE_AUTHENTICATION);
    }

    /**
     * Scope query by guard.
     */
    public function scopeForGuard($query, string $guard)
    {
        return $query->where('guard_name', $guard);
    }

    /**
     * Scope query by session ID.
     */
    public function scopeForSession($query, string $sessionId)
    {
        return $query->where('session_id', $sessionId);
    }
}