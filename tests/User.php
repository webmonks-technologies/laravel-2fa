<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests;

use Illuminate\Foundation\Auth\User as Authenticatable;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Traits\HasTwoFactorAuthentication;

class User extends Authenticatable implements TwoFactorAuthenticatable
{
    use HasTwoFactorAuthentication;

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'phone_number',
        'mobile',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    /**
     * Override to ensure we have a valid primary key for testing.
     */
    public function getKey(): mixed
    {
        return $this->getAttributeValue($this->getKeyName()) ?? 1;
    }
}