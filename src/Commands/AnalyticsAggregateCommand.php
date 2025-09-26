<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use WebMonks\Laravel2FA\Services\AnalyticsService;

class AnalyticsAggregateCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'two-factor:analytics:aggregate
                            {--date= : Specific date to aggregate (YYYY-MM-DD)}
                            {--period=day : Aggregation period (hour, day, week, month)}
                            {--tenant= : Specific tenant ID to process}
                            {--force : Force re-aggregation of existing data}';

    /**
     * The console command description.
     */
    protected $description = 'Aggregate 2FA analytics data for improved dashboard performance';

    /**
     * Create a new command instance.
     */
    public function __construct(
        protected AnalyticsService $analyticsService
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (!config('analytics.aggregation.enabled', true)) {
            $this->error('Analytics aggregation is disabled in configuration.');
            return 1;
        }

        $this->info('Starting 2FA analytics data aggregation...');

        $date = $this->option('date')
            ? Carbon::parse($this->option('date'))
            : Carbon::yesterday();

        $period = $this->option('period');
        $tenantId = $this->option('tenant');
        $force = $this->option('force');

        if (!in_array($period, ['hour', 'day', 'week', 'month'])) {
            $this->error('Invalid period. Must be one of: hour, day, week, month');
            return 1;
        }

        try {
            $this->line("Aggregating data for {$date->format('Y-m-d')} (period: {$period})");

            if ($tenantId) {
                $this->line("Processing tenant: {$tenantId}");
            }

            $startTime = microtime(true);

            // Perform aggregation
            $this->analyticsService->aggregateEvents($date, $period, $tenantId);

            $endTime = microtime(true);
            $duration = round($endTime - $startTime, 2);

            $this->info("✅ Aggregation completed successfully in {$duration} seconds");

            // Show summary
            $this->showAggregationSummary($date, $period, $tenantId);

            return 0;

        } catch (\Exception $e) {
            $this->error('❌ Aggregation failed: ' . $e->getMessage());

            if ($this->output->isVerbose()) {
                $this->line($e->getTraceAsString());
            }

            return 1;
        }
    }

    /**
     * Show aggregation summary.
     */
    protected function showAggregationSummary(Carbon $date, string $period, ?string $tenantId): void
    {
        $this->newLine();
        $this->line('<comment>Aggregation Summary:</comment>');

        // Get aggregated data count
        $aggregatesCount = \DB::table('two_factor_analytics_aggregates')
            ->whereDate('period_date', $date)
            ->where('period_type', $period)
            ->when($tenantId, function ($query, $tenantId) {
                return $query->where('tenant_id', $tenantId);
            })
            ->count();

        $this->line("• Aggregated records created: <info>{$aggregatesCount}</info>");

        // Get raw events count
        $eventsCount = \DB::table('two_factor_analytics_events')
            ->whereDate('created_at', $date)
            ->when($tenantId, function ($query, $tenantId) {
                return $query->where('tenant_id', $tenantId);
            })
            ->count();

        $this->line("• Raw events processed: <info>{$eventsCount}</info>");

        if ($eventsCount > 0) {
            $compressionRatio = $eventsCount > 0 ? round($eventsCount / max($aggregatesCount, 1), 2) : 0;
            $this->line("• Compression ratio: <info>{$compressionRatio}:1</info>");
        }

        // Show breakdown by dimension
        $dimensions = \DB::table('two_factor_analytics_aggregates')
            ->select('dimension_type', \DB::raw('count(*) as count'))
            ->whereDate('period_date', $date)
            ->where('period_type', $period)
            ->when($tenantId, function ($query, $tenantId) {
                return $query->where('tenant_id', $tenantId);
            })
            ->groupBy('dimension_type')
            ->get();

        if ($dimensions->isNotEmpty()) {
            $this->newLine();
            $this->line('<comment>Breakdown by dimension:</comment>');

            foreach ($dimensions as $dimension) {
                $this->line("• {$dimension->dimension_type}: <info>{$dimension->count}</info> records");
            }
        }

        $this->newLine();
    }
}