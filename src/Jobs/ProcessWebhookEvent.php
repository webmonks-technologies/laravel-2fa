<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Models\WebhookEvent;
use WebMonks\Laravel2FA\Services\WebhookService;

class ProcessWebhookEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1; // Retries are handled by the webhook service
    public int $timeout = 120; // 2 minutes timeout
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public WebhookEvent $webhookEvent
    ) {
        // Set queue priority based on event type
        $this->onQueue($this->determineQueue($webhookEvent->event_type));
    }

    public function handle(WebhookService $webhookService): void
    {
        // Check if webhook event still exists and is pending/retrying
        if (!$this->webhookEvent->exists || !in_array($this->webhookEvent->status, ['pending', 'retrying'])) {
            Log::info("Webhook event {$this->webhookEvent->id} is no longer pending/retrying, skipping");
            return;
        }

        // Check if it's time to process (for retries)
        if ($this->webhookEvent->next_retry_at && $this->webhookEvent->next_retry_at->isFuture()) {
            Log::info("Webhook event {$this->webhookEvent->id} retry scheduled for later, re-queuing");
            $this->release((int) abs($this->webhookEvent->next_retry_at->diffInSeconds(now())));
            return;
        }

        Log::info("Processing webhook event {$this->webhookEvent->id} for event type {$this->webhookEvent->event_type}");

        try {
            $result = $webhookService->processWebhookEvent($this->webhookEvent);

            if ($result['success']) {
                Log::info("Webhook event {$this->webhookEvent->id} processed successfully");
            } else {
                Log::warning("Webhook event {$this->webhookEvent->id} failed: " . ($result['error'] ?? 'Unknown error'));
            }

        } catch (\Exception $e) {
            Log::error("Failed to process webhook event {$this->webhookEvent->id}: " . $e->getMessage(), [
                'exception' => $e,
                'webhook_event_id' => $this->webhookEvent->id,
                'event_type' => $this->webhookEvent->event_type,
            ]);

            // Mark as failed if we couldn't even attempt processing
            $this->webhookEvent->update([
                'status' => 'failed',
                'error_message' => 'Job processing failed: ' . $e->getMessage(),
                'processed_at' => now(),
            ]);

            throw $e;
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("Webhook event job {$this->webhookEvent->id} failed permanently", [
            'exception' => $exception,
            'webhook_event_id' => $this->webhookEvent->id,
            'event_type' => $this->webhookEvent->event_type,
        ]);

        // Update webhook event status
        $this->webhookEvent->update([
            'status' => 'failed',
            'error_message' => 'Job failed: ' . $exception->getMessage(),
            'processed_at' => now(),
        ]);
    }

    protected function determineQueue(string $eventType): string
    {
        // High priority events
        $highPriorityEvents = [
            'two_factor.failed',
            'api_key.revoked',
            'security.breach',
            'user.locked',
        ];

        // Low priority events
        $lowPriorityEvents = [
            'analytics.updated',
            'usage.tracked',
            'report.generated',
        ];

        if (in_array($eventType, $highPriorityEvents)) {
            return 'webhooks-high';
        }

        if (in_array($eventType, $lowPriorityEvents)) {
            return 'webhooks-low';
        }

        return 'webhooks-default';
    }

    public function tags(): array
    {
        return [
            'webhook_event:' . $this->webhookEvent->id,
            'webhook:' . $this->webhookEvent->webhook_id,
            'event_type:' . $this->webhookEvent->event_type,
            'tenant:' . $this->webhookEvent->webhook->tenant_id,
        ];
    }
}