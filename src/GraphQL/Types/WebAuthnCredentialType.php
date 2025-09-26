<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Types;

use GraphQL\Type\Definition\Type;
use Rebing\GraphQL\Support\Type as GraphQLType;
use Rebing\GraphQL\Support\Facades\GraphQL;

class WebAuthnCredentialType extends GraphQLType
{
    protected $attributes = [
        'name' => 'WebAuthnCredential',
        'description' => 'A WebAuthn/FIDO2 credential for a user',
    ];

    public function fields(): array
    {
        return [
            'id' => [
                'type' => Type::nonNull(Type::int()),
                'description' => 'The unique identifier of the credential',
            ],
            'user_id' => [
                'type' => Type::nonNull(Type::int()),
                'description' => 'The user ID this credential belongs to',
            ],
            'credential_id' => [
                'type' => Type::nonNull(Type::string()),
                'description' => 'The WebAuthn credential ID',
            ],
            'name' => [
                'type' => Type::string(),
                'description' => 'User-friendly name for the credential',
            ],
            'public_key' => [
                'type' => Type::string(),
                'description' => 'The public key (base64 encoded)',
                'resolve' => function ($credential, $args, $context) {
                    // Only return if user is requesting their own credentials
                    if ($context['user']->id === $credential->user_id) {
                        return base64_encode($credential->public_key);
                    }
                    return null;
                },
            ],
            'attestation_type' => [
                'type' => Type::string(),
                'description' => 'The attestation type used',
            ],
            'aaguid' => [
                'type' => Type::string(),
                'description' => 'Authenticator Attestation GUID',
            ],
            'counter' => [
                'type' => Type::int(),
                'description' => 'Usage counter for replay protection',
            ],
            'transports' => [
                'type' => Type::listOf(Type::string()),
                'description' => 'Available transport methods',
                'resolve' => function ($credential) {
                    return $credential->transports ? json_decode($credential->transports, true) : [];
                },
            ],
            'device_type' => [
                'type' => Type::string(),
                'description' => 'Type of authenticator device',
            ],
            'is_cross_platform' => [
                'type' => Type::boolean(),
                'description' => 'Whether this is a cross-platform authenticator',
            ],
            'is_backup_eligible' => [
                'type' => Type::boolean(),
                'description' => 'Whether the credential can be backed up',
            ],
            'is_backed_up' => [
                'type' => Type::boolean(),
                'description' => 'Whether the credential is currently backed up',
            ],
            'last_used_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When this credential was last used',
            ],
            'last_used_ip' => [
                'type' => Type::string(),
                'description' => 'IP address where credential was last used',
                'resolve' => function ($credential, $args, $context) {
                    // Only return if user is requesting their own credentials
                    if ($context['user']->id === $credential->user_id) {
                        return $credential->last_used_ip;
                    }
                    return null;
                },
            ],
            'user_agent' => [
                'type' => Type::string(),
                'description' => 'User agent used during last authentication',
                'resolve' => function ($credential, $args, $context) {
                    // Only return if user is requesting their own credentials
                    if ($context['user']->id === $credential->user_id) {
                        return $credential->user_agent;
                    }
                    return null;
                },
            ],
            'usage_count' => [
                'type' => Type::int(),
                'description' => 'Total number of times this credential has been used',
            ],
            'is_active' => [
                'type' => Type::boolean(),
                'description' => 'Whether this credential is currently active',
            ],
            'created_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When this credential was created',
            ],
            'updated_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When this credential was last updated',
            ],
        ];
    }
}