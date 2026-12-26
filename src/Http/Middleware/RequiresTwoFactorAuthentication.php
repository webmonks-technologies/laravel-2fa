<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthManager;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticationProvider;

class RequiresTwoFactorAuthentication
{
    public function __construct(
        protected AuthManager $auth,
        protected TwoFactorAuthenticationProvider $twoFactorProvider
    ) {
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, ?string $guard = null): SymfonyResponse
    {
        $guard = $guard ?: $this->auth->getDefaultDriver();
        $user = $this->auth->guard($guard)->user();

        // If user is not authenticated, let the auth middleware handle it
        if (!$user) {
            return $next($request);
        }

        // Check if user implements TwoFactorAuthenticatable
        if (!$user instanceof TwoFactorAuthenticatable) {
            return $next($request);
        }

        // Check if two-factor authentication is enabled for this guard
        if (!$this->isGuardEnabled($guard)) {
            return $next($request);
        }

        // Check if user has two-factor authentication enabled
        if (!$this->twoFactorProvider->isEnabled($user, $guard)) {
            return $next($request);
        }

        // Check if user has already passed two-factor authentication in this session
        if ($this->hasPassedTwoFactorAuth($request, $user, $guard)) {
            return $next($request);
        }

        // Check if the current device is trusted
        if ($this->isDeviceTrusted($request, $user, $guard)) {
            $this->markTwoFactorAuthenticationPassed($request, $user, $guard);
            return $next($request);
        }

        // Check if we're already on a two-factor authentication route
        if ($this->isTwoFactorRoute($request, $guard)) {
            return $next($request);
        }

        // Check if this is an API request
        if ($this->isApiRequest($request, $guard)) {
            return $this->handleApiRequest($request, $guard);
        }

        // Redirect to two-factor authentication challenge
        return $this->redirectToTwoFactorChallenge($request, $guard);
    }

    /**
     * Check if two-factor authentication is enabled for the given guard.
     */
    protected function isGuardEnabled(string $guard): bool
    {
        return config("two-factor.guards.{$guard}.enabled", false);
    }

    /**
     * Check if the user has already passed two-factor authentication in this session.
     */
    protected function hasPassedTwoFactorAuth(Request $request, TwoFactorAuthenticatable $user, string $guard): bool
    {
        $sessionKey = $this->getSessionKey($user, $guard);
        $sessionValue = Session::get($sessionKey);

        if (!$sessionValue) {
            return false;
        }

        // Check if the session has expired
        $timeout = config('two-factor.session.timeout_minutes', 60);
        $sessionTime = $sessionValue['timestamp'] ?? 0;

        if (abs(now()->diffInMinutes($sessionTime)) > $timeout) {
            Session::forget($sessionKey);
            return false;
        }

        return true;
    }

    /**
     * Check if the current device is trusted.
     */
    protected function isDeviceTrusted(Request $request, TwoFactorAuthenticatable $user, string $guard): bool
    {
        $deviceFingerprint = $this->generateDeviceFingerprint($request);
        return $this->twoFactorProvider->isDeviceTrusted($user, $deviceFingerprint, $guard);
    }

    /**
     * Mark two-factor authentication as passed for this session.
     */
    protected function markTwoFactorAuthenticationPassed(Request $request, TwoFactorAuthenticatable $user, string $guard): void
    {
        $sessionKey = $this->getSessionKey($user, $guard);

        Session::put($sessionKey, [
            'timestamp' => now(),
            'guard' => $guard,
            'user_id' => $user->getTwoFactorAuthenticatableId(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }

    /**
     * Check if we're currently on a two-factor authentication route.
     */
    protected function isTwoFactorRoute(Request $request, string $guard): bool
    {
        $routes = config("two-factor.guards.{$guard}.routes", []);
        $currentPath = $request->path();

        foreach ($routes as $route) {
            if (str_starts_with($currentPath, ltrim($route, '/'))) {
                return true;
            }
        }

        // Check common two-factor routes
        $commonRoutes = [
            'two-factor/challenge',
            'two-factor/verify',
            'two-factor/setup',
            'two-factor/recovery',
        ];

        foreach ($commonRoutes as $route) {
            if (str_contains($currentPath, $route)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if this is an API request.
     */
    protected function isApiRequest(Request $request, string $guard): bool
    {
        $guardConfig = config("two-factor.guards.{$guard}", []);

        return $guardConfig['stateless'] ?? false
            || $request->expectsJson()
            || str_starts_with($request->path(), 'api/');
    }

    /**
     * Handle API request that requires two-factor authentication.
     */
    protected function handleApiRequest(Request $request, string $guard): SymfonyResponse
    {
        return response()->json([
            'message' => 'Two-factor authentication required',
            'error' => 'two_factor_required',
            'challenge_url' => $this->getTwoFactorChallengeUrl($guard),
        ], Response::HTTP_UNAUTHORIZED);
    }

    /**
     * Redirect to two-factor authentication challenge.
     */
    protected function redirectToTwoFactorChallenge(Request $request, string $guard): SymfonyResponse
    {
        $challengeUrl = $this->getTwoFactorChallengeUrl($guard);

        // Store the intended URL
        Session::put('url.intended', $request->fullUrl());

        return redirect($challengeUrl);
    }

    /**
     * Get the two-factor challenge URL for the given guard.
     */
    protected function getTwoFactorChallengeUrl(string $guard): string
    {
        $routes = config("two-factor.guards.{$guard}.routes", []);
        $challengeRoute = $routes['challenge'] ?? '/two-factor/challenge';

        return url($challengeRoute);
    }

    /**
     * Generate a unique session key for the user and guard.
     */
    protected function getSessionKey(TwoFactorAuthenticatable $user, string $guard): string
    {
        $baseKey = config('two-factor.session.key', 'two_factor');
        return "{$baseKey}.{$guard}.{$user->getTwoFactorAuthenticatableId()}";
    }

    /**
     * Generate a device fingerprint based on request characteristics.
     */
    protected function generateDeviceFingerprint(Request $request): string
    {
        $components = [
            $request->userAgent(),
            $request->header('Accept-Language'),
            $request->header('Accept-Encoding'),
            $request->ip(),
        ];

        return hash('sha256', implode('|', array_filter($components)));
    }
}