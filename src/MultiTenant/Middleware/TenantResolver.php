<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use WebMonks\Laravel2FA\MultiTenant\Contracts\TenantManagerInterface;
use WebMonks\Laravel2FA\MultiTenant\Exceptions\TenantNotFoundException;
use WebMonks\Laravel2FA\MultiTenant\Exceptions\TenantSuspendedException;
use WebMonks\Laravel2FA\MultiTenant\Exceptions\TenantMaintenanceException;

/**
 * Tenant Resolver Middleware
 *
 * Automatically resolves and sets tenant context based on domain, subdomain, or request parameters.
 */
class TenantResolver
{
    protected TenantManagerInterface $tenantManager;

    public function __construct(TenantManagerInterface $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, string $resolveBy = 'domain')
    {
        try {
            $tenant = $this->resolveTenant($request, $resolveBy);

            if (!$tenant) {
                return $this->handleTenantNotFound($request);
            }

            // Check tenant status
            if ($tenant->isSuspended()) {
                return $this->handleTenantSuspended($request, $tenant);
            }

            if ($tenant->isMaintenance() && !$this->isMaintenanceBypass($request)) {
                return $this->handleTenantMaintenance($request, $tenant);
            }

            if ($tenant->isProvisioning()) {
                return $this->handleTenantProvisioning($request, $tenant);
            }

            // Set tenant context
            $this->tenantManager->setTenant($tenant);

            // Add tenant information to request
            $request->merge(['tenant' => $tenant]);

            $response = $next($request);

            // Add tenant headers to response
            $this->addTenantHeaders($response, $tenant);

            return $response;

        } catch (\Throwable $e) {
            return $this->handleTenantResolutionError($request, $e);
        }
    }

    /**
     * Resolve tenant based on the specified method.
     */
    protected function resolveTenant(Request $request, string $resolveBy)
    {
        switch ($resolveBy) {
            case 'domain':
                return $this->resolveByDomain($request);

            case 'subdomain':
                return $this->resolveBySubdomain($request);

            case 'header':
                return $this->resolveByHeader($request);

            case 'parameter':
                return $this->resolveByParameter($request);

            case 'user':
                return $this->resolveByUser($request);

            default:
                throw new \InvalidArgumentException("Invalid tenant resolution method: {$resolveBy}");
        }
    }

    /**
     * Resolve tenant by domain.
     */
    protected function resolveByDomain(Request $request)
    {
        $host = $request->getHost();
        return $this->tenantManager->findTenant($host);
    }

    /**
     * Resolve tenant by subdomain.
     */
    protected function resolveBySubdomain(Request $request)
    {
        $host = $request->getHost();
        $baseDomain = config('multi-tenant.base_domain');

        if (!$baseDomain) {
            throw new \InvalidArgumentException('Base domain not configured for subdomain resolution');
        }

        // Extract subdomain
        $subdomain = str_replace(".{$baseDomain}", '', $host);

        if ($subdomain === $host || empty($subdomain)) {
            return null; // No subdomain or invalid format
        }

        return $this->tenantManager->findTenant($subdomain);
    }

    /**
     * Resolve tenant by header.
     */
    protected function resolveByHeader(Request $request)
    {
        $headerName = config('multi-tenant.tenant_header', 'X-Tenant-ID');
        $tenantId = $request->header($headerName);

        if (!$tenantId) {
            return null;
        }

        return $this->tenantManager->findTenant($tenantId);
    }

    /**
     * Resolve tenant by request parameter.
     */
    protected function resolveByParameter(Request $request)
    {
        $paramName = config('multi-tenant.tenant_parameter', 'tenant_id');
        $tenantId = $request->get($paramName) ?? $request->route($paramName);

        if (!$tenantId) {
            return null;
        }

        return $this->tenantManager->findTenant($tenantId);
    }

    /**
     * Resolve tenant by authenticated user.
     */
    protected function resolveByUser(Request $request)
    {
        $user = $request->user();

        if (!$user || !method_exists($user, 'tenant')) {
            return null;
        }

        return $user->tenant;
    }

    /**
     * Handle tenant not found scenario.
     */
    protected function handleTenantNotFound(Request $request)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Tenant not found',
                'message' => 'The requested tenant could not be found.',
            ], 404);
        }

        // Check if we have a fallback URL
        $fallbackUrl = config('multi-tenant.fallback_url');
        if ($fallbackUrl) {
            return redirect($fallbackUrl);
        }

        // Return 404 page
        abort(404, 'Tenant not found');
    }

    /**
     * Handle suspended tenant scenario.
     */
    protected function handleTenantSuspended(Request $request, $tenant)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Tenant suspended',
                'message' => 'This tenant account has been suspended.',
                'tenant' => [
                    'name' => $tenant->name,
                    'status' => $tenant->status,
                    'suspended_at' => $tenant->suspended_at,
                ],
            ], 403);
        }

        // Show suspension page
        return response()->view('two-factor::tenant.suspended', compact('tenant'), 403);
    }

    /**
     * Handle tenant in maintenance mode.
     */
    protected function handleTenantMaintenance(Request $request, $tenant)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Tenant in maintenance',
                'message' => 'This tenant is currently undergoing maintenance.',
                'tenant' => [
                    'name' => $tenant->name,
                    'status' => $tenant->status,
                ],
                'retry_after' => 3600, // 1 hour
            ], 503);
        }

        // Show maintenance page
        $response = response()->view('two-factor::tenant.maintenance', compact('tenant'), 503);
        $response->header('Retry-After', 3600);

        return $response;
    }

    /**
     * Handle tenant in provisioning state.
     */
    protected function handleTenantProvisioning(Request $request, $tenant)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Tenant provisioning',
                'message' => 'This tenant is currently being set up. Please try again shortly.',
                'tenant' => [
                    'name' => $tenant->name,
                    'status' => $tenant->status,
                ],
                'retry_after' => 300, // 5 minutes
            ], 503);
        }

        // Show provisioning page
        $response = response()->view('two-factor::tenant.provisioning', compact('tenant'), 503);
        $response->header('Retry-After', 300);

        return $response;
    }

    /**
     * Handle tenant resolution errors.
     */
    protected function handleTenantResolutionError(Request $request, \Throwable $e)
    {
        \Log::error('Tenant resolution error', [
            'error' => $e->getMessage(),
            'host' => $request->getHost(),
            'url' => $request->fullUrl(),
            'trace' => $e->getTraceAsString(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Tenant resolution failed',
                'message' => 'Unable to resolve tenant context.',
            ], 500);
        }

        if (App::environment('production')) {
            abort(500, 'Service temporarily unavailable');
        }

        throw $e;
    }

    /**
     * Check if request has maintenance bypass token.
     */
    protected function isMaintenanceBypass(Request $request): bool
    {
        $bypassToken = config('multi-tenant.maintenance_bypass_token');

        if (!$bypassToken) {
            return false;
        }

        return $request->get('bypass_token') === $bypassToken ||
               $request->header('X-Maintenance-Bypass') === $bypassToken;
    }

    /**
     * Add tenant information to response headers.
     */
    protected function addTenantHeaders(Response $response, $tenant): void
    {
        if (!config('multi-tenant.add_tenant_headers', true)) {
            return;
        }

        $response->headers->set('X-Tenant-ID', $tenant->id);
        $response->headers->set('X-Tenant-Name', $tenant->name);
        $response->headers->set('X-Tenant-Plan', $tenant->billing_plan);

        // Add usage headers for monitoring
        if (config('multi-tenant.add_usage_headers', false)) {
            $usage = $tenant->getStatistics();

            if (isset($usage['users'])) {
                $response->headers->set('X-Tenant-Users', $usage['users']);
            }

            if (isset($usage['api_requests_today'])) {
                $response->headers->set('X-Tenant-API-Usage', $usage['api_requests_today']);
            }
        }
    }
}