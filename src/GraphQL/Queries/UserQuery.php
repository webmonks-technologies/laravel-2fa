<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Queries;

use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;
use Rebing\GraphQL\Support\Facades\GraphQL;
use Rebing\GraphQL\Support\Query;
use WebMonks\Laravel2FA\Models\User;

class UserQuery extends Query
{
    protected $attributes = [
        'name' => 'user',
        'description' => 'Query for user information with 2FA status'
    ];

    public function type(): Type
    {
        return GraphQL::type('User');
    }

    public function args(): array
    {
        return [
            'id' => [
                'name' => 'id',
                'type' => Type::int(),
                'description' => 'The ID of the user',
            ],
            'email' => [
                'name' => 'email',
                'type' => Type::string(),
                'description' => 'The email of the user',
            ],
            'uuid' => [
                'name' => 'uuid',
                'type' => GraphQL::type('UUID'),
                'description' => 'The UUID of the user',
            ],
        ];
    }

    public function resolve($root, array $args, $context, ResolveInfo $resolveInfo, \Closure $getSelectFields)
    {
        $user = $context['user'] ?? null;

        if (!$user) {
            throw new \Exception('Authentication required');
        }

        // Users can only query their own information unless they have admin privileges
        if (isset($args['id'])) {
            if ($user->id !== $args['id'] && !$user->hasRole('admin')) {
                throw new \Exception('Access denied: You can only access your own user information');
            }
            return User::with(['twoFactorAuth', 'webAuthnCredentials', 'tenant', 'apiKeys'])
                ->where('tenant_id', $user->tenant_id)
                ->findOrFail($args['id']);
        }

        if (isset($args['email'])) {
            if ($user->email !== $args['email'] && !$user->hasRole('admin')) {
                throw new \Exception('Access denied: You can only access your own user information');
            }
            return User::with(['twoFactorAuth', 'webAuthnCredentials', 'tenant', 'apiKeys'])
                ->where('tenant_id', $user->tenant_id)
                ->where('email', $args['email'])
                ->first();
        }

        if (isset($args['uuid'])) {
            $targetUser = User::where('uuid', $args['uuid'])->first();
            if (!$targetUser || ($targetUser->id !== $user->id && !$user->hasRole('admin'))) {
                throw new \Exception('Access denied: You can only access your own user information');
            }
            return User::with(['twoFactorAuth', 'webAuthnCredentials', 'tenant', 'apiKeys'])
                ->where('tenant_id', $user->tenant_id)
                ->where('uuid', $args['uuid'])
                ->first();
        }

        // Return current authenticated user if no args provided
        return User::with(['twoFactorAuth', 'webAuthnCredentials', 'tenant', 'apiKeys'])
            ->findOrFail($user->id);
    }
}