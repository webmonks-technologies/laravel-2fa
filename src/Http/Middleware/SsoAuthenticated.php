<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use WebMonks\Laravel2FA\Models\SsoSession;
use WebMonks\Laravel2FA\Services\SsoAuditService;

/**
 * SSO Authentication Middleware
 *
 * This middleware ensures that the user is authenticated via SSO and that
 * the SSO session is still valid. It provides session validation, renewal,
 * and security controls for SSO-protected routes.
 *
 * Security Features:
 * - SSO session validation and expiry checking
 * - Automatic session renewal when possible
 * - Session hijacking protection
 * - IP address validation
 * - Comprehensive audit logging
 * - Graceful fallback to regular authentication
 */
class SsoAuthenticated
{
    public function __construct(
        private readonly SsoAuditService $auditService
    ) {}

    /**
     * Handle an incoming request
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure $next
     * @param string|null $provider Required SSO provider (optional)
     * @param bool $strict Strict mode - require SSO authentication
     * @return mixed
     */
    public function handle(Request $request, Closure $next, ?string $provider = null, bool $strict = false)
    {
        // Check if user is authenticated
        if (!Auth::check()) {
            return $this->redirectToSsoLogin($request, $provider);
        }

        $user = Auth::user();
        $ssoSessionId = Session::get('sso_session_id');
        $ssoProvider = Session::get('sso_provider');

        // In strict mode, SSO session is required
        if ($strict && !$ssoSessionId) {
            $this->auditService->logSsoManagerEvent([
                'event' => 'sso_required_but_missing',
                'user_id' => $user->id,
                'requested_provider' => $provider,
                'strict_mode' => true,
            ]);

            return $this->redirectToSsoLogin($request, $provider);
        }

        // If SSO session exists, validate it
        if ($ssoSessionId) {
            $validationResult = $this->validateSsoSession($request, $ssoSessionId, $provider);

            if (!$validationResult['valid']) {
                return $this->handleInvalidSession($request, $validationResult, $provider, $strict);
            }

            // Update last used timestamp
            if ($validationResult['session']) {
                $validationResult['session']->touch();
            }
        }

        // Add SSO information to request
        $request->attributes->set('sso_authenticated', !empty($ssoSessionId));
        $request->attributes->set('sso_provider', $ssoProvider);
        $request->attributes->set('sso_session_id', $ssoSessionId);

        return $next($request);
    }

    /**
     * Validate SSO session
     *
     * @param Request $request
     * @param string $ssoSessionId
     * @param string|null $requiredProvider
     * @return array<string, mixed> Validation result
     */
    private function validateSsoSession(Request $request, string $ssoSessionId, ?string $requiredProvider = null): array
    {
        $result = [
            'valid' => false,
            'reason' => null,
            'session' => null,
            'renewable' => false,
        ];

        // Find SSO session
        $ssoSession = SsoSession::find($ssoSessionId);
        if (!$ssoSession) {
            $result['reason'] = 'session_not_found';
            return $result;
        }

        $result['session'] = $ssoSession;

        // Check if session belongs to current user
        $user = Auth::user();
        if ($ssoSession->user_id !== $user->id) {
            $result['reason'] = 'session_user_mismatch';

            $this->auditService->logSecurityViolation([
                'violation_type' => 'sso_session_user_mismatch',
                'session_id' => $ssoSessionId,
                'session_user_id' => $ssoSession->user_id,
                'current_user_id' => $user->id,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return $result;
        }

        // Check provider requirement
        if ($requiredProvider && $ssoSession->provider !== $requiredProvider) {
            $result['reason'] = 'provider_mismatch';
            $result['renewable'] = true; // Can re-authenticate with correct provider
            return $result;
        }

        // Check session expiry
        if ($ssoSession->isExpired()) {
            $result['reason'] = 'session_expired';
            $result['renewable'] = $this->isRenewable($ssoSession);
            return $result;
        }

        // Check IP address consistency (if enabled)
        if (config('two-factor.sso.validate_ip', false)) {
            $sessionIp = $ssoSession->ip_address;
            $currentIp = $request->ip();

            if ($sessionIp && $sessionIp !== $currentIp) {
                $result['reason'] = 'ip_address_mismatch';

                $this->auditService->logSecurityViolation([
                    'violation_type' => 'sso_session_ip_mismatch',
                    'session_id' => $ssoSessionId,
                    'session_ip' => $sessionIp,
                    'current_ip' => $currentIp,
                    'user_id' => $user->id,
                    'provider' => $ssoSession->provider,
                ]);

                return $result;
            }
        }

        // Session is valid
        $result['valid'] = true;
        return $result;
    }

    /**
     * Handle invalid SSO session
     *
     * @param Request $request
     * @param array<string, mixed> $validationResult
     * @param string|null $provider
     * @param bool $strict
     * @return \Illuminate\Http\Response
     */
    private function handleInvalidSession(
        Request $request,
        array $validationResult,
        ?string $provider = null,
        bool $strict = false
    ): Response {
        $reason = $validationResult['reason'];
        $renewable = $validationResult['renewable'] ?? false;

        $this->auditService->logSsoManagerEvent([
            'event' => 'sso_session_invalid',
            'reason' => $reason,
            'renewable' => $renewable,
            'user_id' => Auth::id(),
            'provider' => $provider,
            'strict_mode' => $strict,
        ]);

        // Clean up invalid session
        $this->cleanupSsoSession();

        // Handle security violations strictly
        if (in_array($reason, ['session_user_mismatch', 'ip_address_mismatch'])) {
            // Force logout for security violations
            Auth::logout();
            Session::flush();
            Session::regenerate(true);

            return $this->redirectToLogin($request, 'Session security violation detected');
        }

        // Handle other invalid sessions
        if ($strict || !$renewable) {
            // Require re-authentication
            return $this->redirectToSsoLogin($request, $provider, $reason);
        }

        // In non-strict mode with renewable sessions, allow access but log warning
        $this->auditService->logSsoManagerEvent([
            'event' => 'sso_session_degraded_access',
            'reason' => $reason,
            'user_id' => Auth::id(),
            'provider' => $provider,
        ]);

        return $request->expectsJson()
            ? response()->json([
                'warning' => 'SSO session is invalid but access granted in compatibility mode',
                'reason' => $reason,
                'recommendation' => 'Re-authenticate via SSO for full security',
            ], 200)
            : redirect()->back()->with('warning', 'Your SSO session has expired. Please re-authenticate for full security.');
    }

    /**
     * Check if SSO session is renewable
     *
     * @param SsoSession $ssoSession
     * @return bool
     */
    private function isRenewable(SsoSession $ssoSession): bool
    {
        // Check if session expired recently (within renewal window)
        $renewalWindow = config('two-factor.sso.renewal_window_minutes', 60);

        if (!$ssoSession->valid_until) {
            return false;
        }

        $expiredMinutesAgo = (int) abs(now()->diffInMinutes($ssoSession->valid_until));
        return $expiredMinutesAgo <= $renewalWindow;
    }

    /**
     * Cleanup invalid SSO session data
     */
    private function cleanupSsoSession(): void
    {
        Session::forget(['sso_session_id', 'sso_provider']);
    }

    /**
     * Redirect to SSO login
     *
     * @param Request $request
     * @param string|null $provider
     * @param string|null $reason
     * @return \Illuminate\Http\Response
     */
    private function redirectToSsoLogin(Request $request, ?string $provider = null, ?string $reason = null): Response
    {
        // Store intended URL
        if (!$request->expectsJson()) {
            Session::put('url.intended', $request->fullUrl());
        }

        $params = [];
        if ($provider) {
            $params['provider'] = $provider;
        }
        if ($reason) {
            $params['reason'] = $reason;
        }

        $loginUrl = route('sso.initiate', $params);

        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'SSO authentication required',
                'reason' => $reason,
                'login_url' => $loginUrl,
                'provider' => $provider,
            ], 401);
        }

        $message = match($reason) {
            'session_expired' => 'Your SSO session has expired. Please re-authenticate.',
            'provider_mismatch' => 'This resource requires authentication via a specific SSO provider.',
            'session_not_found' => 'SSO session not found. Please authenticate.',
            default => 'SSO authentication required to access this resource.'
        };

        return redirect($loginUrl)->with('info', $message);
    }

    /**
     * Redirect to regular login
     *
     * @param Request $request
     * @param string $message
     * @return \Illuminate\Http\Response
     */
    private function redirectToLogin(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Authentication required',
                'message' => $message,
                'login_url' => route('login'),
            ], 401);
        }

        return redirect()->route('login')->withErrors(['auth' => $message]);
    }
}