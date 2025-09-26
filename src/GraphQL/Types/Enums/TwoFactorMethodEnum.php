<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Types\Enums;

use Rebing\GraphQL\Support\EnumType;

class TwoFactorMethodEnum extends EnumType
{
    protected $attributes = [
        'name' => 'TwoFactorMethod',
        'description' => 'Available two-factor authentication methods',
        'values' => [
            'EMAIL' => [
                'value' => 'email',
                'description' => 'Email-based OTP authentication',
            ],
            'SMS' => [
                'value' => 'sms',
                'description' => 'SMS-based OTP authentication',
            ],
            'TOTP' => [
                'value' => 'totp',
                'description' => 'Time-based OTP (Google Authenticator, etc.)',
            ],
            'WEBAUTHN' => [
                'value' => 'webauthn',
                'description' => 'WebAuthn/FIDO2 authentication',
            ],
            'VOICE' => [
                'value' => 'voice',
                'description' => 'Voice call OTP authentication',
            ],
            'WHATSAPP' => [
                'value' => 'whatsapp',
                'description' => 'WhatsApp-based OTP authentication',
            ],
            'PUSH' => [
                'value' => 'push',
                'description' => 'Push notification authentication',
            ],
            'BACKUP_CODES' => [
                'value' => 'backup_codes',
                'description' => 'Recovery/backup codes',
            ],
        ],
    ];
}