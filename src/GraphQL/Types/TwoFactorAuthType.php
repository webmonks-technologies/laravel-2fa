<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Types;

use GraphQL\Type\Definition\Type;
use Rebing\GraphQL\Support\Type as GraphQLType;
use Rebing\GraphQL\Support\Facades\GraphQL;

class TwoFactorAuthType extends GraphQLType
{
    protected $attributes = [
        'name' => 'TwoFactorAuth',
        'description' => 'Two-factor authentication configuration for a user',
    ];

    public function fields(): array
    {
        return [
            'id' => [
                'type' => Type::nonNull(Type::int()),
                'description' => 'The unique identifier',
            ],
            'user_id' => [
                'type' => Type::nonNull(Type::int()),
                'description' => 'The user ID this 2FA belongs to',
            ],
            'guard' => [
                'type' => Type::string(),
                'description' => 'The authentication guard',
            ],
            'totp_enabled' => [
                'type' => Type::boolean(),
                'description' => 'Whether TOTP is enabled',
            ],
            'totp_secret' => [
                'type' => Type::string(),
                'description' => 'TOTP secret (masked for security)',
                'resolve' => function ($twoFactor, $args, $context) {
                    // Only return if user is requesting their own data
                    if ($context['user']->id === $twoFactor->user_id) {
                        return $twoFactor->totp_secret ? '***MASKED***' : null;
                    }
                    return null;
                },
            ],
            'email_enabled' => [
                'type' => Type::boolean(),
                'description' => 'Whether email OTP is enabled',
            ],
            'sms_enabled' => [
                'type' => Type::boolean(),
                'description' => 'Whether SMS OTP is enabled',
            ],
            'sms_phone' => [
                'type' => Type::string(),
                'description' => 'Phone number for SMS (partially masked)',
                'resolve' => function ($twoFactor) {
                    if (!$twoFactor->sms_phone) {
                        return null;
                    }
                    // Mask phone number for security
                    return substr($twoFactor->sms_phone, 0, 3) . '****' . substr($twoFactor->sms_phone, -3);
                },
            ],
            'voice_enabled' => [
                'type' => Type::boolean(),
                'description' => 'Whether voice OTP is enabled',
            ],
            'whatsapp_enabled' => [
                'type' => Type::boolean(),
                'description' => 'Whether WhatsApp OTP is enabled',
            ],
            'push_enabled' => [
                'type' => Type::boolean(),
                'description' => 'Whether push notifications are enabled',
            ],
            'webauthn_enabled' => [
                'type' => Type::boolean(),
                'description' => 'Whether WebAuthn is enabled',
            ],
            'backup_codes_enabled' => [
                'type' => Type::boolean(),
                'description' => 'Whether backup codes are enabled',
            ],
            'recovery_codes_count' => [
                'type' => Type::int(),
                'description' => 'Number of unused recovery codes',
                'resolve' => function ($twoFactor) {
                    return $twoFactor->recovery_codes ?
                        count(json_decode($twoFactor->recovery_codes, true)) : 0;
                },
            ],
            'last_used_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When 2FA was last used',
            ],
            'last_method_used' => [
                'type' => GraphQL::type('TwoFactorMethod'),
                'description' => 'The last 2FA method used',
            ],
            'recovery_codes_generated_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When recovery codes were last generated',
            ],
            'totp_verified_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When TOTP was last verified',
            ],
            'email_verified_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When email OTP was last verified',
            ],
            'sms_verified_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When SMS OTP was last verified',
            ],
            'webauthn_verified_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When WebAuthn was last verified',
            ],
            'is_active' => [
                'type' => Type::boolean(),
                'description' => 'Whether 2FA is currently active',
                'resolve' => function ($twoFactor) {
                    return $twoFactor->totp_enabled ||
                           $twoFactor->email_enabled ||
                           $twoFactor->sms_enabled ||
                           $twoFactor->webauthn_enabled ||
                           $twoFactor->voice_enabled ||
                           $twoFactor->whatsapp_enabled ||
                           $twoFactor->push_enabled;
                },
            ],
            'enabled_methods' => [
                'type' => Type::listOf(GraphQL::type('TwoFactorMethod')),
                'description' => 'List of enabled 2FA methods',
                'resolve' => function ($twoFactor) {
                    $methods = [];
                    if ($twoFactor->email_enabled) $methods[] = 'EMAIL';
                    if ($twoFactor->sms_enabled) $methods[] = 'SMS';
                    if ($twoFactor->totp_enabled) $methods[] = 'TOTP';
                    if ($twoFactor->webauthn_enabled) $methods[] = 'WEBAUTHN';
                    if ($twoFactor->voice_enabled) $methods[] = 'VOICE';
                    if ($twoFactor->whatsapp_enabled) $methods[] = 'WHATSAPP';
                    if ($twoFactor->push_enabled) $methods[] = 'PUSH';
                    return $methods;
                },
            ],
            'qr_code_url' => [
                'type' => Type::string(),
                'description' => 'QR code URL for TOTP setup',
                'resolve' => function ($twoFactor, $args, $context) {
                    // Only return if user is requesting their own data and TOTP is enabled
                    if ($context['user']->id === $twoFactor->user_id && $twoFactor->totp_enabled) {
                        return route('two-factor.qr-code', ['user' => $twoFactor->user_id]);
                    }
                    return null;
                },
            ],
            'created_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When this 2FA record was created',
            ],
            'updated_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When this 2FA record was last updated',
            ],
        ];
    }
}