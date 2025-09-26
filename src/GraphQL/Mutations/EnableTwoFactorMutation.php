<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Mutations;

use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;
use Rebing\GraphQL\Support\Facades\GraphQL;
use Rebing\GraphQL\Support\Mutation;
use WebMonks\Laravel2FA\Events\TwoFactorEnabled;
use WebMonks\Laravel2FA\Services\TwoFactorService;

class EnableTwoFactorMutation extends Mutation
{
    protected $attributes = [
        'name' => 'enableTwoFactor',
        'description' => 'Enable two-factor authentication for a user'
    ];

    public function type(): Type
    {
        return GraphQL::type('TwoFactorAuth');
    }

    public function args(): array
    {
        return [
            'method' => [
                'name' => 'method',
                'type' => Type::nonNull(GraphQL::type('TwoFactorMethod')),
                'description' => 'The 2FA method to enable',
            ],
            'phone' => [
                'name' => 'phone',
                'type' => Type::string(),
                'description' => 'Phone number for SMS/Voice/WhatsApp methods',
            ],
            'device_name' => [
                'name' => 'device_name',
                'type' => Type::string(),
                'description' => 'Device name for TOTP/WebAuthn methods',
            ],
            'confirmation_code' => [
                'name' => 'confirmation_code',
                'type' => Type::string(),
                'description' => 'Confirmation code for verification',
            ],
        ];
    }

    public function rules(array $args = []): array
    {
        $rules = [
            'method' => 'required|string|in:email,sms,totp,webauthn,voice,whatsapp,push',
        ];

        // Add phone validation for methods that require it
        if (in_array($args['method'] ?? '', ['sms', 'voice', 'whatsapp'])) {
            $rules['phone'] = 'required|string|min:10|max:15';
        }

        // Add device name validation for TOTP
        if (($args['method'] ?? '') === 'totp') {
            $rules['device_name'] = 'required|string|max:255';
        }

        return $rules;
    }

    public function resolve($root, array $args, $context, ResolveInfo $resolveInfo, \Closure $getSelectFields)
    {
        $user = $context['user'] ?? null;

        if (!$user) {
            throw new \Exception('Authentication required');
        }

        $twoFactorService = app(TwoFactorService::class);

        try {
            $method = $args['method'];
            $options = [];

            // Prepare options based on method
            switch ($method) {
                case 'sms':
                case 'voice':
                case 'whatsapp':
                    $options['phone'] = $args['phone'];
                    break;
                case 'totp':
                    $options['device_name'] = $args['device_name'] ?? 'Mobile App';
                    break;
            }

            // Enable the 2FA method
            $result = $twoFactorService->enableTwoFactor($user, $method, $options);

            // If confirmation code is provided, verify it immediately
            if (isset($args['confirmation_code'])) {
                $verified = $twoFactorService->verifyCode(
                    $user,
                    $args['confirmation_code'],
                    $method
                );

                if (!$verified) {
                    throw new \Exception('Invalid confirmation code');
                }
            }

            // Dispatch event
            event(new TwoFactorEnabled($user, $method, [
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'tenant_id' => $user->tenant_id,
            ]));

            return $user->fresh()->twoFactorAuth;

        } catch (\Exception $e) {
            throw new \Exception('Failed to enable two-factor authentication: ' . $e->getMessage());
        }
    }
}