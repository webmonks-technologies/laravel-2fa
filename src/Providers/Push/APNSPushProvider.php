<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers\Push;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use WebMonks\Laravel2FA\Exceptions\PushProviderException;

class APNSPushProvider extends AbstractPushProvider
{
    protected string $keyId;
    protected string $teamId;
    protected string $appBundleId;
    protected string $privateKeyPath;
    protected bool $production;
    protected Client $client;
    protected ?string $jwtToken = null;
    protected ?int $jwtTokenExpiry = null;

    public function __construct(array $config)
    {
        parent::__construct($config);

        $this->keyId = $config['key_id'] ?? '';
        $this->teamId = $config['team_id'] ?? '';
        $this->appBundleId = $config['app_bundle_id'] ?? '';
        $this->privateKeyPath = $config['private_key_path'] ?? '';
        $this->production = $config['production'] ?? false;

        $this->client = new Client([
            'timeout' => 30,
            'connect_timeout' => 10,
            'http_errors' => false,
        ]);
    }

    public function send(string $deviceToken, string $title, string $body, array $data = [], array $options = []): bool
    {
        try {
            $this->validateDeviceToken($deviceToken);
            $payload = $this->preparePayload($title, $body, $data, $options);

            $apnsPayload = [
                'aps' => [
                    'alert' => [
                        'title' => $payload['title'],
                        'body' => $payload['body'],
                    ],
                    'sound' => $payload['sound'] ?? 'default',
                    'badge' => $payload['badge'] ?? 1,
                    'category' => 'TWO_FACTOR_AUTH',
                    'content-available' => 1,
                ],
                'data' => array_merge([
                    'type' => '2fa_push',
                    'timestamp' => now()->toISOString(),
                ], $payload['data']),
            ];

            // Add custom data to root level
            foreach ($payload['data'] as $key => $value) {
                $apnsPayload[$key] = $value;
            }

            $url = $this->getAPNSUrl() . '/3/device/' . $deviceToken;
            $headers = $this->getHeaders();

            $response = $this->client->post($url, [
                'headers' => $headers,
                'json' => $apnsPayload,
            ]);

            $statusCode = $response->getStatusCode();
            $success = $statusCode === 200;

            if (!$success) {
                $responseBody = json_decode($response->getBody()->getContents(), true);
                $this->logError('APNS push notification failed', [
                    'device_token' => $this->maskDeviceToken($deviceToken),
                    'status_code' => $statusCode,
                    'response' => $responseBody,
                ]);
            } else {
                $this->logInfo('APNS push notification sent', [
                    'device_token' => $this->maskDeviceToken($deviceToken),
                    'apns_id' => $response->getHeaderLine('apns-id'),
                ]);
            }

            return $success;

        } catch (RequestException $e) {
            $this->handleApiError($e, [
                'device_token' => $this->maskDeviceToken($deviceToken),
                'title' => $title,
            ]);
            return false;
        } catch (\Throwable $e) {
            $this->handleApiError($e, [
                'device_token' => $this->maskDeviceToken($deviceToken),
                'title' => $title,
            ]);
            return false;
        }
    }

    public function verifyCredentials(): bool
    {
        if (!$this->isConfigured()) {
            return false;
        }

        if (!file_exists($this->privateKeyPath)) {
            $this->logError('APNS private key file not found', [
                'path' => $this->privateKeyPath,
            ]);
            return false;
        }

        try {
            // Try to generate a JWT token to verify credentials
            $this->generateJWT();
            return true;
        } catch (\Throwable $e) {
            $this->logError('APNS credential verification failed', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function getDeliveryStatus(string $notificationId): ?array
    {
        // APNS doesn't provide a simple API to check delivery status
        // Would need to implement feedback service or use provider receipts
        return null;
    }

    public function isValidDeviceToken(string $deviceToken): bool
    {
        // APNS device tokens are 64 hex characters
        return strlen($deviceToken) === 64 && ctype_xdigit($deviceToken);
    }

    public function getName(): string
    {
        return 'apns';
    }

    public function getMaxPayloadSize(): int
    {
        return 4096; // 4KB limit for APNS
    }

    public function getSupportedPlatforms(): array
    {
        return ['ios', 'macos'];
    }

    public function getRequiredConfig(): array
    {
        return [
            'key_id',
            'team_id',
            'app_bundle_id',
            'private_key_path',
        ];
    }

    protected function getAPNSUrl(): string
    {
        return $this->production
            ? 'https://api.push.apple.com'
            : 'https://api.development.push.apple.com';
    }

    protected function getHeaders(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->getJWT(),
            'Content-Type' => 'application/json',
            'apns-topic' => $this->appBundleId,
            'apns-priority' => '10', // High priority
            'apns-expiration' => (string) (time() + 3600), // 1 hour expiration
        ];
    }

    protected function getJWT(): string
    {
        // Check if we need to generate a new token (tokens expire after 1 hour)
        if ($this->jwtToken === null || $this->jwtTokenExpiry <= time()) {
            $this->generateJWT();
        }

        return $this->jwtToken;
    }

    protected function generateJWT(): void
    {
        if (!file_exists($this->privateKeyPath)) {
            throw new \RuntimeException("APNS private key file not found: {$this->privateKeyPath}");
        }

        $privateKey = file_get_contents($this->privateKeyPath);
        if ($privateKey === false) {
            throw new \RuntimeException("Unable to read APNS private key file: {$this->privateKeyPath}");
        }

        $header = [
            'alg' => 'ES256',
            'kid' => $this->keyId,
        ];

        $payload = [
            'iss' => $this->teamId,
            'iat' => time(),
        ];

        // Create JWT using ES256 algorithm
        $headerEncoded = $this->base64urlEncode(json_encode($header));
        $payloadEncoded = $this->base64urlEncode(json_encode($payload));

        $signature = '';
        $success = openssl_sign(
            $headerEncoded . '.' . $payloadEncoded,
            $signature,
            $privateKey,
            OPENSSL_ALGO_SHA256
        );

        if (!$success) {
            throw new \RuntimeException('Failed to sign JWT token for APNS');
        }

        $signatureEncoded = $this->base64urlEncode($signature);

        $this->jwtToken = $headerEncoded . '.' . $payloadEncoded . '.' . $signatureEncoded;
        $this->jwtTokenExpiry = time() + 3500; // Expire 100 seconds before actual expiry
    }

    protected function base64urlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}