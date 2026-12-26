<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Controllers\Api\V2;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use WebMonks\Laravel2FA\Models\Webhook;
use WebMonks\Laravel2FA\Models\WebhookEvent;
use WebMonks\Laravel2FA\Services\WebhookService;
use WebMonks\Laravel2FA\Http\Resources\V2\WebhookResource;
use WebMonks\Laravel2FA\Http\Resources\V2\WebhookCollection;
use WebMonks\Laravel2FA\Http\Resources\V2\WebhookEventResource;
use WebMonks\Laravel2FA\Http\Requests\V2\CreateWebhookRequest;
use WebMonks\Laravel2FA\Http\Requests\V2\UpdateWebhookRequest;
use WebMonks\Laravel2FA\Events\WebhookCreated;
use WebMonks\Laravel2FA\Events\WebhookUpdated;
use WebMonks\Laravel2FA\Events\WebhookDeleted;
use League\Fractal\Manager;
use League\Fractal\Resource\Item;
use League\Fractal\Resource\Collection;
use League\Fractal\Pagination\IlluminatePaginatorAdapter;

class WebhookController extends Controller
{
    public function __construct(
        protected Manager $fractal,
        protected WebhookService $webhookService
    ) {
        $this->middleware('auth:api');
        $this->middleware('role:admin,webhook-manager')->except(['index', 'show', 'events']);
    }

    /**
     * List webhooks
     *
     * @group Webhook Management
     * @authenticated
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->attributes->get('user');
        $tenant = $request->attributes->get('tenant');

        $query = Webhook::where('tenant_id', $tenant->id);

        // Apply filters
        if ($request->has('is_active')) {
            $query->where('is_active', (bool) $request->get('is_active'));
        }

        if ($request->has('event_types')) {
            $eventTypes = explode(',', $request->get('event_types'));
            $query->whereJsonContains('event_types', $eventTypes);
        }

        // Sort by creation date (newest first)
        $query->orderBy('created_at', 'desc');

        // Paginate results
        $perPage = min((int) $request->get('per_page', 15), 100);
        $webhooks = $query->with(['user', 'tenant'])->paginate($perPage);

        $resource = new Collection($webhooks->items(), new WebhookResource());
        $resource->setPaginator(new IlluminatePaginatorAdapter($webhooks));

        $data = $this->fractal->createData($resource)->toArray();

        return response()->json([
            'data' => $data['data'],
            'meta' => [
                'pagination' => $data['meta']['pagination'],
                'total_active' => $query->where('is_active', true)->count(),
                'total_inactive' => $query->where('is_active', false)->count(),
                'available_events' => $this->getAvailableEventTypes(),
            ],
            'links' => $this->buildLinks($request, 'index'),
        ]);
    }

    /**
     * Create new webhook
     *
     * @group Webhook Management
     * @authenticated
     */
    public function store(CreateWebhookRequest $request): JsonResponse
    {
        $user = $request->attributes->get('user');
        $tenant = $request->attributes->get('tenant');
        $validated = $request->validated();

        try {
            // Generate webhook secret
            $secret = $this->generateWebhookSecret();

            $webhook = Webhook::create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'url' => $validated['url'],
                'method' => $validated['method'] ?? 'POST',
                'event_types' => $validated['event_types'],
                'headers' => $validated['headers'] ?? [],
                'secret' => $secret,
                'timeout_seconds' => $validated['timeout_seconds'] ?? 30,
                'max_retries' => $validated['max_retries'] ?? 3,
                'retry_delay_seconds' => $validated['retry_delay_seconds'] ?? 60,
                'is_active' => $validated['is_active'] ?? true,
                'user_id' => $user->id,
                'tenant_id' => $tenant->id,
            ]);

            // Test webhook if requested
            if ($validated['test_webhook'] ?? false) {
                $testResult = $this->webhookService->testWebhook($webhook);
                $webhook->update([
                    'last_test_at' => now(),
                    'last_test_status' => $testResult['success'] ? 'success' : 'failed',
                    'last_test_response' => $testResult['response'] ?? null,
                ]);
            }

            event(new WebhookCreated($webhook, $user, [
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]));

            $resource = new Item($webhook, new WebhookResource());
            $data = $this->fractal->createData($resource)->toArray();

            return response()->json([
                'data' => array_merge($data['data'], [
                    'secret' => $secret, // Only returned once during creation
                ]),
                'meta' => [
                    'message' => 'Webhook created successfully',
                    'warning' => 'Store the webhook secret securely. It will not be shown again.',
                    'test_result' => $testResult ?? null,
                ],
                'links' => $this->buildLinks($request, 'show', ['id' => $webhook->id]),
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to create webhook',
                'details' => $e->getMessage(),
                'links' => $this->buildLinks($request, 'store'),
            ], 400);
        }
    }

    /**
     * Show webhook details
     *
     * @group Webhook Management
     * @authenticated
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');

        $webhook = Webhook::where('tenant_id', $tenant->id)
            ->with(['user', 'tenant'])
            ->findOrFail($id);

        $resource = new Item($webhook, new WebhookResource());
        $data = $this->fractal->createData($resource)->toArray();

        // Get recent events
        $recentEvents = WebhookEvent::where('webhook_id', $webhook->id)
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        $eventsResource = new Collection($recentEvents, new WebhookEventResource());
        $eventsData = $this->fractal->createData($eventsResource)->toArray();

        return response()->json([
            'data' => $data['data'],
            'meta' => [
                'statistics' => [
                    'total_events' => $webhook->events()->count(),
                    'successful_events' => $webhook->events()->where('status', 'success')->count(),
                    'failed_events' => $webhook->events()->where('status', 'failed')->count(),
                    'pending_events' => $webhook->events()->where('status', 'pending')->count(),
                ],
                'recent_events' => $eventsData['data'],
            ],
            'links' => $this->buildLinks($request, 'show', ['id' => $webhook->id]),
        ]);
    }

    /**
     * Update webhook
     *
     * @group Webhook Management
     * @authenticated
     */
    public function update(UpdateWebhookRequest $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('user');
        $tenant = $request->attributes->get('tenant');
        $validated = $request->validated();

        $webhook = Webhook::where('tenant_id', $tenant->id)->findOrFail($id);

        try {
            $webhook->update([
                'name' => $validated['name'] ?? $webhook->name,
                'description' => $validated['description'] ?? $webhook->description,
                'url' => $validated['url'] ?? $webhook->url,
                'method' => $validated['method'] ?? $webhook->method,
                'event_types' => $validated['event_types'] ?? $webhook->event_types,
                'headers' => $validated['headers'] ?? $webhook->headers,
                'timeout_seconds' => $validated['timeout_seconds'] ?? $webhook->timeout_seconds,
                'max_retries' => $validated['max_retries'] ?? $webhook->max_retries,
                'retry_delay_seconds' => $validated['retry_delay_seconds'] ?? $webhook->retry_delay_seconds,
                'is_active' => $validated['is_active'] ?? $webhook->is_active,
            ]);

            // Test webhook if requested
            $testResult = null;
            if ($validated['test_webhook'] ?? false) {
                $testResult = $this->webhookService->testWebhook($webhook);
                $webhook->update([
                    'last_test_at' => now(),
                    'last_test_status' => $testResult['success'] ? 'success' : 'failed',
                    'last_test_response' => $testResult['response'] ?? null,
                ]);
            }

            event(new WebhookUpdated($webhook, $user, [
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'updated_fields' => array_keys($validated),
            ]));

            $resource = new Item($webhook->fresh(), new WebhookResource());
            $data = $this->fractal->createData($resource)->toArray();

            return response()->json([
                'data' => $data['data'],
                'meta' => [
                    'message' => 'Webhook updated successfully',
                    'updated_fields' => array_keys($validated),
                    'test_result' => $testResult,
                ],
                'links' => $this->buildLinks($request, 'show', ['id' => $webhook->id]),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to update webhook',
                'details' => $e->getMessage(),
                'links' => $this->buildLinks($request, 'update', ['id' => $webhook->id]),
            ], 400);
        }
    }

    /**
     * Test webhook
     *
     * @group Webhook Management
     * @authenticated
     */
    public function test(Request $request, string $id): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');

        $webhook = Webhook::where('tenant_id', $tenant->id)->findOrFail($id);

        try {
            $result = $this->webhookService->testWebhook($webhook);

            $webhook->update([
                'last_test_at' => now(),
                'last_test_status' => $result['success'] ? 'success' : 'failed',
                'last_test_response' => $result['response'] ?? null,
            ]);

            return response()->json([
                'data' => [
                    'test_successful' => $result['success'],
                    'response_code' => $result['response_code'] ?? null,
                    'response_time_ms' => $result['response_time_ms'] ?? null,
                    'response_headers' => $result['response_headers'] ?? null,
                    'response_body' => $result['response_body'] ?? null,
                    'error_message' => $result['error'] ?? null,
                    'tested_at' => now()->toISOString(),
                ],
                'meta' => [
                    'message' => $result['success'] ? 'Webhook test successful' : 'Webhook test failed',
                ],
                'links' => $this->buildLinks($request, 'show', ['id' => $webhook->id]),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to test webhook',
                'details' => $e->getMessage(),
                'links' => $this->buildLinks($request, 'test', ['id' => $webhook->id]),
            ], 400);
        }
    }

    /**
     * Get webhook events
     *
     * @group Webhook Management
     * @authenticated
     */
    public function events(Request $request, string $id): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');

        $webhook = Webhook::where('tenant_id', $tenant->id)->findOrFail($id);

        $query = WebhookEvent::where('webhook_id', $webhook->id);

        // Apply filters
        if ($request->has('status')) {
            $query->where('status', $request->get('status'));
        }

        if ($request->has('event_type')) {
            $query->where('event_type', $request->get('event_type'));
        }

        // Sort by creation date (newest first)
        $query->orderBy('created_at', 'desc');

        // Paginate results
        $perPage = min((int) $request->get('per_page', 15), 100);
        $events = $query->paginate($perPage);

        $resource = new Collection($events->items(), new WebhookEventResource());
        $resource->setPaginator(new IlluminatePaginatorAdapter($events));

        $data = $this->fractal->createData($resource)->toArray();

        return response()->json([
            'data' => $data['data'],
            'meta' => [
                'pagination' => $data['meta']['pagination'],
                'webhook' => [
                    'id' => $webhook->id,
                    'name' => $webhook->name,
                    'url' => $webhook->url,
                ],
            ],
            'links' => $this->buildLinks($request, 'events', ['id' => $webhook->id]),
        ]);
    }

    /**
     * Delete webhook
     *
     * @group Webhook Management
     * @authenticated
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('user');
        $tenant = $request->attributes->get('tenant');

        $webhook = Webhook::where('tenant_id', $tenant->id)->findOrFail($id);

        try {
            $webhook->delete();

            event(new WebhookDeleted($webhook, $user, [
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]));

            return response()->json([
                'data' => [
                    'deleted' => true,
                    'deleted_at' => now()->toISOString(),
                ],
                'meta' => [
                    'message' => 'Webhook deleted successfully',
                ],
                'links' => $this->buildLinks($request, 'index'),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Bad Request',
                'message' => 'Failed to delete webhook',
                'details' => $e->getMessage(),
                'links' => $this->buildLinks($request, 'destroy', ['id' => $webhook->id]),
            ], 400);
        }
    }

    protected function generateWebhookSecret(): string
    {
        return 'whsec_' . bin2hex(random_bytes(32));
    }

    protected function getAvailableEventTypes(): array
    {
        return [
            'two_factor.enabled' => 'Two-factor authentication enabled',
            'two_factor.disabled' => 'Two-factor authentication disabled',
            'two_factor.verified' => 'Two-factor authentication verified',
            'two_factor.failed' => 'Two-factor authentication failed',
            'recovery_code.used' => 'Recovery code used',
            'webauthn.registered' => 'WebAuthn credential registered',
            'webauthn.removed' => 'WebAuthn credential removed',
            'api_key.created' => 'API key created',
            'api_key.revoked' => 'API key revoked',
            'api_key.rotated' => 'API key rotated',
            'user.login' => 'User logged in',
            'user.logout' => 'User logged out',
            'tenant.updated' => 'Tenant settings updated',
        ];
    }

    protected function buildLinks(Request $request, string $action, array $params = []): array
    {
        $baseUrl = $request->getSchemeAndHttpHost() . '/api/v2/webhooks';

        $links = [
            'self' => $baseUrl,
            'index' => $baseUrl,
            'store' => $baseUrl,
        ];

        if (isset($params['id'])) {
            $links['show'] = $baseUrl . '/' . $params['id'];
            $links['update'] = $baseUrl . '/' . $params['id'];
            $links['test'] = $baseUrl . '/' . $params['id'] . '/test';
            $links['events'] = $baseUrl . '/' . $params['id'] . '/events';
            $links['destroy'] = $baseUrl . '/' . $params['id'];
        }

        // Set self link
        if (isset($links[$action])) {
            $links['self'] = $links[$action];
        }

        return $links;
    }
}