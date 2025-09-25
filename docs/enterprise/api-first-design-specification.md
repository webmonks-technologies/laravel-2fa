# API-First Design Specification
## Laravel 2FA v1.2 Enterprise

## Overview

The API-First Design enables headless implementations and modern application architectures by providing comprehensive RESTful and GraphQL APIs. This specification details the complete API architecture, authentication, versioning, and integration patterns for enterprise applications.

## API Architecture

### High-Level API Architecture

```mermaid
graph TB
    A[Client Applications] --> B[API Gateway/Load Balancer]
    B --> C[Laravel API Application]

    C --> D[API Versioning Layer]
    D --> E[Authentication Middleware]
    E --> F[Tenant Resolution]
    F --> G[Rate Limiting]
    G --> H[API Controllers]

    H --> I[Service Layer]
    I --> J[Repository Layer]
    J --> K[Database Layer]

    C --> L[WebSocket Server]
    C --> M[GraphQL Endpoint]

    N[API Documentation] --> O[OpenAPI/Swagger]
    N --> P[GraphQL Schema]
```

### API Design Principles

1. **RESTful Design**: Follow REST principles with resource-based URLs
2. **Versioning**: Comprehensive version management with backward compatibility
3. **Consistent Response Format**: Standardized JSON response structure
4. **Comprehensive Error Handling**: Detailed error responses with codes
5. **Security First**: OAuth2, JWT, and API key authentication
6. **Rate Limiting**: Configurable rate limits per client/tenant
7. **Pagination**: Cursor-based and offset-based pagination
8. **Filtering & Sorting**: Advanced query capabilities
9. **Caching**: Intelligent response caching with ETags
10. **Real-time Updates**: WebSocket integration for live data

## API Versioning Strategy

### Versioning Approach
```php
// URL-based versioning (primary)
/api/v2/users/{id}/2fa/status

// Header-based versioning (alternative)
Accept: application/vnd.laravel-2fa.v2+json

// Query parameter versioning (fallback)
/api/users/{id}/2fa/status?version=2
```

### Version Management
```php
<?php

namespace WebMonks\Laravel2FA\Http\Middleware;

class ApiVersionMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $version = $this->resolveVersion($request);

        // Set API version in request
        $request->attributes->set('api_version', $version);

        // Validate version support
        if (!$this->isVersionSupported($version)) {
            return response()->json([
                'error' => 'API_VERSION_NOT_SUPPORTED',
                'message' => "API version {$version} is not supported",
                'supported_versions' => $this->getSupportedVersions(),
            ], 400);
        }

        return $next($request);
    }

    protected function resolveVersion(Request $request): string
    {
        // 1. URL path version (highest priority)
        if (preg_match('/\/api\/v(\d+(?:\.\d+)?)\//', $request->path(), $matches)) {
            return $matches[1];
        }

        // 2. Accept header version
        $accept = $request->header('Accept', '');
        if (preg_match('/application\/vnd\.laravel-2fa\.v(\d+(?:\.\d+)?)\+json/', $accept, $matches)) {
            return $matches[1];
        }

        // 3. Query parameter version
        if ($request->has('version')) {
            return $request->query('version');
        }

        // 4. Default to latest stable version
        return '2.0';
    }
}
```

## Authentication & Authorization

### Multi-Modal Authentication
```php
<?php

namespace WebMonks\Laravel2FA\Http\Middleware;

class ApiAuthMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $authMethods = [
            'bearer' => $this->authenticateBearer($request),
            'api_key' => $this->authenticateApiKey($request),
            'session' => $this->authenticateSession($request),
        ];

        $user = null;
        $authMethod = null;

        foreach ($authMethods as $method => $result) {
            if ($result['success']) {
                $user = $result['user'];
                $authMethod = $method;
                break;
            }
        }

        if (!$user) {
            return $this->unauthorizedResponse();
        }

        // Set authenticated user and method
        Auth::setUser($user);
        $request->attributes->set('auth_method', $authMethod);

        return $next($request);
    }

    protected function authenticateBearer(Request $request): array
    {
        $token = $request->bearerToken();

        if (!$token) {
            return ['success' => false];
        }

        try {
            // JWT token validation
            $payload = JWT::decode($token, config('app.key'), ['HS256']);
            $user = User::find($payload->sub);

            return ['success' => true, 'user' => $user];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    protected function authenticateApiKey(Request $request): array
    {
        $apiKey = $request->header('X-API-Key') ?? $request->query('api_key');

        if (!$apiKey) {
            return ['success' => false];
        }

        $apiKeyModel = ApiKey::where('key', hash('sha256', $apiKey))
            ->where('active', true)
            ->where('expires_at', '>', now())
            ->first();

        if (!$apiKeyModel) {
            return ['success' => false];
        }

        // Update last used timestamp
        $apiKeyModel->update(['last_used_at' => now()]);

        return ['success' => true, 'user' => $apiKeyModel->user];
    }
}
```

### JWT Token Structure
```json
{
  "header": {
    "alg": "HS256",
    "typ": "JWT"
  },
  "payload": {
    "iss": "laravel-2fa-v1.2",
    "sub": "user-id",
    "aud": "api-client-id",
    "tenant_id": "tenant-id",
    "iat": 1642684800,
    "exp": 1642771200,
    "scopes": ["2fa:read", "2fa:write", "analytics:read"],
    "permissions": {
      "methods": ["email", "sms", "totp", "webauthn"],
      "actions": ["enable", "disable", "verify"]
    }
  }
}
```

## RESTful API Design

### Core API Structure

#### Authentication Endpoints
```yaml
# Authentication Management
POST   /api/v2/auth/login                    # Authenticate user
POST   /api/v2/auth/logout                   # Logout user
POST   /api/v2/auth/refresh                  # Refresh JWT token
GET    /api/v2/auth/me                       # Get current user info

# API Key Management
GET    /api/v2/auth/api-keys                 # List API keys
POST   /api/v2/auth/api-keys                 # Create API key
PUT    /api/v2/auth/api-keys/{id}            # Update API key
DELETE /api/v2/auth/api-keys/{id}            # Delete API key
```

#### 2FA Core Endpoints
```yaml
# 2FA Status and Configuration
GET    /api/v2/users/{id}/2fa/status         # Get 2FA status
POST   /api/v2/users/{id}/2fa/enable         # Enable 2FA
POST   /api/v2/users/{id}/2fa/disable        # Disable 2FA
GET    /api/v2/users/{id}/2fa/methods         # List available methods

# Code Generation and Verification
POST   /api/v2/users/{id}/2fa/generate       # Generate verification code
POST   /api/v2/users/{id}/2fa/verify         # Verify code
POST   /api/v2/users/{id}/2fa/resend         # Resend code

# Recovery Codes
GET    /api/v2/users/{id}/2fa/recovery-codes # Get recovery codes
POST   /api/v2/users/{id}/2fa/recovery-codes # Regenerate recovery codes
POST   /api/v2/users/{id}/2fa/recovery-codes/verify # Verify recovery code

# Trusted Devices
GET    /api/v2/users/{id}/2fa/trusted-devices # List trusted devices
POST   /api/v2/users/{id}/2fa/trusted-devices # Trust current device
DELETE /api/v2/users/{id}/2fa/trusted-devices/{device_id} # Remove trusted device
```

#### WebAuthn Endpoints
```yaml
# WebAuthn Registration
POST   /api/v2/users/{id}/webauthn/register/options    # Get registration options
POST   /api/v2/users/{id}/webauthn/register/verify     # Verify registration

# WebAuthn Authentication
POST   /api/v2/users/{id}/webauthn/authenticate/options # Get authentication options
POST   /api/v2/users/{id}/webauthn/authenticate/verify  # Verify authentication

# Authenticator Management
GET    /api/v2/users/{id}/webauthn/authenticators       # List authenticators
PUT    /api/v2/users/{id}/webauthn/authenticators/{id}  # Update authenticator
DELETE /api/v2/users/{id}/webauthn/authenticators/{id}  # Remove authenticator
```

#### Analytics Endpoints
```yaml
# Dashboard Analytics
GET    /api/v2/analytics/dashboard           # Get dashboard metrics
GET    /api/v2/analytics/usage/{period}      # Get usage statistics
GET    /api/v2/analytics/success-rates       # Get success rates by method
GET    /api/v2/analytics/security-events     # Get security events
GET    /api/v2/analytics/performance         # Get performance metrics

# Real-time Analytics
GET    /api/v2/analytics/realtime            # Get real-time metrics
GET    /api/v2/analytics/events/stream       # Server-sent events stream

# Export and Reporting
POST   /api/v2/analytics/export              # Export analytics data
GET    /api/v2/analytics/reports/{id}        # Get generated report
```

#### SSO Endpoints
```yaml
# SSO Configuration
GET    /api/v2/sso/providers                 # List available providers
GET    /api/v2/sso/providers/{provider}      # Get provider configuration
POST   /api/v2/sso/providers/{provider}/configure # Configure provider

# SSO Authentication Flow
POST   /api/v2/sso/{provider}/initiate       # Initiate SSO authentication
POST   /api/v2/sso/{provider}/callback       # Handle SSO callback
POST   /api/v2/sso/{provider}/logout         # Initiate SSO logout

# SSO Session Management
GET    /api/v2/sso/sessions                  # List active SSO sessions
DELETE /api/v2/sso/sessions/{id}             # Terminate SSO session
```

### Comprehensive API Controller Implementation

#### 2FA API Controller
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Controllers\Api\V2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use WebMonks\Laravel2FA\Services\TwoFactorAuthenticationService;
use WebMonks\Laravel2FA\Services\TenantManager;
use WebMonks\Laravel2FA\Http\Resources\TwoFactorStatusResource;
use WebMonks\Laravel2FA\Http\Requests\Api\EnableTwoFactorRequest;
use WebMonks\Laravel2FA\Http\Requests\Api\VerifyCodeRequest;

class TwoFactorController extends Controller
{
    public function __construct(
        protected TwoFactorAuthenticationService $twoFactorService,
        protected TenantManager $tenantManager
    ) {}

    /**
     * Get 2FA status for user.
     *
     * @GET /api/v2/users/{user}/2fa/status
     */
    public function getStatus(Request $request, int $userId): JsonResponse
    {
        try {
            $user = $this->resolveUser($userId);
            $this->authorize('view', $user);

            $status = [
                'enabled' => $this->twoFactorService->isEnabled($user),
                'available_methods' => $this->twoFactorService->getAvailableMethods(),
                'enabled_methods' => $this->twoFactorService->getEnabledMethods($user),
                'preferred_method' => $user->getPreferredTwoFactorMethod(),
                'backup_codes_remaining' => $this->getBackupCodesRemaining($user),
                'trusted_devices_count' => count($this->twoFactorService->getTrustedDevices($user)),
                'last_used_at' => $user->twoFactorAuth?->last_used_at?->toISOString(),
                'last_used_method' => $user->twoFactorAuth?->last_used_method,
            ];

            return $this->successResponse($status, 'Two-factor authentication status retrieved');

        } catch (\Exception $e) {
            return $this->errorResponse('Failed to retrieve 2FA status', 500, ['error' => $e->getMessage()]);
        }
    }

    /**
     * Enable 2FA for user.
     *
     * @POST /api/v2/users/{user}/2fa/enable
     */
    public function enable(EnableTwoFactorRequest $request, int $userId): JsonResponse
    {
        try {
            $user = $this->resolveUser($userId);
            $this->authorize('update', $user);

            $method = $request->validated()['method'];
            $guard = $request->validated()['guard'] ?? 'web';

            $success = $this->twoFactorService->enable($user, $method, $guard);

            if (!$success) {
                return $this->errorResponse('Failed to enable 2FA', 422);
            }

            $response = [
                'enabled' => true,
                'method' => $method,
                'message' => "Two-factor authentication enabled using {$method}",
            ];

            // Add method-specific setup data
            if ($method === 'totp') {
                $response['totp'] = [
                    'qr_code_url' => $this->twoFactorService->getTotpQrCodeUrl($user, $guard),
                    'secret_key' => $this->twoFactorService->getTotpSecretKey($user),
                    'setup_instructions' => 'Scan the QR code with your authenticator app',
                ];
            }

            return $this->successResponse($response, 'Two-factor authentication enabled successfully');

        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (\Exception $e) {
            return $this->errorResponse('Failed to enable 2FA', 500, ['error' => $e->getMessage()]);
        }
    }

    /**
     * Disable 2FA for user.
     *
     * @POST /api/v2/users/{user}/2fa/disable
     */
    public function disable(Request $request, int $userId): JsonResponse
    {
        try {
            $user = $this->resolveUser($userId);
            $this->authorize('update', $user);

            $guard = $request->input('guard', 'web');
            $success = $this->twoFactorService->disable($user, $guard);

            if (!$success) {
                return $this->errorResponse('Failed to disable 2FA', 422);
            }

            return $this->successResponse([
                'enabled' => false,
                'message' => 'Two-factor authentication disabled successfully',
            ]);

        } catch (\Exception $e) {
            return $this->errorResponse('Failed to disable 2FA', 500, ['error' => $e->getMessage()]);
        }
    }

    /**
     * Generate verification code.
     *
     * @POST /api/v2/users/{user}/2fa/generate
     */
    public function generateCode(Request $request, int $userId): JsonResponse
    {
        try {
            $user = $this->resolveUser($userId);
            $this->authorize('update', $user);

            $validated = $request->validate([
                'method' => 'required|string|in:email,sms,whatsapp,voice,push',
                'guard' => 'sometimes|string',
            ]);

            $method = $validated['method'];
            $guard = $validated['guard'] ?? 'web';

            $success = $this->twoFactorService->generateCode($user, $method, $guard);

            if (!$success) {
                return $this->errorResponse('Failed to generate verification code', 422, [
                    'possible_reasons' => [
                        'Method not enabled for user',
                        'Rate limit exceeded',
                        'Missing phone number (for SMS/WhatsApp/Voice)',
                        'Provider configuration error',
                    ],
                ]);
            }

            $response = [
                'success' => true,
                'method' => $method,
                'message' => "Verification code sent via {$method}",
            ];

            // Add method-specific information
            switch ($method) {
                case 'sms':
                case 'whatsapp':
                case 'voice':
                    $phoneNumber = $user->twoFactorAuth?->phone_number;
                    if ($phoneNumber) {
                        $response['sent_to'] = $this->maskPhoneNumber($phoneNumber);
                    }
                    break;
                case 'email':
                    $response['sent_to'] = $this->maskEmail($user->getTwoFactorEmail());
                    break;
                case 'push':
                    $response['timeout'] = 300; // 5 minutes
                    $response['instructions'] = 'Check your mobile device for push notification';
                    break;
            }

            return $this->successResponse($response);

        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (\Exception $e) {
            return $this->errorResponse('Failed to generate code', 500, ['error' => $e->getMessage()]);
        }
    }

    /**
     * Verify code.
     *
     * @POST /api/v2/users/{user}/2fa/verify
     */
    public function verify(VerifyCodeRequest $request, int $userId): JsonResponse
    {
        try {
            $user = $this->resolveUser($userId);
            $this->authorize('update', $user);

            $validated = $request->validated();
            $code = $validated['code'];
            $method = $validated['method'] ?? null;
            $guard = $validated['guard'] ?? 'web';

            $success = $this->twoFactorService->verifyCode($user, $code, $method, $guard);

            if ($success) {
                return $this->successResponse([
                    'verified' => true,
                    'message' => 'Code verified successfully',
                    'timestamp' => now()->toISOString(),
                ]);
            }

            return $this->errorResponse('Invalid or expired verification code', 422, [
                'verified' => false,
                'remaining_attempts' => $this->twoFactorService->getRemainingAttempts($user, $guard),
            ]);

        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (\Exception $e) {
            return $this->errorResponse('Code verification failed', 500, ['error' => $e->getMessage()]);
        }
    }

    /**
     * Get recovery codes.
     *
     * @GET /api/v2/users/{user}/2fa/recovery-codes
     */
    public function getRecoveryCodes(Request $request, int $userId): JsonResponse
    {
        try {
            $user = $this->resolveUser($userId);
            $this->authorize('view', $user);

            if (!$this->twoFactorService->isEnabled($user)) {
                return $this->errorResponse('2FA must be enabled to access recovery codes', 422);
            }

            $recoveryCodes = $this->twoFactorService->getRecoveryCodes($user);
            $usedCodes = $user->twoFactorAuth?->used_recovery_codes ?? [];

            return $this->successResponse([
                'recovery_codes' => $recoveryCodes,
                'total_codes' => count($recoveryCodes),
                'used_codes' => count($usedCodes),
                'remaining_codes' => count($recoveryCodes) - count($usedCodes),
                'generated_at' => $user->twoFactorAuth?->recovery_codes_generated_at?->toISOString(),
            ]);

        } catch (\Exception $e) {
            return $this->errorResponse('Failed to retrieve recovery codes', 500);
        }
    }

    /**
     * Regenerate recovery codes.
     *
     * @POST /api/v2/users/{user}/2fa/recovery-codes
     */
    public function regenerateRecoveryCodes(Request $request, int $userId): JsonResponse
    {
        try {
            $user = $this->resolveUser($userId);
            $this->authorize('update', $user);

            if (!$this->twoFactorService->isEnabled($user)) {
                return $this->errorResponse('2FA must be enabled to regenerate recovery codes', 422);
            }

            $guard = $request->input('guard', 'web');
            $recoveryCodes = $this->twoFactorService->generateRecoveryCodes($user, $guard);

            return $this->successResponse([
                'recovery_codes' => $recoveryCodes,
                'total_codes' => count($recoveryCodes),
                'message' => 'Recovery codes regenerated successfully',
                'warning' => 'Previous recovery codes are no longer valid',
                'generated_at' => now()->toISOString(),
            ]);

        } catch (\Exception $e) {
            return $this->errorResponse('Failed to regenerate recovery codes', 500);
        }
    }

    /**
     * Verify recovery code.
     *
     * @POST /api/v2/users/{user}/2fa/recovery-codes/verify
     */
    public function verifyRecoveryCode(Request $request, int $userId): JsonResponse
    {
        try {
            $user = $this->resolveUser($userId);
            $this->authorize('update', $user);

            $validated = $request->validate([
                'code' => 'required|string',
                'guard' => 'sometimes|string',
            ]);

            $code = $validated['code'];
            $guard = $validated['guard'] ?? 'web';

            $success = $this->twoFactorService->verifyRecoveryCode($user, $code, $guard);

            if ($success) {
                $remainingCodes = $this->getRemainingRecoveryCodes($user);

                $response = [
                    'verified' => true,
                    'message' => 'Recovery code verified successfully',
                    'remaining_codes' => $remainingCodes,
                ];

                if ($remainingCodes <= 2) {
                    $response['warning'] = 'You have few recovery codes remaining. Consider regenerating new codes.';
                }

                return $this->successResponse($response);
            }

            return $this->errorResponse('Invalid recovery code', 422, [
                'verified' => false,
            ]);

        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (\Exception $e) {
            return $this->errorResponse('Recovery code verification failed', 500);
        }
    }

    /**
     * List trusted devices.
     *
     * @GET /api/v2/users/{user}/2fa/trusted-devices
     */
    public function getTrustedDevices(Request $request, int $userId): JsonResponse
    {
        try {
            $user = $this->resolveUser($userId);
            $this->authorize('view', $user);

            $trustedDevices = $this->twoFactorService->getTrustedDevices($user);

            return $this->successResponse([
                'trusted_devices' => $trustedDevices,
                'total_devices' => count($trustedDevices),
            ]);

        } catch (\Exception $e) {
            return $this->errorResponse('Failed to retrieve trusted devices', 500);
        }
    }

    /**
     * Trust current device.
     *
     * @POST /api/v2/users/{user}/2fa/trusted-devices
     */
    public function trustDevice(Request $request, int $userId): JsonResponse
    {
        try {
            $user = $this->resolveUser($userId);
            $this->authorize('update', $user);

            $validated = $request->validate([
                'device_name' => 'sometimes|string|max:255',
                'device_fingerprint' => 'sometimes|string',
                'guard' => 'sometimes|string',
            ]);

            $deviceFingerprint = $validated['device_fingerprint'] ??
                hash('sha256', $request->ip() . $request->userAgent());

            $guard = $validated['guard'] ?? 'web';

            $success = $this->twoFactorService->trustDevice($user, $deviceFingerprint, $guard);

            if ($success) {
                return $this->successResponse([
                    'trusted' => true,
                    'device_fingerprint' => $deviceFingerprint,
                    'device_name' => $validated['device_name'] ?? 'Current Device',
                    'message' => 'Device trusted successfully',
                    'expires_at' => now()->addDays(config('two-factor.session.remember_device_days', 30))->toISOString(),
                ]);
            }

            return $this->errorResponse('Failed to trust device', 422);

        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (\Exception $e) {
            return $this->errorResponse('Failed to trust device', 500);
        }
    }

    /**
     * Remove trusted device.
     *
     * @DELETE /api/v2/users/{user}/2fa/trusted-devices/{deviceId}
     */
    public function removeTrustedDevice(Request $request, int $userId, string $deviceId): JsonResponse
    {
        try {
            $user = $this->resolveUser($userId);
            $this->authorize('update', $user);

            $guard = $request->input('guard', 'web');
            $success = $this->twoFactorService->removeTrustedDevice($user, $deviceId, $guard);

            if ($success) {
                return $this->successResponse([
                    'removed' => true,
                    'device_id' => $deviceId,
                    'message' => 'Trusted device removed successfully',
                ]);
            }

            return $this->errorResponse('Trusted device not found', 404);

        } catch (\Exception $e) {
            return $this->errorResponse('Failed to remove trusted device', 500);
        }
    }

    // Helper methods
    protected function resolveUser(int $userId): TwoFactorAuthenticatable
    {
        $tenant = $this->tenantManager->getCurrentTenant();

        // In a multi-tenant environment, ensure user belongs to current tenant
        return $tenant->users()->findOrFail($userId);
    }

    protected function maskPhoneNumber(string $phoneNumber): string
    {
        if (strlen($phoneNumber) < 4) {
            return str_repeat('*', strlen($phoneNumber));
        }

        return substr($phoneNumber, 0, 2) . str_repeat('*', strlen($phoneNumber) - 4) . substr($phoneNumber, -2);
    }

    protected function maskEmail(string $email): string
    {
        $parts = explode('@', $email);
        if (count($parts) !== 2) {
            return $email;
        }

        $username = $parts[0];
        $domain = $parts[1];

        if (strlen($username) <= 2) {
            return str_repeat('*', strlen($username)) . '@' . $domain;
        }

        return substr($username, 0, 1) . str_repeat('*', strlen($username) - 2) . substr($username, -1) . '@' . $domain;
    }

    protected function getRemainingRecoveryCodes(TwoFactorAuthenticatable $user): int
    {
        $recoveryCodes = $user->twoFactorAuth?->recovery_codes ?? [];
        $usedCodes = $user->twoFactorAuth?->used_recovery_codes ?? [];

        return count($recoveryCodes) - count($usedCodes);
    }

    protected function getBackupCodesRemaining(TwoFactorAuthenticatable $user): int
    {
        return $this->getRemainingRecoveryCodes($user);
    }
}
```

## GraphQL API Design

### GraphQL Schema Definition
```graphql
# Scalar types
scalar DateTime
scalar JSON

# Enums
enum TwoFactorMethod {
  EMAIL
  SMS
  WHATSAPP
  VOICE
  PUSH
  TOTP
  WEBAUTHN
  RECOVERY_CODE
}

enum AuthenticatorType {
  SECURITY_KEY
  PLATFORM
  HYBRID
}

enum TwoFactorEventType {
  ENABLED
  DISABLED
  CODE_GENERATED
  CODE_VERIFIED
  CODE_FAILED
  RECOVERY_USED
  DEVICE_TRUSTED
  DEVICE_REMOVED
}

# Input types
input EnableTwoFactorInput {
  method: TwoFactorMethod!
  guard: String = "web"
  phoneNumber: String
  deviceName: String
}

input VerifyCodeInput {
  code: String!
  method: TwoFactorMethod
  guard: String = "web"
}

input TrustedDeviceInput {
  deviceName: String
  deviceFingerprint: String
  guard: String = "web"
}

input WebAuthnRegistrationInput {
  deviceName: String!
  credentialId: String!
  publicKey: String!
  attestationObject: String!
  clientDataJSON: String!
  transports: [String!]
}

input AnalyticsFiltersInput {
  period: String = "24h"
  methods: [TwoFactorMethod!]
  eventTypes: [TwoFactorEventType!]
  startDate: DateTime
  endDate: DateTime
}

# Object types
type User {
  id: ID!
  email: String!
  name: String!
  twoFactorAuth: TwoFactorAuth
}

type TwoFactorAuth {
  enabled: Boolean!
  availableMethods: [TwoFactorMethod!]!
  enabledMethods: [TwoFactorMethod!]!
  preferredMethod: TwoFactorMethod
  backupCodesRemaining: Int!
  trustedDevicesCount: Int!
  lastUsedAt: DateTime
  lastUsedMethod: TwoFactorMethod

  # Method-specific data
  totpSecret: String
  qrCodeUrl: String
  recoveryCodes: [String!]
  trustedDevices: [TrustedDevice!]!
  authenticators: [WebAuthnAuthenticator!]!
}

type TrustedDevice {
  id: ID!
  deviceName: String!
  deviceFingerprint: String!
  trustedAt: DateTime!
  lastUsedAt: DateTime
  expiresAt: DateTime!
}

type WebAuthnAuthenticator {
  id: ID!
  deviceName: String!
  deviceType: AuthenticatorType!
  transport: [String!]!
  lastUsedAt: DateTime
  registeredAt: DateTime!
  residentKey: Boolean!
  userVerification: String!
}

type TwoFactorEvent {
  id: ID!
  eventType: TwoFactorEventType!
  timestamp: DateTime!
  method: TwoFactorMethod
  success: Boolean!
  ipAddress: String
  userAgent: String
  metadata: JSON
}

type CodeGenerationResult {
  success: Boolean!
  method: TwoFactorMethod!
  sentTo: String
  expiresAt: DateTime
  message: String!
}

type CodeVerificationResult {
  verified: Boolean!
  timestamp: DateTime
  remainingAttempts: Int
  message: String!
}

type RecoveryCodesResult {
  recoveryCodes: [String!]!
  totalCodes: Int!
  usedCodes: Int!
  remainingCodes: Int!
  generatedAt: DateTime!
}

type WebAuthnRegistrationOptions {
  challenge: String!
  rp: JSON!
  user: JSON!
  pubKeyCredParams: [JSON!]!
  timeout: Int!
  excludeCredentials: [JSON!]!
  authenticatorSelection: JSON!
  attestation: String!
}

type WebAuthnAuthenticationOptions {
  challenge: String!
  timeout: Int!
  rpId: String!
  allowCredentials: [JSON!]!
  userVerification: String!
}

type AnalyticsOverview {
  totalEvents: Int!
  successfulEvents: Int!
  failedEvents: Int!
  successRate: Float!
  uniqueUsers: Int!
  averageDuration: Float
}

type MethodDistribution {
  method: TwoFactorMethod!
  count: Int!
  percentage: Float!
}

type UsageTrend {
  period: DateTime!
  totalEvents: Int!
  successfulEvents: Int!
  uniqueUsers: Int!
}

type SecurityEvent {
  id: ID!
  eventType: String!
  severity: String!
  timestamp: DateTime!
  description: String!
  ipAddress: String
  userAgent: String
  metadata: JSON
}

# Root types
type Query {
  # User and 2FA status
  me: User
  user(id: ID!): User
  twoFactorStatus(userId: ID!): TwoFactorAuth

  # WebAuthn
  webAuthnAuthenticators(userId: ID!): [WebAuthnAuthenticator!]!

  # Analytics
  analyticsOverview(filters: AnalyticsFiltersInput): AnalyticsOverview!
  usageTrends(filters: AnalyticsFiltersInput): [UsageTrend!]!
  methodDistribution(filters: AnalyticsFiltersInput): [MethodDistribution!]!
  securityEvents(filters: AnalyticsFiltersInput): [SecurityEvent!]!

  # Events and audit log
  twoFactorEvents(
    userId: ID
    filters: AnalyticsFiltersInput
    first: Int = 20
    after: String
  ): TwoFactorEventConnection!
}

type Mutation {
  # 2FA Management
  enableTwoFactor(userId: ID!, input: EnableTwoFactorInput!): TwoFactorAuth!
  disableTwoFactor(userId: ID!, guard: String = "web"): TwoFactorAuth!

  # Code operations
  generateCode(userId: ID!, method: TwoFactorMethod!, guard: String = "web"): CodeGenerationResult!
  verifyCode(userId: ID!, input: VerifyCodeInput!): CodeVerificationResult!
  resendCode(userId: ID!, method: TwoFactorMethod!, guard: String = "web"): CodeGenerationResult!

  # Recovery codes
  regenerateRecoveryCodes(userId: ID!, guard: String = "web"): RecoveryCodesResult!
  verifyRecoveryCode(userId: ID!, code: String!, guard: String = "web"): CodeVerificationResult!

  # Trusted devices
  trustDevice(userId: ID!, input: TrustedDeviceInput!): TrustedDevice!
  removeTrustedDevice(userId: ID!, deviceId: ID!): Boolean!

  # WebAuthn
  getWebAuthnRegistrationOptions(userId: ID!): WebAuthnRegistrationOptions!
  registerWebAuthnCredential(userId: ID!, input: WebAuthnRegistrationInput!): WebAuthnAuthenticator!
  getWebAuthnAuthenticationOptions(userId: ID!): WebAuthnAuthenticationOptions!
  verifyWebAuthnAssertion(userId: ID!, assertion: JSON!): CodeVerificationResult!
  removeWebAuthnAuthenticator(userId: ID!, authenticatorId: ID!): Boolean!
}

type Subscription {
  # Real-time updates
  twoFactorEvents(userId: ID): TwoFactorEvent!
  analyticsUpdates: JSON!
}

# Connection types for pagination
type TwoFactorEventConnection {
  edges: [TwoFactorEventEdge!]!
  pageInfo: PageInfo!
  totalCount: Int!
}

type TwoFactorEventEdge {
  node: TwoFactorEvent!
  cursor: String!
}

type PageInfo {
  hasNextPage: Boolean!
  hasPreviousPage: Boolean!
  startCursor: String
  endCursor: String
}
```

### GraphQL Resolver Implementation
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Resolvers;

use GraphQL\Type\Definition\ResolveInfo;
use Illuminate\Support\Facades\Auth;
use WebMonks\Laravel2FA\Services\TwoFactorAuthenticationService;
use WebMonks\Laravel2FA\Services\WebAuthnService;
use WebMonks\Laravel2FA\Services\TenantManager;

class TwoFactorResolver
{
    public function __construct(
        protected TwoFactorAuthenticationService $twoFactorService,
        protected WebAuthnService $webAuthnService,
        protected TenantManager $tenantManager
    ) {}

    /**
     * Resolve two-factor authentication status.
     */
    public function twoFactorStatus($rootValue, array $args, $context, ResolveInfo $resolveInfo)
    {
        $userId = $args['userId'] ?? Auth::id();
        $user = $this->resolveUser($userId);

        return [
            'enabled' => $this->twoFactorService->isEnabled($user),
            'availableMethods' => $this->twoFactorService->getAvailableMethods(),
            'enabledMethods' => $this->twoFactorService->getEnabledMethods($user),
            'preferredMethod' => $user->getPreferredTwoFactorMethod(),
            'backupCodesRemaining' => $this->getBackupCodesRemaining($user),
            'trustedDevicesCount' => count($this->twoFactorService->getTrustedDevices($user)),
            'lastUsedAt' => $user->twoFactorAuth?->last_used_at,
            'lastUsedMethod' => $user->twoFactorAuth?->last_used_method,
            'totpSecret' => $this->getTotpSecret($user, $resolveInfo),
            'qrCodeUrl' => $this->getTotpQrCodeUrl($user, $resolveInfo),
            'recoveryCodes' => $this->getRecoveryCodes($user, $resolveInfo),
            'trustedDevices' => $this->getTrustedDevices($user, $resolveInfo),
            'authenticators' => $this->getWebAuthnAuthenticators($user, $resolveInfo),
        ];
    }

    /**
     * Enable two-factor authentication.
     */
    public function enableTwoFactor($rootValue, array $args, $context, ResolveInfo $resolveInfo)
    {
        $userId = $args['userId'];
        $input = $args['input'];

        $user = $this->resolveUser($userId);
        $this->authorize('update', $user);

        $method = strtolower($input['method']);
        $guard = $input['guard'] ?? 'web';

        // Set phone number if provided
        if (!empty($input['phoneNumber']) && in_array($method, ['sms', 'whatsapp', 'voice'])) {
            $this->twoFactorService->setPhoneNumber($user, $input['phoneNumber'], $guard);
        }

        $success = $this->twoFactorService->enable($user, $method, $guard);

        if (!$success) {
            throw new \Exception('Failed to enable two-factor authentication');
        }

        return $this->twoFactorStatus(null, ['userId' => $userId], $context, $resolveInfo);
    }

    /**
     * Generate verification code.
     */
    public function generateCode($rootValue, array $args, $context, ResolveInfo $resolveInfo)
    {
        $userId = $args['userId'];
        $method = strtolower($args['method']);
        $guard = $args['guard'] ?? 'web';

        $user = $this->resolveUser($userId);
        $this->authorize('update', $user);

        $success = $this->twoFactorService->generateCode($user, $method, $guard);

        if (!$success) {
            throw new \Exception('Failed to generate verification code');
        }

        return [
            'success' => true,
            'method' => strtoupper($method),
            'sentTo' => $this->getSentToAddress($user, $method),
            'expiresAt' => now()->addMinutes(config("two-factor.{$method}.expire_minutes", 10)),
            'message' => "Verification code sent via {$method}",
        ];
    }

    /**
     * Verify code.
     */
    public function verifyCode($rootValue, array $args, $context, ResolveInfo $resolveInfo)
    {
        $userId = $args['userId'];
        $input = $args['input'];

        $user = $this->resolveUser($userId);
        $this->authorize('update', $user);

        $code = $input['code'];
        $method = isset($input['method']) ? strtolower($input['method']) : null;
        $guard = $input['guard'] ?? 'web';

        $verified = $this->twoFactorService->verifyCode($user, $code, $method, $guard);

        return [
            'verified' => $verified,
            'timestamp' => now(),
            'remainingAttempts' => $this->twoFactorService->getRemainingAttempts($user, $guard),
            'message' => $verified ? 'Code verified successfully' : 'Invalid or expired verification code',
        ];
    }

    /**
     * Get WebAuthn registration options.
     */
    public function getWebAuthnRegistrationOptions($rootValue, array $args, $context, ResolveInfo $resolveInfo)
    {
        $userId = $args['userId'];
        $user = $this->resolveUser($userId);
        $this->authorize('update', $user);

        return $this->webAuthnService->generateRegistrationOptions($user);
    }

    /**
     * Register WebAuthn credential.
     */
    public function registerWebAuthnCredential($rootValue, array $args, $context, ResolveInfo $resolveInfo)
    {
        $userId = $args['userId'];
        $input = $args['input'];

        $user = $this->resolveUser($userId);
        $this->authorize('update', $user);

        $credential = [
            'id' => $input['credentialId'],
            'response' => [
                'attestationObject' => $input['attestationObject'],
                'clientDataJSON' => $input['clientDataJSON'],
                'transports' => $input['transports'] ?? [],
            ],
        ];

        $context = [
            'deviceName' => $input['deviceName'],
            'ip' => request()->ip(),
            'userAgent' => request()->userAgent(),
        ];

        $success = $this->webAuthnService->verifyRegistration($user, $credential, $context);

        if (!$success) {
            throw new \Exception('WebAuthn registration failed');
        }

        // Return the newly created authenticator
        $authenticators = $this->webAuthnService->listAuthenticators($user);
        return end($authenticators); // Return the last added authenticator
    }

    // Helper methods
    protected function resolveUser(int $userId)
    {
        $tenant = $this->tenantManager->getCurrentTenant();
        return $tenant->users()->findOrFail($userId);
    }

    protected function authorize(string $ability, $user): void
    {
        if (!Auth::user()->can($ability, $user)) {
            throw new \Exception('Unauthorized');
        }
    }

    protected function getSentToAddress($user, string $method): ?string
    {
        switch ($method) {
            case 'email':
                return $this->maskEmail($user->getTwoFactorEmail());
            case 'sms':
            case 'whatsapp':
            case 'voice':
                $phoneNumber = $user->twoFactorAuth?->phone_number;
                return $phoneNumber ? $this->maskPhoneNumber($phoneNumber) : null;
            default:
                return null;
        }
    }

    protected function maskEmail(string $email): string
    {
        $parts = explode('@', $email);
        if (count($parts) !== 2) return $email;

        $username = $parts[0];
        $domain = $parts[1];

        if (strlen($username) <= 2) {
            return str_repeat('*', strlen($username)) . '@' . $domain;
        }

        return substr($username, 0, 1) . str_repeat('*', strlen($username) - 2) . substr($username, -1) . '@' . $domain;
    }

    protected function maskPhoneNumber(string $phoneNumber): string
    {
        if (strlen($phoneNumber) < 4) {
            return str_repeat('*', strlen($phoneNumber));
        }

        return substr($phoneNumber, 0, 2) . str_repeat('*', strlen($phoneNumber) - 4) . substr($phoneNumber, -2);
    }

    protected function getBackupCodesRemaining($user): int
    {
        $recoveryCodes = $user->twoFactorAuth?->recovery_codes ?? [];
        $usedCodes = $user->twoFactorAuth?->used_recovery_codes ?? [];

        return count($recoveryCodes) - count($usedCodes);
    }

    // Conditional field resolvers based on selection set
    protected function getTotpSecret($user, ResolveInfo $resolveInfo): ?string
    {
        if (!$this->fieldRequested('totpSecret', $resolveInfo)) {
            return null;
        }

        return $this->twoFactorService->getTotpSecretKey($user);
    }

    protected function getTotpQrCodeUrl($user, ResolveInfo $resolveInfo): ?string
    {
        if (!$this->fieldRequested('qrCodeUrl', $resolveInfo)) {
            return null;
        }

        return $this->twoFactorService->getTotpQrCodeUrl($user);
    }

    protected function getRecoveryCodes($user, ResolveInfo $resolveInfo): ?array
    {
        if (!$this->fieldRequested('recoveryCodes', $resolveInfo)) {
            return null;
        }

        return $user->twoFactorAuth?->recovery_codes ?? [];
    }

    protected function getTrustedDevices($user, ResolveInfo $resolveInfo): ?array
    {
        if (!$this->fieldRequested('trustedDevices', $resolveInfo)) {
            return null;
        }

        return $this->twoFactorService->getTrustedDevices($user);
    }

    protected function getWebAuthnAuthenticators($user, ResolveInfo $resolveInfo): ?array
    {
        if (!$this->fieldRequested('authenticators', $resolveInfo)) {
            return null;
        }

        return $this->webAuthnService->listAuthenticators($user);
    }

    protected function fieldRequested(string $field, ResolveInfo $resolveInfo): bool
    {
        return isset($resolveInfo->getFieldSelection()[$field]);
    }
}
```

## Response Format Standards

### Standard API Response Format
```json
{
  "success": true,
  "data": {
    // Response payload
  },
  "meta": {
    "timestamp": "2025-01-15T10:30:00Z",
    "version": "2.0",
    "request_id": "req_123456789",
    "tenant_id": "acme-corp",
    "rate_limit": {
      "limit": 1000,
      "remaining": 995,
      "reset": "2025-01-15T11:00:00Z"
    }
  },
  "links": {
    "self": "/api/v2/users/123/2fa/status",
    "related": {
      "user": "/api/v2/users/123",
      "methods": "/api/v2/users/123/2fa/methods"
    }
  }
}
```

### Error Response Format
```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "The given data was invalid.",
    "details": {
      "method": ["The selected method is invalid."],
      "code": ["The code field is required."]
    }
  },
  "meta": {
    "timestamp": "2025-01-15T10:30:00Z",
    "version": "2.0",
    "request_id": "req_123456789"
  },
  "debug": {
    "trace_id": "abc123def456",
    "file": "/app/Http/Controllers/Api/V2/TwoFactorController.php",
    "line": 142
  }
}
```

### Pagination Format
```json
{
  "success": true,
  "data": [
    // Array of items
  ],
  "meta": {
    "pagination": {
      "current_page": 1,
      "per_page": 20,
      "total": 156,
      "total_pages": 8,
      "has_next_page": true,
      "has_previous_page": false
    }
  },
  "links": {
    "first": "/api/v2/analytics/events?page=1",
    "last": "/api/v2/analytics/events?page=8",
    "prev": null,
    "next": "/api/v2/analytics/events?page=2"
  }
}
```

## API Documentation Generation

### OpenAPI 3.0 Specification
```php
<?php

namespace WebMonks\Laravel2FA\Documentation;

use OpenApi\Annotations as OA;

/**
 * @OA\Info(
 *     title="Laravel 2FA Enterprise API",
 *     description="Comprehensive two-factor authentication API for enterprise applications",
 *     version="2.0.0",
 *     termsOfService="https://example.com/terms",
 *     @OA\Contact(
 *         email="api-support@example.com",
 *         name="API Support",
 *         url="https://example.com/support"
 *     ),
 *     @OA\License(
 *         name="MIT",
 *         url="https://opensource.org/licenses/MIT"
 *     )
 * )
 *
 * @OA\Server(
 *     url="https://api.example.com",
 *     description="Production API Server"
 * )
 *
 * @OA\Server(
 *     url="https://sandbox-api.example.com",
 *     description="Sandbox API Server"
 * )
 *
 * @OA\SecurityScheme(
 *     securityScheme="bearerAuth",
 *     type="http",
 *     scheme="bearer",
 *     bearerFormat="JWT",
 *     description="JWT Bearer token authentication"
 * )
 *
 * @OA\SecurityScheme(
 *     securityScheme="apiKeyAuth",
 *     type="apiKey",
 *     in="header",
 *     name="X-API-Key",
 *     description="API Key authentication"
 * )
 *
 * @OA\Tag(
 *     name="Authentication",
 *     description="API authentication and token management"
 * )
 *
 * @OA\Tag(
 *     name="Two-Factor Authentication",
 *     description="2FA management and verification"
 * )
 *
 * @OA\Tag(
 *     name="WebAuthn",
 *     description="WebAuthn/FIDO2 hardware security key authentication"
 * )
 *
 * @OA\Tag(
 *     name="Analytics",
 *     description="2FA usage analytics and reporting"
 * )
 *
 * @OA\Tag(
 *     name="SSO",
 *     description="Single Sign-On integration"
 * )
 */
class ApiDocumentation
{
    /**
     * @OA\Get(
     *     path="/api/v2/users/{userId}/2fa/status",
     *     summary="Get 2FA Status",
     *     description="Retrieve two-factor authentication status for a specific user",
     *     operationId="get2FAStatus",
     *     tags={"Two-Factor Authentication"},
     *     security={{"bearerAuth": {}}},
     *     @OA\Parameter(
     *         name="userId",
     *         in="path",
     *         required=true,
     *         description="User ID",
     *         @OA\Schema(type="integer", example=123)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="2FA status retrieved successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(property="enabled", type="boolean", example=true),
     *                 @OA\Property(
     *                     property="available_methods",
     *                     type="array",
     *                     @OA\Items(type="string", example="email")
     *                 ),
     *                 @OA\Property(
     *                     property="enabled_methods",
     *                     type="array",
     *                     @OA\Items(type="string", example="email")
     *                 ),
     *                 @OA\Property(property="preferred_method", type="string", example="email"),
     *                 @OA\Property(property="backup_codes_remaining", type="integer", example=6),
     *                 @OA\Property(property="trusted_devices_count", type="integer", example=2),
     *                 @OA\Property(property="last_used_at", type="string", format="date-time", example="2025-01-15T10:30:00Z"),
     *                 @OA\Property(property="last_used_method", type="string", example="email")
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=401,
     *         description="Unauthorized",
     *         @OA\JsonContent(ref="#/components/schemas/ErrorResponse")
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="User not found",
     *         @OA\JsonContent(ref="#/components/schemas/ErrorResponse")
     *     )
     * )
     */
    public function get2FAStatus() {}

    /**
     * @OA\Post(
     *     path="/api/v2/users/{userId}/2fa/enable",
     *     summary="Enable 2FA",
     *     description="Enable two-factor authentication for a user",
     *     operationId="enable2FA",
     *     tags={"Two-Factor Authentication"},
     *     security={{"bearerAuth": {}}},
     *     @OA\Parameter(
     *         name="userId",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"method"},
     *             @OA\Property(property="method", type="string", enum={"email", "sms", "totp", "webauthn"}, example="email"),
     *             @OA\Property(property="guard", type="string", example="web"),
     *             @OA\Property(property="phone_number", type="string", example="+15551234567")
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="2FA enabled successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(property="enabled", type="boolean", example=true),
     *                 @OA\Property(property="method", type="string", example="email"),
     *                 @OA\Property(property="message", type="string", example="Two-factor authentication enabled using email")
     *             )
     *         )
     *     )
     * )
     */
    public function enable2FA() {}
}

/**
 * @OA\Schema(
 *     schema="ErrorResponse",
 *     @OA\Property(property="success", type="boolean", example=false),
 *     @OA\Property(
 *         property="error",
 *         type="object",
 *         @OA\Property(property="code", type="string", example="VALIDATION_FAILED"),
 *         @OA\Property(property="message", type="string", example="The given data was invalid."),
 *         @OA\Property(property="details", type="object")
 *     ),
 *     @OA\Property(
 *         property="meta",
 *         type="object",
 *         @OA\Property(property="timestamp", type="string", format="date-time"),
 *         @OA\Property(property="version", type="string", example="2.0"),
 *         @OA\Property(property="request_id", type="string", example="req_123456789")
 *     )
 * )
 */
class ErrorResponseSchema {}
```

## Rate Limiting & Throttling

### Advanced Rate Limiting
```php
<?php

namespace WebMonks\Laravel2FA\Http\Middleware;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Closure;

class ApiRateLimitMiddleware
{
    public function __construct(
        protected RateLimiter $limiter
    ) {}

    public function handle(Request $request, Closure $next, ...$guards)
    {
        $limits = $this->resolveRateLimits($request, $guards);

        foreach ($limits as $limit) {
            if ($this->limiter->tooManyAttempts($limit['key'], $limit['max_attempts'])) {
                return $this->buildRateLimitResponse($limit);
            }
        }

        $response = $next($request);

        // Increment counters after successful request
        foreach ($limits as $limit) {
            $this->limiter->hit($limit['key'], $limit['decay_minutes'] * 60);
        }

        // Add rate limit headers
        return $this->addRateLimitHeaders($response, $limits[0]);
    }

    protected function resolveRateLimits(Request $request, array $guards): array
    {
        $limits = [];

        // Global rate limit
        $limits[] = [
            'key' => 'api:global:' . $request->ip(),
            'max_attempts' => 10000,
            'decay_minutes' => 60,
        ];

        // Per-user rate limit
        if ($user = $request->user()) {
            $limits[] = [
                'key' => 'api:user:' . $user->id,
                'max_attempts' => $this->getUserRateLimit($user),
                'decay_minutes' => 60,
            ];
        }

        // Per-tenant rate limit
        if ($tenantId = $request->attributes->get('tenant_id')) {
            $limits[] = [
                'key' => 'api:tenant:' . $tenantId,
                'max_attempts' => $this->getTenantRateLimit($tenantId),
                'decay_minutes' => 60,
            ];
        }

        // Endpoint-specific rate limits
        if ($this->isSensitiveEndpoint($request)) {
            $limits[] = [
                'key' => 'api:sensitive:' . $request->ip(),
                'max_attempts' => 100,
                'decay_minutes' => 60,
            ];
        }

        return $limits;
    }

    protected function getUserRateLimit($user): int
    {
        // Premium users get higher limits
        return $user->isPremium() ? 5000 : 1000;
    }

    protected function getTenantRateLimit(string $tenantId): int
    {
        // Enterprise tenants get higher limits
        $tenant = Tenant::find($tenantId);
        return $tenant?->isEnterprise() ? 100000 : 10000;
    }

    protected function isSensitiveEndpoint(Request $request): bool
    {
        $sensitive = [
            'POST /api/*/users/*/2fa/enable',
            'POST /api/*/users/*/2fa/disable',
            'POST /api/*/users/*/2fa/verify',
            'POST /api/*/auth/login',
            'POST /api/*/webauthn/*/register',
        ];

        $path = $request->method() . ' ' . $request->path();

        foreach ($sensitive as $pattern) {
            if (fnmatch($pattern, $path)) {
                return true;
            }
        }

        return false;
    }
}
```

## SDK Generation

### TypeScript/JavaScript SDK
```typescript
// Generated SDK interface
interface Laravel2FAClient {
  // Configuration
  configure(options: ClientOptions): void;

  // Authentication
  auth: {
    login(credentials: LoginCredentials): Promise<AuthResponse>;
    logout(): Promise<void>;
    refresh(): Promise<AuthResponse>;
    me(): Promise<User>;
  };

  // 2FA Management
  twoFactor: {
    getStatus(userId: number): Promise<TwoFactorStatus>;
    enable(userId: number, options: EnableTwoFactorOptions): Promise<TwoFactorStatus>;
    disable(userId: number, guard?: string): Promise<TwoFactorStatus>;
    generateCode(userId: number, method: TwoFactorMethod, guard?: string): Promise<CodeGenerationResult>;
    verify(userId: number, code: string, options?: VerifyCodeOptions): Promise<VerificationResult>;
    resendCode(userId: number, method: TwoFactorMethod, guard?: string): Promise<CodeGenerationResult>;
  };

  // Recovery Codes
  recoveryCodes: {
    get(userId: number): Promise<RecoveryCodesResult>;
    regenerate(userId: number, guard?: string): Promise<RecoveryCodesResult>;
    verify(userId: number, code: string, guard?: string): Promise<VerificationResult>;
  };

  // Trusted Devices
  trustedDevices: {
    list(userId: number): Promise<TrustedDevice[]>;
    trust(userId: number, options?: TrustDeviceOptions): Promise<TrustedDevice>;
    remove(userId: number, deviceId: string): Promise<void>;
  };

  // WebAuthn
  webAuthn: {
    getRegistrationOptions(userId: number): Promise<PublicKeyCredentialCreationOptions>;
    register(userId: number, credential: PublicKeyCredential, deviceName: string): Promise<WebAuthnAuthenticator>;
    getAuthenticationOptions(userId: number): Promise<PublicKeyCredentialRequestOptions>;
    authenticate(userId: number, assertion: PublicKeyCredential): Promise<VerificationResult>;
    listAuthenticators(userId: number): Promise<WebAuthnAuthenticator[]>;
    removeAuthenticator(userId: number, authenticatorId: string): Promise<void>;
  };

  // Analytics
  analytics: {
    getDashboard(filters?: AnalyticsFilters): Promise<DashboardMetrics>;
    getUsage(period: string, filters?: AnalyticsFilters): Promise<UsageStats[]>;
    getSuccessRates(filters?: AnalyticsFilters): Promise<SuccessRate[]>;
    getSecurityEvents(filters?: AnalyticsFilters): Promise<SecurityEvent[]>;
    export(options: ExportOptions): Promise<ExportResult>;
  };

  // SSO
  sso: {
    getProviders(): Promise<SSOProvider[]>;
    initiate(provider: string, options?: SSOInitiateOptions): Promise<string>;
    getLogoutUrl(provider: string, options?: SSOLogoutOptions): Promise<string>;
  };
}

// Usage example
const client = new Laravel2FAClient({
  baseURL: 'https://api.example.com',
  apiKey: 'your-api-key',
  version: '2.0'
});

// Enable 2FA
const result = await client.twoFactor.enable(123, {
  method: 'email'
});

// Generate and verify code
await client.twoFactor.generateCode(123, 'email');
const verification = await client.twoFactor.verify(123, '123456');

// WebAuthn registration
const options = await client.webAuthn.getRegistrationOptions(123);
const credential = await navigator.credentials.create({ publicKey: options });
await client.webAuthn.register(123, credential, 'My Security Key');
```

### Python SDK
```python
from laravel_2fa import Laravel2FAClient
from laravel_2fa.types import TwoFactorMethod, EnableTwoFactorOptions

# Initialize client
client = Laravel2FAClient(
    base_url='https://api.example.com',
    api_key='your-api-key',
    version='2.0'
)

# Enable 2FA
status = client.two_factor.enable(
    user_id=123,
    options=EnableTwoFactorOptions(method=TwoFactorMethod.EMAIL)
)

# Generate and verify code
client.two_factor.generate_code(user_id=123, method=TwoFactorMethod.EMAIL)
result = client.two_factor.verify(user_id=123, code='123456')

# Get analytics
dashboard = client.analytics.get_dashboard()
usage = client.analytics.get_usage(period='24h')
```

## WebSocket Integration

### Real-time API Updates
```javascript
class Laravel2FAWebSocket {
    constructor(url, token) {
        this.url = url;
        this.token = token;
        this.socket = null;
        this.eventHandlers = new Map();
    }

    connect() {
        this.socket = new WebSocket(`${this.url}?token=${this.token}`);

        this.socket.onopen = () => {
            console.log('Connected to Laravel 2FA WebSocket');
            this.emit('connected');
        };

        this.socket.onmessage = (event) => {
            const data = JSON.parse(event.data);
            this.handleMessage(data);
        };

        this.socket.onclose = () => {
            console.log('Disconnected from WebSocket');
            this.emit('disconnected');
        };
    }

    on(event, handler) {
        if (!this.eventHandlers.has(event)) {
            this.eventHandlers.set(event, []);
        }
        this.eventHandlers.get(event).push(handler);
    }

    emit(event, data) {
        const handlers = this.eventHandlers.get(event) || [];
        handlers.forEach(handler => handler(data));
    }

    handleMessage(data) {
        switch (data.type) {
            case '2fa.code_generated':
                this.emit('codeGenerated', data.payload);
                break;
            case '2fa.code_verified':
                this.emit('codeVerified', data.payload);
                break;
            case '2fa.enabled':
                this.emit('twoFactorEnabled', data.payload);
                break;
            case '2fa.disabled':
                this.emit('twoFactorDisabled', data.payload);
                break;
            case 'analytics.update':
                this.emit('analyticsUpdate', data.payload);
                break;
            case 'security.alert':
                this.emit('securityAlert', data.payload);
                break;
        }
    }

    subscribe(channel) {
        this.socket.send(JSON.stringify({
            type: 'subscribe',
            channel: channel
        }));
    }
}

// Usage
const ws = new Laravel2FAWebSocket('wss://api.example.com/ws', 'your-token');

ws.on('codeGenerated', (data) => {
    console.log('2FA code generated:', data);
});

ws.on('analyticsUpdate', (data) => {
    console.log('Analytics update:', data);
});

ws.connect();
ws.subscribe('tenant.123');
```

## Conclusion

The API-First Design Specification provides comprehensive RESTful and GraphQL APIs that enable headless implementations and modern application architectures. The design emphasizes developer experience, security, and scalability while maintaining backward compatibility.

Key implementation highlights:
- Comprehensive RESTful API with consistent response formats
- GraphQL API with real-time subscriptions
- Multi-modal authentication (JWT, API keys, sessions)
- Advanced rate limiting and throttling
- Auto-generated SDK support for multiple languages
- Real-time WebSocket integration
- Comprehensive OpenAPI 3.0 documentation
- Versioning strategy with backward compatibility

The API-first approach enables seamless integration with modern frontend frameworks, mobile applications, and third-party systems while providing enterprise-grade security and monitoring capabilities.