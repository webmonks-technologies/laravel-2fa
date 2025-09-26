<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Models\Webhook;
use WebMonks\Laravel2FA\Models\WebhookEvent;
use WebMonks\Laravel2FA\Jobs\ProcessWebhookEvent;
use WebMonks\Laravel2FA\Events\WebhookTriggered;

class WebhookService
{
    public function triggerWebhooks(string $eventType, array $payload, string $tenantId): void
    {
        $webhooks = Webhook::where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->whereJsonContains('event_types', $eventType)
            ->get();

        foreach ($webhooks as $webhook) {
            $this->queueWebhookEvent($webhook, $eventType, $payload);
        }
    }

    public function queueWebhookEvent(Webhook $webhook, string $eventType, array $payload): WebhookEvent
    {
        // Create webhook event record
        $webhookEvent = WebhookEvent::create([
            'webhook_id' => $webhook->id,
            'event_type' => $eventType,
            'payload' => $payload,
            'status' => 'pending',
            'attempts' => 0,
            'next_retry_at' => now(),
        ]);

        // Queue the webhook processing
        Queue::push(new ProcessWebhookEvent($webhookEvent));

        return $webhookEvent;
    }

    public function processWebhookEvent(WebhookEvent $webhookEvent): array
    {
        $webhook = $webhookEvent->webhook;

        if (!$webhook || !$webhook->is_active) {
            $webhookEvent->update([
                'status' => 'failed',
                'error_message' => 'Webhook is inactive or deleted',
                'processed_at' => now(),
            ]);

            return ['success' => false, 'error' => 'Webhook inactive'];
        }

        try {
            $result = $this->sendWebhookRequest($webhook, $webhookEvent);

            if ($result['success']) {
                $webhookEvent->update([
                    'status' => 'success',
                    'response_status' => $result['response_code'],
                    'response_headers' => $result['response_headers'] ?? [],
                    'response_body' => $result['response_body'] ?? null,
                    'response_time_ms' => $result['response_time_ms'] ?? null,
                    'processed_at' => now(),
                ]);

                // Update webhook stats
                $webhook->increment('success_count');
                $webhook->update(['last_success_at' => now()]);
            } else {
                $this->handleWebhookFailure($webhookEvent, $result);
            }

            event(new WebhookTriggered($webhook, $webhookEvent, $result));

            return $result;

        } catch (\Exception $e) {
            $this->handleWebhookFailure($webhookEvent, [
                'success' => false,
                'error' => $e->getMessage(),
                'response_code' => null,
            ]);

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function testWebhook(Webhook $webhook): array
    {
        $testPayload = [
            'event_type' => 'webhook.test',
            'timestamp' => now()->toISOString(),
            'test' => true,
            'webhook' => [
                'id' => $webhook->id,
                'name' => $webhook->name,
            ],
            'data' => [
                'message' => 'This is a test webhook event',
                'test_id' => uniqid('test_'),
            ],
        ];

        // Create a temporary webhook event for testing
        $webhookEvent = new WebhookEvent([
            'webhook_id' => $webhook->id,
            'event_type' => 'webhook.test',
            'payload' => $testPayload,
            'status' => 'pending',
            'attempts' => 0,
        ]);

        return $this->sendWebhookRequest($webhook, $webhookEvent);
    }

    protected function sendWebhookRequest(Webhook $webhook, WebhookEvent $webhookEvent): array
    {
        $startTime = microtime(true);

        try {
            // Prepare payload
            $payload = $webhookEvent->payload;
            $payload['webhook_id'] = $webhook->id;
            $payload['event_id'] = $webhookEvent->id;
            $payload['timestamp'] = $webhookEvent->created_at->toISOString();

            // Prepare headers
            $headers = array_merge($webhook->headers ?? [], [
                'Content-Type' => 'application/json',
                'User-Agent' => 'WebMonks-Laravel2FA-Webhook/1.0',
                'X-Webhook-Signature' => $this->generateSignature($payload, $webhook->secret),
                'X-Webhook-Event' => $webhookEvent->event_type,
                'X-Webhook-Id' => $webhookEvent->id,
                'X-Webhook-Timestamp' => $webhookEvent->created_at->timestamp,
            ]);

            // Send HTTP request
            $response = Http::withHeaders($headers)
                ->timeout($webhook->timeout_seconds)
                ->when($webhook->method === 'GET', function ($http) use ($payload) {
                    return $http->get($webhook->url, $payload);
                })
                ->when($webhook->method === 'POST', function ($http) use ($webhook, $payload) {
                    return $http->post($webhook->url, $payload);
                })
                ->when($webhook->method === 'PUT', function ($http) use ($webhook, $payload) {
                    return $http->put($webhook->url, $payload);
                })
                ->when($webhook->method === 'PATCH', function ($http) use ($webhook, $payload) {
                    return $http->patch($webhook->url, $payload);
                });

            $responseTime = (microtime(true) - $startTime) * 1000;

            $success = $response->successful();

            return [
                'success' => $success,
                'response_code' => $response->status(),
                'response_headers' => $response->headers(),
                'response_body' => $response->body(),
                'response_time_ms' => round($responseTime, 2),
            ];

        } catch (\Exception $e) {
            $responseTime = (microtime(true) - $startTime) * 1000;

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'response_code' => null,
                'response_time_ms' => round($responseTime, 2),
            ];
        }
    }

    protected function handleWebhookFailure(WebhookEvent $webhookEvent, array $result): void
    {
        $webhook = $webhookEvent->webhook;
        $attempts = $webhookEvent->attempts + 1;

        $webhookEvent->update([
            'attempts' => $attempts,
            'response_status' => $result['response_code'] ?? null,
            'response_headers' => $result['response_headers'] ?? [],
            'response_body' => $result['response_body'] ?? null,
            'response_time_ms' => $result['response_time_ms'] ?? null,
            'error_message' => $result['error'] ?? 'Unknown error',
            'last_attempted_at' => now(),
        ]);

        // Update webhook failure stats
        $webhook->increment('failure_count');
        $webhook->update(['last_failure_at' => now()]);

        // Check if we should retry
        if ($attempts < $webhook->max_retries) {
            $delay = $this->calculateRetryDelay($attempts, $webhook->retry_delay_seconds);

            $webhookEvent->update([
                'status' => 'retrying',
                'next_retry_at' => now()->addSeconds($delay),
            ]);

            // Queue retry
            Queue::later($delay, new ProcessWebhookEvent($webhookEvent));

            Log::info("Webhook event {$webhookEvent->id} scheduled for retry {$attempts}/{$webhook->max_retries} in {$delay} seconds");
        } else {
            $webhookEvent->update([
                'status' => 'failed',
                'processed_at' => now(),
            ]);

            Log::error("Webhook event {$webhookEvent->id} failed after {$attempts} attempts: " . ($result['error'] ?? 'Unknown error'));

            // Disable webhook if it has too many consecutive failures
            $this->checkWebhookHealth($webhook);
        }
    }

    protected function generateSignature(array $payload, string $secret): string
    {
        $jsonPayload = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return 'sha256=' . hash_hmac('sha256', $jsonPayload, $secret);
    }

    protected function calculateRetryDelay(int $attempt, int $baseDelay): int
    {
        // Exponential backoff with jitter
        $exponentialDelay = $baseDelay * pow(2, $attempt - 1);
        $maxDelay = 3600; // Max 1 hour
        $delayWithJitter = min($exponentialDelay, $maxDelay) + random_int(0, 30);

        return $delayWithJitter;
    }

    protected function checkWebhookHealth(Webhook $webhook): void
    {
        $recentFailures = WebhookEvent::where('webhook_id', $webhook->id)
            ->where('created_at', '>', now()->subHours(24))
            ->where('status', 'failed')
            ->count();

        $recentTotal = WebhookEvent::where('webhook_id', $webhook->id)
            ->where('created_at', '>', now()->subHours(24))
            ->count();

        // Disable webhook if failure rate > 90% and at least 10 attempts
        if ($recentTotal >= 10 && ($recentFailures / $recentTotal) > 0.9) {
            $webhook->update([
                'is_active' => false,
                'disabled_at' => now(),
                'disabled_reason' => 'Automatically disabled due to high failure rate',
            ]);

            Log::warning("Webhook {$webhook->id} automatically disabled due to high failure rate: {$recentFailures}/{$recentTotal}");
        }
    }
}