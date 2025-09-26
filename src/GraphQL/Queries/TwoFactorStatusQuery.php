<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Queries;

use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;
use Rebing\GraphQL\Support\Facades\GraphQL;
use Rebing\GraphQL\Support\Query;

class TwoFactorStatusQuery extends Query
{
    protected $attributes = [
        'name' => 'twoFactorStatus',
        'description' => 'Get two-factor authentication status for the current user'
    ];

    public function type(): Type
    {
        return GraphQL::type('TwoFactorAuth');
    }

    public function args(): array
    {
        return [
            'user_id' => [
                'name' => 'user_id',
                'type' => Type::int(),
                'description' => 'User ID (admin only)',
            ],
        ];
    }

    public function resolve($root, array $args, $context, ResolveInfo $resolveInfo, \Closure $getSelectFields)
    {
        $user = $context['user'] ?? null;

        if (!$user) {
            throw new \Exception('Authentication required');
        }

        // If user_id is specified, check if user has admin privileges
        if (isset($args['user_id'])) {
            if (!$user->hasRole('admin')) {
                throw new \Exception('Access denied: Admin privileges required to view other users\' 2FA status');
            }

            $targetUserId = $args['user_id'];
            // Ensure target user is in the same tenant
            $targetUser = \App\Models\User::where('tenant_id', $user->tenant_id)
                ->findOrFail($targetUserId);

            return $targetUser->twoFactorAuth;
        }

        // Return current user's 2FA status
        return $user->twoFactorAuth;
    }
}