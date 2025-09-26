<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Subscriptions;

use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;
use Rebing\GraphQL\Support\Facades\GraphQL;
use Rebing\GraphQL\Support\Subscription;
use Pusher\Pusher;

class TwoFactorEventsSubscription extends Subscription
{
    protected $attributes = [
        'name' => 'twoFactorEvents',
        'description' => 'Subscribe to real-time two-factor authentication events'
    ];

    public function type(): Type
    {
        return GraphQL::type('JSON');
    }

    public function args(): array
    {
        return [
            'user_id' => [
                'name' => 'user_id',
                'type' => Type::int(),
                'description' => 'User ID to filter events (optional, defaults to authenticated user)',
            ],
            'events' => [
                'name' => 'events',
                'type' => Type::listOf(Type::string()),
                'description' => 'Event types to subscribe to',
                'defaultValue' => ['enabled', 'disabled', 'verified', 'failed'],
            ],
        ];
    }

    public function authorize($root, array $args, $context, ResolveInfo $resolveInfo): bool
    {
        $user = $context['user'] ?? null;

        if (!$user) {
            return false;
        }

        // Users can only subscribe to their own events unless they have admin privileges
        if (isset($args['user_id'])) {
            if ($user->id !== $args['user_id'] && !$user->hasRole('admin')) {
                return false;
            }
        }

        return true;
    }

    public function resolve($root, array $args, $context, ResolveInfo $resolveInfo)
    {
        $user = $context['user'] ?? null;
        $userId = $args['user_id'] ?? $user->id;
        $events = $args['events'] ?? ['enabled', 'disabled', 'verified', 'failed'];

        // Create a unique channel for this user's 2FA events
        $channelName = "private-user.{$userId}.two-factor";

        // Filter events based on subscription preferences
        $eventFilters = [];
        foreach ($events as $event) {
            switch ($event) {
                case 'enabled':
                    $eventFilters[] = 'WebMonks\\Laravel2FA\\Events\\TwoFactorEnabled';
                    break;
                case 'disabled':
                    $eventFilters[] = 'WebMonks\\Laravel2FA\\Events\\TwoFactorDisabled';
                    break;
                case 'verified':
                    $eventFilters[] = 'WebMonks\\Laravel2FA\\Events\\TwoFactorVerified';
                    break;
                case 'failed':
                    $eventFilters[] = 'WebMonks\\Laravel2FA\\Events\\TwoFactorFailed';
                    break;
                case 'recovery_used':
                    $eventFilters[] = 'WebMonks\\Laravel2FA\\Events\\RecoveryCodeUsed';
                    break;
                case 'webauthn_registered':
                    $eventFilters[] = 'WebMonks\\Laravel2FA\\Events\\WebAuthnCredentialRegistered';
                    break;
            }
        }

        return [
            'channel' => $channelName,
            'events' => $eventFilters,
            'user_id' => $userId,
            'tenant_id' => $user->tenant_id,
            'subscribed_at' => now()->toISOString(),
        ];
    }

    public function filter($payload, array $args, $context): bool
    {
        $user = $context['user'] ?? null;

        if (!$user) {
            return false;
        }

        // Ensure the event is for the correct tenant
        if (isset($payload['tenant_id']) && $payload['tenant_id'] !== $user->tenant_id) {
            return false;
        }

        // Ensure the event is for the correct user (if specified)
        if (isset($args['user_id'])) {
            return isset($payload['user_id']) && $payload['user_id'] === $args['user_id'];
        }

        // Default to current user's events
        return isset($payload['user_id']) && $payload['user_id'] === $user->id;
    }
}