<?php

return [

    // The prefix for routes
    'prefix' => 'graphql',

    // The routes to make GraphQL request. Either a string that will apply
    // to both query and mutation or an array containing the key 'query' and/or 'mutation'
    // with the according Route
    'routes' => '{graphql_schema?}',

    // The controller to use in GraphQL request. Either a string that will apply
    // to both query and mutation or an array containing the key 'query' and/or 'mutation'
    // with the according Controller and method
    'controllers' => \Rebing\GraphQL\GraphQLController::class.'@query',

    // Any middleware for the graphql route group
    'middleware' => ['api'],

    // Additional route group attributes
    'route_group_attributes' => [],

    // The name of the default schema
    'default_schema' => 'default',

    // The schemas for query and/or mutation. It expects an array of schemas to provide
    // both the 'query' fields and the 'mutation' fields.
    'schemas' => [
        'default' => [
            'query' => [
                'user' => \WebMonks\Laravel2FA\GraphQL\Queries\UserQuery::class,
                'twoFactorStatus' => \WebMonks\Laravel2FA\GraphQL\Queries\TwoFactorStatusQuery::class,
                'webAuthnCredentials' => \WebMonks\Laravel2FA\GraphQL\Queries\WebAuthnCredentialsQuery::class,
                'analytics' => \WebMonks\Laravel2FA\GraphQL\Queries\AnalyticsQuery::class,
                'tenant' => \WebMonks\Laravel2FA\GraphQL\Queries\TenantQuery::class,
                'apiKeys' => \WebMonks\Laravel2FA\GraphQL\Queries\ApiKeysQuery::class,
                'webhooks' => \WebMonks\Laravel2FA\GraphQL\Queries\WebhooksQuery::class,
                'auditLogs' => \WebMonks\Laravel2FA\GraphQL\Queries\AuditLogsQuery::class,
            ],
            'mutation' => [
                'enableTwoFactor' => \WebMonks\Laravel2FA\GraphQL\Mutations\EnableTwoFactorMutation::class,
                'disableTwoFactor' => \WebMonks\Laravel2FA\GraphQL\Mutations\DisableTwoFactorMutation::class,
                'verifyTwoFactor' => \WebMonks\Laravel2FA\GraphQL\Mutations\VerifyTwoFactorMutation::class,
                'generateRecoveryCodes' => \WebMonks\Laravel2FA\GraphQL\Mutations\GenerateRecoveryCodesMutation::class,
                'regenerateBackupCodes' => \WebMonks\Laravel2FA\GraphQL\Mutations\RegenerateBackupCodesMutation::class,
                'registerWebAuthn' => \WebMonks\Laravel2FA\GraphQL\Mutations\RegisterWebAuthnMutation::class,
                'authenticateWebAuthn' => \WebMonks\Laravel2FA\GraphQL\Mutations\AuthenticateWebAuthnMutation::class,
                'createApiKey' => \WebMonks\Laravel2FA\GraphQL\Mutations\CreateApiKeyMutation::class,
                'revokeApiKey' => \WebMonks\Laravel2FA\GraphQL\Mutations\RevokeApiKeyMutation::class,
                'rotateApiKey' => \WebMonks\Laravel2FA\GraphQL\Mutations\RotateApiKeyMutation::class,
                'createWebhook' => \WebMonks\Laravel2FA\GraphQL\Mutations\CreateWebhookMutation::class,
                'updateWebhook' => \WebMonks\Laravel2FA\GraphQL\Mutations\UpdateWebhookMutation::class,
                'deleteWebhook' => \WebMonks\Laravel2FA\GraphQL\Mutations\DeleteWebhookMutation::class,
                'createTenant' => \WebMonks\Laravel2FA\GraphQL\Mutations\CreateTenantMutation::class,
                'updateTenant' => \WebMonks\Laravel2FA\GraphQL\Mutations\UpdateTenantMutation::class,
            ],
            'subscription' => [
                'twoFactorEvents' => \WebMonks\Laravel2FA\GraphQL\Subscriptions\TwoFactorEventsSubscription::class,
                'auditEvents' => \WebMonks\Laravel2FA\GraphQL\Subscriptions\AuditEventsSubscription::class,
                'webhookEvents' => \WebMonks\Laravel2FA\GraphQL\Subscriptions\WebhookEventsSubscription::class,
                'analyticsEvents' => \WebMonks\Laravel2FA\GraphQL\Subscriptions\AnalyticsEventsSubscription::class,
            ],
            'middleware' => [
                'api',
                \WebMonks\Laravel2FA\Http\Middleware\ApiAuthentication::class,
                \WebMonks\Laravel2FA\Http\Middleware\RateLimitMiddleware::class,
            ],
            'method' => ['get', 'post'],
        ],
        'public' => [
            'query' => [
                'twoFactorMethods' => \WebMonks\Laravel2FA\GraphQL\Queries\TwoFactorMethodsQuery::class,
                'systemStatus' => \WebMonks\Laravel2FA\GraphQL\Queries\SystemStatusQuery::class,
            ],
            'mutation' => [
                'requestTwoFactorChallenge' => \WebMonks\Laravel2FA\GraphQL\Mutations\RequestTwoFactorChallengeMutation::class,
            ],
            'middleware' => [
                'api',
                \WebMonks\Laravel2FA\Http\Middleware\RateLimitMiddleware::class,
            ],
            'method' => ['get', 'post'],
        ],
    ],

    // The types available in the application. You can access to these types
    // from the facade like this: GraphQL::type('user')
    'types' => [
        // Types
        'User' => \WebMonks\Laravel2FA\GraphQL\Types\UserType::class,
        'TwoFactorAuth' => \WebMonks\Laravel2FA\GraphQL\Types\TwoFactorAuthType::class,
        'WebAuthnCredential' => \WebMonks\Laravel2FA\GraphQL\Types\WebAuthnCredentialType::class,
        'AnalyticsEvent' => \WebMonks\Laravel2FA\GraphQL\Types\AnalyticsEventType::class,
        'AnalyticsAggregate' => \WebMonks\Laravel2FA\GraphQL\Types\AnalyticsAggregateType::class,
        'Tenant' => \WebMonks\Laravel2FA\GraphQL\Types\TenantType::class,
        'ApiKey' => \WebMonks\Laravel2FA\GraphQL\Types\ApiKeyType::class,
        'Webhook' => \WebMonks\Laravel2FA\GraphQL\Types\WebhookType::class,
        'WebhookEvent' => \WebMonks\Laravel2FA\GraphQL\Types\WebhookEventType::class,
        'AuditLog' => \WebMonks\Laravel2FA\GraphQL\Types\AuditLogType::class,
        'SystemStatus' => \WebMonks\Laravel2FA\GraphQL\Types\SystemStatusType::class,

        // Input Types
        'TwoFactorInput' => \WebMonks\Laravel2FA\GraphQL\Types\Input\TwoFactorInputType::class,
        'WebAuthnRegistrationInput' => \WebMonks\Laravel2FA\GraphQL\Types\Input\WebAuthnRegistrationInputType::class,
        'WebAuthnAuthenticationInput' => \WebMonks\Laravel2FA\GraphQL\Types\Input\WebAuthnAuthenticationInputType::class,
        'ApiKeyInput' => \WebMonks\Laravel2FA\GraphQL\Types\Input\ApiKeyInputType::class,
        'WebhookInput' => \WebMonks\Laravel2FA\GraphQL\Types\Input\WebhookInputType::class,
        'TenantInput' => \WebMonks\Laravel2FA\GraphQL\Types\Input\TenantInputType::class,

        // Enums
        'TwoFactorMethod' => \WebMonks\Laravel2FA\GraphQL\Types\Enums\TwoFactorMethodEnum::class,
        'AnalyticsEventType' => \WebMonks\Laravel2FA\GraphQL\Types\Enums\AnalyticsEventTypeEnum::class,
        'ApiKeyStatus' => \WebMonks\Laravel2FA\GraphQL\Types\Enums\ApiKeyStatusEnum::class,
        'WebhookEventType' => \WebMonks\Laravel2FA\GraphQL\Types\Enums\WebhookEventTypeEnum::class,
        'TenantStatus' => \WebMonks\Laravel2FA\GraphQL\Types\Enums\TenantStatusEnum::class,

        // Scalars
        'DateTime' => \WebMonks\Laravel2FA\GraphQL\Types\Scalars\DateTimeType::class,
        'JSON' => \WebMonks\Laravel2FA\GraphQL\Types\Scalars\JsonType::class,
        'UUID' => \WebMonks\Laravel2FA\GraphQL\Types\Scalars\UuidType::class,
    ],

    // Laravel HTTP error response format
    'error_formatter' => [Rebing\GraphQL\Error\ErrorFormatterInterface::class, 'formatError'],

    // You can set the key, which will be used to retrieve the dynamic variables
    'params_key'    => 'variables',

    // Security
    'security' => [
        'query_max_complexity'  => 1000,
        'query_max_depth'       => 15,
        'disable_introspection' => false,
    ],

    // Pagination
    'paginate_max_count'        => 100,

    // GraphQL subscription options
    'subscriptions' => [
        'pusher' => [
            'app_id' => env('PUSHER_APP_ID'),
            'key' => env('PUSHER_APP_KEY'),
            'secret' => env('PUSHER_APP_SECRET'),
            'options' => [
                'cluster' => env('PUSHER_APP_CLUSTER'),
                'encrypted' => true,
                'host' => env('PUSHER_HOST', 'api.pusherapp.com'),
                'port' => env('PUSHER_PORT', 443),
                'scheme' => env('PUSHER_SCHEME', 'https'),
            ],
        ],
    ],

    // Route cache
    'route_cache_prefix' => 'graphql',

    // Execution rules
    'execution_rules' => [
        \Rebing\GraphQL\Rules\QueryComplexity::class,
        \Rebing\GraphQL\Rules\DisableIntrospection::class,
        \Rebing\GraphQL\Rules\QueryDepth::class,
        \WebMonks\Laravel2FA\GraphQL\Rules\RateLimitRule::class,
        \WebMonks\Laravel2FA\GraphQL\Rules\ApiKeyValidationRule::class,
        \WebMonks\Laravel2FA\GraphQL\Rules\TenantIsolationRule::class,
    ],

    // Headers that should be used for CORS
    'headers' => [
        'Access-Control-Allow-Credentials' => true,
        'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
        'Access-Control-Allow-Headers' => 'Content-Type, Authorization, X-Requested-With, X-API-Key, X-Tenant-ID',
    ],

    // JSON encoding options
    'json_encoding_options' => 0,

];