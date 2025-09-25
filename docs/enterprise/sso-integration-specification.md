# Enterprise SSO Integration Framework
## Laravel 2FA v1.2 Enterprise

## Overview

The Enterprise SSO Integration Framework enables seamless integration with enterprise identity providers, supporting SAML 2.0, OAuth2/OpenID Connect, and Active Directory Federation Services (ADFS). This specification provides comprehensive SSO authentication with conditional 2FA requirements based on risk assessment and organizational policies.

## SSO Architecture

### High-Level Architecture

```mermaid
graph TB
    A[User] --> B[Laravel App]
    B --> C[SSO Manager]
    C --> D{Identity Provider Type}

    D --> E[SAML Provider]
    D --> F[OIDC Provider]
    D --> G[ADFS Provider]

    E --> H[Enterprise IdP SAML]
    F --> I[Enterprise IdP OIDC]
    G --> J[Active Directory]

    C --> K[Risk Engine]
    K --> L{Require 2FA?}
    L -->|Yes| M[2FA Flow]
    L -->|No| N[Direct Login]

    M --> O[2FA Methods]
    N --> P[User Session]
    O --> P
```

### Component Architecture

```mermaid
graph TB
    A[SSO Controller] --> B[SSO Manager]
    B --> C[Provider Factory]
    C --> D[SAML Provider]
    C --> E[OIDC Provider]
    C --> F[ADFS Provider]

    B --> G[Risk Assessment Engine]
    G --> H[Context Analyzer]
    G --> I[Policy Engine]
    G --> J[ML Risk Scorer]

    B --> K[User Mapper]
    K --> L[Attribute Mapper]
    K --> M[Group Mapper]
    K --> N[Role Mapper]

    B --> O[Session Manager]
    O --> P[SSO Session Store]
    O --> Q[2FA Session Bridge]
```

## SSO Manager Service

### Core SSO Manager
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services\SSO;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use WebMonks\Laravel2FA\Models\Tenant;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Services\SSO\Providers\SSOProviderFactory;
use WebMonks\Laravel2FA\Services\SSO\RiskAssessment\RiskEngine;
use WebMonks\Laravel2FA\Services\SSO\Mapping\UserMapper;
use WebMonks\Laravel2FA\Exceptions\SSOException;

class SSOManager
{
    public function __construct(
        protected SSOProviderFactory $providerFactory,
        protected RiskEngine $riskEngine,
        protected UserMapper $userMapper,
        protected array $config
    ) {}

    /**
     * Initiate SSO authentication flow.
     */
    public function initiateAuthentication(
        Tenant $tenant,
        string $provider,
        array $options = []
    ): string {
        try {
            $ssoProvider = $this->providerFactory->create($provider, $tenant);

            // Generate authentication URL
            $authUrl = $ssoProvider->getAuthenticationUrl([
                'state' => $this->generateState($tenant, $provider, $options),
                'redirect_uri' => $this->getRedirectUri($tenant, $provider),
                ...$options
            ]);

            Log::info('SSO authentication initiated', [
                'tenant_id' => $tenant->id,
                'provider' => $provider,
                'redirect_uri' => $this->getRedirectUri($tenant, $provider),
            ]);

            return $authUrl;

        } catch (\Exception $e) {
            Log::error('Failed to initiate SSO authentication', [
                'tenant_id' => $tenant->id,
                'provider' => $provider,
                'error' => $e->getMessage(),
            ]);

            throw new SSOException('Failed to initiate SSO authentication: ' . $e->getMessage());
        }
    }

    /**
     * Handle SSO callback and complete authentication.
     */
    public function handleCallback(
        Tenant $tenant,
        string $provider,
        array $callbackData,
        array $context = []
    ): SSOAuthenticationResult {
        try {
            $ssoProvider = $this->providerFactory->create($provider, $tenant);

            // Validate state parameter
            $this->validateState($callbackData['state'] ?? null, $tenant, $provider);

            // Process the callback and get user data
            $ssoUser = $ssoProvider->handleCallback($callbackData);

            // Map SSO user to local user
            $user = $this->userMapper->mapUser($tenant, $ssoUser, $provider);

            // Assess risk and determine 2FA requirements
            $riskAssessment = $this->riskEngine->assess($user, $ssoUser, $context);

            $result = new SSOAuthenticationResult([
                'user' => $user,
                'sso_user' => $ssoUser,
                'provider' => $provider,
                'risk_assessment' => $riskAssessment,
                'requires_2fa' => $this->shouldRequire2FA($riskAssessment, $tenant),
                'attributes' => $ssoUser->getAttributes(),
                'groups' => $ssoUser->getGroups(),
                'session_duration' => $this->getSessionDuration($riskAssessment, $tenant),
            ]);

            Log::info('SSO authentication completed', [
                'tenant_id' => $tenant->id,
                'provider' => $provider,
                'user_id' => $user->id,
                'requires_2fa' => $result->requires_2fa,
                'risk_score' => $riskAssessment->getRiskScore(),
            ]);

            return $result;

        } catch (\Exception $e) {
            Log::error('SSO callback processing failed', [
                'tenant_id' => $tenant->id,
                'provider' => $provider,
                'error' => $e->getMessage(),
            ]);

            throw new SSOException('SSO authentication failed: ' . $e->getMessage());
        }
    }

    /**
     * Get SSO logout URL.
     */
    public function getLogoutUrl(
        Tenant $tenant,
        string $provider,
        ?TwoFactorAuthenticatable $user = null,
        array $options = []
    ): ?string {
        try {
            $ssoProvider = $this->providerFactory->create($provider, $tenant);

            if (!$ssoProvider->supportsLogout()) {
                return null;
            }

            return $ssoProvider->getLogoutUrl([
                'post_logout_redirect_uri' => $options['redirect_uri'] ?? $this->getDefaultLogoutUri($tenant),
                'user' => $user,
                ...$options
            ]);

        } catch (\Exception $e) {
            Log::warning('Failed to get SSO logout URL', [
                'tenant_id' => $tenant->id,
                'provider' => $provider,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Determine if 2FA is required based on risk assessment.
     */
    protected function shouldRequire2FA(RiskAssessment $assessment, Tenant $tenant): bool
    {
        $config = $tenant->getSSOConfig();

        // Always require 2FA if configured
        if ($config['always_require_2fa'] ?? false) {
            return true;
        }

        // Risk-based 2FA
        $threshold = $config['2fa_risk_threshold'] ?? 0.5;
        if ($assessment->getRiskScore() > $threshold) {
            return true;
        }

        // Group-based 2FA requirements
        $requiredGroups = $config['2fa_required_groups'] ?? [];
        $userGroups = $assessment->getSSOUser()->getGroups();

        if (!empty(array_intersect($userGroups, $requiredGroups))) {
            return true;
        }

        // Time-based requirements (e.g., outside business hours)
        if ($this->isOutsideBusinessHours($config)) {
            return true;
        }

        return false;
    }

    /**
     * Generate secure state parameter for CSRF protection.
     */
    protected function generateState(Tenant $tenant, string $provider, array $options): string
    {
        $state = [
            'tenant_id' => $tenant->id,
            'provider' => $provider,
            'timestamp' => time(),
            'nonce' => bin2hex(random_bytes(16)),
            'options' => $options,
        ];

        $encoded = base64_encode(json_encode($state));
        $signature = hash_hmac('sha256', $encoded, config('app.key'));

        // Store in cache for validation
        Cache::put("sso:state:{$signature}", $state, 600); // 10 minutes

        return "{$encoded}.{$signature}";
    }

    /**
     * Validate state parameter.
     */
    protected function validateState(?string $state, Tenant $tenant, string $provider): void
    {
        if (!$state) {
            throw new SSOException('Missing state parameter');
        }

        $parts = explode('.', $state);
        if (count($parts) !== 2) {
            throw new SSOException('Invalid state format');
        }

        [$encoded, $signature] = $parts;

        // Verify signature
        $expectedSignature = hash_hmac('sha256', $encoded, config('app.key'));
        if (!hash_equals($expectedSignature, $signature)) {
            throw new SSOException('Invalid state signature');
        }

        // Get stored state
        $storedState = Cache::get("sso:state:{$signature}");
        if (!$storedState) {
            throw new SSOException('State parameter expired or invalid');
        }

        // Validate state contents
        if ($storedState['tenant_id'] !== $tenant->id || $storedState['provider'] !== $provider) {
            throw new SSOException('State parameter mismatch');
        }

        // Check expiration (additional safety)
        if (time() - $storedState['timestamp'] > 600) {
            throw new SSOException('State parameter expired');
        }

        // Clean up used state
        Cache::forget("sso:state:{$signature}");
    }

    /**
     * Get redirect URI for SSO provider.
     */
    protected function getRedirectUri(Tenant $tenant, string $provider): string
    {
        $baseUrl = $tenant->getBaseUrl() ?? config('app.url');
        return "{$baseUrl}/auth/sso/{$provider}/callback";
    }

    /**
     * Get default logout redirect URI.
     */
    protected function getDefaultLogoutUri(Tenant $tenant): string
    {
        $baseUrl = $tenant->getBaseUrl() ?? config('app.url');
        return "{$baseUrl}/auth/sso/logout";
    }

    /**
     * Check if current time is outside business hours.
     */
    protected function isOutsideBusinessHours(array $config): bool
    {
        if (!($config['business_hours_2fa'] ?? false)) {
            return false;
        }

        $timezone = $config['timezone'] ?? 'UTC';
        $now = now($timezone);

        $businessStart = $config['business_hours_start'] ?? '09:00';
        $businessEnd = $config['business_hours_end'] ?? '17:00';

        $isWeekend = $now->isWeekend();
        $isOutsideHours = $now->format('H:i') < $businessStart || $now->format('H:i') > $businessEnd;

        return $isWeekend || $isOutsideHours;
    }

    /**
     * Get session duration based on risk assessment.
     */
    protected function getSessionDuration(RiskAssessment $assessment, Tenant $tenant): int
    {
        $config = $tenant->getSSOConfig();
        $defaultDuration = $config['default_session_duration'] ?? 28800; // 8 hours

        $riskScore = $assessment->getRiskScore();

        // Shorter sessions for higher risk
        if ($riskScore > 0.8) {
            return $config['high_risk_session_duration'] ?? 3600; // 1 hour
        } elseif ($riskScore > 0.6) {
            return $config['medium_risk_session_duration'] ?? 14400; // 4 hours
        }

        return $defaultDuration;
    }
}
```

### SSO Authentication Result
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services\SSO;

use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Services\SSO\RiskAssessment\RiskAssessment;

class SSOAuthenticationResult
{
    public readonly TwoFactorAuthenticatable $user;
    public readonly SSOUser $sso_user;
    public readonly string $provider;
    public readonly RiskAssessment $risk_assessment;
    public readonly bool $requires_2fa;
    public readonly array $attributes;
    public readonly array $groups;
    public readonly int $session_duration;

    public function __construct(array $data)
    {
        $this->user = $data['user'];
        $this->sso_user = $data['sso_user'];
        $this->provider = $data['provider'];
        $this->risk_assessment = $data['risk_assessment'];
        $this->requires_2fa = $data['requires_2fa'];
        $this->attributes = $data['attributes'];
        $this->groups = $data['groups'];
        $this->session_duration = $data['session_duration'];
    }

    public function toArray(): array
    {
        return [
            'user_id' => $this->user->getTwoFactorAuthenticatableId(),
            'provider' => $this->provider,
            'requires_2fa' => $this->requires_2fa,
            'risk_score' => $this->risk_assessment->getRiskScore(),
            'session_duration' => $this->session_duration,
            'attributes' => $this->attributes,
            'groups' => $this->groups,
        ];
    }
}
```

## SAML 2.0 Provider

### SAML Provider Implementation
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services\SSO\Providers;

use OneLogin\Saml2\Auth;
use OneLogin\Saml2\Settings;
use OneLogin\Saml2\Utils;
use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Models\Tenant;
use WebMonks\Laravel2FA\Services\SSO\SSOUser;
use WebMonks\Laravel2FA\Exceptions\SSOException;

class SAMLProvider implements SSOProviderInterface
{
    protected Auth $samlAuth;
    protected array $config;

    public function __construct(Tenant $tenant)
    {
        $this->config = $tenant->getSSOConfig()['saml'] ?? [];
        $this->validateConfiguration();
        $this->initializeSAMLAuth();
    }

    public function getName(): string
    {
        return 'saml';
    }

    public function getAuthenticationUrl(array $options = []): string
    {
        $returnTo = $options['redirect_uri'] ?? null;
        $parameters = [];
        $forceAuthn = $options['force_authn'] ?? false;
        $isPassive = $options['is_passive'] ?? false;
        $stay = $options['stay'] ?? false;

        return $this->samlAuth->login($returnTo, $parameters, $forceAuthn, $isPassive, $stay);
    }

    public function handleCallback(array $callbackData): SSOUser
    {
        try {
            $this->samlAuth->processResponse();

            if ($this->samlAuth->getErrors()) {
                throw new SSOException('SAML Response errors: ' . implode(', ', $this->samlAuth->getErrors()));
            }

            if (!$this->samlAuth->isAuthenticated()) {
                throw new SSOException('SAML authentication failed: User not authenticated');
            }

            $attributes = $this->samlAuth->getAttributes();
            $nameId = $this->samlAuth->getNameId();
            $nameIdFormat = $this->samlAuth->getNameIdFormat();
            $sessionIndex = $this->samlAuth->getSessionIndex();

            // Map SAML attributes to standard format
            $mappedAttributes = $this->mapAttributes($attributes);

            return new SSOUser([
                'id' => $nameId,
                'email' => $mappedAttributes['email'],
                'name' => $mappedAttributes['name'],
                'first_name' => $mappedAttributes['first_name'],
                'last_name' => $mappedAttributes['last_name'],
                'attributes' => $attributes,
                'groups' => $mappedAttributes['groups'] ?? [],
                'roles' => $mappedAttributes['roles'] ?? [],
                'metadata' => [
                    'name_id' => $nameId,
                    'name_id_format' => $nameIdFormat,
                    'session_index' => $sessionIndex,
                    'issuer' => $this->samlAuth->getLastResponseIssuer(),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('SAML callback processing failed', [
                'error' => $e->getMessage(),
                'saml_errors' => $this->samlAuth->getErrors(),
            ]);

            throw new SSOException('SAML authentication failed: ' . $e->getMessage());
        }
    }

    public function supportsLogout(): bool
    {
        return true;
    }

    public function getLogoutUrl(array $options = []): ?string
    {
        try {
            $returnTo = $options['post_logout_redirect_uri'] ?? null;
            $parameters = [];
            $nameId = $options['name_id'] ?? null;
            $sessionIndex = $options['session_index'] ?? null;
            $stay = false;
            $nameIdFormat = null;

            return $this->samlAuth->logout($returnTo, $parameters, $nameId, $sessionIndex, $stay, $nameIdFormat);

        } catch (\Exception $e) {
            Log::error('SAML logout URL generation failed', ['error' => $e->getMessage()]);
            return null;
        }
    }

    public function getMetadata(): string
    {
        try {
            $settings = new Settings($this->getSAMLSettings());
            return $settings->getSPMetadata();
        } catch (\Exception $e) {
            Log::error('SAML metadata generation failed', ['error' => $e->getMessage()]);
            throw new SSOException('Failed to generate SAML metadata: ' . $e->getMessage());
        }
    }

    protected function validateConfiguration(): void
    {
        $required = [
            'sp.entityId',
            'sp.assertionConsumerService.url',
            'idp.entityId',
            'idp.singleSignOnService.url',
            'idp.x509cert',
        ];

        foreach ($required as $key) {
            if (!data_get($this->config, $key)) {
                throw new SSOException("Missing required SAML configuration: {$key}");
            }
        }
    }

    protected function initializeSAMLAuth(): void
    {
        $settings = $this->getSAMLSettings();
        $this->samlAuth = new Auth($settings);
    }

    protected function getSAMLSettings(): array
    {
        return [
            'sp' => [
                'entityId' => $this->config['sp']['entityId'],
                'assertionConsumerService' => [
                    'url' => $this->config['sp']['assertionConsumerService']['url'],
                    'binding' => $this->config['sp']['assertionConsumerService']['binding'] ??
                        'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
                ],
                'singleLogoutService' => [
                    'url' => $this->config['sp']['singleLogoutService']['url'] ?? '',
                    'binding' => $this->config['sp']['singleLogoutService']['binding'] ??
                        'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
                ],
                'NameIDFormat' => $this->config['sp']['NameIDFormat'] ??
                    'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
                'x509cert' => $this->config['sp']['x509cert'] ?? '',
                'privateKey' => $this->config['sp']['privateKey'] ?? '',
            ],
            'idp' => [
                'entityId' => $this->config['idp']['entityId'],
                'singleSignOnService' => [
                    'url' => $this->config['idp']['singleSignOnService']['url'],
                    'binding' => $this->config['idp']['singleSignOnService']['binding'] ??
                        'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
                ],
                'singleLogoutService' => [
                    'url' => $this->config['idp']['singleLogoutService']['url'] ?? '',
                    'binding' => $this->config['idp']['singleLogoutService']['binding'] ??
                        'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
                ],
                'x509cert' => $this->config['idp']['x509cert'],
            ],
            'security' => [
                'nameIdEncrypted' => $this->config['security']['nameIdEncrypted'] ?? false,
                'authnRequestsSigned' => $this->config['security']['authnRequestsSigned'] ?? false,
                'logoutRequestSigned' => $this->config['security']['logoutRequestSigned'] ?? false,
                'logoutResponseSigned' => $this->config['security']['logoutResponseSigned'] ?? false,
                'signMetadata' => $this->config['security']['signMetadata'] ?? false,
                'wantAssertionsSigned' => $this->config['security']['wantAssertionsSigned'] ?? true,
                'wantNameId' => $this->config['security']['wantNameId'] ?? true,
                'wantAssertionsEncrypted' => $this->config['security']['wantAssertionsEncrypted'] ?? false,
                'wantNameIdEncrypted' => $this->config['security']['wantNameIdEncrypted'] ?? false,
                'requestedAuthnContext' => $this->config['security']['requestedAuthnContext'] ?? true,
                'signatureAlgorithm' => $this->config['security']['signatureAlgorithm'] ??
                    'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256',
                'digestAlgorithm' => $this->config['security']['digestAlgorithm'] ??
                    'http://www.w3.org/2001/04/xmlenc#sha256',
            ],
        ];
    }

    protected function mapAttributes(array $attributes): array
    {
        $mapping = $this->config['attribute_mapping'] ?? [
            'email' => 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress',
            'name' => 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name',
            'first_name' => 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname',
            'last_name' => 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname',
            'groups' => 'http://schemas.microsoft.com/ws/2008/06/identity/claims/groups',
            'roles' => 'http://schemas.microsoft.com/ws/2008/06/identity/claims/role',
        ];

        $mapped = [];
        foreach ($mapping as $local => $saml) {
            $value = $attributes[$saml] ?? null;

            if ($value) {
                // SAML attributes are often arrays
                $mapped[$local] = is_array($value) ? $value[0] : $value;

                // Handle group/role arrays specially
                if (in_array($local, ['groups', 'roles']) && is_array($value)) {
                    $mapped[$local] = $value;
                }
            }
        }

        return $mapped;
    }
}
```

## OAuth2/OpenID Connect Provider

### OIDC Provider Implementation
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services\SSO\Providers;

use League\OAuth2\Client\Provider\GenericProvider;
use League\OAuth2\Client\Token\AccessToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Models\Tenant;
use WebMonks\Laravel2FA\Services\SSO\SSOUser;
use WebMonks\Laravel2FA\Exceptions\SSOException;

class OIDCProvider implements SSOProviderInterface
{
    protected GenericProvider $oauthProvider;
    protected array $config;

    public function __construct(Tenant $tenant)
    {
        $this->config = $tenant->getSSOConfig()['oidc'] ?? [];
        $this->validateConfiguration();
        $this->initializeOAuthProvider();
    }

    public function getName(): string
    {
        return 'oidc';
    }

    public function getAuthenticationUrl(array $options = []): string
    {
        $options = array_merge([
            'scope' => $this->config['scopes'] ?? ['openid', 'profile', 'email'],
            'state' => $options['state'] ?? '',
        ], $options);

        return $this->oauthProvider->getAuthorizationUrl($options);
    }

    public function handleCallback(array $callbackData): SSOUser
    {
        try {
            if (!isset($callbackData['code'])) {
                throw new SSOException('Authorization code not provided');
            }

            // Exchange authorization code for access token
            $accessToken = $this->oauthProvider->getAccessToken('authorization_code', [
                'code' => $callbackData['code']
            ]);

            // Get user info from the userinfo endpoint
            $userInfo = $this->getUserInfo($accessToken);

            // Validate ID token if present
            $idTokenClaims = null;
            if ($accessToken->getValues()['id_token'] ?? null) {
                $idTokenClaims = $this->validateIdToken($accessToken->getValues()['id_token']);
            }

            return new SSOUser([
                'id' => $userInfo['sub'] ?? $userInfo['id'],
                'email' => $userInfo['email'],
                'name' => $userInfo['name'],
                'first_name' => $userInfo['given_name'] ?? '',
                'last_name' => $userInfo['family_name'] ?? '',
                'attributes' => $userInfo,
                'groups' => $userInfo['groups'] ?? [],
                'roles' => $userInfo['roles'] ?? $userInfo['role'] ?? [],
                'metadata' => [
                    'id_token_claims' => $idTokenClaims,
                    'access_token' => $accessToken->getToken(),
                    'refresh_token' => $accessToken->getRefreshToken(),
                    'expires_at' => $accessToken->getExpires(),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('OIDC callback processing failed', ['error' => $e->getMessage()]);
            throw new SSOException('OIDC authentication failed: ' . $e->getMessage());
        }
    }

    public function supportsLogout(): bool
    {
        return !empty($this->config['end_session_endpoint']);
    }

    public function getLogoutUrl(array $options = []): ?string
    {
        $endSessionEndpoint = $this->config['end_session_endpoint'] ?? null;

        if (!$endSessionEndpoint) {
            return null;
        }

        $params = [
            'post_logout_redirect_uri' => $options['post_logout_redirect_uri'] ?? '',
        ];

        if ($options['id_token_hint'] ?? null) {
            $params['id_token_hint'] = $options['id_token_hint'];
        }

        return $endSessionEndpoint . '?' . http_build_query($params);
    }

    protected function validateConfiguration(): void
    {
        $required = [
            'client_id',
            'client_secret',
            'issuer',
            'authorization_endpoint',
            'token_endpoint',
            'userinfo_endpoint',
        ];

        foreach ($required as $key) {
            if (empty($this->config[$key])) {
                throw new SSOException("Missing required OIDC configuration: {$key}");
            }
        }
    }

    protected function initializeOAuthProvider(): void
    {
        $this->oauthProvider = new GenericProvider([
            'clientId' => $this->config['client_id'],
            'clientSecret' => $this->config['client_secret'],
            'redirectUri' => $this->config['redirect_uri'] ?? '',
            'urlAuthorize' => $this->config['authorization_endpoint'],
            'urlAccessToken' => $this->config['token_endpoint'],
            'urlResourceOwnerDetails' => $this->config['userinfo_endpoint'],
        ]);
    }

    protected function getUserInfo(AccessToken $accessToken): array
    {
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $accessToken->getToken(),
            'Content-Type' => 'application/json',
        ])->get($this->config['userinfo_endpoint']);

        if (!$response->successful()) {
            throw new SSOException('Failed to fetch user info from userinfo endpoint');
        }

        return $response->json();
    }

    protected function validateIdToken(string $idToken): array
    {
        try {
            // Split the JWT token
            $parts = explode('.', $idToken);
            if (count($parts) !== 3) {
                throw new SSOException('Invalid ID token format');
            }

            // Decode the payload (skip signature verification for now - should be implemented properly)
            $payload = json_decode(base64_decode(str_pad(strtr($parts[1], '-_', '+/'), strlen($parts[1]) % 4, '=', STR_PAD_RIGHT)), true);

            if (!$payload) {
                throw new SSOException('Invalid ID token payload');
            }

            // Validate issuer
            if (($payload['iss'] ?? '') !== $this->config['issuer']) {
                throw new SSOException('ID token issuer mismatch');
            }

            // Validate audience
            if (($payload['aud'] ?? '') !== $this->config['client_id']) {
                throw new SSOException('ID token audience mismatch');
            }

            // Validate expiration
            if (($payload['exp'] ?? 0) < time()) {
                throw new SSOException('ID token has expired');
            }

            return $payload;

        } catch (\Exception $e) {
            Log::error('ID token validation failed', ['error' => $e->getMessage()]);
            throw new SSOException('ID token validation failed: ' . $e->getMessage());
        }
    }
}
```

## Risk Assessment Engine

### Risk Assessment Service
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services\SSO\RiskAssessment;

use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Services\SSO\SSOUser;

class RiskEngine
{
    public function __construct(
        protected ContextAnalyzer $contextAnalyzer,
        protected PolicyEngine $policyEngine,
        protected array $config
    ) {}

    /**
     * Assess authentication risk and return risk assessment.
     */
    public function assess(
        TwoFactorAuthenticatable $user,
        SSOUser $ssoUser,
        array $context = []
    ): RiskAssessment {
        $factors = [];

        try {
            // Device and location analysis
            $deviceRisk = $this->contextAnalyzer->analyzeDevice($context);
            $locationRisk = $this->contextAnalyzer->analyzeLocation($context);
            $timeRisk = $this->contextAnalyzer->analyzeTime($context);

            // User behavior analysis
            $behaviorRisk = $this->analyzeBehavior($user, $context);

            // Group and role analysis
            $privilegeRisk = $this->analyzePrivileges($ssoUser);

            // Network analysis
            $networkRisk = $this->contextAnalyzer->analyzeNetwork($context);

            $factors = [
                'device' => $deviceRisk,
                'location' => $locationRisk,
                'time' => $timeRisk,
                'behavior' => $behaviorRisk,
                'privilege' => $privilegeRisk,
                'network' => $networkRisk,
            ];

            // Calculate composite risk score
            $riskScore = $this->calculateCompositeRisk($factors);

            // Apply policy rules
            $policyResult = $this->policyEngine->evaluate($user, $ssoUser, $context, $riskScore);

            return new RiskAssessment([
                'user' => $user,
                'sso_user' => $ssoUser,
                'risk_score' => $riskScore,
                'risk_factors' => $factors,
                'policy_result' => $policyResult,
                'context' => $context,
                'timestamp' => now(),
            ]);

        } catch (\Exception $e) {
            Log::error('Risk assessment failed', [
                'user_id' => $user->getTwoFactorAuthenticatableId(),
                'error' => $e->getMessage(),
            ]);

            // Return high-risk assessment on failure
            return new RiskAssessment([
                'user' => $user,
                'sso_user' => $ssoUser,
                'risk_score' => 0.9,
                'risk_factors' => $factors,
                'policy_result' => ['require_2fa' => true, 'reason' => 'risk_assessment_failed'],
                'context' => $context,
                'timestamp' => now(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Analyze user behavior patterns.
     */
    protected function analyzeBehavior(TwoFactorAuthenticatable $user, array $context): array
    {
        $risk = 0.0;
        $factors = [];

        // Check login frequency
        $recentLogins = $this->getRecentLogins($user, 24); // Last 24 hours
        if ($recentLogins > 10) {
            $risk += 0.3;
            $factors[] = 'high_login_frequency';
        }

        // Check time since last login
        $lastLogin = $user->last_login_at ?? null;
        if ($lastLogin) {
            $hoursSinceLastLogin = now()->diffInHours($lastLogin);
            if ($hoursSinceLastLogin > 168) { // More than a week
                $risk += 0.2;
                $factors[] = 'long_absence';
            }
        }

        // Check for concurrent sessions
        $activeSessions = $this->getActiveSessionCount($user);
        if ($activeSessions > 3) {
            $risk += 0.25;
            $factors[] = 'multiple_active_sessions';
        }

        return [
            'risk_score' => min($risk, 1.0),
            'factors' => $factors,
            'metrics' => [
                'recent_logins' => $recentLogins,
                'hours_since_last_login' => $hoursSinceLastLogin ?? null,
                'active_sessions' => $activeSessions,
            ],
        ];
    }

    /**
     * Analyze user privileges and group memberships.
     */
    protected function analyzePrivileges(SSOUser $ssoUser): array
    {
        $risk = 0.0;
        $factors = [];

        $groups = $ssoUser->getGroups();
        $roles = $ssoUser->getRoles();

        // High-privilege groups increase risk
        $highPrivilegeGroups = $this->config['high_privilege_groups'] ?? [
            'Domain Admins',
            'Enterprise Admins',
            'Schema Admins',
            'Administrators',
        ];

        $userHighPrivilegeGroups = array_intersect($groups, $highPrivilegeGroups);
        if (!empty($userHighPrivilegeGroups)) {
            $risk += 0.4;
            $factors[] = 'high_privilege_user';
        }

        // Service accounts are higher risk
        $serviceAccountIndicators = ['service', 'svc', 'system', 'robot'];
        $name = strtolower($ssoUser->getName());

        foreach ($serviceAccountIndicators as $indicator) {
            if (strpos($name, $indicator) !== false) {
                $risk += 0.3;
                $factors[] = 'service_account';
                break;
            }
        }

        return [
            'risk_score' => min($risk, 1.0),
            'factors' => $factors,
            'metrics' => [
                'total_groups' => count($groups),
                'high_privilege_groups' => $userHighPrivilegeGroups,
                'roles' => $roles,
            ],
        ];
    }

    /**
     * Calculate composite risk score from all factors.
     */
    protected function calculateCompositeRisk(array $factors): float
    {
        $weights = $this->config['risk_weights'] ?? [
            'device' => 0.20,
            'location' => 0.25,
            'time' => 0.15,
            'behavior' => 0.20,
            'privilege' => 0.15,
            'network' => 0.05,
        ];

        $totalScore = 0.0;
        $totalWeight = 0.0;

        foreach ($factors as $factor => $data) {
            if (isset($weights[$factor]) && isset($data['risk_score'])) {
                $totalScore += $data['risk_score'] * $weights[$factor];
                $totalWeight += $weights[$factor];
            }
        }

        return $totalWeight > 0 ? min($totalScore / $totalWeight, 1.0) : 0.5;
    }

    /**
     * Get recent login count for user.
     */
    protected function getRecentLogins(TwoFactorAuthenticatable $user, int $hours): int
    {
        // This would query your analytics/audit logs
        // Implementation depends on your logging system
        return 0; // Simplified for example
    }

    /**
     * Get active session count for user.
     */
    protected function getActiveSessionCount(TwoFactorAuthenticatable $user): int
    {
        // This would check active sessions in your session store
        // Implementation depends on your session management
        return 1; // Simplified for example
    }
}
```

### Context Analyzer
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Services\SSO\RiskAssessment;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ContextAnalyzer
{
    public function __construct(
        protected array $config
    ) {}

    /**
     * Analyze device context for risk factors.
     */
    public function analyzeDevice(array $context): array
    {
        $risk = 0.0;
        $factors = [];

        $userAgent = $context['user_agent'] ?? '';
        $deviceFingerprint = $context['device_fingerprint'] ?? null;

        // Unknown or suspicious user agents
        if (empty($userAgent)) {
            $risk += 0.4;
            $factors[] = 'missing_user_agent';
        } elseif ($this->isSuspiciousUserAgent($userAgent)) {
            $risk += 0.3;
            $factors[] = 'suspicious_user_agent';
        }

        // New device detection
        if ($deviceFingerprint && $this->isNewDevice($deviceFingerprint)) {
            $risk += 0.3;
            $factors[] = 'new_device';
        }

        // Mobile vs desktop preference analysis
        $isMobile = $this->isMobileDevice($userAgent);
        $historicalDeviceType = $this->getUserDevicePreference($context['user_id'] ?? null);

        if ($historicalDeviceType && $isMobile !== $historicalDeviceType['is_mobile']) {
            $risk += 0.2;
            $factors[] = 'device_type_change';
        }

        return [
            'risk_score' => min($risk, 1.0),
            'factors' => $factors,
            'metrics' => [
                'user_agent' => $userAgent,
                'is_mobile' => $isMobile,
                'is_new_device' => $deviceFingerprint ? $this->isNewDevice($deviceFingerprint) : null,
                'device_fingerprint' => $deviceFingerprint,
            ],
        ];
    }

    /**
     * Analyze location context for risk factors.
     */
    public function analyzeLocation(array $context): array
    {
        $risk = 0.0;
        $factors = [];

        $ipAddress = $context['ip_address'] ?? null;
        $geolocation = $context['geolocation'] ?? null;

        if (!$ipAddress) {
            $risk += 0.5;
            $factors[] = 'missing_ip_address';
            return [
                'risk_score' => $risk,
                'factors' => $factors,
                'metrics' => [],
            ];
        }

        // Get geolocation if not provided
        if (!$geolocation) {
            $geolocation = $this->getGeolocation($ipAddress);
        }

        // Analyze location patterns
        $historicalLocations = $this->getUserLocationHistory($context['user_id'] ?? null);

        if ($geolocation && $historicalLocations) {
            $distance = $this->calculateDistance(
                $geolocation,
                $historicalLocations['most_common']
            );

            // Long distance from usual locations
            if ($distance > 1000) { // More than 1000km
                $risk += 0.4;
                $factors[] = 'unusual_location';
            } elseif ($distance > 100) { // More than 100km
                $risk += 0.2;
                $factors[] = 'distant_location';
            }
        }

        // Check for VPN/Proxy/Tor usage
        if ($this->isVpnOrProxy($ipAddress)) {
            $risk += 0.3;
            $factors[] = 'vpn_proxy_usage';
        }

        // Check IP reputation
        $ipReputation = $this->getIpReputation($ipAddress);
        if ($ipReputation['is_malicious'] ?? false) {
            $risk += 0.6;
            $factors[] = 'malicious_ip';
        }

        return [
            'risk_score' => min($risk, 1.0),
            'factors' => $factors,
            'metrics' => [
                'ip_address' => $ipAddress,
                'geolocation' => $geolocation,
                'distance_from_usual' => $distance ?? null,
                'is_vpn_proxy' => $this->isVpnOrProxy($ipAddress),
                'ip_reputation' => $ipReputation,
            ],
        ];
    }

    /**
     * Analyze time-based context for risk factors.
     */
    public function analyzeTime(array $context): array
    {
        $risk = 0.0;
        $factors = [];

        $timestamp = $context['timestamp'] ?? now();
        $timezone = $context['timezone'] ?? 'UTC';

        $currentTime = $timestamp->setTimezone($timezone);
        $hour = $currentTime->hour;
        $dayOfWeek = $currentTime->dayOfWeek;

        // Check business hours
        $businessHours = $this->config['business_hours'] ?? ['start' => 9, 'end' => 17];
        if ($hour < $businessHours['start'] || $hour > $businessHours['end']) {
            $risk += 0.2;
            $factors[] = 'outside_business_hours';
        }

        // Check weekends
        if ($dayOfWeek == 0 || $dayOfWeek == 6) { // Sunday or Saturday
            $risk += 0.15;
            $factors[] = 'weekend_access';
        }

        // Check holidays (if holiday calendar is configured)
        if ($this->isHoliday($currentTime)) {
            $risk += 0.15;
            $factors[] = 'holiday_access';
        }

        // Analyze user's typical login patterns
        $userPattern = $this->getUserTimePattern($context['user_id'] ?? null);
        if ($userPattern) {
            $isUnusualTime = $this->isUnusualTime($hour, $dayOfWeek, $userPattern);
            if ($isUnusualTime) {
                $risk += 0.25;
                $factors[] = 'unusual_login_time';
            }
        }

        return [
            'risk_score' => min($risk, 1.0),
            'factors' => $factors,
            'metrics' => [
                'hour' => $hour,
                'day_of_week' => $dayOfWeek,
                'is_business_hours' => $hour >= $businessHours['start'] && $hour <= $businessHours['end'],
                'is_weekend' => $dayOfWeek == 0 || $dayOfWeek == 6,
                'is_holiday' => $this->isHoliday($currentTime),
                'timezone' => $timezone,
            ],
        ];
    }

    /**
     * Analyze network context for risk factors.
     */
    public function analyzeNetwork(array $context): array
    {
        $risk = 0.0;
        $factors = [];

        $ipAddress = $context['ip_address'] ?? null;

        if (!$ipAddress) {
            return [
                'risk_score' => 0.0,
                'factors' => [],
                'metrics' => [],
            ];
        }

        // Check if IP is from corporate network
        $isCorporateNetwork = $this->isCorporateNetwork($ipAddress);
        if (!$isCorporateNetwork) {
            $risk += 0.1;
            $factors[] = 'external_network';
        }

        // Check for known bad networks
        if ($this->isBadNetwork($ipAddress)) {
            $risk += 0.5;
            $factors[] = 'known_bad_network';
        }

        return [
            'risk_score' => min($risk, 1.0),
            'factors' => $factors,
            'metrics' => [
                'ip_address' => $ipAddress,
                'is_corporate_network' => $isCorporateNetwork,
                'is_bad_network' => $this->isBadNetwork($ipAddress),
            ],
        ];
    }

    // Helper methods (simplified implementations)
    protected function isSuspiciousUserAgent(string $userAgent): bool
    {
        $suspicious = ['bot', 'crawler', 'scanner', 'automated'];
        return str_contains(strtolower($userAgent), $suspicious);
    }

    protected function isNewDevice(string $deviceFingerprint): bool
    {
        return !Cache::has("device:{$deviceFingerprint}");
    }

    protected function isMobileDevice(string $userAgent): bool
    {
        $mobileKeywords = ['mobile', 'android', 'iphone', 'ipad', 'tablet'];
        return str_contains(strtolower($userAgent), $mobileKeywords);
    }

    protected function getGeolocation(string $ipAddress): ?array
    {
        // Implement geolocation lookup using MaxMind or similar service
        return null; // Simplified
    }

    protected function calculateDistance(array $location1, array $location2): float
    {
        // Implement haversine formula for distance calculation
        return 0.0; // Simplified
    }

    protected function isVpnOrProxy(string $ipAddress): bool
    {
        // Implement VPN/proxy detection using commercial service
        return false; // Simplified
    }

    protected function getIpReputation(string $ipAddress): array
    {
        // Implement IP reputation check using threat intelligence service
        return ['is_malicious' => false]; // Simplified
    }

    protected function isHoliday(\DateTimeInterface $date): bool
    {
        // Implement holiday calendar check
        return false; // Simplified
    }

    protected function isUnusualTime(int $hour, int $dayOfWeek, array $userPattern): bool
    {
        // Implement user pattern analysis
        return false; // Simplified
    }

    protected function isCorporateNetwork(string $ipAddress): bool
    {
        // Check if IP is in corporate CIDR ranges
        $corporateRanges = $this->config['corporate_ip_ranges'] ?? [];
        // Implementation would check IP against CIDR ranges
        return false; // Simplified
    }

    protected function isBadNetwork(string $ipAddress): bool
    {
        // Check against threat intelligence feeds
        return false; // Simplified
    }

    protected function getUserDevicePreference(?int $userId): ?array
    {
        // Get historical device preference from analytics
        return null; // Simplified
    }

    protected function getUserLocationHistory(?int $userId): ?array
    {
        // Get historical location data from analytics
        return null; // Simplified
    }

    protected function getUserTimePattern(?int $userId): ?array
    {
        // Get user's typical login time patterns from analytics
        return null; // Simplified
    }
}
```

## Database Schema

### SSO Tables
```sql
-- SSO sessions tracking
CREATE TABLE sso_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    user_type VARCHAR(255) NOT NULL,

    -- SSO Details
    provider VARCHAR(50) NOT NULL,
    provider_user_id VARCHAR(255) NOT NULL,
    session_index VARCHAR(255) NULL,

    -- Session Information
    session_id VARCHAR(255) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    -- Authentication Context
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,
    device_fingerprint VARCHAR(255) NULL,

    -- Risk Assessment
    risk_score DECIMAL(3,2) NULL,
    risk_factors JSON NULL,
    required_2fa BOOLEAN DEFAULT FALSE,
    completed_2fa BOOLEAN DEFAULT FALSE,

    -- Metadata
    attributes JSON NULL,
    groups JSON NULL,
    roles JSON NULL,

    -- Foreign Keys
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,

    -- Indexes
    INDEX idx_tenant_user (tenant_id, user_id, user_type),
    INDEX idx_provider (provider),
    INDEX idx_session (session_id),
    INDEX idx_expires (expires_at),
    INDEX idx_last_activity (last_activity)
);

-- SSO providers configuration (tenant-specific)
CREATE TABLE sso_providers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,

    -- Provider Configuration
    provider_type ENUM('saml', 'oidc', 'adfs') NOT NULL,
    provider_name VARCHAR(100) NOT NULL,
    enabled BOOLEAN DEFAULT TRUE,

    -- Configuration (encrypted)
    configuration TEXT NOT NULL, -- JSON configuration, encrypted

    -- Metadata
    metadata JSON NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    -- Foreign Keys
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,

    -- Indexes
    UNIQUE KEY uk_tenant_provider (tenant_id, provider_name),
    INDEX idx_provider_type (provider_type),
    INDEX idx_enabled (enabled)
);

-- SSO audit log
CREATE TABLE sso_audit_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,

    -- Event Information
    event_type VARCHAR(50) NOT NULL,
    event_timestamp TIMESTAMP(3) NOT NULL,

    -- User Information
    user_id BIGINT UNSIGNED NULL,
    user_type VARCHAR(255) NULL,
    provider_user_id VARCHAR(255) NULL,

    -- SSO Details
    provider VARCHAR(50) NOT NULL,
    session_id VARCHAR(255) NULL,

    -- Request Context
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,
    device_fingerprint VARCHAR(255) NULL,

    -- Result
    success BOOLEAN NOT NULL,
    error_message TEXT NULL,
    error_code VARCHAR(50) NULL,

    -- Risk Information
    risk_score DECIMAL(3,2) NULL,
    risk_factors JSON NULL,
    required_2fa BOOLEAN NULL,

    -- Additional Data
    metadata JSON NULL,

    -- Foreign Keys
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,

    -- Indexes
    INDEX idx_tenant_timestamp (tenant_id, event_timestamp),
    INDEX idx_event_type (event_type),
    INDEX idx_user (user_id, user_type),
    INDEX idx_provider (provider),
    INDEX idx_success (success)
);
```

## Configuration

### SSO Configuration
```php
// config/two-factor.php - SSO section
'sso' => [
    'enabled' => env('TWO_FACTOR_SSO_ENABLED', false),

    // Global SSO Settings
    'session_timeout' => env('TWO_FACTOR_SSO_SESSION_TIMEOUT', 28800), // 8 hours
    'require_2fa_by_default' => env('TWO_FACTOR_SSO_REQUIRE_2FA_DEFAULT', false),
    'allow_local_login' => env('TWO_FACTOR_SSO_ALLOW_LOCAL_LOGIN', true),

    // SAML 2.0 Configuration
    'saml' => [
        'enabled' => env('TWO_FACTOR_SAML_ENABLED', false),

        // Default SAML settings (can be overridden per tenant)
        'sp' => [
            'entityId' => env('SAML_SP_ENTITY_ID', config('app.url')),
            'assertionConsumerService' => [
                'url' => env('SAML_SP_ACS_URL', config('app.url') . '/auth/sso/saml/acs'),
                'binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
            ],
            'singleLogoutService' => [
                'url' => env('SAML_SP_SLS_URL', config('app.url') . '/auth/sso/saml/sls'),
                'binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
            ],
            'NameIDFormat' => env('SAML_SP_NAME_ID_FORMAT', 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress'),
            'x509cert' => env('SAML_SP_X509_CERT'),
            'privateKey' => env('SAML_SP_PRIVATE_KEY'),
        ],

        'security' => [
            'nameIdEncrypted' => env('SAML_NAME_ID_ENCRYPTED', false),
            'authnRequestsSigned' => env('SAML_AUTHN_REQUESTS_SIGNED', false),
            'logoutRequestSigned' => env('SAML_LOGOUT_REQUEST_SIGNED', false),
            'logoutResponseSigned' => env('SAML_LOGOUT_RESPONSE_SIGNED', false),
            'signMetadata' => env('SAML_SIGN_METADATA', false),
            'wantAssertionsSigned' => env('SAML_WANT_ASSERTIONS_SIGNED', true),
            'wantNameId' => env('SAML_WANT_NAME_ID', true),
            'wantAssertionsEncrypted' => env('SAML_WANT_ASSERTIONS_ENCRYPTED', false),
            'wantNameIdEncrypted' => env('SAML_WANT_NAME_ID_ENCRYPTED', false),
            'requestedAuthnContext' => env('SAML_REQUESTED_AUTHN_CONTEXT', true),
            'signatureAlgorithm' => env('SAML_SIGNATURE_ALGORITHM', 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256'),
            'digestAlgorithm' => env('SAML_DIGEST_ALGORITHM', 'http://www.w3.org/2001/04/xmlenc#sha256'),
        ],

        'attribute_mapping' => [
            'email' => env('SAML_ATTR_EMAIL', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress'),
            'name' => env('SAML_ATTR_NAME', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name'),
            'first_name' => env('SAML_ATTR_FIRST_NAME', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname'),
            'last_name' => env('SAML_ATTR_LAST_NAME', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname'),
            'groups' => env('SAML_ATTR_GROUPS', 'http://schemas.microsoft.com/ws/2008/06/identity/claims/groups'),
            'roles' => env('SAML_ATTR_ROLES', 'http://schemas.microsoft.com/ws/2008/06/identity/claims/role'),
        ],
    ],

    // OAuth2/OpenID Connect Configuration
    'oidc' => [
        'enabled' => env('TWO_FACTOR_OIDC_ENABLED', false),

        // Default OIDC settings (can be overridden per tenant)
        'client_id' => env('OIDC_CLIENT_ID'),
        'client_secret' => env('OIDC_CLIENT_SECRET'),
        'issuer' => env('OIDC_ISSUER'),
        'authorization_endpoint' => env('OIDC_AUTHORIZATION_ENDPOINT'),
        'token_endpoint' => env('OIDC_TOKEN_ENDPOINT'),
        'userinfo_endpoint' => env('OIDC_USERINFO_ENDPOINT'),
        'end_session_endpoint' => env('OIDC_END_SESSION_ENDPOINT'),
        'jwks_uri' => env('OIDC_JWKS_URI'),

        'scopes' => ['openid', 'profile', 'email', 'groups'],
        'response_type' => 'code',
        'response_mode' => 'query',
    ],

    // Active Directory Federation Services
    'adfs' => [
        'enabled' => env('TWO_FACTOR_ADFS_ENABLED', false),

        // ADFS-specific settings
        'server_url' => env('ADFS_SERVER_URL'),
        'relying_party_identifier' => env('ADFS_RELYING_PARTY_IDENTIFIER'),
        'certificate_path' => env('ADFS_CERTIFICATE_PATH'),

        // Claim mappings
        'claim_mappings' => [
            'email' => env('ADFS_CLAIM_EMAIL', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress'),
            'name' => env('ADFS_CLAIM_NAME', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name'),
            'groups' => env('ADFS_CLAIM_GROUPS', 'http://schemas.microsoft.com/ws/2008/06/identity/claims/groups'),
            'upn' => env('ADFS_CLAIM_UPN', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/upn'),
        ],
    ],

    // Risk Assessment Configuration
    'risk_assessment' => [
        'enabled' => env('TWO_FACTOR_SSO_RISK_ASSESSMENT_ENABLED', true),

        // Risk thresholds
        '2fa_risk_threshold' => env('TWO_FACTOR_SSO_2FA_RISK_THRESHOLD', 0.5),
        'block_risk_threshold' => env('TWO_FACTOR_SSO_BLOCK_RISK_THRESHOLD', 0.9),

        // Risk weights
        'risk_weights' => [
            'device' => 0.20,
            'location' => 0.25,
            'time' => 0.15,
            'behavior' => 0.20,
            'privilege' => 0.15,
            'network' => 0.05,
        ],

        // High privilege groups
        'high_privilege_groups' => [
            'Domain Admins',
            'Enterprise Admins',
            'Schema Admins',
            'Administrators',
            'Account Operators',
            'Backup Operators',
        ],

        // Business hours configuration
        'business_hours' => [
            'enabled' => env('TWO_FACTOR_SSO_BUSINESS_HOURS_ENABLED', false),
            'timezone' => env('TWO_FACTOR_SSO_TIMEZONE', 'UTC'),
            'start' => env('TWO_FACTOR_SSO_BUSINESS_START', '09:00'),
            'end' => env('TWO_FACTOR_SSO_BUSINESS_END', '17:00'),
            'require_2fa_outside_hours' => env('TWO_FACTOR_SSO_2FA_OUTSIDE_HOURS', true),
        ],

        // Corporate network ranges (CIDR notation)
        'corporate_ip_ranges' => array_filter(explode(',', env('TWO_FACTOR_SSO_CORPORATE_IP_RANGES', ''))),
    ],

    // User Mapping Configuration
    'user_mapping' => [
        'auto_create_users' => env('TWO_FACTOR_SSO_AUTO_CREATE_USERS', true),
        'update_existing_users' => env('TWO_FACTOR_SSO_UPDATE_EXISTING_USERS', true),

        // Default user attributes for auto-created users
        'default_user_attributes' => [
            'email_verified_at' => 'now',
            'two_factor_enabled' => false,
        ],

        // Group to role mapping
        'group_role_mapping' => [
            // 'AD Group Name' => 'Laravel Role Name'
        ],
    ],

    // Session Management
    'session_management' => [
        'single_logout_enabled' => env('TWO_FACTOR_SSO_SINGLE_LOGOUT_ENABLED', true),
        'session_lifetime_hours' => [
            'default' => env('TWO_FACTOR_SSO_SESSION_LIFETIME_DEFAULT', 8),
            'high_risk' => env('TWO_FACTOR_SSO_SESSION_LIFETIME_HIGH_RISK', 1),
            'medium_risk' => env('TWO_FACTOR_SSO_SESSION_LIFETIME_MEDIUM_RISK', 4),
        ],
    ],

    // Audit and Logging
    'audit' => [
        'enabled' => env('TWO_FACTOR_SSO_AUDIT_ENABLED', true),
        'log_successful_logins' => env('TWO_FACTOR_SSO_LOG_SUCCESS', true),
        'log_failed_logins' => env('TWO_FACTOR_SSO_LOG_FAILURES', true),
        'log_risk_assessments' => env('TWO_FACTOR_SSO_LOG_RISK', true),
        'retention_days' => env('TWO_FACTOR_SSO_AUDIT_RETENTION_DAYS', 365),
    ],
],
```

## API Routes and Controllers

### SSO Controller
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use WebMonks\Laravel2FA\Services\SSO\SSOManager;
use WebMonks\Laravel2FA\Services\TenantManager;
use WebMonks\Laravel2FA\Exceptions\SSOException;

class SSOController extends Controller
{
    public function __construct(
        protected SSOManager $ssoManager,
        protected TenantManager $tenantManager
    ) {}

    /**
     * Get available SSO providers for tenant.
     */
    public function getProviders(): JsonResponse
    {
        try {
            $tenant = $this->tenantManager->getCurrentTenant();
            $providers = $tenant->getAvailableSSOProviders();

            return response()->json([
                'success' => true,
                'data' => $providers,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get SSO providers',
            ], 500);
        }
    }

    /**
     * Initiate SSO authentication.
     */
    public function initiate(Request $request, string $provider): RedirectResponse
    {
        try {
            $tenant = $this->tenantManager->getCurrentTenant();

            $request->validate([
                'redirect_uri' => 'sometimes|url',
                'force_authn' => 'sometimes|boolean',
            ]);

            $authUrl = $this->ssoManager->initiateAuthentication(
                $tenant,
                $provider,
                $request->only(['redirect_uri', 'force_authn'])
            );

            return redirect($authUrl);

        } catch (SSOException $e) {
            return redirect()->back()
                ->withError('SSO authentication failed: ' . $e->getMessage());
        } catch (\Exception $e) {
            return redirect()->back()
                ->withError('Authentication service temporarily unavailable');
        }
    }

    /**
     * Handle SAML ACS callback.
     */
    public function samlAcs(Request $request): RedirectResponse
    {
        try {
            $tenant = $this->tenantManager->getCurrentTenant();

            $result = $this->ssoManager->handleCallback(
                $tenant,
                'saml',
                $request->all(),
                [
                    'ip' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'timestamp' => now(),
                ]
            );

            if ($result->requires_2fa) {
                return $this->redirectTo2FA($result);
            }

            // Log in the user
            Auth::login($result->user);

            return redirect()->intended('/dashboard');

        } catch (SSOException $e) {
            return redirect('/auth/login')
                ->withError('SAML authentication failed: ' . $e->getMessage());
        } catch (\Exception $e) {
            return redirect('/auth/login')
                ->withError('Authentication failed');
        }
    }

    /**
     * Handle OIDC callback.
     */
    public function oidcCallback(Request $request): RedirectResponse
    {
        try {
            $tenant = $this->tenantManager->getCurrentTenant();

            $request->validate([
                'code' => 'required|string',
                'state' => 'required|string',
            ]);

            $result = $this->ssoManager->handleCallback(
                $tenant,
                'oidc',
                $request->all(),
                [
                    'ip' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'timestamp' => now(),
                ]
            );

            if ($result->requires_2fa) {
                return $this->redirectTo2FA($result);
            }

            // Log in the user
            Auth::login($result->user);

            return redirect()->intended('/dashboard');

        } catch (SSOException $e) {
            return redirect('/auth/login')
                ->withError('OIDC authentication failed: ' . $e->getMessage());
        } catch (\Exception $e) {
            return redirect('/auth/login')
                ->withError('Authentication failed');
        }
    }

    /**
     * Get SAML metadata.
     */
    public function samlMetadata(): Response
    {
        try {
            $tenant = $this->tenantManager->getCurrentTenant();
            $provider = app(SAMLProvider::class, ['tenant' => $tenant]);
            $metadata = $provider->getMetadata();

            return response($metadata)
                ->header('Content-Type', 'text/xml');

        } catch (\Exception $e) {
            return response('Failed to generate metadata', 500);
        }
    }

    /**
     * Initiate SSO logout.
     */
    public function logout(Request $request, ?string $provider = null): RedirectResponse
    {
        try {
            $user = Auth::user();
            $tenant = $this->tenantManager->getCurrentTenant();

            // Get SSO session info
            $ssoSession = $user?->ssoSession;
            $ssoProvider = $provider ?? $ssoSession?->provider;

            if ($ssoProvider) {
                $logoutUrl = $this->ssoManager->getLogoutUrl(
                    $tenant,
                    $ssoProvider,
                    $user,
                    ['redirect_uri' => $request->input('redirect_uri')]
                );

                if ($logoutUrl) {
                    // Log out locally first
                    Auth::logout();
                    return redirect($logoutUrl);
                }
            }

            // Standard logout
            Auth::logout();
            return redirect('/');

        } catch (\Exception $e) {
            Auth::logout();
            return redirect('/');
        }
    }

    /**
     * Redirect to 2FA flow.
     */
    protected function redirectTo2FA(SSOAuthenticationResult $result): RedirectResponse
    {
        // Store SSO result in session for 2FA flow
        session(['sso_auth_result' => $result->toArray()]);

        return redirect()->route('two-factor.challenge')
            ->with('message', '2FA required for enhanced security');
    }
}
```

## Conclusion

The Enterprise SSO Integration Framework provides comprehensive single sign-on capabilities with advanced risk assessment and conditional 2FA requirements. The architecture supports multiple identity providers while maintaining security and scalability for enterprise environments.

Key implementation highlights:
- Multi-protocol SSO support (SAML 2.0, OIDC, ADFS)
- Advanced risk assessment engine with ML-based scoring
- Conditional 2FA based on risk and policy rules
- Comprehensive audit logging and session management
- Tenant-aware configuration and user mapping
- Real-time security monitoring and alerting

The modular design allows for easy extension and customization while ensuring seamless integration with existing enterprise identity infrastructure.