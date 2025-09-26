# Laravel 2FA v1.2 API Reference

Complete API documentation for Laravel 2FA v1.2 Enterprise, including REST API, GraphQL API, and SDK integration examples.

## Table of Contents

- [API Overview](#api-overview)
- [Authentication](#authentication)
- [REST API Reference](#rest-api-reference)
- [GraphQL API Reference](#graphql-api-reference)
- [WebAuthn JavaScript API](#webauthn-javascript-api)
- [Webhooks](#webhooks)
- [Rate Limiting](#rate-limiting)
- [Error Handling](#error-handling)
- [SDK Examples](#sdk-examples)

## API Overview

Laravel 2FA v1.2 Enterprise provides multiple API interfaces:

- **REST API**: Traditional HTTP REST endpoints for all 2FA operations
- **GraphQL API**: Modern GraphQL interface with real-time subscriptions
- **WebAuthn API**: JavaScript API for WebAuthn/FIDO2 operations
- **WebSocket API**: Real-time notifications and dashboard updates

### Base URLs

```
REST API: https://your-app.com/api/2fa/v1
GraphQL: https://your-app.com/api/graphql
WebSocket: wss://your-app.com/websocket
```

### API Versions

| Version | Status | Support Until | Features |
|---------|--------|---------------|----------|
| v1.2 | Current | 2026-01-01 | Full Enterprise Features |
| v1.1 | Deprecated | 2025-06-01 | Basic + Advanced Methods |
| v1.0 | Deprecated | 2025-01-01 | Core Features Only |

## Authentication

### API Key Authentication

```http
Authorization: Bearer your-api-key
Content-Type: application/json
X-API-Version: v1.2
```

### Session Authentication

```http
Cookie: laravel_session=your-session-cookie
X-CSRF-TOKEN: your-csrf-token
```

### Multi-Tenant Authentication

```http
Authorization: Bearer your-api-key
X-Tenant-ID: tenant-123
# or
Host: tenant-123.your-app.com
```

## REST API Reference

### Authentication Endpoints

#### Check 2FA Status
```http
GET /api/2fa/v1/status
Authorization: Bearer {token}
```

**Response:**
```json
{
  "enabled": true,
  "methods": [
    {
      "type": "email",
      "enabled": true,
      "verified": true,
      "last_used_at": "2024-01-15T10:30:00Z"
    },
    {
      "type": "totp",
      "enabled": true,
      "verified": true,
      "device_name": "Google Authenticator",
      "last_used_at": "2024-01-14T15:45:00Z"
    },
    {
      "type": "webauthn",
      "enabled": true,
      "verified": true,
      "devices": [
        {
          "id": "device-123",
          "name": "YubiKey 5 NFC",
          "type": "cross-platform",
          "registered_at": "2024-01-10T09:00:00Z",
          "last_used_at": "2024-01-15T08:20:00Z"
        }
      ]
    }
  ],
  "recovery_codes_remaining": 6,
  "trusted_devices": 2
}
```

#### Enable 2FA Method
```http
POST /api/2fa/v1/enable
Authorization: Bearer {token}
Content-Type: application/json

{
  "method": "email",
  "phone": "+1234567890" // required for SMS/WhatsApp/Voice
}
```

**Response:**
```json
{
  "success": true,
  "method": "email",
  "setup_required": false,
  "qr_code": null, // Present for TOTP
  "backup_codes": null // Present for first method
}
```

#### Generate Verification Code
```http
POST /api/2fa/v1/generate
Authorization: Bearer {token}
Content-Type: application/json

{
  "method": "sms",
  "phone": "+1234567890" // optional if already set
}
```

**Response:**
```json
{
  "success": true,
  "method": "sms",
  "sent_to": "+1****567890",
  "expires_at": "2024-01-15T10:40:00Z",
  "delivery_id": "sms-delivery-123"
}
```

#### Verify Code
```http
POST /api/2fa/v1/verify
Authorization: Bearer {token}
Content-Type: application/json

{
  "method": "sms",
  "code": "123456",
  "trust_device": false
}
```

**Response:**
```json
{
  "success": true,
  "verified": true,
  "device_trusted": false,
  "expires_at": "2024-01-15T18:30:00Z"
}
```

### TOTP Endpoints

#### Generate TOTP Secret
```http
POST /api/2fa/v1/totp/setup
Authorization: Bearer {token}
```

**Response:**
```json
{
  "secret": "ABCDEFGHIJKLMNOP",
  "qr_code": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAA...",
  "qr_code_url": "otpauth://totp/Your%20App:user@example.com?secret=ABCDEFGHIJKLMNOP&issuer=Your%20App",
  "backup_codes": [
    "12345-67890",
    "23456-78901"
  ]
}
```

#### Verify TOTP Setup
```http
POST /api/2fa/v1/totp/verify-setup
Authorization: Bearer {token}
Content-Type: application/json

{
  "code": "123456"
}
```

### WebAuthn Endpoints

#### Get Registration Options
```http
POST /api/2fa/v1/webauthn/registration/options
Authorization: Bearer {token}
Content-Type: application/json

{
  "device_name": "YubiKey 5 NFC",
  "authenticator_attachment": "cross-platform" // optional
}
```

**Response:**
```json
{
  "challenge": "random-challenge-string",
  "rp": {
    "name": "Your App",
    "id": "yourapp.com"
  },
  "user": {
    "id": "user-123",
    "name": "user@example.com",
    "displayName": "John Doe"
  },
  "pubKeyCredParams": [
    {
      "alg": -7,
      "type": "public-key"
    }
  ],
  "timeout": 60000,
  "attestation": "none",
  "excludeCredentials": [],
  "authenticatorSelection": {
    "authenticatorAttachment": "cross-platform",
    "requireResidentKey": false,
    "userVerification": "preferred"
  }
}
```

#### Complete Registration
```http
POST /api/2fa/v1/webauthn/registration/verify
Authorization: Bearer {token}
Content-Type: application/json

{
  "device_name": "YubiKey 5 NFC",
  "credential": {
    "id": "credential-id",
    "rawId": "base64-raw-id",
    "response": {
      "clientDataJSON": "base64-client-data",
      "attestationObject": "base64-attestation"
    },
    "type": "public-key"
  }
}
```

#### Get Authentication Options
```http
POST /api/2fa/v1/webauthn/authentication/options
Authorization: Bearer {token}
```

**Response:**
```json
{
  "challenge": "auth-challenge-string",
  "timeout": 60000,
  "rpId": "yourapp.com",
  "allowCredentials": [
    {
      "id": "credential-id",
      "type": "public-key",
      "transports": ["usb", "nfc"]
    }
  ],
  "userVerification": "preferred"
}
```

#### Verify Authentication
```http
POST /api/2fa/v1/webauthn/authentication/verify
Authorization: Bearer {token}
Content-Type: application/json

{
  "credential": {
    "id": "credential-id",
    "rawId": "base64-raw-id",
    "response": {
      "clientDataJSON": "base64-client-data",
      "authenticatorData": "base64-authenticator-data",
      "signature": "base64-signature",
      "userHandle": "base64-user-handle"
    },
    "type": "public-key"
  }
}
```

### Push Notification Endpoints

#### Register Push Device
```http
POST /api/2fa/v1/push/register
Authorization: Bearer {token}
Content-Type: application/json

{
  "token": "fcm-device-token",
  "platform": "android", // or "ios", "web"
  "device_name": "John's iPhone",
  "device_info": {
    "model": "iPhone 13",
    "os_version": "iOS 15.1",
    "app_version": "1.2.0"
  }
}
```

#### Send Push Challenge
```http
POST /api/2fa/v1/push/challenge
Authorization: Bearer {token}
Content-Type: application/json

{
  "message": "Approve sign-in attempt",
  "metadata": {
    "ip_address": "192.168.1.1",
    "location": "San Francisco, CA",
    "user_agent": "Mozilla/5.0..."
  }
}
```

#### Respond to Push Challenge
```http
POST /api/2fa/v1/push/respond
Authorization: Bearer {token}
Content-Type: application/json

{
  "challenge_id": "challenge-uuid",
  "approved": true,
  "biometric_used": true,
  "location": {
    "latitude": 37.7749,
    "longitude": -122.4194
  },
  "device_info": {
    "battery_level": 85,
    "network_type": "wifi"
  }
}
```

### Recovery Codes

#### Generate Recovery Codes
```http
POST /api/2fa/v1/recovery-codes/generate
Authorization: Bearer {token}
```

**Response:**
```json
{
  "codes": [
    "12345-67890",
    "23456-78901",
    "34567-89012",
    "45678-90123",
    "56789-01234",
    "67890-12345",
    "78901-23456",
    "89012-34567"
  ],
  "created_at": "2024-01-15T10:30:00Z"
}
```

#### Use Recovery Code
```http
POST /api/2fa/v1/recovery-codes/verify
Authorization: Bearer {token}
Content-Type: application/json

{
  "code": "12345-67890"
}
```

### Trusted Devices

#### Get Trusted Devices
```http
GET /api/2fa/v1/trusted-devices
Authorization: Bearer {token}
```

**Response:**
```json
{
  "devices": [
    {
      "id": "device-123",
      "name": "Chrome on MacBook Pro",
      "fingerprint": "device-fingerprint-hash",
      "ip_address": "192.168.1.100",
      "user_agent": "Mozilla/5.0...",
      "location": "San Francisco, CA",
      "trusted_at": "2024-01-10T14:20:00Z",
      "expires_at": "2024-02-09T14:20:00Z",
      "last_used_at": "2024-01-15T09:30:00Z"
    }
  ]
}
```

#### Remove Trusted Device
```http
DELETE /api/2fa/v1/trusted-devices/{device-id}
Authorization: Bearer {token}
```

### Analytics Endpoints (Enterprise)

#### Get Dashboard Data
```http
GET /api/2fa/v1/analytics/dashboard
Authorization: Bearer {token}
X-Tenant-ID: tenant-123
```

**Response:**
```json
{
  "overview": {
    "total_users": 10000,
    "active_2fa_users": 8500,
    "success_rate": 98.5,
    "total_authentications_today": 15000
  },
  "methods": {
    "email": 45.2,
    "totp": 32.1,
    "webauthn": 15.3,
    "sms": 7.4
  },
  "security": {
    "failed_attempts_today": 230,
    "blocked_ips": 15,
    "suspicious_activities": 8,
    "risk_score": 0.12
  },
  "geographic": [
    {
      "country": "US",
      "authentications": 8500,
      "success_rate": 98.8
    }
  ]
}
```

#### Get Usage Statistics
```http
GET /api/2fa/v1/analytics/usage
Authorization: Bearer {token}
Query Parameters:
- period: day|week|month|year
- start_date: 2024-01-01
- end_date: 2024-01-31
- method: email|sms|totp|webauthn
- tenant_id: tenant-123
```

## GraphQL API Reference

### GraphQL Endpoint
```
POST /api/graphql
Content-Type: application/json
Authorization: Bearer {token}
```

### Schema Overview

```graphql
type Query {
  twoFactorStatus: TwoFactorStatus
  twoFactorMethods: [TwoFactorMethod]
  trustedDevices: [TrustedDevice]
  recoveryCodesRemaining: Int
  analytics: AnalyticsData
}

type Mutation {
  enableTwoFactor(method: String!, phone: String): EnableTwoFactorResult
  generateCode(method: String!, phone: String): GenerateCodeResult
  verifyCode(method: String!, code: String!, trustDevice: Boolean): VerifyCodeResult
  registerWebAuthnDevice(deviceName: String!, credential: WebAuthnCredentialInput): RegisterDeviceResult
  generateRecoveryCodes: RecoveryCodesResult
}

type Subscription {
  twoFactorEvents: TwoFactorEvent
  analyticsUpdates: AnalyticsUpdate
}
```

### Example Queries

#### Check 2FA Status
```graphql
query GetTwoFactorStatus {
  twoFactorStatus {
    enabled
    methods {
      type
      enabled
      verified
      lastUsedAt
      ... on TOTPMethod {
        deviceName
      }
      ... on WebAuthnMethod {
        devices {
          id
          name
          type
          registeredAt
          lastUsedAt
        }
      }
    }
    recoveryCodesRemaining
    trustedDevices {
      id
      name
      trustedAt
      expiresAt
    }
  }
}
```

#### Enable 2FA Method
```graphql
mutation EnableTwoFactor($method: String!, $phone: String) {
  enableTwoFactor(method: $method, phone: $phone) {
    success
    method
    setupRequired
    qrCode
    backupCodes
    errors {
      field
      message
    }
  }
}
```

#### Real-time Subscriptions
```graphql
subscription TwoFactorUpdates {
  twoFactorEvents {
    type
    method
    timestamp
    success
    metadata {
      ipAddress
      userAgent
      location
    }
  }
}
```

## WebAuthn JavaScript API

### Client-Side Implementation

```javascript
// WebAuthn Registration
class WebAuthnService {
  async register(deviceName) {
    try {
      // Get registration options from server
      const response = await fetch('/api/2fa/v1/webauthn/registration/options', {
        method: 'POST',
        headers: {
          'Authorization': `Bearer ${apiKey}`,
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({ device_name: deviceName })
      });

      const options = await response.json();

      // Convert options for WebAuthn API
      const publicKeyCredentialCreationOptions = {
        challenge: this.base64ToArrayBuffer(options.challenge),
        rp: options.rp,
        user: {
          id: this.base64ToArrayBuffer(options.user.id),
          name: options.user.name,
          displayName: options.user.displayName
        },
        pubKeyCredParams: options.pubKeyCredParams,
        timeout: options.timeout,
        attestation: options.attestation,
        excludeCredentials: options.excludeCredentials.map(cred => ({
          id: this.base64ToArrayBuffer(cred.id),
          type: cred.type,
          transports: cred.transports
        })),
        authenticatorSelection: options.authenticatorSelection
      };

      // Create credential
      const credential = await navigator.credentials.create({
        publicKey: publicKeyCredentialCreationOptions
      });

      // Send credential to server
      const verificationResponse = await fetch('/api/2fa/v1/webauthn/registration/verify', {
        method: 'POST',
        headers: {
          'Authorization': `Bearer ${apiKey}`,
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          device_name: deviceName,
          credential: {
            id: credential.id,
            rawId: this.arrayBufferToBase64(credential.rawId),
            response: {
              clientDataJSON: this.arrayBufferToBase64(credential.response.clientDataJSON),
              attestationObject: this.arrayBufferToBase64(credential.response.attestationObject)
            },
            type: credential.type
          }
        })
      });

      return await verificationResponse.json();
    } catch (error) {
      console.error('WebAuthn registration failed:', error);
      throw error;
    }
  }

  async authenticate() {
    try {
      // Get authentication options
      const response = await fetch('/api/2fa/v1/webauthn/authentication/options', {
        method: 'POST',
        headers: {
          'Authorization': `Bearer ${apiKey}`,
          'Content-Type': 'application/json'
        }
      });

      const options = await response.json();

      // Convert options for WebAuthn API
      const publicKeyCredentialRequestOptions = {
        challenge: this.base64ToArrayBuffer(options.challenge),
        timeout: options.timeout,
        rpId: options.rpId,
        allowCredentials: options.allowCredentials.map(cred => ({
          id: this.base64ToArrayBuffer(cred.id),
          type: cred.type,
          transports: cred.transports
        })),
        userVerification: options.userVerification
      };

      // Get assertion
      const assertion = await navigator.credentials.get({
        publicKey: publicKeyCredentialRequestOptions
      });

      // Verify assertion
      const verificationResponse = await fetch('/api/2fa/v1/webauthn/authentication/verify', {
        method: 'POST',
        headers: {
          'Authorization': `Bearer ${apiKey}`,
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          credential: {
            id: assertion.id,
            rawId: this.arrayBufferToBase64(assertion.rawId),
            response: {
              clientDataJSON: this.arrayBufferToBase64(assertion.response.clientDataJSON),
              authenticatorData: this.arrayBufferToBase64(assertion.response.authenticatorData),
              signature: this.arrayBufferToBase64(assertion.response.signature),
              userHandle: assertion.response.userHandle ?
                this.arrayBufferToBase64(assertion.response.userHandle) : null
            },
            type: assertion.type
          }
        })
      });

      return await verificationResponse.json();
    } catch (error) {
      console.error('WebAuthn authentication failed:', error);
      throw error;
    }
  }

  // Utility methods
  base64ToArrayBuffer(base64) {
    const binaryString = window.atob(base64);
    const len = binaryString.length;
    const bytes = new Uint8Array(len);
    for (let i = 0; i < len; i++) {
      bytes[i] = binaryString.charCodeAt(i);
    }
    return bytes.buffer;
  }

  arrayBufferToBase64(buffer) {
    const bytes = new Uint8Array(buffer);
    let binary = '';
    for (let i = 0; i < bytes.byteLength; i++) {
      binary += String.fromCharCode(bytes[i]);
    }
    return window.btoa(binary);
  }
}

// Usage
const webauthn = new WebAuthnService();

// Register device
document.getElementById('register-webauthn').addEventListener('click', async () => {
  try {
    const result = await webauthn.register('My Security Key');
    console.log('Registration successful:', result);
  } catch (error) {
    console.error('Registration failed:', error);
  }
});

// Authenticate
document.getElementById('authenticate-webauthn').addEventListener('click', async () => {
  try {
    const result = await webauthn.authenticate();
    console.log('Authentication successful:', result);
  } catch (error) {
    console.error('Authentication failed:', error);
  }
});
```

## Webhooks

### Webhook Configuration

```http
POST /api/2fa/v1/webhooks
Authorization: Bearer {token}
Content-Type: application/json

{
  "url": "https://your-app.com/webhooks/2fa",
  "events": [
    "2fa.enabled",
    "2fa.disabled",
    "2fa.verified",
    "2fa.failed",
    "2fa.recovery_used",
    "webauthn.registered",
    "webauthn.authenticated",
    "security.suspicious_activity"
  ],
  "secret": "webhook-secret-key"
}
```

### Webhook Events

#### 2FA Enabled
```json
{
  "event": "2fa.enabled",
  "timestamp": "2024-01-15T10:30:00Z",
  "user_id": "user-123",
  "tenant_id": "tenant-456",
  "method": "totp",
  "metadata": {
    "ip_address": "192.168.1.1",
    "user_agent": "Mozilla/5.0...",
    "location": "San Francisco, CA"
  }
}
```

#### WebAuthn Device Registered
```json
{
  "event": "webauthn.registered",
  "timestamp": "2024-01-15T10:30:00Z",
  "user_id": "user-123",
  "tenant_id": "tenant-456",
  "device": {
    "id": "device-123",
    "name": "YubiKey 5 NFC",
    "type": "cross-platform",
    "aaguid": "f8a011f3-8c0a-4d15-8006-17111f9edc7d"
  },
  "metadata": {
    "ip_address": "192.168.1.1",
    "user_agent": "Mozilla/5.0..."
  }
}
```

#### Security Alert
```json
{
  "event": "security.suspicious_activity",
  "timestamp": "2024-01-15T10:30:00Z",
  "user_id": "user-123",
  "tenant_id": "tenant-456",
  "alert_type": "multiple_failures",
  "severity": "medium",
  "details": {
    "failed_attempts": 5,
    "ip_address": "192.168.1.1",
    "location": "Unknown",
    "risk_score": 0.75
  }
}
```

### Webhook Verification

```php
// Verify webhook signature
function verifyWebhookSignature($payload, $signature, $secret) {
    $computedSignature = 'sha256=' . hash_hmac('sha256', $payload, $secret);
    return hash_equals($signature, $computedSignature);
}
```

## Rate Limiting

### Rate Limit Headers

```http
X-RateLimit-Limit: 100
X-RateLimit-Remaining: 95
X-RateLimit-Reset: 1642284000
```

### Rate Limits by Endpoint

| Endpoint | Limit | Window |
|----------|--------|--------|
| `/api/2fa/v1/generate` | 5 requests | 1 minute |
| `/api/2fa/v1/verify` | 10 requests | 5 minutes |
| `/api/2fa/v1/status` | 100 requests | 1 hour |
| `/api/2fa/v1/analytics/*` | 500 requests | 1 hour |

### Rate Limit Exceeded Response

```json
{
  "error": "rate_limit_exceeded",
  "message": "Too many requests. Try again in 60 seconds.",
  "retry_after": 60,
  "limit": 5,
  "reset_at": "2024-01-15T10:31:00Z"
}
```

## Error Handling

### Error Response Format

```json
{
  "error": "validation_failed",
  "message": "The given data was invalid.",
  "errors": {
    "method": ["The selected method is invalid."],
    "code": ["The code field is required."]
  },
  "request_id": "req-123456789",
  "timestamp": "2024-01-15T10:30:00Z"
}
```

### Common Error Codes

| Code | Status | Description |
|------|--------|-------------|
| `invalid_method` | 400 | 2FA method not supported |
| `method_not_enabled` | 400 | 2FA method not enabled for user |
| `invalid_code` | 400 | Verification code is invalid |
| `expired_code` | 400 | Verification code has expired |
| `rate_limit_exceeded` | 429 | Too many requests |
| `device_not_supported` | 400 | WebAuthn device not supported |
| `challenge_expired` | 400 | WebAuthn challenge expired |
| `unauthorized` | 401 | Invalid authentication credentials |
| `forbidden` | 403 | Insufficient permissions |
| `tenant_not_found` | 404 | Tenant not found |
| `internal_error` | 500 | Internal server error |

## SDK Examples

### JavaScript/TypeScript SDK

```typescript
import { Laravel2FA } from '@webmonks/laravel-2fa-js';

const client = new Laravel2FA({
  baseUrl: 'https://your-app.com/api/2fa/v1',
  apiKey: 'your-api-key',
  tenantId: 'tenant-123' // optional
});

// Check 2FA status
const status = await client.getStatus();

// Enable TOTP
const totpResult = await client.enableMethod('totp');
console.log('QR Code:', totpResult.qr_code);

// Generate SMS code
await client.generateCode('sms', '+1234567890');

// Verify code
const verified = await client.verifyCode('sms', '123456');
```

### PHP SDK

```php
use WebMonks\Laravel2FA\Client\Laravel2FAClient;

$client = new Laravel2FAClient([
    'base_url' => 'https://your-app.com/api/2fa/v1',
    'api_key' => 'your-api-key',
    'tenant_id' => 'tenant-123', // optional
]);

// Check 2FA status
$status = $client->getStatus();

// Enable WebAuthn
$webauthnOptions = $client->enableMethod('webauthn');

// Generate push notification
$pushResult = $client->generateCode('push');
```

### Python SDK

```python
from laravel_2fa import Laravel2FAClient

client = Laravel2FAClient(
    base_url='https://your-app.com/api/2fa/v1',
    api_key='your-api-key',
    tenant_id='tenant-123'  # optional
)

# Check 2FA status
status = client.get_status()

# Enable email 2FA
email_result = client.enable_method('email')

# Verify recovery code
verified = client.verify_recovery_code('12345-67890')
```

## Next Steps

- **Integration Guide**: [Integration Examples](../integration/README.md)
- **SDK Documentation**: [Complete SDK Guide](../sdk/README.md)
- **WebAuthn Guide**: [WebAuthn Implementation](../features/webauthn.md)
- **Security Best Practices**: [API Security](../best-practices/security.md)

---

**API Documentation Complete!** 🚀

For more detailed examples and integration patterns, see our [Integration Guide](../integration/README.md) and [SDK Documentation](../sdk/README.md).