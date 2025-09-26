# 🚀 WebMonks Laravel 2FA - Enterprise API v2.0

## 🔐 Complete API-First Architecture with GraphQL & WebSocket Support

### ✨ Enterprise Features

- **🎯 GraphQL API** - Modern, flexible, and efficient queries
- **🌐 RESTful API v2.0** - HATEOAS compliant with comprehensive endpoints
- **⚡ Real-time WebSocket** - Live events and subscriptions
- **🏢 Multi-tenant Architecture** - Complete tenant isolation
- **🔑 API Key Management** - Creation, rotation, and analytics
- **🪝 Webhook System** - Reliable event delivery with retry logic
- **📊 Advanced Analytics** - Real-time monitoring and metrics
- **🛠 Auto-generated SDKs** - Support for 6+ programming languages
- **📖 Interactive Documentation** - OpenAPI 3.0, Postman collections

---

## 📋 Table of Contents

- [🚀 Quick Start](#-quick-start)
- [🔧 Installation](#-installation)
- [🏗 Architecture Overview](#-architecture-overview)
- [🎯 GraphQL API](#-graphql-api)
- [🌐 RESTful API v2.0](#-restful-api-v20)
- [⚡ WebSocket & Real-time](#-websocket--real-time)
- [🔑 Authentication & Security](#-authentication--security)
- [🏢 Multi-tenant Features](#-multi-tenant-features)
- [📊 Analytics & Monitoring](#-analytics--monitoring)
- [🛠 SDK Integration](#-sdk-integration)
- [📖 Documentation](#-documentation)
- [🔧 Configuration](#-configuration)

---

## 🚀 Quick Start

### 1. Enable API Features

```bash
# Install additional dependencies
composer require rebing/graphql-laravel pusher/pusher-php-server laravel/passport

# Publish API configurations
php artisan vendor:publish --provider="WebMonks\Laravel2FA\Laravel2FAServiceProvider" --tag="api-config"

# Run API migrations
php artisan migrate --path=vendor/webmonks/laravel-2fa/database/migrations
```

### 2. Configure Environment

```env
# GraphQL Settings
WM2FA_GRAPHQL_ENABLED=true
WM2FA_GRAPHQL_ENDPOINT=/graphql
WM2FA_GRAPHQL_PLAYGROUND=true

# WebSocket Settings
PUSHER_APP_ID=your-pusher-app-id
PUSHER_APP_KEY=your-pusher-key
PUSHER_APP_SECRET=your-pusher-secret
PUSHER_APP_CLUSTER=mt1

# API Configuration
WM2FA_API_VERSION=2.0
WM2FA_API_RATE_LIMIT=1000
WM2FA_API_DOCS_ENABLED=true
```

### 3. Generate API Key

```bash
php artisan twofactor:api-key:create --name="My App" --permissions="read,write"
```

---

## 🏗 Architecture Overview

```
┌─────────────────────────────────────────────────────────────┐
│                    WebMonks Laravel 2FA                    │
│                   Enterprise API v2.0                      │
├─────────────────────────────────────────────────────────────┤
│                                                             │
│  ┌─────────────┐  ┌─────────────┐  ┌─────────────────────┐ │
│  │   GraphQL   │  │ RESTful API │  │    WebSocket        │ │
│  │     API     │  │    v2.0     │  │   Broadcasting      │ │
│  └─────────────┘  └─────────────┘  └─────────────────────┘ │
│                                                             │
├─────────────────────────────────────────────────────────────┤
│                                                             │
│  ┌─────────────┐  ┌─────────────┐  ┌─────────────────────┐ │
│  │ Multi-tenant│  │  API Key    │  │     Webhook         │ │
│  │ Isolation   │  │ Management  │  │     System          │ │
│  └─────────────┘  └─────────────┘  └─────────────────────┘ │
│                                                             │
├─────────────────────────────────────────────────────────────┤
│                                                             │
│  ┌─────────────┐  ┌─────────────┐  ┌─────────────────────┐ │
│  │ Analytics & │  │   Rate      │  │     SDK             │ │
│  │ Monitoring  │  │  Limiting   │  │   Generation        │ │
│  └─────────────┘  └─────────────┘  └─────────────────────┘ │
│                                                             │
└─────────────────────────────────────────────────────────────┘
```

---

## 🎯 GraphQL API

### Endpoint
```
POST /graphql
GET  /graphql (for queries only)
```

### Example Query

```graphql
query GetTwoFactorStatus {
  user {
    id
    email
    two_factor_enabled
    two_factor_methods
    two_factor_auth {
      totp_enabled
      email_enabled
      sms_enabled
      webauthn_enabled
      last_used_at
    }
    webauthn_credentials {
      id
      name
      device_type
      last_used_at
    }
  }
}
```

### Example Mutation

```graphql
mutation EnableTwoFactor($method: TwoFactorMethod!, $phone: String) {
  enableTwoFactor(method: $method, phone: $phone) {
    id
    totp_enabled
    sms_enabled
    email_enabled
    qr_code_url
  }
}
```

### Real-time Subscription

```graphql
subscription TwoFactorEvents($userId: Int) {
  twoFactorEvents(user_id: $userId, events: ["verified", "failed"]) {
    event_type
    user_id
    method
    timestamp
    metadata
  }
}
```

---

## 🌐 RESTful API v2.0

### Base URL
```
https://your-api.com/api/v2
```

### Core Endpoints

#### Two-Factor Authentication
```bash
# Get 2FA status
GET /api/v2/two-factor

# Enable 2FA
POST /api/v2/two-factor
{
  "method": "totp",
  "device_name": "My Phone"
}

# Verify 2FA code
POST /api/v2/two-factor/verify
{
  "code": "123456",
  "method": "totp"
}

# Generate recovery codes
POST /api/v2/two-factor/recovery-codes
```

#### API Key Management
```bash
# List API keys
GET /api/v2/api-keys

# Create API key
POST /api/v2/api-keys
{
  "name": "My Application",
  "permissions": ["read", "write"],
  "expires_days": 90
}

# Rotate API key
POST /api/v2/api-keys/{id}/rotate
```

#### Webhook Management
```bash
# List webhooks
GET /api/v2/webhooks

# Create webhook
POST /api/v2/webhooks
{
  "name": "2FA Events",
  "url": "https://your-app.com/webhooks/2fa",
  "event_types": ["two_factor_enabled", "two_factor_verified"],
  "secret": "webhook-secret"
}

# Test webhook
POST /api/v2/webhooks/{id}/test
```

### HATEOAS Response Format

```json
{
  "data": {
    "id": 1,
    "method": "totp",
    "enabled": true,
    "verified_at": "2024-01-15T10:30:00Z"
  },
  "meta": {
    "message": "Two-factor authentication verified successfully"
  },
  "links": {
    "self": "/api/v2/two-factor/1",
    "user": "/api/v2/users/123",
    "disable": "/api/v2/two-factor/1",
    "recovery-codes": "/api/v2/two-factor/recovery-codes"
  }
}
```

---

## ⚡ WebSocket & Real-time

### WebSocket Connection

```javascript
// Using Pusher
const pusher = new Pusher('your-pusher-key', {
  cluster: 'mt1',
  encrypted: true,
  authEndpoint: '/api/v2/broadcasting/auth',
  auth: {
    headers: {
      'Authorization': 'Bearer your-jwt-token',
      'X-Tenant-ID': 'your-tenant-id'
    }
  }
});

// Subscribe to private user channel
const channel = pusher.subscribe('private-user.123.two-factor');

// Listen for 2FA events
channel.bind('two-factor-verified', (data) => {
  console.log('2FA verified:', data);
});

channel.bind('two-factor-failed', (data) => {
  console.log('2FA failed:', data);
});
```

### Available Channels

| Channel | Access | Description |
|---------|--------|-------------|
| `private-user.{userId}.two-factor` | User | Personal 2FA events |
| `private-tenant.{tenantId}.audit` | Admin | Tenant audit events |
| `private-tenant.{tenantId}.webhooks` | Webhook Manager | Webhook events |
| `private-tenant.{tenantId}.analytics` | Analytics Viewer | Analytics updates |
| `system-status` | Public | System status updates |

---

## 🔑 Authentication & Security

### Authentication Methods

1. **API Key Authentication**
   ```bash
   curl -H "X-API-Key: wm2fa_your-api-key" \
        https://your-api.com/api/v2/two-factor
   ```

2. **JWT Bearer Token**
   ```bash
   curl -H "Authorization: Bearer your-jwt-token" \
        https://your-api.com/api/v2/two-factor
   ```

3. **Session Authentication**
   ```bash
   curl -H "Cookie: laravel_session=your-session-cookie" \
        https://your-api.com/api/v2/two-factor
   ```

### Rate Limiting

| Tier | Per Minute | Per Hour | Per Day |
|------|------------|----------|---------|
| API Key | 120 | 2000 | 20000 |
| JWT Token | 100 | 1500 | 15000 |
| Session | 60 | 1000 | 10000 |
| Public | 30 | 500 | 5000 |

### Security Headers

All API responses include security headers:
```
X-RateLimit-Limit: 120
X-RateLimit-Remaining: 119
X-RateLimit-Reset: 1642248000
X-Frame-Options: DENY
X-Content-Type-Options: nosniff
X-XSS-Protection: 1; mode=block
```

---

## 🏢 Multi-tenant Features

### Tenant Isolation

Every API request is automatically isolated by tenant:

```bash
# Tenant ID is required for all requests
curl -H "X-Tenant-ID: 550e8400-e29b-41d4-a716-446655440000" \
     -H "X-API-Key: your-api-key" \
     https://your-api.com/api/v2/two-factor
```

### Tenant Management

```bash
# Get current tenant info
GET /api/v2/tenants/current

# Get tenant usage statistics
GET /api/v2/tenants/current/usage

# Update tenant settings
PATCH /api/v2/tenants/current
{
  "settings": {
    "allowed_2fa_methods": ["totp", "email", "sms"],
    "max_api_keys_per_user": 5,
    "webhook_retry_attempts": 3
  }
}
```

---

## 📊 Analytics & Monitoring

### Analytics Endpoints

```bash
# Overview dashboard
GET /api/v2/analytics/overview?timeframe=7d

# Two-factor metrics
GET /api/v2/analytics/two-factor-metrics?granularity=hourly

# Authentication success rates
GET /api/v2/analytics/authentication-rates?method=totp

# Method adoption statistics
GET /api/v2/analytics/method-adoption

# API usage statistics
GET /api/v2/analytics/api-usage?granularity=daily

# Security events
GET /api/v2/analytics/security-events?severity=high

# Real-time data
GET /api/v2/analytics/realtime
```

### Analytics Export

```bash
# Export analytics data
POST /api/v2/analytics/export
{
  "format": "json",
  "timeframe": "30d",
  "metrics": ["two_factor", "api_usage", "security"]
}
```

### Example Response

```json
{
  "data": {
    "user_metrics": {
      "total_users": 1250,
      "users_with_2fa": 987,
      "adoption_rate": 78.96,
      "new_2fa_users": 45
    },
    "authentication_metrics": {
      "total_attempts": 15420,
      "successful_attempts": 14891,
      "failed_attempts": 529,
      "success_rate": 96.57
    },
    "method_distribution": {
      "totp": 542,
      "email": 298,
      "sms": 147,
      "webauthn": 89
    }
  }
}
```

---

## 🛠 SDK Integration

### Available SDKs

- **JavaScript/TypeScript** - `npm install @webmonks/laravel-2fa-sdk`
- **PHP** - `composer require webmonks/laravel-2fa-sdk`
- **Python** - `pip install webmonks-laravel-2fa-sdk`
- **Ruby** - `gem install webmonks-laravel-2fa-sdk`
- **Go** - `go get github.com/webmonks-technologies/laravel-2fa-sdk-go`
- **Java** - Maven/Gradle support

### JavaScript SDK Example

```javascript
import { WebMonks2FA } from '@webmonks/laravel-2fa-sdk';

const client = new WebMonks2FA({
  baseUrl: 'https://your-api.com/api/v2',
  apiKey: 'your-api-key',
  tenantId: 'your-tenant-id'
});

// Enable 2FA
const result = await client.twoFactor.enable({
  method: 'totp',
  deviceName: 'My Phone'
});

// Real-time events
client.on('two-factor-verified', (event) => {
  console.log('2FA verified:', event);
});
```

### PHP SDK Example

```php
use WebMonks\Laravel2FA\SDK\Client;

$client = new Client([
    'base_url' => 'https://your-api.com/api/v2',
    'api_key' => 'your-api-key',
    'tenant_id' => 'your-tenant-id',
]);

$result = $client->twoFactor()->enable([
    'method' => 'totp',
    'device_name' => 'My Phone'
]);
```

---

## 📖 Documentation

### Interactive Documentation

Visit `/api/v2/docs` for interactive API documentation with:

- **Swagger UI** - Try API endpoints directly
- **GraphQL Playground** - Interactive GraphQL queries
- **Postman Collection** - Ready-to-import collection
- **SDK Examples** - Code samples in multiple languages

### Documentation Endpoints

```bash
# Interactive documentation
GET /api/v2/docs

# OpenAPI 3.0 specification
GET /api/v2/docs/openapi.json

# Postman collection
GET /api/v2/docs/postman.json

# GraphQL schema
GET /api/v2/docs/graphql-schema.json

# Download SDKs
GET /api/v2/sdk/{language}  # javascript, typescript, php, python, ruby, go
```

---

## 🔧 Configuration

### API Configuration

```php
// config/two-factor.php
return [
    'api' => [
        'enabled' => true,
        'version' => '2.0',
        'rate_limit' => [
            'api_key' => 120,      // per minute
            'jwt' => 100,          // per minute
            'session' => 60,       // per minute
            'public' => 30,        // per minute
        ],
        'cors' => [
            'allowed_origins' => ['*'],
            'allowed_methods' => ['GET', 'POST', 'PUT', 'DELETE', 'PATCH'],
            'allowed_headers' => ['*'],
        ],
    ],
    'graphql' => [
        'enabled' => true,
        'endpoint' => '/graphql',
        'playground' => env('APP_ENV') !== 'production',
        'security' => [
            'query_max_complexity' => 1000,
            'query_max_depth' => 15,
        ],
    ],
    'websocket' => [
        'enabled' => true,
        'driver' => 'pusher',
        'max_connections_per_tenant' => 100,
        'auth_timeout' => 10,
    ],
];
```

### Multi-tenant Configuration

```php
// config/multi-tenant.php
return [
    'isolation' => [
        'database' => false,  // Use tenant_id filtering instead
        'cache' => true,      // Prefix cache keys with tenant ID
        'queue' => true,      // Separate queues per tenant
        'storage' => true,    // Separate storage paths
    ],
    'limits' => [
        'default' => [
            'users' => 1000,
            'api_keys' => 50,
            'webhooks' => 10,
            'api_requests_per_day' => 100000,
        ],
    ],
];
```

---

## 🎉 Getting Started

1. **Install Dependencies**
   ```bash
   composer require webmonks/laravel-2fa
   ```

2. **Configure Environment**
   ```bash
   php artisan vendor:publish --provider="WebMonks\Laravel2FA\Laravel2FAServiceProvider"
   ```

3. **Run Migrations**
   ```bash
   php artisan migrate
   ```

4. **Create API Key**
   ```bash
   php artisan twofactor:api-key:create --name="My App"
   ```

5. **Start Using the API**
   ```bash
   curl -H "X-API-Key: your-key" https://your-app.com/api/v2/two-factor
   ```

---

## 🤝 Support

- **Documentation**: [API Docs](https://your-api.com/api/v2/docs)
- **Issues**: [GitHub Issues](https://github.com/webmonks-technologies/laravel-2fa/issues)
- **Email**: [support@webmonks.in](mailto:support@webmonks.in)
- **Slack**: [WebMonks Community](https://webmonks.slack.com)

---

## 📄 License

This package is licensed under the [MIT License](LICENSE).

---

**Built with ❤️ by [WebMonks Technologies](https://webmonks.in)**