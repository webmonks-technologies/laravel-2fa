<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Controllers\Api\V2;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use WebMonks\Laravel2FA\Models\ApiKey;
use WebMonks\Laravel2FA\Http\Resources\V2\ApiKeyResource;
use WebMonks\Laravel2FA\Http\Resources\V2\ApiKeyCollection;
use WebMonks\Laravel2FA\Http\Requests\V2\CreateApiKeyRequest;
use WebMonks\Laravel2FA\Http\Requests\V2\UpdateApiKeyRequest;
use WebMonks\Laravel2FA\Events\ApiKeyCreated;
use WebMonks\Laravel2FA\Events\ApiKeyRevoked;
use WebMonks\Laravel2FA\Events\ApiKeyRotated;
use League\Fractal\Manager;
use League\Fractal\Resource\Item;
use League\Fractal\Resource\Collection;
use League\Fractal\Pagination\IlluminatePaginatorAdapter;

class ApiKeyController extends Controller
{
    public function __construct(protected Manager $fractal)
    {
        $this->middleware('auth:api');
        $this->middleware('role:admin,api-manager')->except(['index', 'show']);
    }

    /**
     * List API keys
     *
     * @group API Key Management
     * @authenticated
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->attributes->get('user');
        $tenant = $request->attributes->get('tenant');

        $query = ApiKey::where('tenant_id', $tenant->id);

        // Users can only see their own keys unless they have admin role
        if (!$user->hasRole(['admin', 'api-manager'])) {
            $query->where('user_id', $user->id);
        }

        // Apply filters
        if ($request->has('status')) {
            $query->where('status', $request->get('status'));
        }

        if ($request->has('user_id') && $user->hasRole(['admin', 'api-manager'])) {
            $query->where('user_id', $request->get('user_id'));
        }

        // Sort by creation date (newest first)
        $query->orderBy('created_at', 'desc');

        // Paginate results
        $perPage = min((int) $request->get('per_page', 15), 100);
        $apiKeys = $query->with(['user', 'tenant'])->paginate($perPage);

        $resource = new Collection($apiKeys->items(), new ApiKeyResource());
        $resource->setPaginator(new IlluminatePaginatorAdapter($apiKeys));

        $data = $this->fractal->createData($resource)->toArray();

        return response()->json([
            'data' => $data['data'],
            'meta' => [
                'pagination' => $data['meta']['pagination'],
                'total_active' => $query->where('status', 'active')->count(),
                'total_revoked' => $query->where('status', 'revoked')->count(),
            ],
            'links' => $this->buildLinks($request, 'index'),
        ]);
    }

    /**
     * Create new API key
     *
     * @group API Key Management
     * @authenticated
     */
    public function store(CreateApiKeyRequest $request): JsonResponse
    {
        $user = $request->attributes->get('user');
        $tenant = $request->attributes->get('tenant');
        $validated = $request->validated();

        // Generate API key
        $keyValue = $this->generateApiKey();
        $keyHash = hash('sha256', $keyValue);

        try {
            $apiKey = ApiKey::create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'user_id' => $validated['user_id'] ?? $user->id,
                'tenant_id' => $tenant->id,
                'key_hash' => $keyHash,
                'permissions' => $validated['permissions'] ?? [],
                'rate_limit_multiplier' => $validated['rate_limit_multiplier'] ?? 1.0,
                'expires_at' => isset($validated['expires_days'])
                    ? now()->addDays($validated['expires_days'])
                    : null,
                'allowed_ips' => $validated['allowed_ips'] ?? null,
                'allowed_origins' => $validated['allowed_origins'] ?? null,
                'status' => 'active',
                'created_by' => $user->id,
            ]);

            event(new ApiKeyCreated($apiKey, $user, [
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]));

            $resource = new Item($apiKey, new ApiKeyResource());
            $data = $this->fractal->createData($resource)->toArray();

            return response()->json([
                'data' => array_merge($data['data'], [
                    'key' => $keyValue, // Only returned once during creation
                ]),
                'meta' => [
                    'message' => 'API key created successfully',
                    'warning' => 'Store this key securely. It will not be shown again.',
                    'expires_at' => $apiKey->expires_at?->toISOString(),
                ],
                'links' => $this->buildLinks($request, 'show', ['id' => $apiKey->id]),
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to create API key',
                'details' => $e->getMessage(),
                'links' => $this->buildLinks($request, 'store'),
            ], 400);
        }
    }

    /**
     * Show API key details
     *
     * @group API Key Management
     * @authenticated
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('user');
        $tenant = $request->attributes->get('tenant');

        $query = ApiKey::where('tenant_id', $tenant->id);

        // Users can only see their own keys unless they have admin role
        if (!$user->hasRole(['admin', 'api-manager'])) {
            $query->where('user_id', $user->id);
        }

        $apiKey = $query->with(['user', 'tenant'])->findOrFail($id);

        $resource = new Item($apiKey, new ApiKeyResource());
        $data = $this->fractal->createData($resource)->toArray();

        return response()->json([
            'data' => $data['data'],
            'meta' => [
                'usage_stats' => [
                    'total_requests' => $apiKey->usage_count,
                    'last_used' => $apiKey->last_used_at?->toISOString(),
                    'last_ip' => $apiKey->last_used_ip,
                ],
            ],
            'links' => $this->buildLinks($request, 'show', ['id' => $apiKey->id]),
        ]);
    }

    /**
     * Update API key
     *
     * @group API Key Management
     * @authenticated
     */
    public function update(UpdateApiKeyRequest $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('user');
        $tenant = $request->attributes->get('tenant');
        $validated = $request->validated();

        $apiKey = ApiKey::where('tenant_id', $tenant->id)->findOrFail($id);

        try {
            $apiKey->update([
                'name' => $validated['name'] ?? $apiKey->name,
                'description' => $validated['description'] ?? $apiKey->description,
                'permissions' => $validated['permissions'] ?? $apiKey->permissions,
                'rate_limit_multiplier' => $validated['rate_limit_multiplier'] ?? $apiKey->rate_limit_multiplier,
                'allowed_ips' => $validated['allowed_ips'] ?? $apiKey->allowed_ips,
                'allowed_origins' => $validated['allowed_origins'] ?? $apiKey->allowed_origins,
                'updated_by' => $user->id,
            ]);

            $resource = new Item($apiKey->fresh(), new ApiKeyResource());
            $data = $this->fractal->createData($resource)->toArray();

            return response()->json([
                'data' => $data['data'],
                'meta' => [
                    'message' => 'API key updated successfully',
                    'updated_fields' => array_keys($validated),
                ],
                'links' => $this->buildLinks($request, 'show', ['id' => $apiKey->id]),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to update API key',
                'details' => $e->getMessage(),
                'links' => $this->buildLinks($request, 'update', ['id' => $apiKey->id]),
            ], 400);
        }
    }

    /**
     * Rotate API key
     *
     * @group API Key Management
     * @authenticated
     */
    public function rotate(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('user');
        $tenant = $request->attributes->get('tenant');

        $apiKey = ApiKey::where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->findOrFail($id);

        try {
            // Generate new key
            $newKeyValue = $this->generateApiKey();
            $newKeyHash = hash('sha256', $newKeyValue);

            // Update the key
            $apiKey->update([
                'key_hash' => $newKeyHash,
                'rotated_at' => now(),
                'rotated_by' => $user->id,
                'rotation_count' => $apiKey->rotation_count + 1,
            ]);

            event(new ApiKeyRotated($apiKey, $user, [
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'rotation_count' => $apiKey->rotation_count,
            ]));

            $resource = new Item($apiKey, new ApiKeyResource());
            $data = $this->fractal->createData($resource)->toArray();

            return response()->json([
                'data' => array_merge($data['data'], [
                    'key' => $newKeyValue, // Only returned once during rotation
                ]),
                'meta' => [
                    'message' => 'API key rotated successfully',
                    'warning' => 'Update your applications with the new key. The old key is no longer valid.',
                    'rotation_count' => $apiKey->rotation_count,
                    'rotated_at' => $apiKey->rotated_at->toISOString(),
                ],
                'links' => $this->buildLinks($request, 'show', ['id' => $apiKey->id]),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to rotate API key',
                'details' => $e->getMessage(),
                'links' => $this->buildLinks($request, 'rotate', ['id' => $apiKey->id]),
            ], 400);
        }
    }

    /**
     * Revoke API key
     *
     * @group API Key Management
     * @authenticated
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('user');
        $tenant = $request->attributes->get('tenant');

        $apiKey = ApiKey::where('tenant_id', $tenant->id)->findOrFail($id);

        if ($apiKey->status === 'revoked') {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'API key is already revoked',
                'links' => $this->buildLinks($request, 'show', ['id' => $apiKey->id]),
            ], 400);
        }

        try {
            $apiKey->update([
                'status' => 'revoked',
                'revoked_at' => now(),
                'revoked_by' => $user->id,
                'revoked_reason' => $request->get('reason', 'User requested'),
            ]);

            event(new ApiKeyRevoked($apiKey, $user, [
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'reason' => $apiKey->revoked_reason,
            ]));

            return response()->json([
                'data' => [
                    'revoked' => true,
                    'revoked_at' => $apiKey->revoked_at->toISOString(),
                    'reason' => $apiKey->revoked_reason,
                ],
                'meta' => [
                    'message' => 'API key revoked successfully',
                ],
                'links' => $this->buildLinks($request, 'index'),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to revoke API key',
                'details' => $e->getMessage(),
                'links' => $this->buildLinks($request, 'destroy', ['id' => $apiKey->id]),
            ], 400);
        }
    }

    protected function generateApiKey(): string
    {
        return 'wm2fa_' . Str::random(40);
    }

    protected function buildLinks(Request $request, string $action, array $params = []): array
    {
        $baseUrl = $request->getSchemeAndHttpHost() . '/api/v2/api-keys';

        $links = [
            'self' => $baseUrl,
            'index' => $baseUrl,
            'store' => $baseUrl,
        ];

        if (isset($params['id'])) {
            $links['show'] = $baseUrl . '/' . $params['id'];
            $links['update'] = $baseUrl . '/' . $params['id'];
            $links['rotate'] = $baseUrl . '/' . $params['id'] . '/rotate';
            $links['destroy'] = $baseUrl . '/' . $params['id'];
        }

        // Set self link
        if (isset($links[$action])) {
            $links['self'] = $links[$action];
        }

        return $links;
    }
}