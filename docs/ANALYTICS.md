# Laravel 2FA Analytics Dashboard

## Overview

The Laravel 2FA Analytics Dashboard provides comprehensive real-time monitoring and insights for your two-factor authentication system. Built with Vue.js 3 and featuring enterprise-grade visualization, it offers deep analytics into usage patterns, security threats, and system performance.

## Features

### 📊 Real-time Dashboard
- Live metrics and statistics
- Interactive charts and visualizations
- WebSocket-powered real-time updates
- Responsive design for all devices

### 🔐 Authentication Analytics
- Method usage statistics (Email OTP, SMS OTP, TOTP, WebAuthn, Recovery Codes)
- Success/failure rate tracking
- Provider performance monitoring
- User behavior analysis

### 🛡️ Security Monitoring
- Real-time threat detection
- Risk scoring and incident tracking
- Geographic usage patterns
- Suspicious activity alerts

### 🌍 Geographic Intelligence
- Global usage distribution
- Country-level risk assessment
- Location-based threat detection
- Time zone activity patterns

### 📈 Performance Insights
- Response time monitoring
- Provider reliability metrics
- Peak usage analysis
- System health indicators

### 📊 Enterprise Features
- Multi-tenant data segregation
- Role-based permissions
- Scheduled reporting
- Data export (CSV, Excel, PDF)
- Custom dashboard widgets

## Installation

### 1. Publish Configuration

```bash
php artisan vendor:publish --tag=two-factor-analytics-config
```

### 2. Run Migrations

```bash
php artisan migrate
```

### 3. Configure Analytics

Edit `config/analytics.php` to customize your analytics setup:

```php
<?php

return [
    'enabled' => true,

    'realtime' => [
        'enabled' => true,
        'broadcast_driver' => 'pusher',
    ],

    'dashboard' => [
        'enabled' => true,
        'route_prefix' => '2fa/analytics',
        'middleware' => ['web', 'auth'],
    ],

    // Additional configuration...
];
```

### 4. Set Up Broadcasting (Optional)

For real-time features, configure broadcasting in `.env`:

```env
BROADCAST_DRIVER=pusher
PUSHER_APP_ID=your-app-id
PUSHER_APP_KEY=your-app-key
PUSHER_APP_SECRET=your-app-secret
PUSHER_APP_CLUSTER=mt1
```

### 5. Configure Permissions

Add permissions to your authorization system:

```php
// In your AuthServiceProvider or equivalent
Gate::define('view-analytics', function ($user) {
    return $user->hasPermission('analytics.view');
});

Gate::define('export-analytics', function ($user) {
    return $user->hasPermission('analytics.export');
});
```

## Configuration

### Database Configuration

```php
'database' => [
    'connection' => env('TWO_FACTOR_ANALYTICS_CONNECTION', null),
    'events_table' => 'two_factor_analytics_events',
    'aggregates_table' => 'two_factor_analytics_aggregates',
],
```

### Real-time Configuration

```php
'realtime' => [
    'enabled' => env('TWO_FACTOR_ANALYTICS_REALTIME', true),
    'broadcast_driver' => env('BROADCAST_DRIVER', 'pusher'),
    'channels' => [
        'analytics' => 'analytics',
        'dashboard' => 'analytics.dashboard',
    ],
],
```

### Security Configuration

```php
'security' => [
    'risk_scoring' => [
        'enabled' => true,
        'thresholds' => [
            'low' => 0.3,
            'medium' => 0.5,
            'high' => 0.7,
            'critical' => 0.9,
        ],
    ],

    'alerts' => [
        'enabled' => env('TWO_FACTOR_SECURITY_ALERTS', true),
        'channels' => ['mail', 'slack'],
    ],
],
```

## Usage

### Accessing the Dashboard

Once configured, access the analytics dashboard at:
```
https://your-app.com/2fa/analytics
```

### Programmatic Event Tracking

The analytics system automatically tracks authentication events, but you can also record custom events:

```php
use WebMonks\Laravel2FA\Services\AnalyticsService;

$analytics = app(AnalyticsService::class);

// Record authentication attempt
$analytics->recordAuthAttempt(
    user: $user,
    authMethod: 'totp',
    success: true,
    context: [
        'duration_ms' => 1250,
        'device_type' => 'mobile'
    ]
);

// Record security incident
$analytics->recordSecurityIncident(
    user: $user,
    incidentType: 'suspicious_location',
    context: [
        'severity' => 'medium',
        'metadata' => ['previous_location' => 'US', 'current_location' => 'CN']
    ]
);
```

### Data Aggregation

Schedule the aggregation command for optimal performance:

```bash
# In your scheduler (app/Console/Kernel.php)
$schedule->command('two-factor:analytics:aggregate')->daily();
```

Or run manually:

```bash
# Aggregate yesterday's data
php artisan two-factor:analytics:aggregate

# Aggregate specific date
php artisan two-factor:analytics:aggregate --date=2024-01-15

# Aggregate with hourly granularity
php artisan two-factor:analytics:aggregate --period=hour
```

## API Endpoints

The dashboard exposes several API endpoints for programmatic access:

### Dashboard Metrics

```http
GET /2fa/analytics/api/overview
```

Parameters:
- `start_date` (YYYY-MM-DD)
- `end_date` (YYYY-MM-DD)
- `tenant_id` (optional)
- `granularity` (hour|day|week|month)

### Authentication Methods

```http
GET /2fa/analytics/api/methods
```

### Geographic Distribution

```http
GET /2fa/analytics/api/geographic
```

### Security Monitoring

```http
GET /2fa/analytics/api/security
```

### Real-time Activity

```http
GET /2fa/analytics/api/realtime
```

### Provider Performance

```http
GET /2fa/analytics/api/providers
```

### Export Data

```http
POST /2fa/analytics/api/export
```

Request body:
```json
{
  "format": "csv",
  "type": "overview",
  "start_date": "2024-01-01",
  "end_date": "2024-01-31",
  "tenant_id": null
}
```

## Multi-tenancy

Enable multi-tenant analytics by configuring a tenant resolver:

```php
'tenancy' => [
    'enabled' => true,
    'tenant_resolver' => function () {
        return auth()->user()?->tenant_id;
    },
],
```

## Performance Optimization

### Caching

Enable caching for better performance:

```php
'performance' => [
    'caching' => [
        'enabled' => true,
        'driver' => 'redis',
        'ttl' => 300, // 5 minutes
    ],
],
```

### Data Retention

Configure data retention policies:

```php
'retention' => [
    'raw_events_days' => 90,
    'aggregates_days' => 365,
    'security_events_days' => 180,
],
```

### Database Indexing

The package includes optimized database indexes, but you may want to add additional indexes based on your query patterns:

```sql
-- Custom index for tenant-specific queries
CREATE INDEX idx_analytics_tenant_date ON two_factor_analytics_events(tenant_id, created_at);

-- Index for geographic queries
CREATE INDEX idx_analytics_country_date ON two_factor_analytics_events(country_code, created_at);
```

## Customization

### Dashboard Widgets

Customize available widgets:

```php
'dashboard' => [
    'widgets' => [
        'overview' => true,
        'security' => true,
        'methods' => true,
        'geographic' => true,
        'providers' => true,
        'realtime' => true,
    ],
],
```

### Chart Colors

Customize chart color scheme:

```php
'dashboard' => [
    'chart_colors' => [
        'primary' => '#3B82F6',
        'success' => '#10B981',
        'warning' => '#F59E0B',
        'danger' => '#EF4444',
        'info' => '#6366F1',
        'dark' => '#374151',
    ],
],
```

## Security Considerations

### Data Privacy

Enable IP anonymization for GDPR compliance:

```php
'privacy' => [
    'ip_anonymization' => [
        'enabled' => true,
        'method' => 'mask_last_octet',
    ],
    'gdpr_compliant' => true,
],
```

### Access Control

Implement proper access control:

```php
'dashboard' => [
    'middleware' => ['web', 'auth', 'verified'],
    'permissions' => [
        'view' => 'view-analytics',
        'export' => 'export-analytics',
        'manage' => 'manage-analytics',
    ],
],
```

## Monitoring and Alerts

### Health Checks

Monitor system health:

```bash
curl https://your-app.com/2fa/analytics/health
```

### Security Alerts

Configure security alerts:

```php
'security' => [
    'alerts' => [
        'enabled' => true,
        'channels' => ['mail', 'slack'],
        'thresholds' => [
            'incident_count' => 5,
            'risk_score' => 0.8,
            'failure_rate' => 50,
        ],
    ],
],
```

## Troubleshooting

### Common Issues

1. **Dashboard not loading**: Check JavaScript console for errors and ensure all dependencies are loaded.

2. **Real-time updates not working**: Verify broadcasting configuration and WebSocket connection.

3. **Performance issues**: Enable caching and consider data aggregation.

4. **Permission denied**: Check user permissions and middleware configuration.

### Debug Mode

Enable debug logging:

```php
'monitoring' => [
    'logging' => [
        'enabled' => true,
        'level' => 'debug',
    ],
],
```

### Clear Cache

Clear analytics cache:

```bash
php artisan cache:forget 2fa_analytics:*
```

## Contributing

See [CONTRIBUTING.md](../CONTRIBUTING.md) for contribution guidelines.

## License

This package is licensed under the MIT License. See [LICENSE](../LICENSE) for details.

## Support

- 📚 [Documentation](https://github.com/webmonks-technologies/laravel-2fa)
- 🐛 [Issue Tracker](https://github.com/webmonks-technologies/laravel-2fa/issues)
- 💬 [Discussions](https://github.com/webmonks-technologies/laravel-2fa/discussions)