<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use WebMonks\Laravel2FA\Events\RateLimitExceeded;

class RateLimitMiddleware
{
    public function handle(Request $request, Closure $next, string $limiter = 'api')
    {
        $user = $request->attributes->get('user');
        $tenant = $request->attributes->get('tenant');
        $apiKey = $request->attributes->get('api_key');
        $authMethod = $request->attributes->get('auth_method');

        // Determine rate limit key and limits based on context
        $rateLimitKey = $this->buildRateLimitKey($request, $user, $tenant, $apiKey, $authMethod);
        $limits = $this->getRateLimits($limiter, $user, $tenant, $apiKey, $authMethod);

        // Check each rate limit tier
        foreach ($limits as $limitName => $config) {
            $key = "{$rateLimitKey}:{$limitName}";
            $maxAttempts = $config['max_attempts'];
            $decayMinutes = $config['decay_minutes'];

            if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                $retryAfter = RateLimiter::availableIn($key);

                // Track rate limit exceeded event
                $this->logRateLimitExceeded($request, $user, $tenant, $limitName, $retryAfter);

                return response()->json([
                    'error' => 'Too Many Requests',
                    'message' => "Rate limit exceeded for {$limitName}",
                    'retry_after' => $retryAfter,
                    'limit' => $maxAttempts,
                    'window' => "{$decayMinutes} minutes",
                    'reset_at' => now()->addSeconds($retryAfter)->toISOString(),
                ], 429, [
                    'X-RateLimit-Limit' => $maxAttempts,
                    'X-RateLimit-Remaining' => 0,
                    'X-RateLimit-Reset' => now()->addSeconds($retryAfter)->timestamp,
                    'Retry-After' => $retryAfter,
                ]);
            }

            // Increment attempt count
            RateLimiter::hit($key, $decayMinutes * 60);
        }

        $response = $next($request);

        // Add rate limit headers to response
        $this->addRateLimitHeaders($response, $rateLimitKey, $limits);

        return $response;
    }

    protected function buildRateLimitKey(Request $request, $user, $tenant, $apiKey, string $authMethod): string
    {
        $parts = [];

        // Base identifier
        if ($apiKey) {
            $parts[] = "api_key:{$apiKey->id}";
        } elseif ($user) {
            $parts[] = "user:{$user->id}";
        } else {
            $parts[] = "ip:{$request->ip()}";
        }

        // Tenant context
        if ($tenant) {
            $parts[] = "tenant:{$tenant->id}";
        }

        // Endpoint context
        $parts[] = "endpoint:" . $this->getEndpointIdentifier($request);

        return implode('|', $parts);
    }

    protected function getEndpointIdentifier(Request $request): string
    {
        $path = $request->path();

        // GraphQL endpoint
        if (str_contains($path, 'graphql')) {
            $query = $request->input('query', '');
            if (preg_match('/^(?:query|mutation|subscription)\s+(\w+)/', $query, $matches)) {
                return "graphql:{$matches[1]}";
            }
            return 'graphql:unknown';
        }

        // REST API endpoint
        if (str_starts_with($path, 'api/')) {
            $segments = explode('/', $path);
            if (count($segments) >= 3) {
                return "rest:{$segments[1]}:{$segments[2]}";
            }
            return 'rest:'.($segments[1] ?? 'unknown');
        }

        return 'web:' . str_replace('/', ':', $path);
    }

    protected function getRateLimits(string $limiter, $user, $tenant, $apiKey, string $authMethod): array
    {
        $baseLimits = config("two-factor.rate_limits.{$limiter}", [
            'per_minute' => ['max_attempts' => 60, 'decay_minutes' => 1],
            'per_hour' => ['max_attempts' => 1000, 'decay_minutes' => 60],
            'per_day' => ['max_attempts' => 10000, 'decay_minutes' => 1440],
        ]);

        // Adjust limits based on authentication method
        $multiplier = match ($authMethod) {
            'api_key' => $apiKey->rate_limit_multiplier ?? 1.0,
            'jwt' => 1.0,
            'session' => 0.5, // More restrictive for session-based requests
            default => 0.25, // Most restrictive for unauthenticated requests
        };

        // Apply tenant-specific limits
        if ($tenant && $tenant->limits) {
            $tenantLimits = json_decode($tenant->limits, true);
            if (isset($tenantLimits['rate_limits'])) {
                $multiplier *= $tenantLimits['rate_limits']['multiplier'] ?? 1.0;
            }
        }

        // Apply multiplier to all limits
        $adjustedLimits = [];
        foreach ($baseLimits as $name => $config) {
            $adjustedLimits[$name] = [
                'max_attempts' => (int) floor($config['max_attempts'] * $multiplier),
                'decay_minutes' => $config['decay_minutes'],
            ];
        }

        return $adjustedLimits;
    }

    protected function addRateLimitHeaders($response, string $rateLimitKey, array $limits): void
    {
        // Add headers for the most restrictive limit (per_minute)
        if (isset($limits['per_minute'])) {
            $key = "{$rateLimitKey}:per_minute";
            $limit = $limits['per_minute']['max_attempts'];
            $remaining = max(0, $limit - RateLimiter::attempts($key));
            $resetAt = Cache::get($key . ':timer', now()->addMinute());

            $response->headers->set('X-RateLimit-Limit', $limit);
            $response->headers->set('X-RateLimit-Remaining', $remaining);
            $response->headers->set('X-RateLimit-Reset', $resetAt->timestamp);
        }
    }

    protected function logRateLimitExceeded(Request $request, $user, $tenant, string $limitName, int $retryAfter): void
    {
        event(new RateLimitExceeded([
            'user_id' => $user?->id,
            'tenant_id' => $tenant?->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'endpoint' => $this->getEndpointIdentifier($request),
            'limit_name' => $limitName,
            'retry_after' => $retryAfter,
            'request_data' => [
                'method' => $request->method(),
                'path' => $request->path(),
                'query' => $request->query(),
            ],
        ]));
    }
}