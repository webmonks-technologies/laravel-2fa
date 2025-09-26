# Analytics Dashboard Guide

Comprehensive guide to the Laravel 2FA v1.2 Enterprise Analytics Dashboard - real-time monitoring, security intelligence, and business insights.

## Table of Contents

- [Dashboard Overview](#dashboard-overview)
- [Real-time Features](#real-time-features)
- [Security Analytics](#security-analytics)
- [Usage Analytics](#usage-analytics)
- [Geographic Analytics](#geographic-analytics)
- [Custom Metrics](#custom-metrics)
- [Alerts & Notifications](#alerts--notifications)
- [Data Export](#data-export)
- [Multi-tenant Analytics](#multi-tenant-analytics)
- [API Integration](#api-integration)

## Dashboard Overview

The Laravel 2FA Analytics Dashboard provides comprehensive insights into your 2FA implementation with real-time monitoring, security intelligence, and business analytics.

### Key Features

- **Real-time Monitoring**: Live authentication activity and system health
- **Security Intelligence**: Threat detection and risk analysis
- **Usage Analytics**: User adoption and method preferences
- **Geographic Insights**: Location-based authentication patterns
- **Performance Metrics**: System performance and reliability tracking
- **Custom Dashboards**: Configurable widgets and layouts
- **Export Capabilities**: PDF, Excel, and CSV reporting
- **Multi-tenant Support**: Tenant-specific analytics and isolation

### Dashboard Access

```
URL: https://your-app.com/2fa/analytics
Required Permissions: view-analytics, export-analytics, manage-analytics
```

## Real-time Features

### Live Activity Feed

Monitor authentication events in real-time with WebSocket connections:

```javascript
// Real-time dashboard connection
class AnalyticsDashboard {
    constructor() {
        this.ws = null;
        this.charts = {};
        this.filters = {};
    }

    connect() {
        // Connect to WebSocket for real-time updates
        this.ws = new WebSocket('wss://your-app.com/websocket');
        this.ws.onopen = () => {
            console.log('Connected to analytics stream');
            this.subscribe(['2fa.events', 'security.alerts', 'system.health']);
        };

        this.ws.onmessage = (event) => {
            const data = JSON.parse(event.data);
            this.handleRealTimeUpdate(data);
        };
    }

    subscribe(channels) {
        channels.forEach(channel => {
            this.ws.send(JSON.stringify({
                action: 'subscribe',
                channel: channel
            }));
        });
    }

    handleRealTimeUpdate(data) {
        switch (data.type) {
            case '2fa.authentication':
                this.updateActivityFeed(data);
                this.updateMethodChart(data);
                this.updateGeographicMap(data);
                break;
            case 'security.alert':
                this.showSecurityAlert(data);
                this.updateRiskScore(data);
                break;
            case 'system.health':
                this.updateHealthMetrics(data);
                break;
        }
    }

    updateActivityFeed(event) {
        const feed = document.getElementById('activity-feed');
        const item = document.createElement('div');
        item.className = `activity-item ${event.success ? 'success' : 'failed'}`;
        item.innerHTML = `
            <div class="activity-info">
                <span class="user">${event.user_email}</span>
                <span class="method">${event.method}</span>
                <span class="result">${event.success ? '✓' : '✗'}</span>
            </div>
            <div class="activity-meta">
                <span class="location">${event.location || 'Unknown'}</span>
                <span class="time">${new Date(event.timestamp).toLocaleTimeString()}</span>
            </div>
        `;
        feed.prepend(item);

        // Keep only last 50 items
        while (feed.children.length > 50) {
            feed.removeChild(feed.lastChild);
        }
    }
}

// Initialize dashboard
const dashboard = new AnalyticsDashboard();
dashboard.connect();
```

### Real-time Widgets

```html
<!-- Real-time Overview Widget -->
<div class="widget overview-widget">
    <h3>Live Overview</h3>
    <div class="metrics-grid">
        <div class="metric">
            <span class="value" id="active-sessions">0</span>
            <span class="label">Active Sessions</span>
        </div>
        <div class="metric">
            <span class="value" id="authentications-today">0</span>
            <span class="label">Authentications Today</span>
        </div>
        <div class="metric">
            <span class="value" id="success-rate">0%</span>
            <span class="label">Success Rate</span>
        </div>
        <div class="metric">
            <span class="value" id="security-alerts">0</span>
            <span class="label">Security Alerts</span>
        </div>
    </div>
</div>

<!-- Real-time Activity Chart -->
<div class="widget chart-widget">
    <h3>Authentication Activity</h3>
    <canvas id="activity-chart" width="800" height="300"></canvas>
    <div class="chart-controls">
        <button class="btn btn-sm" data-period="1h">1 Hour</button>
        <button class="btn btn-sm active" data-period="24h">24 Hours</button>
        <button class="btn btn-sm" data-period="7d">7 Days</button>
    </div>
</div>

<!-- Live Security Alerts -->
<div class="widget alerts-widget">
    <h3>Security Alerts</h3>
    <div id="security-alerts-feed">
        <!-- Alerts will be populated here -->
    </div>
</div>
```

## Security Analytics

### Risk Scoring Engine

The analytics dashboard includes an advanced risk scoring system:

```php
// Risk Score Calculation
class SecurityAnalytics
{
    public function calculateRiskScore(array $factors): float
    {
        $weights = config('analytics.security.risk_scoring.factors');
        $totalScore = 0;

        foreach ($factors as $factor => $value) {
            if (isset($weights[$factor])) {
                $totalScore += $value * $weights[$factor];
            }
        }

        return min(1.0, max(0.0, $totalScore));
    }

    public function analyzeSecurityTrends(): array
    {
        return [
            'failed_attempts_trend' => $this->getFailedAttemptsTrend(),
            'suspicious_activities' => $this->getSuspiciousActivities(),
            'geographic_anomalies' => $this->getGeographicAnomalies(),
            'device_trust_violations' => $this->getDeviceTrustViolations(),
            'risk_score_trend' => $this->getRiskScoreTrend(),
        ];
    }

    public function getSecurityInsights(): array
    {
        $insights = [];

        // Analyze authentication patterns
        $patterns = $this->analyzeAuthenticationPatterns();

        if ($patterns['unusual_times'] > 0.1) {
            $insights[] = [
                'type' => 'warning',
                'title' => 'Unusual Login Times',
                'message' => 'Increased authentication activity during off-hours',
                'recommendation' => 'Review user access policies and implement time-based restrictions',
                'severity' => 'medium'
            ];
        }

        if ($patterns['failed_rate'] > 0.05) {
            $insights[] = [
                'type' => 'alert',
                'title' => 'High Failure Rate',
                'message' => 'Authentication failure rate exceeds normal threshold',
                'recommendation' => 'Investigate potential brute force attacks or user training needs',
                'severity' => 'high'
            ];
        }

        return $insights;
    }
}
```

### Security Dashboard Widget

```html
<!-- Security Overview Widget -->
<div class="widget security-widget">
    <h3>Security Overview</h3>
    <div class="security-metrics">
        <div class="risk-gauge">
            <div class="gauge-container">
                <div class="gauge-fill" data-risk="0.25"></div>
                <div class="gauge-text">
                    <span class="risk-score">25</span>
                    <span class="risk-label">Risk Score</span>
                </div>
            </div>
        </div>
        <div class="security-stats">
            <div class="stat">
                <span class="value" id="blocked-ips">12</span>
                <span class="label">Blocked IPs</span>
            </div>
            <div class="stat">
                <span class="value" id="failed-attempts">156</span>
                <span class="label">Failed Attempts (24h)</span>
            </div>
            <div class="stat">
                <span class="value" id="suspicious-activities">3</span>
                <span class="label">Suspicious Activities</span>
            </div>
        </div>
    </div>
</div>

<!-- Security Insights Widget -->
<div class="widget insights-widget">
    <h3>Security Insights</h3>
    <div id="security-insights">
        <!-- Insights will be populated here -->
    </div>
</div>
```

### Threat Intelligence Integration

```javascript
// Threat Intelligence Widget
class ThreatIntelligenceWidget {
    constructor() {
        this.updateInterval = 300000; // 5 minutes
        this.init();
    }

    async init() {
        await this.loadThreatData();
        setInterval(() => this.loadThreatData(), this.updateInterval);
    }

    async loadThreatData() {
        try {
            const response = await fetch('/api/2fa/v1/analytics/threat-intelligence');
            const data = await response.json();
            this.updateThreatDisplay(data);
        } catch (error) {
            console.error('Failed to load threat intelligence:', error);
        }
    }

    updateThreatDisplay(data) {
        const container = document.getElementById('threat-intelligence');

        container.innerHTML = `
            <div class="threat-summary">
                <div class="threat-level threat-level-${data.overall_threat_level}">
                    <span class="level-indicator"></span>
                    <span class="level-text">${data.overall_threat_level.toUpperCase()}</span>
                </div>
                <div class="threat-stats">
                    <div class="stat">
                        <span class="value">${data.malicious_ips_detected}</span>
                        <span class="label">Malicious IPs</span>
                    </div>
                    <div class="stat">
                        <span class="value">${data.tor_attempts}</span>
                        <span class="label">Tor Attempts</span>
                    </div>
                    <div class="stat">
                        <span class="value">${data.vpn_attempts}</span>
                        <span class="label">VPN Attempts</span>
                    </div>
                </div>
            </div>
            <div class="threat-details">
                <h4>Recent Threats</h4>
                <div class="threats-list">
                    ${data.recent_threats.map(threat => `
                        <div class="threat-item severity-${threat.severity}">
                            <div class="threat-info">
                                <span class="threat-type">${threat.type}</span>
                                <span class="threat-description">${threat.description}</span>
                            </div>
                            <div class="threat-meta">
                                <span class="threat-time">${this.formatTime(threat.detected_at)}</span>
                                <span class="threat-count">${threat.count} attempts</span>
                            </div>
                        </div>
                    `).join('')}
                </div>
            </div>
        `;
    }

    formatTime(timestamp) {
        return new Date(timestamp).toLocaleString();
    }
}

new ThreatIntelligenceWidget();
```

## Usage Analytics

### Method Adoption Tracking

```php
// Usage Analytics Service
class UsageAnalyticsService
{
    public function getMethodAdoption(string $period = '30d'): array
    {
        return DB::table('two_factor_analytics_events')
            ->select('method', DB::raw('COUNT(*) as count'))
            ->where('event_type', 'authentication')
            ->where('created_at', '>=', now()->sub($period))
            ->groupBy('method')
            ->get()
            ->pluck('count', 'method')
            ->toArray();
    }

    public function getUserAdoption(): array
    {
        $totalUsers = User::count();
        $twoFactorUsers = User::whereHas('twoFactorAuth')->count();

        $methodBreakdown = DB::table('two_factor_auth')
            ->select('method', DB::raw('COUNT(DISTINCT user_id) as users'))
            ->where('enabled', true)
            ->groupBy('method')
            ->get()
            ->pluck('users', 'method')
            ->toArray();

        return [
            'total_users' => $totalUsers,
            'two_factor_users' => $twoFactorUsers,
            'adoption_rate' => $totalUsers > 0 ? ($twoFactorUsers / $totalUsers) * 100 : 0,
            'method_breakdown' => $methodBreakdown,
        ];
    }

    public function getUsagePatterns(): array
    {
        return [
            'peak_hours' => $this->getPeakAuthenticationHours(),
            'daily_patterns' => $this->getDailyPatterns(),
            'method_preferences' => $this->getMethodPreferences(),
            'device_distribution' => $this->getDeviceDistribution(),
        ];
    }

    private function getPeakAuthenticationHours(): array
    {
        return DB::table('two_factor_analytics_events')
            ->select(DB::raw('HOUR(created_at) as hour'), DB::raw('COUNT(*) as count'))
            ->where('event_type', 'authentication')
            ->where('created_at', '>=', now()->subDays(7))
            ->groupBy(DB::raw('HOUR(created_at)'))
            ->orderBy('hour')
            ->get()
            ->pluck('count', 'hour')
            ->toArray();
    }
}
```

### Usage Dashboard

```html
<!-- Usage Overview Widget -->
<div class="widget usage-overview">
    <h3>2FA Adoption</h3>
    <div class="adoption-metrics">
        <div class="adoption-circle">
            <svg viewBox="0 0 100 100">
                <circle cx="50" cy="50" r="45" fill="none" stroke="#e5e5e5" stroke-width="8"/>
                <circle cx="50" cy="50" r="45" fill="none" stroke="#4f46e5" stroke-width="8"
                        stroke-dasharray="283" stroke-dashoffset="113"
                        transform="rotate(-90 50 50)"/>
            </svg>
            <div class="adoption-text">
                <span class="percentage">60%</span>
                <span class="label">Adoption Rate</span>
            </div>
        </div>
        <div class="adoption-stats">
            <div class="stat">
                <span class="value">8,500</span>
                <span class="label">2FA Users</span>
            </div>
            <div class="stat">
                <span class="value">14,200</span>
                <span class="label">Total Users</span>
            </div>
        </div>
    </div>
</div>

<!-- Method Distribution Widget -->
<div class="widget method-distribution">
    <h3>Method Usage</h3>
    <div class="method-chart">
        <canvas id="method-chart" width="400" height="300"></canvas>
    </div>
    <div class="method-legend">
        <div class="legend-item">
            <span class="color-indicator" style="background-color: #4f46e5;"></span>
            <span class="method-name">Email OTP</span>
            <span class="percentage">45.2%</span>
        </div>
        <div class="legend-item">
            <span class="color-indicator" style="background-color: #06b6d4;"></span>
            <span class="method-name">TOTP</span>
            <span class="percentage">32.1%</span>
        </div>
        <div class="legend-item">
            <span class="color-indicator" style="background-color: #10b981;"></span>
            <span class="method-name">WebAuthn</span>
            <span class="percentage">15.3%</span>
        </div>
        <div class="legend-item">
            <span class="color-indicator" style="background-color: #f59e0b;"></span>
            <span class="method-name">SMS</span>
            <span class="percentage">7.4%</span>
        </div>
    </div>
</div>

<!-- Usage Trends Widget -->
<div class="widget usage-trends">
    <h3>Usage Trends</h3>
    <div class="trends-chart">
        <canvas id="trends-chart" width="800" height="300"></canvas>
    </div>
    <div class="trend-insights">
        <div class="insight">
            <span class="trend-icon">📈</span>
            <span class="trend-text">WebAuthn adoption up 23% this month</span>
        </div>
        <div class="insight">
            <span class="trend-icon">📊</span>
            <span class="trend-text">Peak usage between 9-11 AM</span>
        </div>
    </div>
</div>
```

## Geographic Analytics

### Geographic Distribution

```javascript
// Geographic Analytics Widget
class GeographicAnalytics {
    constructor() {
        this.map = null;
        this.markers = [];
        this.heatmapData = [];
        this.init();
    }

    async init() {
        await this.loadMapLibrary();
        this.initializeMap();
        await this.loadGeographicData();
        this.setupRealTimeUpdates();
    }

    async loadMapLibrary() {
        // Load mapping library (e.g., Leaflet, Google Maps)
        if (!window.L) {
            await this.loadScript('https://unpkg.com/leaflet/dist/leaflet.js');
            await this.loadCSS('https://unpkg.com/leaflet/dist/leaflet.css');
        }
    }

    initializeMap() {
        this.map = L.map('geographic-map').setView([39.8283, -98.5795], 4);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors'
        }).addTo(this.map);
    }

    async loadGeographicData() {
        try {
            const response = await fetch('/api/2fa/v1/analytics/geographic');
            const data = await response.json();
            this.updateMap(data);
            this.updateGeographicStats(data);
        } catch (error) {
            console.error('Failed to load geographic data:', error);
        }
    }

    updateMap(data) {
        // Clear existing markers
        this.markers.forEach(marker => this.map.removeLayer(marker));
        this.markers = [];

        // Add country markers
        data.countries.forEach(country => {
            const marker = L.circleMarker([country.lat, country.lng], {
                radius: Math.min(30, Math.max(5, country.authentications / 100)),
                fillColor: this.getCountryColor(country.success_rate),
                color: '#000',
                weight: 1,
                opacity: 1,
                fillOpacity: 0.8
            });

            marker.bindPopup(`
                <div class="map-popup">
                    <h4>${country.country}</h4>
                    <p>Authentications: ${country.authentications.toLocaleString()}</p>
                    <p>Success Rate: ${country.success_rate.toFixed(1)}%</p>
                    <p>Risk Score: ${country.risk_score.toFixed(2)}</p>
                </div>
            `);

            marker.addTo(this.map);
            this.markers.push(marker);
        });

        // Add heatmap layer for real-time activity
        if (window.L.heatLayer && data.realtime_activity) {
            const heatmapLayer = L.heatLayer(data.realtime_activity, {
                radius: 25,
                blur: 15,
                maxZoom: 17,
            });
            heatmapLayer.addTo(this.map);
        }
    }

    updateGeographicStats(data) {
        const statsContainer = document.getElementById('geographic-stats');
        statsContainer.innerHTML = `
            <div class="geo-stat">
                <span class="value">${data.countries.length}</span>
                <span class="label">Countries</span>
            </div>
            <div class="geo-stat">
                <span class="value">${data.cities.length}</span>
                <span class="label">Cities</span>
            </div>
            <div class="geo-stat">
                <span class="value">${data.total_authentications.toLocaleString()}</span>
                <span class="label">Total Authentications</span>
            </div>
            <div class="geo-stat">
                <span class="value">${data.top_country.name}</span>
                <span class="label">Top Country</span>
            </div>
        `;

        this.updateCountryTable(data.countries);
    }

    updateCountryTable(countries) {
        const tableBody = document.getElementById('country-table-body');
        tableBody.innerHTML = countries.slice(0, 10).map(country => `
            <tr>
                <td>
                    <span class="flag-icon flag-icon-${country.code.toLowerCase()}"></span>
                    ${country.country}
                </td>
                <td>${country.authentications.toLocaleString()}</td>
                <td>
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: ${country.success_rate}%"></div>
                    </div>
                    ${country.success_rate.toFixed(1)}%
                </td>
                <td>
                    <span class="risk-badge risk-${this.getRiskLevel(country.risk_score)}">
                        ${country.risk_score.toFixed(2)}
                    </span>
                </td>
            </tr>
        `).join('');
    }

    getCountryColor(successRate) {
        if (successRate >= 95) return '#10b981';      // Green
        if (successRate >= 85) return '#f59e0b';      // Yellow
        if (successRate >= 75) return '#f97316';      // Orange
        return '#ef4444';                              // Red
    }

    getRiskLevel(riskScore) {
        if (riskScore >= 0.8) return 'high';
        if (riskScore >= 0.5) return 'medium';
        return 'low';
    }

    setupRealTimeUpdates() {
        // Listen for geographic updates via WebSocket
        if (window.dashboardWS) {
            window.dashboardWS.addEventListener('message', (event) => {
                const data = JSON.parse(event.data);
                if (data.type === 'geographic.update') {
                    this.handleRealTimeUpdate(data);
                }
            });
        }
    }

    handleRealTimeUpdate(data) {
        // Add real-time authentication marker
        const marker = L.circleMarker([data.lat, data.lng], {
            radius: 8,
            fillColor: data.success ? '#10b981' : '#ef4444',
            color: '#fff',
            weight: 2,
            opacity: 1,
            fillOpacity: 0.8
        });

        marker.addTo(this.map);

        // Remove marker after 30 seconds
        setTimeout(() => {
            this.map.removeLayer(marker);
        }, 30000);

        // Update heatmap data
        this.heatmapData.push([data.lat, data.lng, 1]);

        // Keep only last 100 points for performance
        if (this.heatmapData.length > 100) {
            this.heatmapData.shift();
        }
    }

    async loadScript(src) {
        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = src;
            script.onload = resolve;
            script.onerror = reject;
            document.head.appendChild(script);
        });
    }

    async loadCSS(href) {
        return new Promise((resolve, reject) => {
            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = href;
            link.onload = resolve;
            link.onerror = reject;
            document.head.appendChild(link);
        });
    }
}

// Initialize geographic analytics
new GeographicAnalytics();
```

## Custom Metrics

### Custom Metric Builder

```php
// Custom Metrics Service
class CustomMetricsService
{
    public function createCustomMetric(array $config): CustomMetric
    {
        $metric = new CustomMetric([
            'name' => $config['name'],
            'description' => $config['description'],
            'query' => $config['query'],
            'aggregation' => $config['aggregation'],
            'filters' => $config['filters'],
            'refresh_interval' => $config['refresh_interval'],
            'chart_type' => $config['chart_type'],
        ]);

        $metric->save();
        return $metric;
    }

    public function calculateMetric(CustomMetric $metric): array
    {
        $query = DB::table('two_factor_analytics_events');

        // Apply filters
        foreach ($metric->filters as $filter) {
            $query = $this->applyFilter($query, $filter);
        }

        // Apply aggregation
        switch ($metric->aggregation) {
            case 'count':
                $result = $query->count();
                break;
            case 'sum':
                $result = $query->sum($metric->value_field);
                break;
            case 'avg':
                $result = $query->avg($metric->value_field);
                break;
            case 'unique':
                $result = $query->distinct($metric->value_field)->count();
                break;
            default:
                $result = $query->get();
        }

        return [
            'value' => $result,
            'timestamp' => now(),
            'metric_id' => $metric->id,
        ];
    }

    public function getAvailableFields(): array
    {
        return [
            'user_id' => 'User ID',
            'method' => '2FA Method',
            'success' => 'Authentication Success',
            'ip_address' => 'IP Address',
            'user_agent' => 'User Agent',
            'location' => 'Geographic Location',
            'created_at' => 'Timestamp',
            'risk_score' => 'Risk Score',
            'device_fingerprint' => 'Device Fingerprint',
        ];
    }
}
```

### Custom Dashboard Builder

```javascript
// Custom Dashboard Builder
class CustomDashboardBuilder {
    constructor() {
        this.widgets = [];
        this.layout = null;
        this.dragula = null;
        this.init();
    }

    init() {
        this.initializeDragAndDrop();
        this.loadSavedDashboard();
        this.setupEventListeners();
    }

    initializeDragAndDrop() {
        // Initialize drag and drop for dashboard widgets
        this.dragula = dragula([
            document.getElementById('widget-source'),
            document.getElementById('dashboard-canvas')
        ], {
            copy: (el, source) => source === document.getElementById('widget-source'),
            accepts: (el, target) => target !== document.getElementById('widget-source')
        });

        this.dragula.on('drop', (el, target, source, sibling) => {
            if (target === document.getElementById('dashboard-canvas')) {
                this.addWidget(el, sibling);
            }
        });
    }

    addWidget(widgetElement, sibling) {
        const widgetType = widgetElement.dataset.widgetType;
        const widget = this.createWidget(widgetType);

        if (widget) {
            this.widgets.push(widget);
            this.renderWidget(widget, sibling);
            this.saveDashboard();
        }
    }

    createWidget(type) {
        const widgetTypes = {
            'metric-card': () => new MetricCardWidget(),
            'line-chart': () => new LineChartWidget(),
            'pie-chart': () => new PieChartWidget(),
            'table': () => new TableWidget(),
            'gauge': () => new GaugeWidget(),
            'heatmap': () => new HeatmapWidget(),
            'activity-feed': () => new ActivityFeedWidget()
        };

        return widgetTypes[type] ? widgetTypes[type]() : null;
    }

    renderWidget(widget, sibling) {
        const container = document.createElement('div');
        container.className = 'dashboard-widget';
        container.dataset.widgetId = widget.id;

        container.innerHTML = `
            <div class="widget-header">
                <h3 class="widget-title">${widget.title}</h3>
                <div class="widget-controls">
                    <button class="widget-config" data-widget-id="${widget.id}">⚙️</button>
                    <button class="widget-refresh" data-widget-id="${widget.id}">🔄</button>
                    <button class="widget-remove" data-widget-id="${widget.id}">❌</button>
                </div>
            </div>
            <div class="widget-content" id="widget-content-${widget.id}">
                ${widget.render()}
            </div>
        `;

        const dashboard = document.getElementById('dashboard-canvas');
        if (sibling) {
            dashboard.insertBefore(container, sibling);
        } else {
            dashboard.appendChild(container);
        }

        // Initialize widget
        widget.initialize(`widget-content-${widget.id}`);
    }

    configureWidget(widgetId) {
        const widget = this.widgets.find(w => w.id === widgetId);
        if (!widget) return;

        const modal = this.createConfigModal(widget);
        document.body.appendChild(modal);
        modal.style.display = 'block';
    }

    createConfigModal(widget) {
        const modal = document.createElement('div');
        modal.className = 'modal widget-config-modal';
        modal.innerHTML = `
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Configure ${widget.title}</h3>
                    <button class="modal-close">&times;</button>
                </div>
                <div class="modal-body">
                    <form id="widget-config-form">
                        <div class="form-group">
                            <label>Title:</label>
                            <input type="text" name="title" value="${widget.title}">
                        </div>
                        <div class="form-group">
                            <label>Data Source:</label>
                            <select name="dataSource">
                                <option value="authentications">Authentications</option>
                                <option value="users">Users</option>
                                <option value="security">Security Events</option>
                                <option value="custom">Custom Metric</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Time Range:</label>
                            <select name="timeRange">
                                <option value="1h">Last Hour</option>
                                <option value="24h">Last 24 Hours</option>
                                <option value="7d">Last 7 Days</option>
                                <option value="30d">Last 30 Days</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Refresh Interval:</label>
                            <select name="refreshInterval">
                                <option value="30">30 seconds</option>
                                <option value="60">1 minute</option>
                                <option value="300">5 minutes</option>
                                <option value="900">15 minutes</option>
                            </select>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-primary" onclick="this.saveWidgetConfig('${widget.id}')">Save</button>
                    <button class="btn btn-secondary modal-close">Cancel</button>
                </div>
            </div>
        `;

        // Add event listeners
        modal.querySelectorAll('.modal-close').forEach(btn => {
            btn.addEventListener('click', () => {
                document.body.removeChild(modal);
            });
        });

        return modal;
    }

    saveWidgetConfig(widgetId) {
        const widget = this.widgets.find(w => w.id === widgetId);
        const form = document.getElementById('widget-config-form');
        const formData = new FormData(form);

        widget.updateConfig(Object.fromEntries(formData));
        widget.refresh();

        this.saveDashboard();
        document.querySelector('.widget-config-modal').remove();
    }

    async saveDashboard() {
        const dashboardConfig = {
            widgets: this.widgets.map(widget => ({
                id: widget.id,
                type: widget.type,
                config: widget.config,
                position: widget.getPosition()
            })),
            layout: this.getCurrentLayout()
        };

        try {
            await fetch('/api/2fa/v1/analytics/dashboard/save', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify(dashboardConfig)
            });
        } catch (error) {
            console.error('Failed to save dashboard:', error);
        }
    }

    async loadSavedDashboard() {
        try {
            const response = await fetch('/api/2fa/v1/analytics/dashboard');
            const config = await response.json();

            if (config.widgets) {
                config.widgets.forEach(widgetConfig => {
                    const widget = this.createWidgetFromConfig(widgetConfig);
                    if (widget) {
                        this.widgets.push(widget);
                        this.renderWidget(widget);
                    }
                });
            }
        } catch (error) {
            console.error('Failed to load dashboard:', error);
        }
    }
}

// Base Widget Class
class BaseWidget {
    constructor(type, title) {
        this.id = this.generateId();
        this.type = type;
        this.title = title;
        this.config = {};
        this.data = null;
        this.refreshInterval = null;
    }

    generateId() {
        return 'widget_' + Math.random().toString(36).substr(2, 9);
    }

    render() {
        return '<div class="widget-placeholder">Loading...</div>';
    }

    initialize(containerId) {
        this.containerId = containerId;
        this.loadData();
        this.setupRefreshInterval();
    }

    async loadData() {
        // Override in subclasses
    }

    refresh() {
        this.loadData();
    }

    updateConfig(config) {
        this.config = { ...this.config, ...config };
        this.title = config.title || this.title;
    }

    setupRefreshInterval() {
        if (this.refreshInterval) {
            clearInterval(this.refreshInterval);
        }

        const interval = (this.config.refreshInterval || 60) * 1000;
        this.refreshInterval = setInterval(() => {
            this.refresh();
        }, interval);
    }

    getPosition() {
        const element = document.querySelector(`[data-widget-id="${this.id}"]`);
        if (element) {
            const rect = element.getBoundingClientRect();
            return {
                x: rect.left,
                y: rect.top,
                width: rect.width,
                height: rect.height
            };
        }
        return null;
    }
}

// Initialize custom dashboard
new CustomDashboardBuilder();
```

## Alerts & Notifications

### Alert Configuration

```php
// Alert Configuration
class AlertManager
{
    public function createAlert(array $config): Alert
    {
        return Alert::create([
            'name' => $config['name'],
            'type' => $config['type'],
            'condition' => $config['condition'],
            'threshold' => $config['threshold'],
            'channels' => $config['channels'],
            'recipients' => $config['recipients'],
            'cooldown_minutes' => $config['cooldown_minutes'],
            'severity' => $config['severity'],
        ]);
    }

    public function checkAlerts(): void
    {
        $alerts = Alert::where('enabled', true)->get();

        foreach ($alerts as $alert) {
            $this->evaluateAlert($alert);
        }
    }

    private function evaluateAlert(Alert $alert): void
    {
        $currentValue = $this->getCurrentValue($alert->condition);
        $shouldTrigger = $this->evaluateCondition($alert, $currentValue);

        if ($shouldTrigger && !$this->isInCooldown($alert)) {
            $this->triggerAlert($alert, $currentValue);
        }
    }

    private function triggerAlert(Alert $alert, $value): void
    {
        foreach ($alert->channels as $channel) {
            switch ($channel) {
                case 'email':
                    $this->sendEmailAlert($alert, $value);
                    break;
                case 'slack':
                    $this->sendSlackAlert($alert, $value);
                    break;
                case 'webhook':
                    $this->sendWebhookAlert($alert, $value);
                    break;
            }
        }

        // Record alert trigger
        AlertTrigger::create([
            'alert_id' => $alert->id,
            'value' => $value,
            'triggered_at' => now(),
        ]);
    }
}
```

### Real-time Notifications

```javascript
// Real-time Notification System
class NotificationManager {
    constructor() {
        this.notifications = [];
        this.socket = null;
        this.init();
    }

    init() {
        this.setupWebSocket();
        this.setupUI();
    }

    setupWebSocket() {
        this.socket = new WebSocket('wss://your-app.com/notifications');

        this.socket.onmessage = (event) => {
            const notification = JSON.parse(event.data);
            this.handleNotification(notification);
        };
    }

    setupUI() {
        // Create notification container
        const container = document.createElement('div');
        container.id = 'notification-container';
        container.className = 'notification-container';
        document.body.appendChild(container);

        // Create notification bell
        const bell = document.createElement('div');
        bell.id = 'notification-bell';
        bell.className = 'notification-bell';
        bell.innerHTML = `
            <span class="bell-icon">🔔</span>
            <span class="notification-count" id="notification-count">0</span>
        `;
        document.getElementById('header').appendChild(bell);

        // Add click handler
        bell.addEventListener('click', () => {
            this.showNotifications();
        });
    }

    handleNotification(notification) {
        this.notifications.unshift(notification);
        this.updateNotificationCount();
        this.showToast(notification);

        // Store in localStorage for persistence
        localStorage.setItem('notifications', JSON.stringify(this.notifications.slice(0, 50)));
    }

    showToast(notification) {
        const toast = document.createElement('div');
        toast.className = `toast toast-${notification.severity}`;
        toast.innerHTML = `
            <div class="toast-header">
                <span class="toast-icon">${this.getIconForType(notification.type)}</span>
                <span class="toast-title">${notification.title}</span>
                <button class="toast-close">&times;</button>
            </div>
            <div class="toast-body">${notification.message}</div>
        `;

        document.getElementById('notification-container').appendChild(toast);

        // Auto-remove after 5 seconds
        setTimeout(() => {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        }, 5000);

        // Add close handler
        toast.querySelector('.toast-close').addEventListener('click', () => {
            toast.parentNode.removeChild(toast);
        });
    }

    updateNotificationCount() {
        const unreadCount = this.notifications.filter(n => !n.read).length;
        document.getElementById('notification-count').textContent = unreadCount;
        document.getElementById('notification-count').style.display = unreadCount > 0 ? 'block' : 'none';
    }

    showNotifications() {
        const modal = document.createElement('div');
        modal.className = 'modal notifications-modal';
        modal.innerHTML = `
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Notifications</h3>
                    <button class="modal-close">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="notifications-list">
                        ${this.notifications.map(notification => `
                            <div class="notification-item ${notification.read ? 'read' : 'unread'}">
                                <div class="notification-icon">${this.getIconForType(notification.type)}</div>
                                <div class="notification-content">
                                    <div class="notification-title">${notification.title}</div>
                                    <div class="notification-message">${notification.message}</div>
                                    <div class="notification-time">${this.formatTime(notification.created_at)}</div>
                                </div>
                                <div class="notification-actions">
                                    ${!notification.read ? '<button class="btn btn-sm mark-read">Mark Read</button>' : ''}
                                </div>
                            </div>
                        `).join('')}
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary mark-all-read">Mark All Read</button>
                </div>
            </div>
        `;

        document.body.appendChild(modal);
        modal.style.display = 'block';

        // Add event listeners
        modal.querySelector('.modal-close').addEventListener('click', () => {
            document.body.removeChild(modal);
        });

        modal.querySelector('.mark-all-read').addEventListener('click', () => {
            this.markAllAsRead();
        });
    }

    getIconForType(type) {
        const icons = {
            'security': '🛡️',
            'system': '⚙️',
            'user': '👤',
            'error': '❌',
            'warning': '⚠️',
            'info': 'ℹ️',
            'success': '✅'
        };
        return icons[type] || 'ℹ️';
    }

    formatTime(timestamp) {
        const date = new Date(timestamp);
        const now = new Date();
        const diff = now - date;

        if (diff < 60000) return 'Just now';
        if (diff < 3600000) return `${Math.floor(diff / 60000)}m ago`;
        if (diff < 86400000) return `${Math.floor(diff / 3600000)}h ago`;
        return date.toLocaleDateString();
    }

    markAllAsRead() {
        this.notifications.forEach(n => n.read = true);
        this.updateNotificationCount();
        localStorage.setItem('notifications', JSON.stringify(this.notifications));
    }
}

// Initialize notification manager
new NotificationManager();
```

## Data Export

### Export Functionality

```php
// Data Export Service
class AnalyticsExportService
{
    public function exportDashboardData(array $filters, string $format): string
    {
        $data = $this->gatherExportData($filters);

        switch ($format) {
            case 'pdf':
                return $this->generatePdfReport($data);
            case 'excel':
                return $this->generateExcelReport($data);
            case 'csv':
                return $this->generateCsvReport($data);
            default:
                throw new InvalidArgumentException("Unsupported format: {$format}");
        }
    }

    private function gatherExportData(array $filters): array
    {
        $query = DB::table('two_factor_analytics_events');

        // Apply date filter
        if (isset($filters['start_date'])) {
            $query->where('created_at', '>=', $filters['start_date']);
        }

        if (isset($filters['end_date'])) {
            $query->where('created_at', '<=', $filters['end_date']);
        }

        // Apply other filters
        foreach ($filters as $field => $value) {
            if (in_array($field, ['method', 'success', 'tenant_id'])) {
                $query->where($field, $value);
            }
        }

        return [
            'summary' => $this->generateSummary($query),
            'events' => $query->get(),
            'charts' => $this->generateChartData($query),
            'metadata' => [
                'generated_at' => now(),
                'filters' => $filters,
                'total_records' => $query->count(),
            ]
        ];
    }

    private function generatePdfReport(array $data): string
    {
        $pdf = new \TCPDF();
        $pdf->AddPage();

        // Add header
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'Laravel 2FA Analytics Report', 0, 1, 'C');
        $pdf->Ln(5);

        // Add summary
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell(0, 10, 'Executive Summary', 0, 1);
        $pdf->SetFont('helvetica', '', 10);

        foreach ($data['summary'] as $key => $value) {
            $pdf->Cell(60, 8, ucfirst(str_replace('_', ' ', $key)) . ':', 0, 0);
            $pdf->Cell(0, 8, $value, 0, 1);
        }

        $pdf->Ln(5);

        // Add charts as images (if available)
        if (isset($data['charts'])) {
            foreach ($data['charts'] as $chartName => $chartData) {
                $chartImage = $this->generateChartImage($chartData);
                if ($chartImage) {
                    $pdf->Image($chartImage, 10, null, 190);
                    $pdf->Ln(10);
                }
            }
        }

        // Add event details table
        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell(0, 10, 'Event Details', 0, 1);

        $pdf->SetFont('helvetica', '', 8);
        $pdf->Cell(30, 8, 'Date', 1, 0, 'C');
        $pdf->Cell(20, 8, 'Method', 1, 0, 'C');
        $pdf->Cell(20, 8, 'Success', 1, 0, 'C');
        $pdf->Cell(40, 8, 'IP Address', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Location', 1, 1, 'C');

        foreach ($data['events'] as $event) {
            $pdf->Cell(30, 6, $event->created_at, 1, 0);
            $pdf->Cell(20, 6, $event->method, 1, 0);
            $pdf->Cell(20, 6, $event->success ? 'Yes' : 'No', 1, 0);
            $pdf->Cell(40, 6, $event->ip_address, 1, 0);
            $pdf->Cell(30, 6, $event->location ?? 'N/A', 1, 1);
        }

        $filename = 'analytics_report_' . date('Y-m-d_H-i-s') . '.pdf';
        $filepath = storage_path('app/exports/' . $filename);
        $pdf->Output($filepath, 'F');

        return $filepath;
    }
}
```

## Multi-tenant Analytics

### Tenant Isolation

```php
// Multi-tenant Analytics
class MultiTenantAnalytics
{
    public function getTenantAnalytics(string $tenantId): array
    {
        return [
            'overview' => $this->getTenantOverview($tenantId),
            'usage' => $this->getTenantUsage($tenantId),
            'security' => $this->getTenantSecurity($tenantId),
            'performance' => $this->getTenantPerformance($tenantId),
        ];
    }

    public function compareTenants(array $tenantIds): array
    {
        $comparison = [];

        foreach ($tenantIds as $tenantId) {
            $comparison[$tenantId] = $this->getTenantMetrics($tenantId);
        }

        return [
            'tenants' => $comparison,
            'benchmarks' => $this->calculateBenchmarks($comparison),
            'insights' => $this->generateComparisonInsights($comparison),
        ];
    }

    private function getTenantOverview(string $tenantId): array
    {
        return DB::table('two_factor_analytics_events')
            ->where('tenant_id', $tenantId)
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('
                COUNT(*) as total_authentications,
                COUNT(DISTINCT user_id) as active_users,
                AVG(CASE WHEN success = 1 THEN 1 ELSE 0 END) * 100 as success_rate,
                COUNT(CASE WHEN success = 0 THEN 1 END) as failed_attempts
            ')
            ->first();
    }

    public function getTenantBilling(string $tenantId): array
    {
        return [
            'usage_summary' => $this->getTenantUsageSummary($tenantId),
            'cost_breakdown' => $this->getTenantCostBreakdown($tenantId),
            'billing_events' => $this->getTenantBillingEvents($tenantId),
        ];
    }
}
```

## API Integration

### Analytics API Endpoints

```php
// Analytics API Controller
class AnalyticsApiController extends Controller
{
    public function dashboard(Request $request)
    {
        $tenantId = $request->header('X-Tenant-ID');

        $data = [
            'overview' => $this->analyticsService->getOverview($tenantId),
            'methods' => $this->analyticsService->getMethodDistribution($tenantId),
            'security' => $this->analyticsService->getSecurityMetrics($tenantId),
            'geographic' => $this->analyticsService->getGeographicData($tenantId),
            'trends' => $this->analyticsService->getTrends($tenantId),
        ];

        return response()->json($data);
    }

    public function customMetric(Request $request, string $metricId)
    {
        $metric = CustomMetric::findOrFail($metricId);

        // Check tenant access
        if ($metric->tenant_id && $metric->tenant_id !== $request->header('X-Tenant-ID')) {
            abort(403);
        }

        $result = $this->customMetricsService->calculateMetric($metric);

        return response()->json($result);
    }

    public function export(Request $request)
    {
        $request->validate([
            'format' => 'required|in:pdf,excel,csv',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'filters' => 'array',
        ]);

        $filepath = $this->exportService->exportDashboardData(
            $request->only(['start_date', 'end_date', 'filters']),
            $request->input('format')
        );

        return response()->download($filepath)->deleteFileAfterSend();
    }
}
```

---

**Analytics Dashboard Complete!** 📊

Your Laravel 2FA Analytics Dashboard is now ready to provide comprehensive insights into your 2FA implementation. For additional monitoring features, see our [Monitoring Guide](../operations/monitoring.md).