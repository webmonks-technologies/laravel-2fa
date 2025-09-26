<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Mutations;

use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;
use Rebing\GraphQL\Support\Facades\GraphQL;
use Rebing\GraphQL\Support\Mutation;
use WebMonks\Laravel2FA\Events\TwoFactorVerified;
use WebMonks\Laravel2FA\Events\TwoFactorFailed;
use WebMonks\Laravel2FA\Services\TwoFactorService;

class VerifyTwoFactorMutation extends Mutation
{
    protected $attributes = [
        'name' => 'verifyTwoFactor',
        'description' => 'Verify a two-factor authentication code'
    ];

    public function type(): Type
    {
        return Type::nonNull(Type::listOf(Type::nonNull(GraphQL::type('JSON'))));
    }

    public function args(): array
    {
        return [
            'code' => [
                'name' => 'code',
                'type' => Type::nonNull(Type::string()),
                'description' => 'The verification code',
            ],
            'method' => [
                'name' => 'method',
                'type' => GraphQL::type('TwoFactorMethod'),
                'description' => 'The 2FA method being verified',
            ],
            'recovery_code' => [
                'name' => 'recovery_code',
                'type' => Type::boolean(),
                'description' => 'Whether this is a recovery code',
                'defaultValue' => false,
            ],
        ];
    }

    public function rules(array $args = []): array
    {
        return [
            'code' => 'required|string',
            'method' => 'sometimes|string|in:email,sms,totp,webauthn,voice,whatsapp,push',
            'recovery_code' => 'boolean',
        ];
    }

    public function resolve($root, array $args, $context, ResolveInfo $resolveInfo, \Closure $getSelectFields)
    {
        $user = $context['user'] ?? null;

        if (!$user) {
            throw new \Exception('Authentication required');
        }

        $twoFactorService = app(TwoFactorService::class);

        try {
            $code = $args['code'];
            $method = $args['method'] ?? null;
            $isRecoveryCode = $args['recovery_code'] ?? false;

            if ($isRecoveryCode) {
                // Verify recovery code
                $result = $twoFactorService->verifyRecoveryCode($user, $code);
            } else {
                // Verify regular 2FA code
                $result = $twoFactorService->verifyCode($user, $code, $method);
            }

            if ($result) {
                // Dispatch success event
                event(new TwoFactorVerified($user, $method ?? 'recovery_code', [
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                    'tenant_id' => $user->tenant_id,
                    'is_recovery_code' => $isRecoveryCode,
                ]));

                return [
                    'success' => true,
                    'message' => 'Two-factor authentication verified successfully',
                    'verified_at' => now()->toISOString(),
                    'method' => $method ?? 'recovery_code',
                ];
            } else {
                // Dispatch failure event
                event(new TwoFactorFailed($user, $method ?? 'recovery_code', [
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                    'tenant_id' => $user->tenant_id,
                    'is_recovery_code' => $isRecoveryCode,
                    'failed_code' => substr($code, 0, 2) . '***', // Partially mask for security
                ]));

                return [
                    'success' => false,
                    'message' => 'Invalid verification code',
                    'failed_at' => now()->toISOString(),
                    'method' => $method ?? 'recovery_code',
                ];
            }

        } catch (\Exception $e) {
            // Dispatch failure event
            event(new TwoFactorFailed($user, $method ?? 'unknown', [
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'tenant_id' => $user->tenant_id,
                'error' => $e->getMessage(),
            ]));

            throw new \Exception('Failed to verify two-factor authentication: ' . $e->getMessage());
        }
    }
}