<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use WebMonks\Laravel2FA\Managers\SsoProviderManager;
use WebMonks\Laravel2FA\Models\SsoSession;
use WebMonks\Laravel2FA\Exceptions\SsoException;
use WebMonks\Laravel2FA\Services\SsoAuditService;
use WebMonks\Laravel2FA\Services\TwoFactorAuthenticationService;

/**
 * SSO Authentication Controller
 *
 * This controller handles all SSO authentication flows including
 * initiation, callback handling, logout, and metadata endpoints
 * with comprehensive security controls and audit logging.
 *
 * Security Features:
 * - Input validation and sanitization
 * - CSRF protection for state-changing operations
 * - Rate limiting integration
 * - Comprehensive audit logging
 * - Session security controls
 * - Error handling without information disclosure
 */
class SsoController extends Controller
{
    public function __construct(
        private readonly SsoProviderManager $ssoManager,
        private readonly SsoAuditService $auditService,
        private readonly TwoFactorAuthenticationService $twoFactorService
    ) {
        // Apply middleware
        $this->middleware('web')->except(['metadata', 'health']);
        $this->middleware('throttle:sso')->only(['initiate', 'callback', 'login']);
        $this->middleware('auth')->only(['logout', 'status']);
    }

    /**
     * Initiate SSO authentication
     *
     * @param Request $request
     * @param string|null $provider Provider name
     * @return JsonResponse|RedirectResponse
     */
    public function initiate(Request $request, ?string $provider = null): JsonResponse|RedirectResponse
    {
        try {
            // Validate request
            $validator = Validator::make($request->all(), [
                'provider' => 'sometimes|string|max:50|alpha_dash',
                'return_to' => 'sometimes|url|max:500',
                'force_authn' => 'sometimes|boolean',
                'prompt' => 'sometimes|string|in:none,login,consent,select_account',
                'login_hint' => 'sometimes|string|max:255|email',
            ]);

            if ($validator->fails()) {
                throw new ValidationException($validator);
            }

            $validated = $validator->validated();
            $provider = $provider ?? $validated['provider'] ?? null;

            // Build options
            $options = [
                'return_to' => $validated['return_to'] ?? url()->previous(),
                'force_authn' => $validated['force_authn'] ?? false,
                'prompt' => $validated['prompt'] ?? null,
                'login_hint' => $validated['login_hint'] ?? null,
                'callback_url' => route('sso.callback', ['provider' => $provider]),
                'extra_params' => $request->only(['domain', 'realm', 'method']),
            ];

            // Initiate SSO
            $result = $this->ssoManager->initiate($provider, $options);

            // Handle different response types
            if (isset($result['method']) && $result['method'] === 'form') {
                // Return form for AD/LDAP authentication
                return response()->json([
                    'type' => 'form',
                    'action' => $result['action'],
                    'fields' => $result['fields'],
                ]);
            } elseif (isset($result['method']) && $result['method'] === 'negotiate') {
                // Return Kerberos negotiate information
                return response()->json([
                    'type' => 'negotiate',
                    'realm' => $result['realm'],
                    'service_principal' => $result['service_principal'] ?? null,
                ]);
            } else {
                // Standard redirect response
                if ($request->expectsJson()) {
                    return response()->json([
                        'type' => 'redirect',
                        'url' => $result['url'],
                        'method' => $result['method'] ?? 'GET',
                        'provider' => $result['_provider'] ?? $provider,
                    ]);
                } else {
                    return redirect($result['url']);
                }
            }

        } catch (ValidationException $e) {
            return $this->handleValidationError($e, $request);
        } catch (SsoException $e) {
            return $this->handleSsoError($e, $request, 'initiate');
        } catch (\Exception $e) {
            Log::error('SSO initiation failed', [
                'error' => $e->getMessage(),
                'provider' => $provider,
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->handleGeneralError('SSO initiation failed', $request);
        }
    }

    /**
     * Handle SSO callback
     *
     * @param Request $request
     * @param string|null $provider Provider name
     * @return JsonResponse|RedirectResponse
     */
    public function callback(Request $request, ?string $provider = null): JsonResponse|RedirectResponse
    {
        try {
            // Handle SSO callback
            $ssoSession = $this->ssoManager->handleCallback($request, $provider);

            // Store SSO session in Laravel session
            Session::put('sso_session_id', $ssoSession->id);
            Session::put('sso_provider', $ssoSession->provider);

            // Check if 2FA is required
            $user = $this->findOrCreateUser($ssoSession);
            $requires2fa = $this->checkTwoFactorRequirement($user, $ssoSession);

            if ($requires2fa) {
                // Redirect to 2FA challenge
                Auth::login($user, false); // Don't remember

                return $this->redirect2fa($request, $user, $ssoSession);
            } else {
                // Complete authentication
                Auth::login($user, true); // Remember user
                $ssoSession->update(['user_id' => $user->id]);

                $this->auditService->logSsoManagerEvent([
                    'event' => 'authentication_completed',
                    'provider' => $ssoSession->provider,
                    'user_id' => $user->id,
                    'external_id' => $ssoSession->external_id,
                    'requires_2fa' => false,
                ]);

                return $this->handleSuccessfulAuth($request, $user, $ssoSession);
            }

        } catch (SsoException $e) {
            return $this->handleSsoError($e, $request, 'callback');
        } catch (\Exception $e) {
            Log::error('SSO callback failed', [
                'error' => $e->getMessage(),
                'provider' => $provider,
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->handleGeneralError('SSO authentication failed', $request);
        }
    }

    /**
     * Direct login for form-based providers (AD/LDAP)
     *
     * @param Request $request
     * @param string $provider Provider name
     * @return JsonResponse|RedirectResponse
     */
    public function login(Request $request, string $provider): JsonResponse|RedirectResponse
    {
        try {
            // Validate login request
            $validator = Validator::make($request->all(), [
                'username' => 'required|string|max:255',
                'password' => 'required|string|max:255',
                'method' => 'sometimes|string|in:ldap,kerberos',
                'remember' => 'sometimes|boolean',
            ]);

            if ($validator->fails()) {
                throw new ValidationException($validator);
            }

            // Handle as callback with form data
            $ssoSession = $this->ssoManager->handleCallback($request, $provider);

            // Continue with normal callback flow
            return $this->processAuthenticationSuccess($request, $ssoSession);

        } catch (ValidationException $e) {
            return $this->handleValidationError($e, $request);
        } catch (SsoException $e) {
            return $this->handleSsoError($e, $request, 'login');
        } catch (\Exception $e) {
            Log::error('SSO login failed', [
                'error' => $e->getMessage(),
                'provider' => $provider,
                'username' => $request->input('username'),
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->handleGeneralError('Authentication failed', $request);
        }
    }

    /**
     * Handle SSO logout
     *
     * @param Request $request
     * @param string|null $provider Provider name
     * @return JsonResponse|RedirectResponse
     */
    public function logout(Request $request, ?string $provider = null): JsonResponse|RedirectResponse
    {
        try {
            $user = Auth::user();
            $ssoSessionId = Session::get('sso_session_id');
            $ssoProvider = $provider ?? Session::get('sso_provider');

            // Find SSO session
            $ssoSession = null;
            if ($ssoSessionId) {
                $ssoSession = SsoSession::find($ssoSessionId);
            }

            // Generate logout URL if provider supports it
            $logoutUrl = null;
            if ($ssoProvider) {
                try {
                    $logoutUrl = $this->ssoManager->generateLogoutUrl(
                        $ssoProvider,
                        $ssoSession?->session_id
                    );
                } catch (\Exception $e) {
                    Log::warning('Failed to generate SSO logout URL', [
                        'provider' => $ssoProvider,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // Perform local logout
            Auth::logout();
            Session::flush();
            Session::regenerate(true);

            $this->auditService->logSsoManagerEvent([
                'event' => 'logout_completed',
                'provider' => $ssoProvider,
                'user_id' => $user?->id,
                'session_id' => $ssoSessionId,
                'has_logout_url' => !empty($logoutUrl),
            ]);

            // Handle response based on request type
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Logout successful',
                    'logout_url' => $logoutUrl,
                    'redirect_url' => $logoutUrl ?? url('/'),
                ]);
            } else {
                // Redirect to provider logout or home page
                return redirect($logoutUrl ?? '/');
            }

        } catch (\Exception $e) {
            Log::error('SSO logout failed', [
                'error' => $e->getMessage(),
                'provider' => $provider,
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->handleGeneralError('Logout failed', $request);
        }
    }

    /**
     * Get SSO authentication status
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function status(Request $request): JsonResponse
    {
        $user = Auth::user();
        $ssoSessionId = Session::get('sso_session_id');
        $ssoProvider = Session::get('sso_provider');

        $ssoSession = null;
        if ($ssoSessionId) {
            $ssoSession = SsoSession::find($ssoSessionId);
        }

        return response()->json([
            'authenticated' => Auth::check(),
            'user' => $user ? [
                'id' => $user->id,
                'email' => $user->email,
                'name' => $user->name,
            ] : null,
            'sso' => [
                'active' => !empty($ssoSessionId),
                'provider' => $ssoProvider,
                'session_id' => $ssoSessionId,
                'valid' => $ssoSession?->isValid() ?? false,
                'expires_at' => $ssoSession?->valid_until?->toISOString(),
            ],
            'two_factor' => [
                'enabled' => $user ? $this->twoFactorService->isEnabled($user) : false,
                'required' => false, // Would be set during auth flow
            ],
        ]);
    }

    /**
     * Get provider metadata
     *
     * @param Request $request
     * @param string $provider Provider name
     * @return JsonResponse|Response
     */
    public function metadata(Request $request, string $provider): JsonResponse|Response
    {
        try {
            $metadata = $this->ssoManager->getProviderMetadata($provider);

            // Handle SAML metadata specially (return XML)
            if (isset($metadata['metadata_xml'])) {
                return response($metadata['metadata_xml'])
                    ->header('Content-Type', 'application/samlmetadata+xml');
            }

            return response()->json($metadata);

        } catch (SsoException $e) {
            return response()->json([
                'error' => 'Metadata not available',
                'message' => $e->getMessage(),
            ], 404);
        } catch (\Exception $e) {
            Log::error('Failed to get SSO metadata', [
                'provider' => $provider,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Metadata not available',
                'message' => 'Internal server error',
            ], 500);
        }
    }

    /**
     * Health check endpoint
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function health(Request $request): JsonResponse
    {
        try {
            $healthResults = $this->ssoManager->performHealthCheck();

            $overallHealth = !empty($healthResults) &&
                           count(array_filter($healthResults, fn($r) => $r['healthy'])) > 0;

            return response()->json([
                'status' => $overallHealth ? 'healthy' : 'unhealthy',
                'providers' => $healthResults,
                'checked_at' => now()->toISOString(),
            ], $overallHealth ? 200 : 503);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Health check failed',
                'checked_at' => now()->toISOString(),
            ], 500);
        }
    }

    /**
     * Find or create user from SSO session
     *
     * @param SsoSession $ssoSession
     * @return \Illuminate\Contracts\Auth\Authenticatable
     */
    private function findOrCreateUser(SsoSession $ssoSession)
    {
        $userModel = config('auth.providers.users.model');
        $email = $ssoSession->getEmail();

        // Try to find existing user by email
        $user = null;
        if ($email) {
            $user = $userModel::where('email', $email)->first();
        }

        if (!$user) {
            // Create new user
            $user = new $userModel([
                'name' => $ssoSession->getDisplayName(),
                'email' => $email,
                'email_verified_at' => now(), // SSO implies verified email
                'password' => null, // No local password for SSO users
            ]);
            $user->save();
        } else {
            // Update user information from SSO
            $user->update([
                'name' => $ssoSession->getDisplayName(),
                'email_verified_at' => now(),
            ]);
        }

        return $user;
    }

    /**
     * Check if two-factor authentication is required
     *
     * @param \Illuminate\Contracts\Auth\Authenticatable $user
     * @param SsoSession $ssoSession
     * @return bool
     */
    private function checkTwoFactorRequirement($user, SsoSession $ssoSession): bool
    {
        // Check global 2FA requirement
        if (!config('two-factor.enabled_methods.totp', false) &&
            !config('two-factor.enabled_methods.webauthn', false)) {
            return false;
        }

        // Check if user has 2FA enabled
        if (!$this->twoFactorService->isEnabled($user)) {
            // Check if 2FA is mandatory for this provider/user
            $mandatory = config("two-factor.sso.{$ssoSession->provider}.require_2fa", false);
            if ($mandatory) {
                // Force 2FA setup
                return true;
            }
            return false;
        }

        // User has 2FA enabled, so it's required
        return true;
    }

    /**
     * Redirect to 2FA challenge
     *
     * @param Request $request
     * @param \Illuminate\Contracts\Auth\Authenticatable $user
     * @param SsoSession $ssoSession
     * @return JsonResponse|RedirectResponse
     */
    private function redirect2fa(Request $request, $user, SsoSession $ssoSession): JsonResponse|RedirectResponse
    {
        // Store SSO session info for after 2FA
        Session::put('sso_pending_user_id', $user->id);
        Session::put('sso_pending_session_id', $ssoSession->id);

        $this->auditService->logSsoManagerEvent([
            'event' => '2fa_required',
            'provider' => $ssoSession->provider,
            'user_id' => $user->id,
            'external_id' => $ssoSession->external_id,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => '2fa_required',
                'message' => 'Two-factor authentication required',
                'redirect_url' => route('two-factor.challenge'),
                'user' => [
                    'id' => $user->id,
                    'email' => $user->email,
                    'name' => $user->name,
                ],
            ]);
        } else {
            return redirect()->route('two-factor.challenge')
                ->with('message', 'Please complete two-factor authentication');
        }
    }

    /**
     * Process authentication success
     *
     * @param Request $request
     * @param SsoSession $ssoSession
     * @return JsonResponse|RedirectResponse
     */
    private function processAuthenticationSuccess(Request $request, SsoSession $ssoSession): JsonResponse|RedirectResponse
    {
        $user = $this->findOrCreateUser($ssoSession);
        $requires2fa = $this->checkTwoFactorRequirement($user, $ssoSession);

        if ($requires2fa) {
            Auth::login($user, false);
            return $this->redirect2fa($request, $user, $ssoSession);
        } else {
            Auth::login($user, true);
            $ssoSession->update(['user_id' => $user->id]);
            return $this->handleSuccessfulAuth($request, $user, $ssoSession);
        }
    }

    /**
     * Handle successful authentication
     *
     * @param Request $request
     * @param \Illuminate\Contracts\Auth\Authenticatable $user
     * @param SsoSession $ssoSession
     * @return JsonResponse|RedirectResponse
     */
    private function handleSuccessfulAuth(Request $request, $user, SsoSession $ssoSession): JsonResponse|RedirectResponse
    {
        $returnTo = Session::pull('url.intended', '/dashboard');

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Authentication successful',
                'user' => [
                    'id' => $user->id,
                    'email' => $user->email,
                    'name' => $user->name,
                ],
                'sso' => $ssoSession->toApiArray(),
                'redirect_url' => $returnTo,
            ]);
        } else {
            return redirect($returnTo)->with('success', 'Successfully authenticated via SSO');
        }
    }

    /**
     * Handle validation errors
     *
     * @param ValidationException $e
     * @param Request $request
     * @return JsonResponse|RedirectResponse
     */
    private function handleValidationError(ValidationException $e, Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } else {
            return redirect()->back()->withErrors($e->errors())->withInput();
        }
    }

    /**
     * Handle SSO-specific errors
     *
     * @param SsoException $e
     * @param Request $request
     * @param string $operation
     * @return JsonResponse|RedirectResponse
     */
    private function handleSsoError(SsoException $e, Request $request, string $operation): JsonResponse|RedirectResponse
    {
        Log::warning("SSO {$operation} error", [
            'error_code' => $e->getErrorCode(),
            'message' => $e->getMessage(),
            'context' => $e->getContext(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'SSO authentication failed',
                'error_code' => $e->getErrorCode(),
                'message' => $e->getMessage(),
            ], $e->getCode());
        } else {
            return redirect('/login')
                ->withErrors(['sso' => $e->getMessage()]);
        }
    }

    /**
     * Handle general errors
     *
     * @param string $message
     * @param Request $request
     * @return JsonResponse|RedirectResponse
     */
    private function handleGeneralError(string $message, Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => $message,
                'message' => 'An unexpected error occurred',
            ], 500);
        } else {
            return redirect('/login')
                ->withErrors(['error' => $message]);
        }
    }
}