<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DemoWebAuthnKey extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'credential_id',
        'name',
        'type',
        'transports',
        'attestation_type',
        'trust_path',
        'aaguid',
        'public_key',
        'counter',
        'last_used_at',
        'created_at',
        'updated_at'
    ];

    protected $casts = [
        'transports' => 'array',
        'trust_path' => 'array',
        'counter' => 'integer',
        'last_used_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    /**
     * Get the user that owns the WebAuthn key
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(DemoUser::class, 'user_id');
    }

    /**
     * Get key type label
     */
    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'public-key' => 'Security Key',
            'platform' => 'Platform Authenticator',
            default => 'Unknown'
        };
    }

    /**
     * Check if key supports specific transport
     */
    public function supportsTransport(string $transport): bool
    {
        return in_array($transport, $this->transports ?? []);
    }

    /**
     * Get supported transports as readable string
     */
    public function getTransportsStringAttribute(): string
    {
        if (empty($this->transports)) {
            return 'Unknown';
        }

        $labels = array_map(function ($transport) {
            return match ($transport) {
                'usb' => 'USB',
                'nfc' => 'NFC',
                'ble' => 'Bluetooth',
                'internal' => 'Internal',
                'hybrid' => 'Hybrid',
                default => ucfirst($transport)
            };
        }, $this->transports);

        return implode(', ', $labels);
    }
}