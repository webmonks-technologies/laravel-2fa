<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use WebMonks\Laravel2FA\MultiTenant\Contracts\TenantManagerInterface;
use WebMonks\Laravel2FA\MultiTenant\Services\TenantLimitService;

/**
 * Enforce Tenant Limits Middleware
 *
 * Enforces resource limits and feature restrictions for tenants.
 */
class EnforceTenantLimits
{
    protected TenantManagerInterface $tenantManager;
    protected TenantLimitService $limitService;

    public function __construct(
        TenantManagerInterface $tenantManager,
        TenantLimitService $limitService
    ) {
        $this->tenantManager = $tenantManager;
        $this->limitService = $limitService;
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, string ...$limits)
    {
        $tenant = $this->tenantManager->getCurrentTenant();

        if (!$tenant) {
            // No tenant context, skip limit enforcement
            return $next($request);
        }

        // Check each specified limit
        foreach ($limits as $limitType) {
            $limitCheck = $this->checkLimit($request, $tenant, $limitType);

            if (!$limitCheck['allowed']) {
                return $this->handleLimitExceeded($request, $limitCheck);
            }
        }

        $response = $next($request);

        // Update usage counters after successful request
        $this->updateUsageCounters($request, $tenant, $limits);

        // Add limit headers to response
        $this->addLimitHeaders($response, $tenant, $limits);

        return $response;
    }

    /**
     * Check a specific limit for the tenant.
     */
    protected function checkLimit(Request $request, $tenant, string $limitType): array
    {
        switch ($limitType) {
            case 'api_requests':
                return $this->limitService->checkApiRequestLimit($tenant);

            case 'sms_monthly':
                return $this->limitService->checkSmsLimit($tenant);

            case 'users':
                return $this->limitService->checkUserLimit($tenant);

            case 'storage':
                return $this->limitService->checkStorageLimit($tenant);

            case 'two_factor_methods':
                return $this->checkTwoFactorMethodLimit($request, $tenant);

            case 'features':
                return $this->checkFeatureAccess($request, $tenant);

            default:
                return ['allowed' => true, 'message' => 'Unknown limit type'];
        }
    }

    /**
     * Check if tenant can use requested 2FA method.
     */
    protected function checkTwoFactorMethodLimit(Request $request, $tenant): array
    {
        // Extract 2FA method from request
        $method = $this->extractTwoFactorMethod($request);

        if (!$method) {
            return ['allowed' => true, 'message' => 'No 2FA method specified'];
        }

        $allowedMethods = $tenant->getAvailable2FAMethods();

        if (!in_array($method, $allowedMethods)) {
            return [
                'allowed' => false,
                'message' => "Two-factor method '{$method}' is not available for your plan",
                'limit_type' => 'two_factor_methods',
                'available_methods' => $allowedMethods,
            ];
        }

        return ['allowed' => true, 'message' => 'Method allowed'];
    }

    /**
     * Check if tenant has access to requested feature.
     */
    protected function checkFeatureAccess(Request $request, $tenant): array
    {
        $feature = $this->extractFeatureFromRequest($request);

        if (!$feature) {
            return ['allowed' => true, 'message' => 'No feature specified'];
        }

        if (!$tenant->hasFeature($feature)) {
            return [
                'allowed' => false,
                'message' => "Feature '{$feature}' is not available for your plan",
                'limit_type' => 'features',
                'required_plan' => $this->getRequiredPlanForFeature($feature),
            ];
        }

        return ['allowed' => true, 'message' => 'Feature available'];
    }

    /**
     * Extract 2FA method from request.
     */
    protected function extractTwoFactorMethod(Request $request): ?string
    {
        // Try to extract from route parameters
        if ($request->route('method')) {
            return $request->route('method');
        }

        // Try to extract from request data
        if ($request->has('method')) {
            return $request->get('method');
        }

        // Try to extract from URL path
        $path = $request->path();
        if (preg_match('/two-factor\/(sms|email|totp|webauthn|whatsapp|voice|push)/', $path, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Extract feature from request.
     */
    protected function extractFeatureFromRequest(Request $request): ?string
    {
        // Map routes to features
        $routeFeatureMap = [
            'two-factor.analytics' => 'analytics',
            'two-factor.bulk-operations' => 'bulk_operations',
            'two-factor.advanced-settings' => 'advanced_settings',
            'two-factor.api.webhooks' => 'webhooks',
            'two-factor.backup' => 'backup_restore',
            'two-factor.audit-logs' => 'audit_logs',
        ];

        $routeName = $request->route() ? $request->route()->getName() : null;

        if ($routeName && isset($routeFeatureMap[$routeName])) {
            return $routeFeatureMap[$routeName];
        }

        // Try to extract from request parameter
        return $request->get('feature');
    }

    /**
     * Get required plan for a feature.
     */
    protected function getRequiredPlanForFeature(string $feature): string
    {
        $featurePlans = config('multi-tenant.feature_plans', [
            'analytics' => 'professional',
            'bulk_operations' => 'professional',
            'advanced_settings' => 'professional',
            'webhooks' => 'enterprise',
            'backup_restore' => 'enterprise',
            'audit_logs' => 'enterprise',
            'custom_branding' => 'enterprise',
            'sso_integration' => 'enterprise',
        ]);

        return $featurePlans[$feature] ?? 'professional';
    }

    /**
     * Handle when a limit is exceeded.
     */
    protected function handleLimitExceeded(Request $request, array $limitCheck)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Limit exceeded',
                'message' => $limitCheck['message'],
                'limit_type' => $limitCheck['limit_type'] ?? 'unknown',
                'current_usage' => $limitCheck['current_usage'] ?? null,
                'limit' => $limitCheck['limit'] ?? null,
                'upgrade_required' => $limitCheck['upgrade_required'] ?? false,
                'available_plans' => $this->getAvailablePlans(),
            ], 429);
        }

        // For web requests, redirect to upgrade page or show limit page
        if ($limitCheck['upgrade_required'] ?? false) {
            return redirect()->route('tenant.upgrade', [
                'reason' => 'limit_exceeded',
                'limit_type' => $limitCheck['limit_type'] ?? 'unknown',
            ]);
        }

        return response()->view('two-factor::tenant.limit-exceeded', [
            'limitCheck' => $limitCheck,
            'availablePlans' => $this->getAvailablePlans(),
        ], 429);
    }

    /**
     * Update usage counters after successful request.
     */
    protected function updateUsageCounters(Request $request, $tenant, array $limits): void
    {
        foreach ($limits as $limitType) {
            switch ($limitType) {
                case 'api_requests':
                    $this->limitService->incrementApiRequests($tenant);
                    break;

                case 'sms_monthly':
                    if ($this->isSmsRequest($request)) {
                        $this->limitService->incrementSmsUsage($tenant);
                    }
                    break;
            }
        }
    }

    /**
     * Check if request is for SMS sending.
     */
    protected function isSmsRequest(Request $request): bool
    {
        $path = $request->path();
        return str_contains($path, '/sms/') ||
               str_contains($path, '/two-factor/sms') ||
               $request->get('method') === 'sms';
    }

    /**
     * Add limit headers to response.
     */
    protected function addLimitHeaders(Response $response, $tenant, array $limits): void
    {
        if (!config('multi-tenant.add_limit_headers', true)) {
            return;
        }

        foreach ($limits as $limitType) {
            $limitInfo = $this->getLimitInfo($tenant, $limitType);

            if ($limitInfo) {
                $headerPrefix = 'X-RateLimit-' . str_replace('_', '-', ucwords($limitType, '_'));

                $response->headers->set($headerPrefix . '-Limit', $limitInfo['limit']);
                $response->headers->set($headerPrefix . '-Remaining', $limitInfo['remaining']);
                $response->headers->set($headerPrefix . '-Reset', $limitInfo['reset'] ?? '');
            }
        }
    }

    /**
     * Get limit information for headers.
     */
    protected function getLimitInfo($tenant, string $limitType): ?array
    {
        switch ($limitType) {
            case 'api_requests':
                return $this->limitService->getApiLimitInfo($tenant);

            case 'sms_monthly':
                return $this->limitService->getSmsLimitInfo($tenant);

            default:
                return null;
        }
    }

    /**
     * Get available upgrade plans.
     */
    protected function getAvailablePlans(): array
    {
        return config('multi-tenant.available_plans', [
            'basic' => [
                'name' => 'Basic',
                'price' => '$19/month',
                'features' => ['email_2fa', 'totp_2fa', 'basic_support'],
            ],
            'professional' => [
                'name' => 'Professional',
                'price' => '$49/month',
                'features' => ['all_2fa_methods', 'analytics', 'priority_support'],
            ],
            'enterprise' => [
                'name' => 'Enterprise',
                'price' => 'Custom',
                'features' => ['unlimited_usage', 'advanced_features', 'dedicated_support'],
            ],
        ]);
    }
}