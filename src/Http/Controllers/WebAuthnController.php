<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\RateLimiter;
use Webauthn\PublicKeyCredential;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAssertionResponse;
use WebMonks\Laravel2FA\Managers\WebAuthnManager;
use WebMonks\Laravel2FA\Models\WebAuthnCredential;
use WebMonks\Laravel2FA\Exceptions\WebAuthnException;
use WebMonks\Laravel2FA\Exceptions\WebAuthnRegistrationException;
use WebMonks\Laravel2FA\Exceptions\WebAuthnAuthenticationException;

/**
 * WebAuthn Controller
 *
 * Handles WebAuthn registration and authentication requests.
 */
class WebAuthnController extends Controller
{
    /**
     * @var WebAuthnManager
     */
    protected WebAuthnManager $webAuthnManager;

    /**
     * Create a new WebAuthn controller instance.
     */
    public function __construct(WebAuthnManager $webAuthnManager)
    {
        $this->webAuthnManager = $webAuthnManager;
    }

    /**
     * Get WebAuthn configuration for client-side JavaScript.
     */
    public function config(Request $request): JsonResponse
    {
        $guard = $request->get('guard', 'web');
        $config = $this->webAuthnManager->getClientConfig($guard);

        return response()->json([
            'success' => true,
            'config' => $config,
            'browser_supported' => $this->webAuthnManager->guard($guard)->isSupportedBrowser($request->userAgent()),
        ]);
    }

    /**
     * Generate registration options for creating a new WebAuthn credential.
     */
    public function generateRegistrationOptions(Request $request): JsonResponse
    {
        try {
            $this->validateRegistrationRequest($request);

            $guard = $request->get('guard', 'web');
            $user = Auth::guard($guard)->user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'error' => 'User not authenticated',
                ], 401);
            }

            // Rate limiting
            $rateLimitKey = 'webauthn_register:' . $user->getKey();
            $maxAttempts = config('two-factor.webauthn.rate_limiting.max_registration_attempts', 5);
            $decayMinutes = config('two-factor.webauthn.rate_limiting.rate_limit_window_minutes', 15);

            if (RateLimiter::tooManyAttempts($rateLimitKey, $maxAttempts)) {
                $availableIn = RateLimiter::availableIn($rateLimitKey);
                return response()->json([
                    'success' => false,
                    'error' => 'Too many registration attempts. Please try again later.',
                    'retry_after' => $availableIn,
                ], 429);
            }

            RateLimiter::hit($rateLimitKey, $decayMinutes * 60);

            $provider = $this->webAuthnManager->guard($guard);

            // Generate registration options
            $options = $provider->generateRegistrationOptions($user, [
                'user_icon' => $request->get('user_icon'),
                'authenticator_attachment' => $request->get('authenticator_attachment'),
                'user_verification' => $request->get('user_verification'),
                'timeout' => $request->get('timeout'),
                'extensions' => $request->get('extensions', []),
            ]);

            return response()->json([
                'success' => true,
                'options' => $this->serializeOptions($options),
            ]);

        } catch (WebAuthnException $e) {
            Log::warning('WebAuthn registration options generation failed', [
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'error_code' => $e->getErrorCode(),
            ], 400);
        } catch (\Exception $e) {
            Log::error('WebAuthn registration options generation error', [
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Failed to generate registration options',
            ], 500);
        }
    }

    /**
     * Verify and store a WebAuthn credential after registration.
     */
    public function verifyRegistration(Request $request): JsonResponse
    {
        try {
            $this->validateRegistrationVerificationRequest($request);

            $guard = $request->get('guard', 'web');
            $user = Auth::guard($guard)->user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'error' => 'User not authenticated',
                ], 401);
            }

            $provider = $this->webAuthnManager->guard($guard);

            // Parse the credential response
            $publicKeyCredential = $this->parsePublicKeyCredential($request->get('credential'));
            $attestationResponse = $publicKeyCredential->getResponse();

            if (!$attestationResponse instanceof AuthenticatorAttestationResponse) {
                throw WebAuthnRegistrationException::invalidAttestation('Invalid response type');
            }

            // Verify and store the credential
            $credential = $provider->verifyAndStoreCredential(
                $user,
                $attestationResponse,
                base64url_encode($publicKeyCredential->getId()),
                [
                    'name' => $request->get('name', 'Security Key'),
                    'device_type' => $this->detectDeviceType($request),
                    'device_name' => $request->get('device_name'),
                    'attestation_type' => $attestationResponse->getAttestationObject()->getAttStmt()->getType(),
                    'transports' => $request->get('transports', []),
                    'user_verified' => $attestationResponse->getAuthenticatorData()->isUserVerified(),
                    'backup_eligible' => $attestationResponse->getAuthenticatorData()->isBackupEligible(),
                    'backup_state' => $attestationResponse->getAuthenticatorData()->isBackupState(),
                    'extra_metadata' => [
                        'registration_ip' => $request->ip(),
                        'registration_user_agent' => $request->userAgent(),
                        'client_extensions' => $publicKeyCredential->getClientExtensionResults(),
                    ],
                ]
            );

            // Clear rate limiting on successful registration
            RateLimiter::clear('webauthn_register:' . $user->getKey());

            return response()->json([
                'success' => true,
                'credential' => [
                    'id' => $credential->credential_id,
                    'name' => $credential->name,
                    'device_description' => $credential->getDeviceDescription(),
                    'registered_at' => $credential->registered_at->toISOString(),
                    'transport_icons' => $credential->getTransportIcons(),
                ],
            ]);

        } catch (WebAuthnException $e) {
            Log::warning('WebAuthn registration verification failed', [
                'error' => $e->getMessage(),
                'error_code' => $e->getErrorCode(),
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'error_code' => $e->getErrorCode(),
            ], 400);
        } catch (\Exception $e) {
            Log::error('WebAuthn registration verification error', [
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Failed to verify registration',
            ], 500);
        }
    }

    /**
     * Generate authentication options for WebAuthn login.
     */
    public function generateAuthenticationOptions(Request $request): JsonResponse
    {
        try {
            $this->validateAuthenticationRequest($request);

            $guard = $request->get('guard', 'web');
            $user = null;

            // For authenticated users, get the user object
            if (Auth::guard($guard)->check()) {
                $user = Auth::guard($guard)->user();
            }

            // For usernameless authentication, user can be null
            $provider = $this->webAuthnManager->guard($guard);

            // Generate authentication options
            $options = $provider->generateAuthenticationOptions($user, [
                'user_verification' => $request->get('user_verification'),
                'timeout' => $request->get('timeout'),
                'extensions' => $request->get('extensions', []),
            ]);

            return response()->json([
                'success' => true,
                'options' => $this->serializeOptions($options),
            ]);

        } catch (WebAuthnException $e) {
            Log::warning('WebAuthn authentication options generation failed', [
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'error_code' => $e->getErrorCode(),
            ], 400);
        } catch (\Exception $e) {
            Log::error('WebAuthn authentication options generation error', [
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Failed to generate authentication options',
            ], 500);
        }
    }

    /**
     * Verify WebAuthn authentication.
     */
    public function verifyAuthentication(Request $request): JsonResponse
    {
        try {
            $this->validateAuthenticationVerificationRequest($request);

            $guard = $request->get('guard', 'web');
            $user = Auth::guard($guard)->user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'error' => 'User not authenticated',
                ], 401);
            }

            // Rate limiting
            $rateLimitKey = 'webauthn_auth:' . $user->getKey();
            $maxAttempts = config('two-factor.webauthn.rate_limiting.max_authentication_attempts', 10);
            $decayMinutes = config('two-factor.webauthn.rate_limiting.rate_limit_window_minutes', 15);

            if (RateLimiter::tooManyAttempts($rateLimitKey, $maxAttempts)) {
                $availableIn = RateLimiter::availableIn($rateLimitKey);
                return response()->json([
                    'success' => false,
                    'error' => 'Too many authentication attempts. Please try again later.',
                    'retry_after' => $availableIn,
                ], 429);
            }

            RateLimiter::hit($rateLimitKey, $decayMinutes * 60);

            $provider = $this->webAuthnManager->guard($guard);

            // Parse the credential response
            $publicKeyCredential = $this->parsePublicKeyCredential($request->get('credential'));
            $assertionResponse = $publicKeyCredential->getResponse();

            if (!$assertionResponse instanceof AuthenticatorAssertionResponse) {
                throw WebAuthnAuthenticationException::invalidAssertion('Invalid response type');
            }

            $credentialId = base64url_encode($publicKeyCredential->getId());

            // Verify the authentication
            $verified = $provider->verifyAuthentication(
                $user,
                $assertionResponse,
                $credentialId,
                []
            );

            if ($verified) {
                // Clear rate limiting on successful authentication
                RateLimiter::clear($rateLimitKey);

                // Mark two-factor as verified in session
                session(['two_factor_verified' => true, 'two_factor_method' => 'webauthn']);

                return response()->json([
                    'success' => true,
                    'message' => 'Authentication successful',
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Authentication failed',
            ], 400);

        } catch (WebAuthnException $e) {
            Log::warning('WebAuthn authentication verification failed', [
                'error' => $e->getMessage(),
                'error_code' => $e->getErrorCode(),
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'error_code' => $e->getErrorCode(),
            ], 400);
        } catch (\Exception $e) {
            Log::error('WebAuthn authentication verification error', [
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Failed to verify authentication',
            ], 500);
        }
    }

    /**
     * Get user's WebAuthn credentials.
     */
    public function getUserCredentials(Request $request): JsonResponse
    {
        $guard = $request->get('guard', 'web');
        $user = Auth::guard($guard)->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'error' => 'User not authenticated',
            ], 401);
        }

        $provider = $this->webAuthnManager->guard($guard);
        $credentials = $provider->getUserCredentials($user);

        return response()->json([
            'success' => true,
            'credentials' => $credentials->map(function ($credential) {
                return [
                    'id' => $credential->credential_id,
                    'name' => $credential->name,
                    'device_description' => $credential->getDeviceDescription(),
                    'device_type' => $credential->device_type,
                    'registered_at' => $credential->registered_at->toISOString(),
                    'last_used_at' => $credential->last_used_at?->toISOString(),
                    'usage_count' => $credential->usage_count,
                    'transport_icons' => $credential->getTransportIcons(),
                    'security_level' => $credential->getSecurityLevel(),
                    'is_active' => $credential->is_active,
                    'backup_eligible' => $credential->backup_eligible,
                    'user_verified' => $credential->user_verified,
                    'is_discoverable' => $credential->is_discoverable,
                ];
            }),
        ]);
    }

    /**
     * Update WebAuthn credential metadata.
     */
    public function updateCredential(Request $request, string $credentialId): JsonResponse
    {
        $request->validate([
            'name' => 'sometimes|string|max:255',
            'device_name' => 'sometimes|string|max:255',
        ]);

        $guard = $request->get('guard', 'web');
        $user = Auth::guard($guard)->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'error' => 'User not authenticated',
            ], 401);
        }

        $provider = $this->webAuthnManager->guard($guard);
        $updated = $provider->updateCredentialMetadata($user, $credentialId, $request->only(['name', 'device_name']));

        if (!$updated) {
            return response()->json([
                'success' => false,
                'error' => 'Credential not found or update failed',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Credential updated successfully',
        ]);
    }

    /**
     * Remove a WebAuthn credential.
     */
    public function removeCredential(Request $request, string $credentialId): JsonResponse
    {
        $guard = $request->get('guard', 'web');
        $user = Auth::guard($guard)->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'error' => 'User not authenticated',
            ], 401);
        }

        $provider = $this->webAuthnManager->guard($guard);

        // Check if user has other 2FA methods before removing
        $credentials = $provider->getUserCredentials($user);
        if ($credentials->count() <= 1) {
            // Check if user has other 2FA methods enabled
            $twoFactorService = app(\WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticationProvider::class);
            $otherMethods = $twoFactorService->getEnabledMethods($user)->reject(fn($method) => $method === 'webauthn');

            if ($otherMethods->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'error' => 'Cannot remove the last authentication method. Please enable another 2FA method first.',
                ], 400);
            }
        }

        $removed = $provider->removeCredential($user, $credentialId);

        if (!$removed) {
            return response()->json([
                'success' => false,
                'error' => 'Credential not found or removal failed',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Credential removed successfully',
        ]);
    }

    /**
     * Check browser support for WebAuthn.
     */
    public function browserSupport(Request $request): JsonResponse
    {
        $guard = $request->get('guard', 'web');
        $provider = $this->webAuthnManager->guard($guard);

        return response()->json([
            'success' => true,
            'supported' => $provider->isSupportedBrowser($request->userAgent()),
            'minimum_versions' => $provider->getMinimumBrowserVersions(),
        ]);
    }

    /**
     * Validate registration request.
     */
    protected function validateRegistrationRequest(Request $request): void
    {
        $request->validate([
            'guard' => 'sometimes|string',
            'user_icon' => 'sometimes|url',
            'authenticator_attachment' => 'sometimes|in:platform,cross-platform',
            'user_verification' => 'sometimes|in:required,preferred,discouraged',
            'timeout' => 'sometimes|integer|min:30000|max:600000',
            'extensions' => 'sometimes|array',
        ]);
    }

    /**
     * Validate registration verification request.
     */
    protected function validateRegistrationVerificationRequest(Request $request): void
    {
        $request->validate([
            'guard' => 'sometimes|string',
            'credential' => 'required|array',
            'credential.id' => 'required|string',
            'credential.response' => 'required|array',
            'credential.type' => 'required|string|in:public-key',
            'name' => 'sometimes|string|max:255',
            'device_name' => 'sometimes|string|max:255',
            'transports' => 'sometimes|array',
        ]);
    }

    /**
     * Validate authentication request.
     */
    protected function validateAuthenticationRequest(Request $request): void
    {
        $request->validate([
            'guard' => 'sometimes|string',
            'user_verification' => 'sometimes|in:required,preferred,discouraged',
            'timeout' => 'sometimes|integer|min:30000|max:600000',
            'extensions' => 'sometimes|array',
        ]);
    }

    /**
     * Validate authentication verification request.
     */
    protected function validateAuthenticationVerificationRequest(Request $request): void
    {
        $request->validate([
            'guard' => 'sometimes|string',
            'credential' => 'required|array',
            'credential.id' => 'required|string',
            'credential.response' => 'required|array',
            'credential.type' => 'required|string|in:public-key',
        ]);
    }

    /**
     * Parse PublicKeyCredential from request data.
     */
    protected function parsePublicKeyCredential(array $credentialData): PublicKeyCredential
    {
        return PublicKeyCredential::createFromJson(json_encode($credentialData));
    }

    /**
     * Serialize options for client-side JavaScript.
     */
    protected function serializeOptions($options): array
    {
        return json_decode(json_encode($options), true);
    }

    /**
     * Detect device type from request.
     */
    protected function detectDeviceType(Request $request): string
    {
        $userAgent = $request->userAgent();

        // Simple device type detection
        if (strpos($userAgent, 'Mobile') !== false || strpos($userAgent, 'Android') !== false) {
            return 'mobile_platform';
        }

        if (strpos($userAgent, 'iPad') !== false || strpos($userAgent, 'iPhone') !== false) {
            return 'ios_platform';
        }

        return 'security_key';
    }
}