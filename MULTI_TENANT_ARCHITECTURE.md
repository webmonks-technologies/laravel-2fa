# Multi-Tenant SaaS Architecture for Laravel 2FA v1.2 Enterprise

## 🏢 Enterprise Multi-Tenant Overview

Laravel 2FA v1.2 Enterprise introduces a comprehensive multi-tenant SaaS architecture that provides complete tenant isolation, resource management, billing integration, and scalable performance optimizations. This implementation uses a **database-per-tenant** strategy for maximum data isolation and security.

## 🏗️ Architecture Components

### Core Components

1. **TenantManager** - Central tenant management and connection handling
2. **TenantResolver Middleware** - Automatic tenant resolution from requests
3. **TenantAware Models** - Database connection and query scoping
4. **Resource Limit Service** - Usage tracking and limit enforcement
5. **Provisioning Service** - Automated tenant setup and teardown
6. **Billing Integration** - Subscription and usage-based billing

### Database Strategy

- **Master Database**: Stores tenant metadata, billing, and usage tracking
- **Tenant Databases**: Individual databases per tenant for complete isolation
- **Connection Pooling**: Optimized database connection management
- **Automatic Migration**: Tenant-specific migration and seeding

## 🚀 Quick Start

### 1. Enable Multi-Tenant Mode

```php
// config/multi-tenant.php
return [
    'enabled' => true,
    'resolution' => [
        'default_method' => 'domain', // or 'subdomain', 'header', 'parameter'
        'base_domain' => 'yoursaas.com',
    ],
    'database' => [
        'driver' => 'mysql',
        'tenant_prefix' => 'tenant_',
    ],
];
```

### 2. Run Migrations

```bash
php artisan migrate --path=vendor/webmonks/laravel-2fa/database/migrations
```

### 3. Create Your First Tenant

```bash
# Create tenant with basic plan
php artisan tenant:create "Acme Corp" \
    --domain=acme.yoursaas.com \
    --plan=professional \
    --admin-email=admin@acme.com

# Create with subdomain
php artisan tenant:create "Beta Corp" \
    --subdomain=beta \
    --plan=enterprise \
    --admin-email=admin@beta.com \
    --sample-data
```

### 4. Configure Middleware

```php
// app/Http/Kernel.php
protected $middlewareGroups = [
    'tenant' => [
        'tenant.resolve:domain',  // Resolve by domain
        'tenant.limits:api_requests,sms_monthly',  // Enforce limits
    ],
];

// routes/web.php
Route::middleware(['tenant'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::resource('users', UserController::class);
});
```

## 💡 Implementation Examples

### Tenant-Aware Models

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use WebMonks\Laravel2FA\MultiTenant\Models\TenantAware;

class User extends Model
{
    use TenantAware;

    // Model automatically uses tenant database connection
    // No additional code required for tenant isolation
}

// Usage - automatically scoped to current tenant
$users = User::all(); // Only returns users for current tenant
$user = User::create($data); // Saves to tenant database
```

### Manual Tenant Management

```php
<?php

use WebMonks\Laravel2FA\MultiTenant\Contracts\TenantManagerInterface;

class UserController extends Controller
{
    public function index(TenantManagerInterface $tenantManager)
    {
        $tenant = $tenantManager->getCurrentTenant();

        // Check tenant features
        if ($tenant->hasFeature('advanced_analytics')) {
            $analytics = $this->getAdvancedAnalytics();
        }

        // Check resource limits
        if (!$tenantManager->checkLimit('users', $currentUserCount)) {
            return response()->json([
                'error' => 'User limit reached for your plan'
            ], 429);
        }

        $users = User::paginate(15);
        return view('users.index', compact('users', 'tenant'));
    }
}
```

### Custom Middleware Usage

```php
<?php

// Enforce multiple limits
Route::middleware(['tenant.limits:api_requests,sms_monthly,users'])->group(function () {
    Route::post('/users', [UserController::class, 'store']);
    Route::post('/send-sms', [NotificationController::class, 'sendSms']);
});

// Feature-based access control
Route::middleware(['tenant.limits:features'])->group(function () {
    Route::get('/analytics', [AnalyticsController::class, 'index']); // Requires 'analytics' feature
    Route::post('/webhooks', [WebhookController::class, 'store']); // Requires 'webhooks' feature
});
```

## 📊 Billing Plans and Features

### Available Plans

```php
// config/multi-tenant.php
'available_plans' => [
    'basic' => [
        'name' => 'Basic',
        'price' => 19.00,
        'limits' => [
            'users' => 25,
            'api_requests_per_day' => 5000,
            'sms_per_month' => 500,
            'two_factor_methods' => ['email', 'totp'],
        ],
        'features' => ['email_2fa', 'totp_2fa', 'basic_analytics'],
    ],
    'professional' => [
        'name' => 'Professional',
        'price' => 49.00,
        'limits' => [
            'users' => 100,
            'api_requests_per_day' => 25000,
            'sms_per_month' => 2500,
            'two_factor_methods' => ['email', 'sms', 'totp', 'webauthn'],
        ],
        'features' => ['all_2fa_methods', 'analytics', 'bulk_operations'],
    ],
    'enterprise' => [
        'name' => 'Enterprise',
        'price' => 199.00,
        'limits' => [
            'users' => -1, // Unlimited
            'api_requests_per_day' => -1,
            'sms_per_month' => -1,
        ],
        'features' => ['all_features', 'webhooks', 'audit_logs', 'sso'],
    ],
];
```

### Dynamic Feature Checking

```php
// In your controllers
public function advancedSettings(TenantManagerInterface $tenantManager)
{
    if (!$tenantManager->hasFeature('advanced_settings')) {
        return redirect()->route('tenant.upgrade')
            ->with('error', 'Advanced settings require Professional plan or higher');
    }

    return view('settings.advanced');
}
```

## 🔧 Management Commands

### Tenant Management

```bash
# List all tenants
php artisan tenant:list --status=active --usage

# Migrate specific tenant
php artisan tenant:migrate tenant_123

# Migrate all tenants
php artisan tenant:migrate --force

# Provision existing tenant
php artisan tenant:provision tenant_123 --sample-data --reset-admin

# Monitor tenant usage
php artisan tenant:monitor --threshold=0.8 --alert
```

### Usage Monitoring

```bash
# Check tenant approaching limits
php artisan tenant:monitor
# Output:
# Tenant 'Acme Corp' (ID: 123) approaching limits:
# ├── SMS: 450/500 (90%)
# ├── Users: 23/25 (92%)
# └── API Requests: 4500/5000 (90%)

# Generate usage reports
php artisan tenant:usage-report --month=2024-01 --format=csv
```

## 🛡️ Security and Isolation

### Database Isolation

- **Complete Separation**: Each tenant has its own database
- **No Query Leakage**: Impossible to access other tenant's data
- **Independent Backups**: Tenant-specific backup and restore
- **Custom Schemas**: Tenant-specific table modifications

### Connection Security

```php
// Automatic connection switching
class TenantAwareController extends Controller
{
    public function index()
    {
        // Automatically uses tenant's database
        $data = Model::all();

        // Manual connection access if needed
        $tenant = app('tenant.manager')->getCurrentTenant();
        $connection = app('tenant.manager')->getTenantConnection($tenant);

        $customQuery = $connection->select('SELECT custom_field FROM custom_table');
    }
}
```

### Resource Protection

```php
// Automatic limit enforcement
Route::middleware(['tenant.limits:storage'])->group(function () {
    Route::post('/files/upload', [FileController::class, 'upload']);
});

// Manual limit checking
public function uploadFile(Request $request)
{
    $tenant = app('tenant.manager')->getCurrentTenant();
    $currentStorageMB = $tenant->getStatistics()['storage_size_mb'];

    if (!$tenant->isWithinLimit('storage_mb', $currentStorageMB + $fileSizeMB)) {
        return response()->json([
            'error' => 'Storage limit exceeded',
            'current' => $currentStorageMB,
            'limit' => $tenant->getLimit('storage_mb'),
        ], 413);
    }

    // Process upload
}
```

## 📈 Performance Optimizations

### Connection Pooling

```php
// config/multi-tenant.php
'database' => [
    'connection_pooling' => true,
    'pool_size' => 50,
    'connection_timeout' => 30,
    'idle_timeout' => 300,
];
```

### Caching Strategy

```php
// Tenant-specific caching
public function getTenantStats()
{
    $tenant = app('tenant.manager')->getCurrentTenant();

    return Cache::tags("tenant-{$tenant->id}")->remember('stats', 300, function() use ($tenant) {
        return $tenant->getStatistics();
    });
}

// Clear tenant cache on updates
public function updateTenantSettings()
{
    $tenant = app('tenant.manager')->getCurrentTenant();

    // Update settings
    $tenant->update($settings);

    // Clear tenant-specific cache
    Cache::tags("tenant-{$tenant->id}")->flush();
}
```

### Queue Optimization

```php
// config/multi-tenant.php
'queue' => [
    'tenant_aware' => true,
    'separate_queues' => true, // tenant-123-default, tenant-456-default
    'queue_prefix' => 'tenant-',
];

// Tenant-aware jobs
class ProcessTenantData implements ShouldQueue
{
    use TenantAware;

    public function __construct(public Tenant $tenant)
    {
        $this->tenant = $tenant;
    }

    public function handle()
    {
        app('tenant.manager')->setTenant($this->tenant);

        // Process tenant data
    }
}
```

## 📊 Monitoring and Analytics

### Usage Tracking

```php
// Built-in usage tracking
$tenant = app('tenant.manager')->getCurrentTenant();
$usage = $tenant->getStatistics();

// Manual usage increment
$limitService = app(TenantLimitService::class);
$limitService->incrementApiRequests($tenant);
$limitService->incrementSmsUsage($tenant);
```

### Alerts and Notifications

```php
// config/multi-tenant.php
'monitoring' => [
    'usage_alert_threshold' => 0.8, // 80%
    'alert_channels' => ['mail', 'slack'],
];

// Listen for limit events
Event::listen('tenant.limit.approaching', function($tenantId, $resource, $percentage) {
    $tenant = Tenant::find($tenantId);

    // Send upgrade notification
    Notification::send($tenant->admin, new ApproachingLimitNotification($resource, $percentage));
});
```

## 🔌 API Integration

### Tenant API Endpoints

```php
// GET /api/tenant - Current tenant info
{
    "id": 123,
    "name": "Acme Corp",
    "plan": "professional",
    "features": ["email_2fa", "sms_2fa", "analytics"],
    "usage": {
        "users": 45,
        "api_requests_today": 1250,
        "sms_sent_month": 380
    }
}

// GET /api/tenant/limits - Check limits
{
    "limits": {
        "users": { "current": 45, "limit": 100, "percentage": 45 },
        "api_requests": { "current": 1250, "limit": 25000, "remaining": 23750 },
        "sms_monthly": { "current": 380, "limit": 2500, "remaining": 2120 }
    }
}
```

### Webhook Integration (Enterprise)

```php
// Register webhooks for tenant events
POST /api/tenant/webhooks
{
    "url": "https://customer.com/webhooks/2fa",
    "events": ["user.2fa.enabled", "limit.approaching", "billing.updated"],
    "secret": "webhook-secret-key"
}

// Webhook payload example
{
    "event": "limit.approaching",
    "tenant_id": 123,
    "data": {
        "resource": "sms_monthly",
        "current_usage": 2000,
        "limit": 2500,
        "percentage": 80
    },
    "timestamp": "2024-01-15T10:30:00Z"
}
```

## 🔧 Customization and Extensions

### Custom Tenant Models

```php
<?php

namespace App\Models;

use WebMonks\Laravel2FA\Models\Tenant as BaseTenant;

class Tenant extends BaseTenant
{
    protected $fillable = [
        // Base fields
        'name', 'slug', 'domain', 'subdomain',
        // Custom fields
        'industry', 'company_size', 'custom_settings'
    ];

    public function industry()
    {
        return $this->belongsTo(Industry::class);
    }

    public function customDomainVerified(): bool
    {
        return $this->domain && $this->getSetting('domain_verified', false);
    }
}
```

### Custom Limit Providers

```php
<?php

namespace App\TenantLimits;

use WebMonks\Laravel2FA\MultiTenant\Services\TenantLimitService;

class CustomTenantLimitService extends TenantLimitService
{
    public function checkCustomResourceLimit(Tenant $tenant, string $resource): array
    {
        // Custom limit checking logic
        $limit = $tenant->getLimit($resource);
        $usage = $this->getCustomResourceUsage($tenant, $resource);

        return [
            'allowed' => $usage < $limit,
            'current_usage' => $usage,
            'limit' => $limit,
        ];
    }
}
```

## 🚀 Production Deployment

### Environment Configuration

```bash
# .env
MULTI_TENANT_ENABLED=true
TENANT_BASE_DOMAIN=yoursaas.com
TENANT_DB_HOST=tenant-cluster.mysql.com
TENANT_REDIS_HOST=tenant-redis.com
TENANT_BILLING_ENABLED=true
TENANT_MONITORING_ENABLED=true
```

### Load Balancer Configuration

```nginx
# nginx.conf
upstream tenant_app {
    server app1.internal:8000;
    server app2.internal:8000;
    server app3.internal:8000;
}

server {
    listen 80;
    server_name *.yoursaas.com;

    location / {
        proxy_pass http://tenant_app;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    }
}
```

### Database Scaling

```yaml
# docker-compose.yml
version: '3.8'
services:
  master-db:
    image: mysql:8.0
    environment:
      MYSQL_DATABASE: master_tenant_db
    volumes:
      - master_data:/var/lib/mysql

  tenant-db-cluster:
    image: mysql:8.0
    deploy:
      replicas: 3
    volumes:
      - tenant_data:/var/lib/mysql
```

## 📋 Best Practices

### 1. Tenant Resolution Strategy

```php
// Use domain-based resolution for better SEO and branding
'resolution' => ['default_method' => 'domain']

// Use header-based for API clients
'resolution' => ['default_method' => 'header']

// Use subdomain for simple multi-tenant setup
'resolution' => ['default_method' => 'subdomain']
```

### 2. Database Naming Conventions

```php
// Consistent tenant database naming
'database' => [
    'tenant_prefix' => 'tenant_',
    'naming_strategy' => 'slug_hash', // tenant_acme_a1b2c3d4
]
```

### 3. Resource Monitoring

```php
// Implement usage alerts before reaching 100%
'monitoring' => [
    'usage_alert_threshold' => 0.8,  // Alert at 80%
    'critical_threshold' => 0.95,    // Critical alert at 95%
]
```

### 4. Graceful Degradation

```php
// Handle tenant limits gracefully
public function handleLimitExceeded($limitType)
{
    switch ($limitType) {
        case 'api_requests':
            return response()->json(['error' => 'Rate limit exceeded'], 429)
                ->header('Retry-After', 3600);

        case 'sms_monthly':
            // Fall back to email 2FA
            return $this->fallbackToEmail();

        case 'storage':
            // Suggest cleanup or upgrade
            return $this->suggestCleanupOrUpgrade();
    }
}
```

## 🎯 Enterprise Features

### Advanced Analytics

```php
// Tenant usage analytics
$analytics = $tenant->getAdvancedAnalytics([
    'period' => '30_days',
    'metrics' => ['user_growth', 'feature_adoption', '2fa_success_rate'],
    'breakdown' => ['daily', 'by_method', 'by_region']
]);
```

### Single Sign-On (SSO)

```php
// Enterprise SSO integration
public function configureSAML(Tenant $tenant, array $samlConfig)
{
    if (!$tenant->hasFeature('sso_integration')) {
        throw new FeatureNotAvailableException('SSO requires Enterprise plan');
    }

    $tenant->setSetting('saml', $samlConfig);
    $this->setupSAMLProvider($tenant);
}
```

### Audit Logging

```php
// Comprehensive audit trail
Log::channel('tenant-audit')->info('User action', [
    'tenant_id' => $tenant->id,
    'user_id' => $user->id,
    'action' => 'two_factor.enabled',
    'method' => 'totp',
    'ip_address' => $request->ip(),
    'user_agent' => $request->userAgent(),
]);
```

## 📞 Support and Migration

For enterprise support, migration assistance, and custom implementations:

- 📧 **Enterprise Support**: enterprise@webmonks.in
- 📚 **Documentation**: https://laravel-2fa.com/docs/multi-tenant
- 🛠️ **Migration Services**: Available for enterprise customers
- 🔧 **Custom Development**: Tailored solutions for specific requirements

---

**Laravel 2FA v1.2 Enterprise** - Complete multi-tenant SaaS solution for Laravel applications with enterprise-grade security, scalability, and management features.