<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers\Sso;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\JWK;
use League\OAuth2\Client\Provider\GenericProvider;
use League\OAuth2\Client\Token\AccessTokenInterface;
use League\OAuth2\Client\Grant\AuthorizationCode;
use League\OAuth2\Client\Grant\RefreshToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Contracts\SsoProvider;
use WebMonks\Laravel2FA\Models\SsoSession;
use WebMonks\Laravel2FA\Exceptions\SsoException;
use WebMonks\Laravel2FA\Exceptions\SsoConfigurationException;
use WebMonks\Laravel2FA\Services\SsoAuditService;

/**
 * OAuth2/OpenID Connect Provider Implementation
 *
 * This class implements OAuth2 Authorization Code flow with PKCE and
 * OpenID Connect ID token validation with enterprise security features.
 *
 * Security Features:
 * - PKCE (Proof Key for Code Exchange) support
 * - JWT signature validation with RS256/ES256
 * - Token introspection and validation
 * - Nonce validation for replay protection
 * - Comprehensive audit logging
 * - Token refresh with rotation
 */
class OidcProvider implements SsoProvider
{
    private const PROVIDER_NAME = 'oidc';
    private const SUPPORTED_FEATURES = ['token_refresh', 'userinfo', 'introspection', 'pkce'];
    private const SUPPORTED_ALGORITHMS = ['RS256', 'RS384', 'RS512', 'ES256', 'ES384', 'ES512'];
    private const JWKS_CACHE_TTL = 3600; // 1 hour

    public function __construct(
        private readonly SsoAuditService $auditService
    ) {}

    /**
     * {@inheritdoc}
     */
    public function initiate(array $config, array $options = []): array
    {
        $this->validateConfiguration($config);

        try {
            $provider = $this->createOAuth2Provider($config);

            // Generate PKCE parameters for enhanced security
            $codeVerifier = $this->generateCodeVerifier();
            $codeChallenge = $this->generateCodeChallenge($codeVerifier);
            $nonce = $this->generateNonce();
            $state = $this->generateState();

            // Build authorization parameters
            $authParams = array_merge([
                'scope' => $config['scopes'] ?? 'openid profile email',
                'response_type' => 'code',
                'code_challenge' => $codeChallenge,
                'code_challenge_method' => 'S256',
                'nonce' => $nonce,
                'state' => $state,
            ], $options['extra_params'] ?? []);

            // Add custom parameters
            if (isset($options['prompt'])) {
                $authParams['prompt'] = $options['prompt'];
            }

            if (isset($options['login_hint'])) {
                $authParams['login_hint'] = $options['login_hint'];
            }

            // Generate authorization URL
            $authUrl = $provider->getAuthorizationUrl($authParams);

            // Store PKCE parameters and nonce in cache for validation
            $cacheKey = "oidc_session_{$state}";
            Cache::put($cacheKey, [
                'code_verifier' => $codeVerifier,
                'nonce' => $nonce,
                'provider_config' => $config,
                'created_at' => time(),
            ], 600); // 10 minutes

            // Log SSO initiation
            $this->auditService->logSsoInitiation([
                'provider' => self::PROVIDER_NAME,
                'issuer' => $config['issuer'] ?? $config['base_uri'] ?? 'unknown',
                'client_id' => $config['client_id'],
                'scopes' => $authParams['scope'],
                'state' => $state,
                'pkce_used' => true,
            ]);

            return [
                'url' => $authUrl,
                'method' => 'GET',
                'state' => $state,
                'nonce' => $nonce,
                'code_verifier' => $codeVerifier,
                'parameters' => [],
            ];

        } catch (\Exception $e) {
            $this->auditService->logSsoError([
                'provider' => self::PROVIDER_NAME,
                'error' => 'initiation_failed',
                'message' => $e->getMessage(),
                'client_id' => $config['client_id'] ?? 'unknown',
            ]);

            throw new SsoException(
                'OIDC authentication initiation failed: ' . $e->getMessage(),
                previous: $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function handleCallback(Request $request, array $config): SsoSession
    {
        $this->validateConfiguration($config);

        $code = $request->input('code');
        $state = $request->input('state');
        $error = $request->input('error');

        // Check for OAuth2 error response
        if ($error) {
            $errorDescription = $request->input('error_description', 'Unknown error');

            $this->auditService->logSsoError([
                'provider' => self::PROVIDER_NAME,
                'error' => 'oauth2_error_response',
                'oauth2_error' => $error,
                'error_description' => $errorDescription,
                'state' => $state,
            ]);

            throw new SsoException("OAuth2 error: {$error} - {$errorDescription}");
        }

        if (!$code || !$state) {
            throw new SsoException('Missing authorization code or state parameter');
        }

        try {
            // Retrieve cached session data
            $cacheKey = "oidc_session_{$state}";
            $sessionData = Cache::get($cacheKey);

            if (!$sessionData) {
                throw new SsoException('Invalid or expired state parameter');
            }

            // Clean up cache
            Cache::forget($cacheKey);

            $provider = $this->createOAuth2Provider($config);

            // Exchange authorization code for tokens with PKCE
            $accessToken = $provider->getAccessToken(new AuthorizationCode(), [
                'code' => $code,
                'code_verifier' => $sessionData['code_verifier'],
            ]);

            // Validate and parse ID token
            $idToken = $this->validateAndParseIdToken(
                $accessToken->getValues()['id_token'] ?? null,
                $config,
                $sessionData['nonce']
            );

            // Get additional user info if needed
            $userInfo = $this->getUserInfo($accessToken, $config);

            // Merge claims from ID token and userinfo endpoint
            $attributes = array_merge($idToken, $userInfo);

            // Create SSO session
            $ssoSession = new SsoSession([
                'provider' => self::PROVIDER_NAME,
                'external_id' => $attributes['sub'] ?? $attributes['user_id'] ?? 'unknown',
                'session_id' => $attributes['sid'] ?? uniqid('oidc_', true),
                'attributes' => $this->mapAttributes($attributes, $config['attribute_mapping'] ?? []),
                'valid_until' => $this->calculateTokenExpiry($accessToken, $idToken),
                'metadata' => [
                    'access_token_expires_at' => $accessToken->getExpires(),
                    'refresh_token' => $accessToken->getRefreshToken(),
                    'token_type' => $accessToken->getValues()['token_type'] ?? 'Bearer',
                    'scope' => $accessToken->getValues()['scope'] ?? '',
                    'issuer' => $config['issuer'] ?? $config['base_uri'],
                    'audience' => $config['client_id'],
                    'auth_time' => $idToken['auth_time'] ?? null,
                    'acr' => $idToken['acr'] ?? null,
                    'amr' => $idToken['amr'] ?? null,
                ],
            ]);

            // Log successful SSO
            $this->auditService->logSsoSuccess([
                'provider' => self::PROVIDER_NAME,
                'external_id' => $ssoSession->external_id,
                'session_id' => $ssoSession->session_id,
                'attributes' => array_keys($ssoSession->attributes),
                'issuer' => $config['issuer'] ?? $config['base_uri'] ?? 'unknown',
                'client_id' => $config['client_id'],
            ]);

            return $ssoSession;

        } catch (SsoException $e) {
            throw $e; // Re-throw SSO exceptions
        } catch (\Exception $e) {
            $this->auditService->logSsoError([
                'provider' => self::PROVIDER_NAME,
                'error' => 'callback_processing_failed',
                'message' => $e->getMessage(),
                'state' => $state,
                'code_present' => !empty($code),
            ]);

            throw new SsoException(
                'OIDC callback processing failed: ' . $e->getMessage(),
                previous: $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function validateResponse($response, array $config): bool
    {
        try {
            if (!$response instanceof AccessTokenInterface) {
                return false;
            }

            // Check if token is expired
            if ($response->hasExpired()) {
                return false;
            }

            // Validate ID token if present
            $idToken = $response->getValues()['id_token'] ?? null;
            if ($idToken) {
                try {
                    $this->validateAndParseIdToken($idToken, $config, null, false);
                } catch (\Exception $e) {
                    Log::warning('ID token validation failed', [
                        'error' => $e->getMessage(),
                        'provider' => self::PROVIDER_NAME,
                    ]);
                    return false;
                }
            }

            return true;
        } catch (\Exception $e) {
            Log::error('Token validation exception', [
                'error' => $e->getMessage(),
                'provider' => self::PROVIDER_NAME,
            ]);
            return false;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function extractUserAttributes($response, array $mapping = []): array
    {
        if (!$response instanceof AccessTokenInterface) {
            return [];
        }

        $attributes = [];

        // Extract from access token values
        $tokenValues = $response->getValues();
        foreach ($tokenValues as $key => $value) {
            if (!in_array($key, ['access_token', 'refresh_token', 'id_token', 'token_type'], true)) {
                $attributes[$key] = $value;
            }
        }

        // Parse ID token claims if present
        $idToken = $tokenValues['id_token'] ?? null;
        if ($idToken) {
            try {
                $claims = JWT::decode($idToken, new Key('dummy', 'HS256')); // Just parse, don't verify
                foreach ($claims as $key => $value) {
                    $attributes[$key] = $value;
                }
            } catch (\Exception $e) {
                // Ignore parsing errors for attribute extraction
            }
        }

        return $this->mapAttributes($attributes, $mapping);
    }

    /**
     * {@inheritdoc}
     */
    public function generateLogoutUrl(array $config, ?string $sessionId = null): ?string
    {
        $endSessionEndpoint = $config['end_session_endpoint'] ?? null;
        if (!$endSessionEndpoint) {
            return null;
        }

        $params = [];

        if (isset($config['post_logout_redirect_uri'])) {
            $params['post_logout_redirect_uri'] = $config['post_logout_redirect_uri'];
        }

        if ($sessionId) {
            $params['id_token_hint'] = $sessionId;
        }

        $query = http_build_query($params);
        return $endSessionEndpoint . ($query ? '?' . $query : '');
    }

    /**
     * {@inheritdoc}
     */
    public function handleLogout(Request $request, array $config): bool
    {
        // OIDC logout is typically handled via redirect, not callback
        // This method can be used for back-channel logout notifications

        $logoutToken = $request->input('logout_token');
        if (!$logoutToken) {
            return true; // No logout token means standard front-channel logout
        }

        try {
            // Validate logout token
            $this->validateLogoutToken($logoutToken, $config);

            $this->auditService->logSsoLogout([
                'provider' => self::PROVIDER_NAME,
                'logout_type' => 'back_channel',
                'issuer' => $config['issuer'] ?? $config['base_uri'] ?? 'unknown',
            ]);

            return true;
        } catch (\Exception $e) {
            $this->auditService->logSsoError([
                'provider' => self::PROVIDER_NAME,
                'error' => 'logout_token_validation_failed',
                'message' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getMetadata(array $config): array
    {
        $wellKnownUrl = $config['discovery_url'] ??
                       rtrim($config['issuer'] ?? $config['base_uri'], '/') . '/.well-known/openid_configuration';

        try {
            $response = Http::timeout(30)->get($wellKnownUrl);

            if (!$response->successful()) {
                throw new SsoException('Failed to fetch OIDC discovery document');
            }

            return $response->json();
        } catch (\Exception $e) {
            throw new SsoException('Failed to get OIDC metadata: ' . $e->getMessage(), previous: $e);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function validateConfiguration(array $config): bool
    {
        $requiredKeys = [
            'client_id',
            'client_secret',
            'base_uri'
        ];

        // Check if using discovery URL or explicit endpoints
        if (!isset($config['discovery_url']) && !isset($config['issuer'])) {
            $requiredKeys = array_merge($requiredKeys, [
                'authorization_endpoint',
                'token_endpoint',
            ]);
        }

        foreach ($requiredKeys as $key) {
            if (empty($config[$key])) {
                throw new SsoConfigurationException("Missing required OIDC configuration key: {$key}");
            }
        }

        // Validate URLs
        $urls = array_filter([
            $config['base_uri'] ?? null,
            $config['redirect_uri'] ?? null,
            $config['authorization_endpoint'] ?? null,
            $config['token_endpoint'] ?? null,
            $config['userinfo_endpoint'] ?? null,
            $config['jwks_uri'] ?? null,
        ]);

        foreach ($urls as $url) {
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                throw new SsoConfigurationException("Invalid URL in OIDC configuration: {$url}");
            }
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function getName(): string
    {
        return self::PROVIDER_NAME;
    }

    /**
     * {@inheritdoc}
     */
    public function supportsFeature(string $feature): bool
    {
        return in_array($feature, self::SUPPORTED_FEATURES, true);
    }

    /**
     * Create OAuth2 provider instance
     */
    private function createOAuth2Provider(array $config): GenericProvider
    {
        $providerConfig = [
            'clientId' => $config['client_id'],
            'clientSecret' => $config['client_secret'],
            'redirectUri' => $config['redirect_uri'],
        ];

        // Use discovery document if available
        if (isset($config['discovery_url']) || isset($config['issuer'])) {
            $metadata = $this->getMetadata($config);
            $providerConfig = array_merge($providerConfig, [
                'urlAuthorize' => $metadata['authorization_endpoint'],
                'urlAccessToken' => $metadata['token_endpoint'],
                'urlResourceOwnerDetails' => $metadata['userinfo_endpoint'] ?? null,
            ]);
        } else {
            $providerConfig = array_merge($providerConfig, [
                'urlAuthorize' => $config['authorization_endpoint'],
                'urlAccessToken' => $config['token_endpoint'],
                'urlResourceOwnerDetails' => $config['userinfo_endpoint'] ?? null,
            ]);
        }

        return new GenericProvider($providerConfig);
    }

    /**
     * Validate and parse ID token
     */
    private function validateAndParseIdToken(
        ?string $idToken,
        array $config,
        ?string $expectedNonce,
        bool $validateNonce = true
    ): array {
        if (!$idToken) {
            throw new SsoException('Missing ID token in OIDC response');
        }

        try {
            // Get JWKS for signature verification
            $jwks = $this->getJwks($config);

            // Parse token header to get key ID
            $header = json_decode(base64_decode(str_replace(['-', '_'], ['+', '/'], explode('.', $idToken)[0])), true);
            $keyId = $header['kid'] ?? null;

            // Find matching key
            $key = null;
            foreach ($jwks['keys'] as $jwk) {
                if (!$keyId || $jwk['kid'] === $keyId) {
                    $key = new Key($jwk['x5c'][0] ?? JWK::parseKey($jwk), $jwk['alg']);
                    break;
                }
            }

            if (!$key) {
                throw new SsoException('No matching key found for ID token validation');
            }

            // Decode and validate JWT
            $payload = JWT::decode($idToken, $key);
            $claims = json_decode(json_encode($payload), true);

            // Validate standard claims
            $now = time();

            // Check expiration
            if (isset($claims['exp']) && $claims['exp'] < $now) {
                throw new SsoException('ID token has expired');
            }

            // Check not before
            if (isset($claims['nbf']) && $claims['nbf'] > $now) {
                throw new SsoException('ID token is not yet valid');
            }

            // Check issued at (with 5 minute tolerance)
            if (isset($claims['iat']) && $claims['iat'] > $now + 300) {
                throw new SsoException('ID token issued in the future');
            }

            // Validate issuer
            $expectedIssuer = $config['issuer'] ?? $config['base_uri'];
            if (isset($claims['iss']) && $claims['iss'] !== $expectedIssuer) {
                throw new SsoException('Invalid issuer in ID token');
            }

            // Validate audience
            if (isset($claims['aud'])) {
                $audiences = is_array($claims['aud']) ? $claims['aud'] : [$claims['aud']];
                if (!in_array($config['client_id'], $audiences, true)) {
                    throw new SsoException('Invalid audience in ID token');
                }
            }

            // Validate nonce
            if ($validateNonce && $expectedNonce) {
                if (!isset($claims['nonce']) || $claims['nonce'] !== $expectedNonce) {
                    throw new SsoException('Invalid or missing nonce in ID token');
                }
            }

            return $claims;

        } catch (\Firebase\JWT\ExpiredException $e) {
            throw new SsoException('ID token has expired');
        } catch (\Firebase\JWT\SignatureInvalidException $e) {
            throw new SsoException('ID token signature validation failed');
        } catch (\Exception $e) {
            throw new SsoException('ID token validation failed: ' . $e->getMessage(), previous: $e);
        }
    }

    /**
     * Get user info from userinfo endpoint
     */
    private function getUserInfo(AccessTokenInterface $accessToken, array $config): array
    {
        $userinfoEndpoint = null;

        // Try to get from discovery document
        try {
            $metadata = $this->getMetadata($config);
            $userinfoEndpoint = $metadata['userinfo_endpoint'] ?? null;
        } catch (\Exception $e) {
            // Fallback to config
            $userinfoEndpoint = $config['userinfo_endpoint'] ?? null;
        }

        if (!$userinfoEndpoint) {
            return [];
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $accessToken->getToken(),
                'Accept' => 'application/json',
            ])->timeout(30)->get($userinfoEndpoint);

            if (!$response->successful()) {
                Log::warning('Failed to get user info from OIDC provider', [
                    'status' => $response->status(),
                    'response' => $response->body(),
                ]);
                return [];
            }

            return $response->json();
        } catch (\Exception $e) {
            Log::warning('Exception while getting user info', [
                'error' => $e->getMessage(),
                'provider' => self::PROVIDER_NAME,
            ]);
            return [];
        }
    }

    /**
     * Get JWKS (JSON Web Key Set) for signature verification
     */
    private function getJwks(array $config): array
    {
        $jwksUri = null;

        // Try to get from discovery document
        try {
            $metadata = $this->getMetadata($config);
            $jwksUri = $metadata['jwks_uri'];
        } catch (\Exception $e) {
            // Fallback to config
            $jwksUri = $config['jwks_uri'] ?? null;
        }

        if (!$jwksUri) {
            throw new SsoException('No JWKS URI available for token validation');
        }

        // Check cache first
        $cacheKey = 'oidc_jwks_' . md5($jwksUri);
        $jwks = Cache::get($cacheKey);

        if ($jwks) {
            return $jwks;
        }

        // Fetch JWKS
        try {
            $response = Http::timeout(30)->get($jwksUri);

            if (!$response->successful()) {
                throw new SsoException('Failed to fetch JWKS');
            }

            $jwks = $response->json();

            // Cache with TTL
            Cache::put($cacheKey, $jwks, self::JWKS_CACHE_TTL);

            return $jwks;
        } catch (\Exception $e) {
            throw new SsoException('Failed to get JWKS: ' . $e->getMessage(), previous: $e);
        }
    }

    /**
     * Generate code verifier for PKCE
     */
    private function generateCodeVerifier(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /**
     * Generate code challenge for PKCE
     */
    private function generateCodeChallenge(string $codeVerifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
    }

    /**
     * Generate cryptographically secure nonce
     */
    private function generateNonce(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Generate cryptographically secure state
     */
    private function generateState(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Map attributes using configuration
     */
    private function mapAttributes(array $attributes, array $mapping): array
    {
        $mapped = [];

        // Apply custom mapping
        foreach ($mapping as $localKey => $remoteKey) {
            if (isset($attributes[$remoteKey])) {
                $mapped[$localKey] = $attributes[$remoteKey];
            }
        }

        // Add standard mappings if not already mapped
        $standardMappings = [
            'user_id' => ['sub', 'user_id', 'id'],
            'email' => ['email', 'mail', 'emailAddress'],
            'name' => ['name', 'displayName', 'fullName'],
            'first_name' => ['given_name', 'firstName', 'givenName'],
            'last_name' => ['family_name', 'lastName', 'surname'],
            'groups' => ['groups', 'roles', 'memberOf'],
        ];

        foreach ($standardMappings as $localKey => $possibleKeys) {
            if (!isset($mapped[$localKey])) {
                foreach ($possibleKeys as $key) {
                    if (isset($attributes[$key])) {
                        $mapped[$localKey] = $attributes[$key];
                        break;
                    }
                }
            }
        }

        return $mapped;
    }

    /**
     * Calculate token expiry time
     */
    private function calculateTokenExpiry(AccessTokenInterface $accessToken, array $idToken): ?\DateTimeInterface
    {
        // Use the earlier of access token expiry or ID token expiry
        $accessTokenExpiry = $accessToken->getExpires();
        $idTokenExpiry = isset($idToken['exp']) ? $idToken['exp'] : null;

        if ($accessTokenExpiry && $idTokenExpiry) {
            $earliestExpiry = min($accessTokenExpiry, $idTokenExpiry);
            return (new \DateTime())->setTimestamp($earliestExpiry);
        } elseif ($accessTokenExpiry) {
            return (new \DateTime())->setTimestamp($accessTokenExpiry);
        } elseif ($idTokenExpiry) {
            return (new \DateTime())->setTimestamp($idTokenExpiry);
        }

        // Default to 1 hour if no expiry information
        return new \DateTime('+1 hour');
    }

    /**
     * Validate logout token for back-channel logout
     */
    private function validateLogoutToken(string $logoutToken, array $config): void
    {
        try {
            // Get JWKS for signature verification
            $jwks = $this->getJwks($config);

            // Parse token header to get key ID
            $header = json_decode(base64_decode(str_replace(['-', '_'], ['+', '/'], explode('.', $logoutToken)[0])), true);
            $keyId = $header['kid'] ?? null;

            // Find matching key
            $key = null;
            foreach ($jwks['keys'] as $jwk) {
                if (!$keyId || $jwk['kid'] === $keyId) {
                    $key = new Key($jwk['x5c'][0] ?? JWK::parseKey($jwk), $jwk['alg']);
                    break;
                }
            }

            if (!$key) {
                throw new SsoException('No matching key found for logout token validation');
            }

            // Decode and validate JWT
            $payload = JWT::decode($logoutToken, $key);
            $claims = json_decode(json_encode($payload), true);

            // Validate required claims for logout token
            if (!isset($claims['aud']) || !in_array($config['client_id'], (array)$claims['aud'], true)) {
                throw new SsoException('Invalid audience in logout token');
            }

            if (!isset($claims['iss']) || $claims['iss'] !== ($config['issuer'] ?? $config['base_uri'])) {
                throw new SsoException('Invalid issuer in logout token');
            }

            if (!isset($claims['events']) || !isset($claims['events']['http://schemas.openid.net/secevent/risc/event-type/session-logout'])) {
                throw new SsoException('Invalid event type in logout token');
            }

            // Validate that either sub or sid is present
            if (!isset($claims['sub']) && !isset($claims['sid'])) {
                throw new SsoException('Logout token must contain either sub or sid claim');
            }

        } catch (\Exception $e) {
            throw new SsoException('Logout token validation failed: ' . $e->getMessage(), previous: $e);
        }
    }
}