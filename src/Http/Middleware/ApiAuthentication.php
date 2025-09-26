<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;
use WebMonks\Laravel2FA\Models\ApiKey;
use WebMonks\Laravel2FA\Models\Tenant;

class ApiAuthentication
{
    public function handle(Request $request, Closure $next, ...$guards)
    {
        $authenticated = false;
        $user = null;
        $tenant = null;
        $authMethod = null;

        // Try API Key authentication first
        if ($apiKey = $this->authenticateWithApiKey($request)) {
            $user = $apiKey->user;
            $tenant = $apiKey->tenant ?? $user->tenant;
            $authMethod = 'api_key';
            $authenticated = true;

            // Set API key context for rate limiting and analytics
            $request->attributes->set('api_key', $apiKey);
        }

        // Try JWT authentication if API key failed
        if (!$authenticated && $jwtUser = $this->authenticateWithJWT($request)) {
            $user = $jwtUser;
            $tenant = $user->tenant;
            $authMethod = 'jwt';
            $authenticated = true;
        }

        // Try session-based authentication for web requests
        if (!$authenticated && $this->authenticateWithSession($request, $guards)) {
            $user = Auth::user();
            $tenant = $user->tenant ?? null;
            $authMethod = 'session';
            $authenticated = true;
        }

        if (!$authenticated) {
            return response()->json([
                'error' => 'Unauthorized',
                'message' => 'Authentication required. Please provide a valid API key, JWT token, or session.',
                'supported_methods' => ['api_key', 'jwt', 'session'],
            ], 401);
        }

        // Validate tenant isolation
        if ($tenant && !$this->validateTenantAccess($request, $tenant)) {
            return response()->json([
                'error' => 'Forbidden',
                'message' => 'Access denied: Invalid tenant context',
            ], 403);
        }

        // Set authentication context
        $request->attributes->set('user', $user);
        $request->attributes->set('tenant', $tenant);
        $request->attributes->set('auth_method', $authMethod);

        // Set GraphQL context for resolvers
        app()->instance('graphql.context', [
            'user' => $user,
            'tenant' => $tenant,
            'auth_method' => $authMethod,
            'request' => $request,
        ]);

        return $next($request);
    }

    protected function authenticateWithApiKey(Request $request): ?ApiKey
    {
        $apiKey = $request->header('X-API-Key') ?? $request->get('api_key');

        if (!$apiKey) {
            return null;
        }

        $apiKeyModel = ApiKey::where('key_hash', hash('sha256', $apiKey))
            ->where('status', 'active')
            ->where('expires_at', '>', now())
            ->with(['user', 'tenant'])
            ->first();

        if (!$apiKeyModel) {
            return null;
        }

        // Update last used timestamp
        $apiKeyModel->update([
            'last_used_at' => now(),
            'last_used_ip' => $request->ip(),
            'usage_count' => $apiKeyModel->usage_count + 1,
        ]);

        return $apiKeyModel;
    }

    protected function authenticateWithJWT(Request $request): ?\Illuminate\Contracts\Auth\Authenticatable
    {
        $token = $this->extractJWTToken($request);

        if (!$token) {
            return null;
        }

        try {
            $jwtKey = config('app.jwt_secret') ?? config('app.key');
            $decoded = JWT::decode($token, new Key($jwtKey, 'HS256'));

            // Validate token structure
            if (!isset($decoded->sub) || !isset($decoded->exp) || !isset($decoded->tenant_id)) {
                return null;
            }

            // Check if token is expired
            if ($decoded->exp < time()) {
                return null;
            }

            // Find user
            $user = \App\Models\User::where('id', $decoded->sub)
                ->where('tenant_id', $decoded->tenant_id)
                ->with('tenant')
                ->first();

            if (!$user) {
                return null;
            }

            // Validate token against user's current state
            if (isset($decoded->password_hash) &&
                hash('sha256', $user->password) !== $decoded->password_hash) {
                return null; // Password changed, invalidate token
            }

            return $user;

        } catch (ExpiredException $e) {
            return null;
        } catch (SignatureInvalidException $e) {
            return null;
        } catch (\Exception $e) {
            return null;
        }
    }

    protected function authenticateWithSession(Request $request, array $guards): bool
    {
        if (empty($guards)) {
            $guards = ['web'];
        }

        foreach ($guards as $guard) {
            if (Auth::guard($guard)->check()) {
                return true;
            }
        }

        return false;
    }

    protected function extractJWTToken(Request $request): ?string
    {
        $header = $request->header('Authorization');

        if ($header && str_starts_with($header, 'Bearer ')) {
            return substr($header, 7);
        }

        return $request->get('token');
    }

    protected function validateTenantAccess(Request $request, Tenant $tenant): bool
    {
        // Check tenant header if provided
        $tenantHeader = $request->header('X-Tenant-ID');
        if ($tenantHeader && $tenantHeader !== $tenant->id) {
            return false;
        }

        // Validate tenant is active
        if ($tenant->status !== 'active') {
            return false;
        }

        // Check subscription status
        if ($tenant->subscription_ends_at && $tenant->subscription_ends_at->isPast()) {
            // Allow grace period for trial accounts
            if (!$tenant->trial_ends_at || $tenant->trial_ends_at->isPast()) {
                return false;
            }
        }

        return true;
    }
}