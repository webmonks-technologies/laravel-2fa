<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers\Push;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use WebMonks\Laravel2FA\Exceptions\PushProviderException;

class FCMPushProvider extends AbstractPushProvider
{
    protected string $serverKey;
    protected string $senderId;
    protected string $projectId;
    protected ?string $credentialsFile;
    protected Client $client;

    public function __construct(array $config)
    {
        parent::__construct($config);

        $this->serverKey = $config['server_key'] ?? '';
        $this->senderId = $config['sender_id'] ?? '';
        $this->projectId = $config['project_id'] ?? '';
        $this->credentialsFile = $config['credentials_file'] ?? null;

        $this->client = new Client([
            'timeout' => 30,
            'connect_timeout' => 10,
        ]);
    }

    public function send(string $deviceToken, string $title, string $body, array $data = [], array $options = []): bool
    {
        try {
            $this->validateDeviceToken($deviceToken);
            $payload = $this->preparePayload($title, $body, $data, $options);

            $fcmPayload = [
                'to' => $deviceToken,
                'notification' => [
                    'title' => $payload['title'],
                    'body' => $payload['body'],
                    'sound' => $payload['sound'] ?? 'default',
                    'badge' => $payload['badge'] ?? 1,
                ],
                'data' => array_merge([
                    'type' => '2fa_push',
                    'timestamp' => now()->toISOString(),
                ], $payload['data']),
                'priority' => 'high',
                'content_available' => true,
            ];

            // Add iOS specific settings
            if (isset($options['ios'])) {
                $fcmPayload['apns'] = $options['ios'];
            }

            // Add Android specific settings
            if (isset($options['android'])) {
                $fcmPayload['android'] = $options['android'];
            }

            $response = $this->client->post('https://fcm.googleapis.com/fcm/send', [
                'headers' => [
                    'Authorization' => 'key=' . $this->serverKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => $fcmPayload,
            ]);

            $result = json_decode($response->getBody()->getContents(), true);

            $this->logInfo('FCM push notification sent', [
                'device_token' => $this->maskDeviceToken($deviceToken),
                'success' => ($result['success'] ?? 0) > 0,
                'message_id' => $result['results'][0]['message_id'] ?? null,
            ]);

            return ($result['success'] ?? 0) > 0;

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

    public function sendToTopic(string $topic, string $title, string $body, array $data = [], array $options = []): bool
    {
        try {
            $payload = $this->preparePayload($title, $body, $data, $options);

            $fcmPayload = [
                'to' => '/topics/' . $topic,
                'notification' => [
                    'title' => $payload['title'],
                    'body' => $payload['body'],
                    'sound' => $payload['sound'] ?? 'default',
                ],
                'data' => array_merge([
                    'type' => '2fa_push',
                    'timestamp' => now()->toISOString(),
                ], $payload['data']),
                'priority' => 'high',
            ];

            $response = $this->client->post('https://fcm.googleapis.com/fcm/send', [
                'headers' => [
                    'Authorization' => 'key=' . $this->serverKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => $fcmPayload,
            ]);

            $result = json_decode($response->getBody()->getContents(), true);

            $this->logInfo('FCM topic notification sent', [
                'topic' => $topic,
                'success' => ($result['success'] ?? 0) > 0,
            ]);

            return ($result['success'] ?? 0) > 0;

        } catch (\Throwable $e) {
            $this->handleApiError($e, [
                'topic' => $topic,
                'title' => $title,
            ]);
            return false;
        }
    }

    public function subscribeToTopic(string $deviceToken, string $topic): bool
    {
        try {
            $this->validateDeviceToken($deviceToken);

            $response = $this->client->post("https://iid.googleapis.com/iid/v1/{$deviceToken}/rel/topics/{$topic}", [
                'headers' => [
                    'Authorization' => 'key=' . $this->serverKey,
                ],
            ]);

            $success = $response->getStatusCode() === 200;

            $this->logInfo('FCM topic subscription', [
                'device_token' => $this->maskDeviceToken($deviceToken),
                'topic' => $topic,
                'success' => $success,
            ]);

            return $success;

        } catch (\Throwable $e) {
            $this->handleApiError($e, [
                'device_token' => $this->maskDeviceToken($deviceToken),
                'topic' => $topic,
            ]);
            return false;
        }
    }

    public function unsubscribeFromTopic(string $deviceToken, string $topic): bool
    {
        try {
            $this->validateDeviceToken($deviceToken);

            $response = $this->client->delete("https://iid.googleapis.com/iid/v1/{$deviceToken}/rel/topics/{$topic}", [
                'headers' => [
                    'Authorization' => 'key=' . $this->serverKey,
                ],
            ]);

            $success = $response->getStatusCode() === 200;

            $this->logInfo('FCM topic unsubscription', [
                'device_token' => $this->maskDeviceToken($deviceToken),
                'topic' => $topic,
                'success' => $success,
            ]);

            return $success;

        } catch (\Throwable $e) {
            $this->handleApiError($e, [
                'device_token' => $this->maskDeviceToken($deviceToken),
                'topic' => $topic,
            ]);
            return false;
        }
    }

    public function verifyCredentials(): bool
    {
        if (!$this->isConfigured()) {
            return false;
        }

        try {
            // Try to send a test notification to a dummy token to verify credentials
            $response = $this->client->post('https://fcm.googleapis.com/fcm/send', [
                'headers' => [
                    'Authorization' => 'key' . $this->serverKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'to' => 'test_token_for_credential_verification',
                    'dry_run' => true,
                    'notification' => [
                        'title' => 'Test',
                        'body' => 'Test',
                    ],
                ],
            ]);

            return $response->getStatusCode() === 200;

        } catch (\Throwable $e) {
            $this->logError('FCM credential verification failed', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function getDeliveryStatus(string $notificationId): ?array
    {
        // FCM doesn't provide a simple API to check delivery status
        // This would require Firebase Admin SDK for more advanced features
        return null;
    }

    public function isValidDeviceToken(string $deviceToken): bool
    {
        // FCM registration tokens are typically 152-163 characters long and alphanumeric
        return strlen($deviceToken) >= 140
            && strlen($deviceToken) <= 200
            && preg_match('/^[A-Za-z0-9:_-]+$/', $deviceToken);
    }

    public function getName(): string
    {
        return 'fcm';
    }

    public function getMaxPayloadSize(): int
    {
        return 4096; // 4KB limit for FCM
    }

    public function getSupportedPlatforms(): array
    {
        return ['android', 'ios', 'web'];
    }

    public function getRequiredConfig(): array
    {
        return ['server_key'];
    }
}