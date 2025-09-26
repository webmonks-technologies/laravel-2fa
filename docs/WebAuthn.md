# WebAuthn/FIDO2 Authentication

Laravel 2FA v1.2 introduces comprehensive WebAuthn/FIDO2 support for hardware security keys and platform authenticators.

## Features

- **Hardware Security Keys**: YubiKey, Google Titan, SoloKey, etc.
- **Platform Authenticators**: Touch ID, Face ID, Windows Hello, Android Biometric
- **Cross-Platform Compatibility**: Works across all modern browsers and devices
- **Enterprise Security**: Attestation validation, origin verification, user verification
- **Multiple Credentials**: Users can register multiple security keys for backup
- **Conditional UI**: Seamless passwordless authentication when supported
- **Rate Limiting**: Built-in protection against brute force attacks
- **Audit Logging**: Complete security event logging
- **Vue.js Components**: Pre-built UI components for easy integration

## Quick Start

### 1. Install Dependencies

```bash
composer require web-auth/webauthn-lib ramsey/uuid nyholm/psr7
```

### 2. Enable WebAuthn

```php
// config/two-factor.php
'enabled_methods' => [
    'webauthn' => env('TWO_FACTOR_WEBAUTHN_ENABLED', true),
    // ... other methods
],
```

### 3. Run Migrations

```bash
php artisan migrate
```

### 4. Configure Environment

```env
TWO_FACTOR_WEBAUTHN_ENABLED=true
TWO_FACTOR_WEBAUTHN_RP_NAME="Your App Name"
TWO_FACTOR_WEBAUTHN_RP_ID=yourdomain.com
```

## Frontend Integration

### JavaScript API

```javascript
import { WebAuthnAPI } from './webauthn-api.js';

const webauthn = new WebAuthnAPI({
    baseUrl: '/two-factor/webauthn',
    csrfToken: document.querySelector('meta[name="csrf-token"]').content
});

// Register a new credential
const credential = await webauthn.registerCredential({
    name: 'YubiKey 5',
    authenticatorAttachment: 'cross-platform'
});

// Authenticate with security key
const result = await webauthn.authenticate();
```

### Vue.js Components

```vue
<template>
    <div>
        <!-- Registration Component -->
        <WebAuthnRegistration
            :csrf-token="csrfToken"
            @registration-complete="onRegistrationComplete"
        />

        <!-- Authentication Component -->
        <WebAuthnAuthentication
            :csrf-token="csrfToken"
            :auto-start="true"
            @authentication-complete="onAuthComplete"
        />

        <!-- Management Component -->
        <WebAuthnManager
            :csrf-token="csrfToken"
            :max-credentials="10"
        />
    </div>
</template>

<script>
import {
    WebAuthnRegistration,
    WebAuthnAuthentication,
    WebAuthnManager
} from '@webmonks/laravel-2fa';

export default {
    components: {
        WebAuthnRegistration,
        WebAuthnAuthentication,
        WebAuthnManager
    },
    // ...
};
</script>
```

## Backend Usage

### Service Integration

```php
use WebMonks\Laravel2FA\Contracts\WebAuthnProvider;

class TwoFactorController extends Controller
{
    public function __construct(
        private WebAuthnProvider $webauthn
    ) {}

    public function registerKey(Request $request)
    {
        $user = auth()->user();

        // Generate registration options
        $options = $this->webauthn->generateRegistrationOptions($user);

        return response()->json([
            'options' => $options
        ]);
    }

    public function verifyRegistration(Request $request)
    {
        $user = auth()->user();

        // Verify and store credential
        $credential = $this->webauthn->verifyAndStoreCredential(
            $user,
            $request->get('attestationResponse'),
            $request->get('credentialId'),
            ['name' => $request->get('name')]
        );

        return response()->json([
            'success' => true,
            'credential' => $credential
        ]);
    }
}
```

### Manager Usage

```php
use WebMonks\Laravel2FA\Managers\WebAuthnManager;

class SecurityController extends Controller
{
    public function __construct(
        private WebAuthnManager $manager
    ) {}

    public function dashboard()
    {
        // Get configuration for frontend
        $config = $this->manager->getClientConfig();

        // Get health status
        $health = $this->manager->getHealthStatus();

        // Get statistics
        $stats = $this->manager->getStatistics();

        return view('security.dashboard', compact('config', 'health', 'stats'));
    }
}
```

## Configuration Options

### Basic Configuration

```php
// config/two-factor.php
'webauthn' => [
    'enabled' => true,
    'relying_party' => [
        'name' => env('TWO_FACTOR_WEBAUTHN_RP_NAME', env('APP_NAME')),
        'id' => env('TWO_FACTOR_WEBAUTHN_RP_ID', null), // Auto-detect from APP_URL
        'icon' => env('TWO_FACTOR_WEBAUTHN_RP_ICON', null),
    ],
    'timeout' => env('TWO_FACTOR_WEBAUTHN_TIMEOUT', 60000), // 1 minute
    'user_verification' => env('TWO_FACTOR_WEBAUTHN_USER_VERIFICATION', 'preferred'),
    'authenticator_attachment' => env('TWO_FACTOR_WEBAUTHN_AUTHENTICATOR_ATTACHMENT', null),
],
```

### Advanced Security

```php
'webauthn' => [
    'security' => [
        'enforce_origin_validation' => env('TWO_FACTOR_WEBAUTHN_ENFORCE_ORIGIN', true),
        'allowed_origins' => env('TWO_FACTOR_WEBAUTHN_ALLOWED_ORIGINS', null),
        'enforce_https' => env('TWO_FACTOR_WEBAUTHN_ENFORCE_HTTPS', true),
        'verify_certificates' => env('TWO_FACTOR_WEBAUTHN_VERIFY_CERTIFICATES', true),
    ],
    'features' => [
        'resident_key' => env('TWO_FACTOR_WEBAUTHN_RESIDENT_KEY', 'preferred'),
        'backup_eligibility' => env('TWO_FACTOR_WEBAUTHN_BACKUP_ELIGIBILITY', true),
        'device_binding' => env('TWO_FACTOR_WEBAUTHN_DEVICE_BINDING', false),
    ],
],
```

### Rate Limiting

```php
'webauthn' => [
    'rate_limiting' => [
        'max_registration_attempts' => env('TWO_FACTOR_WEBAUTHN_MAX_REG_ATTEMPTS', 5),
        'max_authentication_attempts' => env('TWO_FACTOR_WEBAUTHN_MAX_AUTH_ATTEMPTS', 10),
        'rate_limit_window_minutes' => env('TWO_FACTOR_WEBAUTHN_RATE_LIMIT_WINDOW', 15),
    ],
],
```

## Database Schema

### WebAuthn Credentials Table

The package creates a `webauthn_credentials` table with the following structure:

- **credential_id**: Base64URL encoded credential ID
- **public_key_credential_source**: Encrypted credential data
- **attestation_type**: Attestation type (none, self, basic, attca)
- **device_type**: Device type classification
- **transports**: Available transport methods (USB, NFC, BLE, etc.)
- **security_level**: Security assessment (basic, medium, high)
- **usage_tracking**: Usage count, last used date, etc.
- **backup_state**: Backup eligibility and state

### Challenges Table

Temporary storage for authentication challenges:

- **challenge**: Base64URL encoded challenge
- **challenge_type**: registration or authentication
- **expires_at**: Challenge expiration timestamp
- **session_data**: Associated session information

## Security Considerations

### Production Deployment

1. **HTTPS Required**: WebAuthn requires HTTPS in production
2. **Origin Validation**: Ensure proper origin validation is configured
3. **Rate Limiting**: Configure appropriate rate limits for your use case
4. **Certificate Validation**: Enable certificate verification for attestation
5. **Backup Methods**: Always provide fallback 2FA methods

### Best Practices

1. **Multiple Credentials**: Encourage users to register backup keys
2. **User Verification**: Use appropriate user verification requirements
3. **Device Management**: Provide easy credential management interface
4. **Audit Logging**: Monitor and log all WebAuthn events
5. **Browser Compatibility**: Test across target browsers and devices

## Browser Support

### Minimum Required Versions

- **Chrome**: 67+
- **Firefox**: 60+
- **Safari**: 14+
- **Edge**: 18+

### Feature Detection

```javascript
const webauthn = new WebAuthnAPI();

if (webauthn.isSupported) {
    // WebAuthn is supported
    const platformAvailable = await webauthn.isPlatformAuthenticatorAvailable();
    const conditionalUI = await webauthn.isConditionalUIAvailable();
}
```

## Troubleshooting

### Common Issues

1. **HTTPS Required**: Ensure your application is served over HTTPS
2. **Origin Mismatch**: Verify relying party ID matches your domain
3. **Browser Compatibility**: Check minimum browser versions
4. **Certificate Issues**: Verify SSL certificates are properly configured
5. **Rate Limiting**: Check if rate limits are being exceeded

### Debug Mode

Enable debug logging for troubleshooting:

```env
TWO_FACTOR_WEBAUTHN_LOG_LEVEL=debug
```

### Testing Configuration

For testing environments:

```env
TWO_FACTOR_WEBAUTHN_TESTING=true
TWO_FACTOR_WEBAUTHN_MOCK_AUTH=true
TWO_FACTOR_WEBAUTHN_BYPASS_ORIGIN=true
TWO_FACTOR_WEBAUTHN_ENFORCE_HTTPS=false
```

## API Reference

### WebAuthnProvider Interface

- `generateRegistrationOptions($user, array $options = [])`
- `verifyAndStoreCredential($user, $attestationResponse, string $credentialId, array $registrationOptions)`
- `generateAuthenticationOptions($user = null, array $options = [])`
- `verifyAuthentication($user, $assertionResponse, string $credentialId, array $authenticationOptions)`
- `getUserCredentials($user)`
- `removeCredential($user, string $credentialId)`
- `updateCredentialMetadata($user, string $credentialId, array $metadata)`

### WebAuthnManager Class

- `getClientConfig(?string $guard = null)`
- `getBrowserSupportInfo(?string $userAgent = null)`
- `getStatistics()`
- `getHealthStatus()`
- `cleanupAllExpiredChallenges()`

For more detailed API documentation, please refer to the inline documentation in the source code.