<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Jobs;

use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Managers\SmsProviderManager;

/**
 * High-performance batch job for sending SMS notifications.
 */
class BatchSmsNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, Batchable;

    public int $tries = 3;
    public int $maxExceptions = 2;
    public int $backoff = 5;
    public int $timeout = 300; // 5 minutes

    protected array $notifications;
    protected array $options;

    /**
     * Create a new job instance.
     */
    public function __construct(array $notifications, array $options = [])
    {
        $this->notifications = $notifications;
        $this->options = $options;

        // Configure queue and connection
        $this->onQueue($options['queue'] ?? 'sms');
        if (isset($options['delay'])) {
            $this->delay($options['delay']);
        }
    }

    /**
     * Execute the job with optimized batch processing.
     */
    public function handle(SmsProviderManager $smsManager): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $startTime = microtime(true);
        $results = ['success' => 0, 'failed' => 0, 'errors' => []];

        try {
            // Process notifications in optimized batches
            $batchSize = $this->options['batch_size'] ?? 10;
            $chunks = array_chunk($this->notifications, $batchSize, true);

            foreach ($chunks as $chunkIndex => $chunk) {
                if ($this->batch()?->cancelled()) {
                    break;
                }

                $chunkResults = $this->processChunk($smsManager, $chunk, $chunkIndex);
                $results['success'] += $chunkResults['success'];
                $results['failed'] += $chunkResults['failed'];
                $results['errors'] = array_merge($results['errors'], $chunkResults['errors']);

                // Update batch progress
                if ($this->batch()) {
                    $this->batch()->increment('processed', count($chunk));
                }

                // Rate limiting between chunks
                if (isset($this->options['rate_limit_ms']) && $this->options['rate_limit_ms'] > 0) {
                    usleep($this->options['rate_limit_ms'] * 1000);
                }
            }

            $duration = microtime(true) - $startTime;

            // Log performance metrics
            $this->logPerformanceMetrics($results, $duration);

        } catch (\Throwable $e) {
            Log::error('Batch SMS job failed', [
                'job_id' => $this->job?->getJobId(),
                'batch_id' => $this->batch()?->id,
                'error' => $e->getMessage(),
                'notifications_count' => count($this->notifications),
                'trace' => $e->getTraceAsString()
            ]);

            // Mark batch as failed if this was a critical error
            if ($this->batch() && !$this->batch()->cancelled()) {
                $this->batch()->cancel();
            }

            throw $e;
        }
    }

    /**
     * Process a chunk of notifications with connection reuse.
     */
    protected function processChunk(SmsProviderManager $smsManager, array $chunk, int $chunkIndex): array
    {
        $results = ['success' => 0, 'failed' => 0, 'errors' => []];

        // Prepare batch data for the manager
        $batchData = [];
        foreach ($chunk as $notificationData) {
            $batchData[] = [
                'to' => $notificationData['to'],
                'message' => $notificationData['message'],
                'options' => $notificationData['options'] ?? []
            ];
        }

        try {
            // Use manager's optimized batch processing
            $batchResults = $smsManager->sendBatch($batchData);

            foreach ($batchResults as $phoneNumber => $success) {
                if ($success) {
                    $results['success']++;
                } else {
                    $results['failed']++;
                    $results['errors'][] = "Failed to send to {$phoneNumber}";
                }
            }

        } catch (\Throwable $e) {
            // Handle chunk-level errors
            $results['failed'] += count($chunk);
            $results['errors'][] = "Chunk {$chunkIndex} failed: " . $e->getMessage();

            Log::warning('SMS batch chunk failed', [
                'chunk_index' => $chunkIndex,
                'chunk_size' => count($chunk),
                'error' => $e->getMessage(),
                'job_id' => $this->job?->getJobId()
            ]);
        }

        return $results;
    }

    /**
     * Log performance metrics for monitoring.
     */
    protected function logPerformanceMetrics(array $results, float $duration): void
    {
        $totalNotifications = count($this->notifications);
        $throughput = $totalNotifications > 0 ? $totalNotifications / $duration : 0;
        $successRate = $totalNotifications > 0 ? ($results['success'] / $totalNotifications) * 100 : 0;

        Log::info('Batch SMS job completed', [
            'job_id' => $this->job?->getJobId(),
            'batch_id' => $this->batch()?->id,
            'total_notifications' => $totalNotifications,
            'successful' => $results['success'],
            'failed' => $results['failed'],
            'success_rate' => round($successRate, 2) . '%',
            'duration_seconds' => round($duration, 3),
            'throughput_per_second' => round($throughput, 2),
            'memory_peak_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
            'options' => $this->options
        ]);

        // Log errors if any
        if (!empty($results['errors'])) {
            Log::warning('Batch SMS job had errors', [
                'job_id' => $this->job?->getJobId(),
                'errors' => array_slice($results['errors'], 0, 10), // Log first 10 errors
                'total_errors' => count($results['errors'])
            ]);
        }
    }

    /**
     * Handle job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('Batch SMS job permanently failed', [
            'job_id' => $this->job?->getJobId(),
            'batch_id' => $this->batch()?->id,
            'notifications_count' => count($this->notifications),
            'error' => $exception->getMessage(),
            'attempts' => $this->attempts(),
            'trace' => $exception->getTraceAsString()
        ]);

        // Cancel the entire batch if this job failed
        if ($this->batch() && !$this->batch()->cancelled()) {
            $this->batch()->cancel();
        }
    }

    /**
     * Calculate the number of seconds to wait before retrying the job.
     */
    public function backoff(): array
    {
        return [5, 15, 30]; // Exponential backoff: 5s, 15s, 30s
    }

    /**
     * Get the tags that should be assigned to the job.
     */
    public function tags(): array
    {
        return [
            'sms',
            'batch',
            'two-factor',
            'notifications:' . count($this->notifications)
        ];
    }

    /**
     * Get the unique ID for the job (for deduplication).
     */
    public function uniqueId(): string
    {
        // Create unique ID based on batch content
        $hash = md5(serialize($this->notifications));
        return "batch_sms_{$hash}";
    }

    /**
     * Get the middleware the job should pass through.
     */
    public function middleware(): array
    {
        return [
            new \Illuminate\Queue\Middleware\WithoutOverlapping(
                $this->uniqueId(),
                300 // 5 minutes
            ),
        ];
    }
}