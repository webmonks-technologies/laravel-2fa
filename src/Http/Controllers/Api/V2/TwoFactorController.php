<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Controllers\Api\V2;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use WebMonks\Laravel2FA\Services\TwoFactorService;
use WebMonks\Laravel2FA\Http\Resources\V2\TwoFactorResource;
use WebMonks\Laravel2FA\Http\Resources\V2\TwoFactorCollection;
use WebMonks\Laravel2FA\Http\Requests\V2\EnableTwoFactorRequest;
use WebMonks\Laravel2FA\Http\Requests\V2\VerifyTwoFactorRequest;
use WebMonks\Laravel2FA\Http\Requests\V2\DisableTwoFactorRequest;
use WebMonks\Laravel2FA\Events\TwoFactorEnabled;
use WebMonks\Laravel2FA\Events\TwoFactorDisabled;
use WebMonks\Laravel2FA\Events\TwoFactorVerified;
use League\Fractal\Manager;
use League\Fractal\Resource\Item;
use League\Fractal\Resource\Collection;
use League\Fractal\Pagination\IlluminatePaginatorAdapter;

class TwoFactorController extends Controller
{
    public function __construct(
        protected TwoFactorService $twoFactorService,
        protected Manager $fractal
    ) {
        $this->middleware('auth:api');
        $this->middleware('rate_limit:2fa');
    }

    /**
     * Get two-factor authentication status
     *
     * @group Two-Factor Authentication
     * @authenticated
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->attributes->get('user');
        $twoFactor = $user->twoFactorAuth;

        if (!$twoFactor) {
            return response()->json([
                'data' => null,
                'meta' => [
                    'enabled' => false,
                    'available_methods' => $this->getAvailableMethods(),
                ],
                'links' => $this->buildLinks($request, 'index'),
            ]);
        }

        $resource = new Item($twoFactor, new TwoFactorResource());
        $data = $this->fractal->createData($resource)->toArray();

        return response()->json([
            'data' => $data['data'],
            'meta' => [
                'enabled' => true,
                'enabled_methods' => $this->getEnabledMethods($twoFactor),
                'last_used_at' => $twoFactor->last_used_at?->toISOString(),
            ],
            'links' => $this->buildLinks($request, 'show', ['id' => $twoFactor->id]),
        ]);
    }

    /**
     * Enable two-factor authentication
     *
     * @group Two-Factor Authentication
     * @authenticated
     */
    public function store(EnableTwoFactorRequest $request): JsonResponse
    {
        $user = $request->attributes->get('user');
        $validated = $request->validated();

        try {
            $result = $this->twoFactorService->enableTwoFactor(
                $user,
                $validated['method'],
                $validated
            );

            event(new TwoFactorEnabled($user, $validated['method'], [
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'tenant_id' => $user->tenant_id,
            ]));

            $twoFactor = $user->fresh()->twoFactorAuth;
            $resource = new Item($twoFactor, new TwoFactorResource());
            $data = $this->fractal->createData($resource)->toArray();

            return response()->json([
                'data' => $data['data'],
                'meta' => [
                    'method_enabled' => $validated['method'],
                    'requires_verification' => $result['requires_verification'] ?? false,
                    'setup_data' => $result['setup_data'] ?? null,
                ],
                'links' => $this->buildLinks($request, 'show', ['id' => $twoFactor->id]),
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to enable two-factor authentication',
                'details' => $e->getMessage(),
                'links' => $this->buildLinks($request, 'index'),
            ], 400);
        }
    }

    /**
     * Verify two-factor authentication code
     *
     * @group Two-Factor Authentication
     * @authenticated
     */
    public function verify(VerifyTwoFactorRequest $request): JsonResponse
    {
        $user = $request->attributes->get('user');
        $validated = $request->validated();

        try {
            $verified = $this->twoFactorService->verifyCode(
                $user,
                $validated['code'],
                $validated['method'] ?? null
            );

            if ($verified) {
                event(new TwoFactorVerified($user, $validated['method'] ?? 'auto', [
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'tenant_id' => $user->tenant_id,
                ]));

                return response()->json([
                    'data' => [
                        'verified' => true,
                        'verified_at' => now()->toISOString(),
                        'method' => $validated['method'] ?? 'auto',
                    ],
                    'meta' => [
                        'message' => 'Two-factor authentication verified successfully',
                    ],
                    'links' => $this->buildLinks($request, 'index'),
                ]);
            }

            return response()->json([
                'error' => 'Unprocessable Entity',
                'message' => 'Invalid verification code',
                'details' => 'The provided code is invalid or has expired',
                'links' => $this->buildLinks($request, 'verify'),
            ], 422);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to verify two-factor authentication',
                'details' => $e->getMessage(),
                'links' => $this->buildLinks($request, 'verify'),
            ], 400);
        }
    }

    /**
     * Disable two-factor authentication
     *
     * @group Two-Factor Authentication
     * @authenticated
     */
    public function destroy(DisableTwoFactorRequest $request): JsonResponse
    {
        $user = $request->attributes->get('user');
        $validated = $request->validated();

        if (!$user->twoFactorAuth) {
            return response()->json([
                'error' => 'Not Found',
                'message' => 'Two-factor authentication is not enabled',
                'links' => $this->buildLinks($request, 'index'),
            ], 404);
        }

        try {
            // Verify current password or 2FA code before disabling
            if (isset($validated['password'])) {
                if (!password_verify($validated['password'], $user->password)) {
                    return response()->json([
                        'error' => 'Unauthorized',
                        'message' => 'Invalid password',
                        'links' => $this->buildLinks($request, 'destroy'),
                    ], 401);
                }
            } elseif (isset($validated['verification_code'])) {
                $verified = $this->twoFactorService->verifyCode(
                    $user,
                    $validated['verification_code'],
                    $validated['method'] ?? null
                );

                if (!$verified) {
                    return response()->json([
                        'error' => 'Unauthorized',
                        'message' => 'Invalid verification code',
                        'links' => $this->buildLinks($request, 'destroy'),
                    ], 401);
                }
            }

            $this->twoFactorService->disableTwoFactor($user, $validated['method'] ?? null);

            event(new TwoFactorDisabled($user, $validated['method'] ?? 'all', [
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'tenant_id' => $user->tenant_id,
            ]));

            return response()->json([
                'data' => [
                    'disabled' => true,
                    'disabled_at' => now()->toISOString(),
                    'method' => $validated['method'] ?? 'all',
                ],
                'meta' => [
                    'message' => 'Two-factor authentication disabled successfully',
                ],
                'links' => $this->buildLinks($request, 'index'),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to disable two-factor authentication',
                'details' => $e->getMessage(),
                'links' => $this->buildLinks($request, 'destroy'),
            ], 400);
        }
    }

    /**
     * Generate recovery codes
     *
     * @group Two-Factor Authentication
     * @authenticated
     */
    public function recoveryCodes(Request $request): JsonResponse
    {
        $user = $request->attributes->get('user');

        if (!$user->twoFactorAuth) {
            return response()->json([
                'error' => 'Precondition Failed',
                'message' => 'Two-factor authentication must be enabled to generate recovery codes',
                'links' => $this->buildLinks($request, 'index'),
            ], 412);
        }

        try {
            $codes = $this->twoFactorService->generateRecoveryCodes($user);

            return response()->json([
                'data' => [
                    'recovery_codes' => $codes,
                    'generated_at' => now()->toISOString(),
                    'count' => count($codes),
                ],
                'meta' => [
                    'message' => 'Recovery codes generated successfully',
                    'warning' => 'Store these codes securely. They will not be shown again.',
                ],
                'links' => $this->buildLinks($request, 'recovery-codes'),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to generate recovery codes',
                'details' => $e->getMessage(),
                'links' => $this->buildLinks($request, 'recovery-codes'),
            ], 400);
        }
    }

    protected function getAvailableMethods(): array
    {
        return [
            'email' => [
                'name' => 'Email OTP',
                'description' => 'One-time password sent via email',
                'setup_required' => false,
            ],
            'sms' => [
                'name' => 'SMS OTP',
                'description' => 'One-time password sent via SMS',
                'setup_required' => true,
            ],
            'totp' => [
                'name' => 'TOTP',
                'description' => 'Time-based one-time password (Google Authenticator, etc.)',
                'setup_required' => true,
            ],
            'webauthn' => [
                'name' => 'WebAuthn',
                'description' => 'Hardware security keys and biometric authentication',
                'setup_required' => true,
            ],
            'voice' => [
                'name' => 'Voice Call',
                'description' => 'One-time password delivered via voice call',
                'setup_required' => true,
            ],
            'whatsapp' => [
                'name' => 'WhatsApp',
                'description' => 'One-time password sent via WhatsApp',
                'setup_required' => true,
            ],
            'push' => [
                'name' => 'Push Notification',
                'description' => 'Push notification to mobile app',
                'setup_required' => true,
            ],
        ];
    }

    protected function getEnabledMethods($twoFactor): array
    {
        $methods = [];

        if ($twoFactor->email_enabled) $methods[] = 'email';
        if ($twoFactor->sms_enabled) $methods[] = 'sms';
        if ($twoFactor->totp_enabled) $methods[] = 'totp';
        if ($twoFactor->webauthn_enabled) $methods[] = 'webauthn';
        if ($twoFactor->voice_enabled) $methods[] = 'voice';
        if ($twoFactor->whatsapp_enabled) $methods[] = 'whatsapp';
        if ($twoFactor->push_enabled) $methods[] = 'push';

        return $methods;
    }

    protected function buildLinks(Request $request, string $action, array $params = []): array
    {
        $baseUrl = $request->getSchemeAndHttpHost() . '/api/v2/two-factor';

        $links = [
            'self' => $baseUrl,
            'index' => $baseUrl,
            'enable' => $baseUrl,
            'verify' => $baseUrl . '/verify',
            'disable' => $baseUrl,
            'recovery-codes' => $baseUrl . '/recovery-codes',
        ];

        // Add current action's link
        if (isset($links[$action])) {
            $links['self'] = $links[$action];
            if (!empty($params)) {
                $links['self'] .= '?' . http_build_query($params);
            }
        }

        return $links;
    }
}