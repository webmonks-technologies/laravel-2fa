<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Types;

use GraphQL\Type\Definition\Type;
use Rebing\GraphQL\Support\Type as GraphQLType;
use Rebing\GraphQL\Support\Facades\GraphQL;

class TenantType extends GraphQLType
{
    protected $attributes = [
        'name' => 'Tenant',
        'description' => 'A tenant in the multi-tenant system',
    ];

    public function fields(): array
    {
        return [
            'id' => [
                'type' => Type::nonNull(GraphQL::type('UUID')),
                'description' => 'The unique tenant identifier',
            ],
            'name' => [
                'type' => Type::nonNull(Type::string()),
                'description' => 'The tenant name',
            ],
            'slug' => [
                'type' => Type::string(),
                'description' => 'The tenant URL slug',
            ],
            'domain' => [
                'type' => Type::string(),
                'description' => 'Custom domain for this tenant',
            ],
            'status' => [
                'type' => GraphQL::type('TenantStatus'),
                'description' => 'Current status of the tenant',
            ],
            'plan' => [
                'type' => Type::string(),
                'description' => 'Subscription plan',
            ],
            'settings' => [
                'type' => GraphQL::type('JSON'),
                'description' => 'Tenant-specific settings',
                'resolve' => function ($tenant) {
                    return $tenant->settings ? json_decode($tenant->settings, true) : [];
                },
            ],
            'features' => [
                'type' => Type::listOf(Type::string()),
                'description' => 'Enabled features for this tenant',
                'resolve' => function ($tenant) {
                    return $tenant->features ? json_decode($tenant->features, true) : [];
                },
            ],
            'limits' => [
                'type' => GraphQL::type('JSON'),
                'description' => 'Resource limits for this tenant',
                'resolve' => function ($tenant) {
                    return $tenant->limits ? json_decode($tenant->limits, true) : [];
                },
            ],
            'users_count' => [
                'type' => Type::int(),
                'description' => 'Number of users in this tenant',
                'resolve' => function ($tenant) {
                    return $tenant->users()->count();
                },
            ],
            'active_users_count' => [
                'type' => Type::int(),
                'description' => 'Number of active users in this tenant',
                'resolve' => function ($tenant) {
                    return $tenant->users()->whereNotNull('email_verified_at')->count();
                },
            ],
            'two_factor_enabled_users_count' => [
                'type' => Type::int(),
                'description' => 'Number of users with 2FA enabled',
                'resolve' => function ($tenant) {
                    return $tenant->users()
                        ->whereHas('twoFactorAuth')
                        ->count();
                },
            ],
            'api_keys_count' => [
                'type' => Type::int(),
                'description' => 'Number of active API keys',
                'resolve' => function ($tenant) {
                    return $tenant->apiKeys()->where('status', 'active')->count();
                },
            ],
            'webhooks_count' => [
                'type' => Type::int(),
                'description' => 'Number of configured webhooks',
                'resolve' => function ($tenant) {
                    return $tenant->webhooks()->where('is_active', true)->count();
                },
            ],
            'monthly_usage' => [
                'type' => GraphQL::type('JSON'),
                'description' => 'Monthly usage statistics',
                'resolve' => function ($tenant) {
                    // Get current month usage from usage tracking
                    $startOfMonth = now()->startOfMonth();
                    return $tenant->usageTracking()
                        ->where('created_at', '>=', $startOfMonth)
                        ->selectRaw('
                            SUM(api_requests) as api_requests,
                            SUM(sms_sent) as sms_sent,
                            SUM(emails_sent) as emails_sent,
                            SUM(webauthn_verifications) as webauthn_verifications,
                            SUM(storage_used) as storage_used
                        ')
                        ->first()
                        ->toArray();
                },
            ],
            'billing_email' => [
                'type' => Type::string(),
                'description' => 'Billing contact email',
            ],
            'created_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When the tenant was created',
            ],
            'updated_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When the tenant was last updated',
            ],
            'subscription_starts_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When the current subscription started',
            ],
            'subscription_ends_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When the current subscription ends',
            ],
            'trial_ends_at' => [
                'type' => GraphQL::type('DateTime'),
                'description' => 'When the trial period ends',
            ],
            'is_trial' => [
                'type' => Type::boolean(),
                'description' => 'Whether the tenant is in trial period',
                'resolve' => function ($tenant) {
                    return $tenant->trial_ends_at && $tenant->trial_ends_at->isFuture();
                },
            ],
            'is_active' => [
                'type' => Type::boolean(),
                'description' => 'Whether the tenant is active',
                'resolve' => function ($tenant) {
                    return $tenant->status === 'active';
                },
            ],
        ];
    }
}