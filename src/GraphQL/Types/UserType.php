<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Types;

use GraphQL\Type\Definition\Type;
use Rebing\GraphQL\Support\Type as GraphQLType;
use Rebing\GraphQL\Support\Facades\GraphQL;

class UserType extends GraphQLType
{
    protected $attributes = [
        'name' => 'User',
        'description' => 'A user in the system with 2FA capabilities',
    ];

    public function fields(): array
    {
        return [
            'id' => [
                'type' => Type::nonNull(Type::int()),
                'description' => 'The unique identifier of the user',
            ],
            'uuid' => [
                'type' => Type::string(),
                'description' => 'The UUID of the user',
            ],
            'name' => [
                'type' => Type::string(),
                'description' => 'The name of the user',
            ],
            'email' => [
                'type' => Type::string(),
                'description' => 'The email address of the user',
            ],
            'email_verified_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When the email was verified',
            ],
            'two_factor_enabled' => [
                'type' => Type::nonNull(Type::boolean()),
                'description' => 'Whether 2FA is enabled for this user',
                'resolve' => function ($user) {
                    return $user->twoFactorAuth()->exists();
                },
            ],
            'two_factor_methods' => [
                'type' => Type::listOf(GraphQL::type('TwoFactorMethod')),
                'description' => 'List of enabled 2FA methods',
                'resolve' => function ($user) {
                    $twoFactor = $user->twoFactorAuth;
                    if (!$twoFactor) {
                        return [];
                    }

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
            'two_factor_auth' => [
                'type' => GraphQL::type('TwoFactorAuth'),
                'description' => 'The 2FA configuration for this user',
                'resolve' => function ($user) {
                    return $user->twoFactorAuth;
                },
            ],
            'webauthn_credentials' => [
                'type' => Type::listOf(GraphQL::type('WebAuthnCredential')),
                'description' => 'List of WebAuthn credentials for this user',
                'resolve' => function ($user) {
                    return $user->webAuthnCredentials;
                },
            ],
            'tenant_id' => [
                'type' => GraphQL::type('UUID'),
                'description' => 'The tenant ID this user belongs to',
            ],
            'tenant' => [
                'type' => GraphQL::type('Tenant'),
                'description' => 'The tenant this user belongs to',
                'resolve' => function ($user) {
                    return $user->tenant;
                },
            ],
            'api_keys' => [
                'type' => Type::listOf(GraphQL::type('ApiKey')),
                'description' => 'API keys associated with this user',
                'resolve' => function ($user) {
                    return $user->apiKeys()->where('status', 'active')->get();
                },
            ],
            'last_two_factor_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When the user last used 2FA',
                'resolve' => function ($user) {
                    return $user->twoFactorAuth?->last_used_at;
                },
            ],
            'recovery_codes_count' => [
                'type' => Type::int(),
                'description' => 'Number of unused recovery codes',
                'resolve' => function ($user) {
                    return $user->twoFactorAuth?->recovery_codes ?
                        count(json_decode($user->twoFactorAuth->recovery_codes, true)) : 0;
                },
            ],
            'created_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When the user was created',
            ],
            'updated_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When the user was last updated',
            ],
        ];
    }

    protected function resolveField($root, $args, $context, $info)
    {
        return parent::resolveField($root, $args, $context, $info);
    }
}