<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\MultiTenant\Commands;

use Illuminate\Console\Command;
use WebMonks\Laravel2FA\Models\Tenant;
use WebMonks\Laravel2FA\MultiTenant\Services\TenantLimitService;

/**
 * Tenant List Command
 *
 * Lists all tenants with their status and usage information.
 */
class TenantListCommand extends Command
{
    protected $signature = 'tenant:list
                            {--status= : Filter by status (active, suspended, provisioning, etc.)}
                            {--plan= : Filter by billing plan}
                            {--usage : Show usage statistics}
                            {--format=table : Output format (table, json, csv)}
                            {--limit=50 : Limit number of results}';

    protected $description = 'List all tenants with their status and information';

    protected TenantLimitService $limitService;

    public function __construct(TenantLimitService $limitService)
    {
        parent::__construct();
        $this->limitService = $limitService;
    }

    public function handle(): int
    {
        $query = Tenant::query();

        // Apply filters
        if ($status = $this->option('status')) {
            $query->where('status', $status);
        }

        if ($plan = $this->option('plan')) {
            $query->where('billing_plan', $plan);
        }

        $limit = (int) $this->option('limit');
        if ($limit > 0) {
            $query->limit($limit);
        }

        $tenants = $query->orderBy('created_at', 'desc')->get();

        if ($tenants->isEmpty()) {
            $this->info('No tenants found.');
            return 0;
        }

        $format = $this->option('format');
        $showUsage = $this->option('usage');

        switch ($format) {
            case 'json':
                $this->outputJson($tenants, $showUsage);
                break;
            case 'csv':
                $this->outputCsv($tenants, $showUsage);
                break;
            default:
                $this->outputTable($tenants, $showUsage);
        }

        return 0;
    }

    protected function outputTable($tenants, bool $showUsage): void
    {
        $headers = [
            'ID',
            'Name',
            'Slug',
            'Domain',
            'Status',
            'Plan',
            'Created',
        ];

        if ($showUsage) {
            $headers = array_merge($headers, [
                'Users',
                'API/Day',
                'SMS/Month',
                'Storage (MB)',
            ]);
        }

        $rows = [];

        foreach ($tenants as $tenant) {
            $row = [
                $tenant->id,
                $tenant->name,
                $tenant->slug,
                $tenant->getPrimaryDomain(),
                $this->formatStatus($tenant->status),
                $tenant->billing_plan,
                $tenant->created_at->format('Y-m-d H:i'),
            ];

            if ($showUsage) {
                try {
                    $usage = $tenant->getStatistics();
                    $row = array_merge($row, [
                        $usage['users'] ?? 0,
                        $usage['api_requests_today'] ?? 0,
                        $usage['sms_sent_today'] ?? 0,
                        round($usage['storage_size_mb'] ?? 0, 2),
                    ]);
                } catch (\Throwable $e) {
                    $row = array_merge($row, ['N/A', 'N/A', 'N/A', 'N/A']);
                }
            }

            $rows[] = $row;
        }

        $this->table($headers, $rows);

        $this->info("Total tenants: " . $tenants->count());
    }

    protected function outputJson($tenants, bool $showUsage): void
    {
        $output = [];

        foreach ($tenants as $tenant) {
            $data = $tenant->toApiArray();

            if ($showUsage) {
                try {
                    $data['usage'] = $tenant->getStatistics();
                } catch (\Throwable $e) {
                    $data['usage'] = null;
                }
            }

            $output[] = $data;
        }

        $this->line(json_encode($output, JSON_PRETTY_PRINT));
    }

    protected function outputCsv($tenants, bool $showUsage): void
    {
        $headers = [
            'id',
            'name',
            'slug',
            'domain',
            'status',
            'plan',
            'created_at',
        ];

        if ($showUsage) {
            $headers = array_merge($headers, [
                'users',
                'api_requests_today',
                'sms_sent_today',
                'storage_mb',
            ]);
        }

        // Output CSV header
        $this->line(implode(',', $headers));

        // Output data rows
        foreach ($tenants as $tenant) {
            $row = [
                $tenant->id,
                '"' . str_replace('"', '""', $tenant->name) . '"',
                $tenant->slug,
                '"' . str_replace('"', '""', $tenant->getPrimaryDomain()) . '"',
                $tenant->status,
                $tenant->billing_plan,
                $tenant->created_at->toISOString(),
            ];

            if ($showUsage) {
                try {
                    $usage = $tenant->getStatistics();
                    $row = array_merge($row, [
                        $usage['users'] ?? 0,
                        $usage['api_requests_today'] ?? 0,
                        $usage['sms_sent_today'] ?? 0,
                        round($usage['storage_size_mb'] ?? 0, 2),
                    ]);
                } catch (\Throwable $e) {
                    $row = array_merge($row, [0, 0, 0, 0]);
                }
            }

            $this->line(implode(',', $row));
        }
    }

    protected function formatStatus(string $status): string
    {
        $colors = [
            'active' => 'green',
            'suspended' => 'red',
            'provisioning' => 'yellow',
            'deprovisioning' => 'red',
            'maintenance' => 'yellow',
        ];

        $color = $colors[$status] ?? 'white';

        return "<fg={$color}>{$status}</>";
    }
}