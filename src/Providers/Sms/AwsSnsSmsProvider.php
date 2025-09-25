<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers\Sms;

use Illuminate\Support\Facades\Http;
use WebMonks\Laravel2FA\Exceptions\SmsProviderException;

/**
 * AWS SNS SMS provider.
 */
class AwsSnsSmsProvider extends AbstractSmsProvider
{
    /**
     * {@inheritdoc}
     */
    public function send(string $to, string $message, array $options = []): bool
    {
        $this->validateConfiguration();

        try {
            $formattedTo = $this->preparePhoneNumber($to);
            $preparedMessage = $this->prepareMessage($message);

            $this->logInfo('Sending SMS via AWS SNS', [
                'to' => $this->maskPhoneNumber($formattedTo),
                'message_length' => strlen($preparedMessage),
                'region' => $this->getConfig('region'),
            ]);

            if ($this->isAwsSdkAvailable()) {
                return $this->sendViaAwsSdk($formattedTo, $preparedMessage, $options);
            } else {
                return $this->sendViaHttpApi($formattedTo, $preparedMessage, $options);
            }

        } catch (\Throwable $e) {
            $this->handleApiError($e, ['to' => $to, 'message_length' => strlen($message)]);
            return false;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getName(): string
    {
        return 'aws_sns';
    }

    /**
     * {@inheritdoc}
     */
    public function getMaxMessageLength(): int
    {
        return $this->getConfig('max_message_length', 160);
    }

    /**
     * {@inheritdoc}
     */
    public function getRequiredConfig(): array
    {
        return ['access_key_id', 'secret_access_key', 'region'];
    }

    /**
     * Check if AWS SDK is available.
     */
    protected function isAwsSdkAvailable(): bool
    {
        return class_exists(\Aws\Sns\SnsClient::class);
    }

    /**
     * Send SMS via AWS SDK.
     */
    protected function sendViaAwsSdk(string $to, string $message, array $options = []): bool
    {
        $snsClient = new \Aws\Sns\SnsClient([
            'region' => $this->getConfig('region'),
            'version' => 'latest',
            'credentials' => [
                'key' => $this->getConfig('access_key_id'),
                'secret' => $this->getConfig('secret_access_key'),
            ],
        ]);

        $parameters = [
            'PhoneNumber' => $to,
            'Message' => $message,
        ];

        // Add message attributes
        $messageAttributes = [];

        // Set message type (Transactional for 2FA)
        $messageAttributes['AWS.SNS.SMS.SMSType'] = [
            'DataType' => 'String',
            'StringValue' => $options['sms_type'] ?? 'Transactional',
        ];

        // Set sender ID if available
        if ($senderId = $this->getConfig('sender_id')) {
            $messageAttributes['AWS.SNS.SMS.SenderID'] = [
                'DataType' => 'String',
                'StringValue' => $senderId,
            ];
        }

        // Set max price (optional)
        if (isset($options['max_price'])) {
            $messageAttributes['AWS.SNS.SMS.MaxPrice'] = [
                'DataType' => 'String',
                'StringValue' => (string) $options['max_price'],
            ];
        }

        if (!empty($messageAttributes)) {
            $parameters['MessageAttributes'] = $messageAttributes;
        }

        $result = $snsClient->publish($parameters);

        $messageId = $result->get('MessageId');

        $this->logInfo('SMS sent via AWS SNS SDK', [
            'to' => $this->maskPhoneNumber($to),
            'message_id' => $messageId,
            'request_id' => $result->get('@metadata')['requestId'] ?? null,
        ]);

        return !empty($messageId);
    }

    /**
     * Send SMS via HTTP API (using AWS Signature V4).
     */
    protected function sendViaHttpApi(string $to, string $message, array $options = []): bool
    {
        $region = $this->getConfig('region');
        $service = 'sns';
        $host = "{$service}.{$region}.amazonaws.com";
        $endpoint = "https://{$host}/";

        // Prepare request parameters
        $params = [
            'Action' => 'Publish',
            'Version' => '2010-03-31',
            'PhoneNumber' => $to,
            'Message' => $message,
            'MessageAttributes.entry.1.Name' => 'AWS.SNS.SMS.SMSType',
            'MessageAttributes.entry.1.Value.DataType' => 'String',
            'MessageAttributes.entry.1.Value.StringValue' => $options['sms_type'] ?? 'Transactional',
        ];

        // Add sender ID if available
        if ($senderId = $this->getConfig('sender_id')) {
            $params['MessageAttributes.entry.2.Name'] = 'AWS.SNS.SMS.SenderID';
            $params['MessageAttributes.entry.2.Value.DataType'] = 'String';
            $params['MessageAttributes.entry.2.Value.StringValue'] = $senderId;
        }

        // Sort parameters
        ksort($params);
        $queryString = http_build_query($params);

        // Create signature
        $timestamp = gmdate('Ymd\THis\Z');
        $date = gmdate('Ymd');

        $headers = [
            'Authorization' => $this->createAwsSignature('POST', '/', $queryString, $host, $timestamp, $date),
            'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
            'X-Amz-Date' => $timestamp,
        ];

        $response = Http::withHeaders($headers)->asForm()->post($endpoint, $params);

        if (!$response->successful()) {
            throw new \Exception("AWS SNS HTTP request failed: {$response->status()} - {$response->body()}");
        }

        // Parse XML response
        $xml = simplexml_load_string($response->body());

        if ($xml === false) {
            throw new \Exception('Failed to parse AWS SNS response XML');
        }

        $messageId = (string) ($xml->PublishResult->MessageId ?? '');

        $this->logInfo('SMS sent via AWS SNS HTTP API', [
            'to' => $this->maskPhoneNumber($to),
            'message_id' => $messageId,
        ]);

        return !empty($messageId);
    }

    /**
     * Create AWS Signature Version 4.
     */
    protected function createAwsSignature(string $method, string $path, string $query, string $host, string $timestamp, string $date): string
    {
        $accessKey = $this->getConfig('access_key_id');
        $secretKey = $this->getConfig('secret_access_key');
        $region = $this->getConfig('region');
        $service = 'sns';

        // Step 1: Create canonical request
        $canonicalHeaders = "host:{$host}\nx-amz-date:{$timestamp}\n";
        $signedHeaders = 'host;x-amz-date';
        $payloadHash = hash('sha256', $query);

        $canonicalRequest = "{$method}\n{$path}\n{$query}\n{$canonicalHeaders}\n{$signedHeaders}\n{$payloadHash}";

        // Step 2: Create string to sign
        $algorithm = 'AWS4-HMAC-SHA256';
        $credentialScope = "{$date}/{$region}/{$service}/aws4_request";
        $stringToSign = "{$algorithm}\n{$timestamp}\n{$credentialScope}\n" . hash('sha256', $canonicalRequest);

        // Step 3: Create signing key
        $dateKey = hash_hmac('sha256', $date, "AWS4{$secretKey}", true);
        $dateRegionKey = hash_hmac('sha256', $region, $dateKey, true);
        $dateRegionServiceKey = hash_hmac('sha256', $service, $dateRegionKey, true);
        $signingKey = hash_hmac('sha256', 'aws4_request', $dateRegionServiceKey, true);

        // Step 4: Create signature
        $signature = hash_hmac('sha256', $stringToSign, $signingKey);

        // Step 5: Create authorization header
        return "{$algorithm} Credential={$accessKey}/{$credentialScope}, SignedHeaders={$signedHeaders}, Signature={$signature}";
    }

    /**
     * Get SNS spending limit (if SDK is available).
     */
    public function getSpendingLimit(): ?array
    {
        if (!$this->isAwsSdkAvailable()) {
            return null;
        }

        try {
            $snsClient = new \Aws\Sns\SnsClient([
                'region' => $this->getConfig('region'),
                'version' => 'latest',
                'credentials' => [
                    'key' => $this->getConfig('access_key_id'),
                    'secret' => $this->getConfig('secret_access_key'),
                ],
            ]);

            $result = $snsClient->getSMSAttributes([
                'attributes' => ['MonthlySpendLimit', 'DeliveryStatusIAMRole'],
            ]);

            return $result->get('attributes', []);

        } catch (\Throwable $e) {
            $this->logError('Failed to get AWS SNS attributes', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Set SNS spending limit (if SDK is available).
     */
    public function setSpendingLimit(float $limit): bool
    {
        if (!$this->isAwsSdkAvailable()) {
            return false;
        }

        try {
            $snsClient = new \Aws\Sns\SnsClient([
                'region' => $this->getConfig('region'),
                'version' => 'latest',
                'credentials' => [
                    'key' => $this->getConfig('access_key_id'),
                    'secret' => $this->getConfig('secret_access_key'),
                ],
            ]);

            $snsClient->setSMSAttributes([
                'attributes' => [
                    'MonthlySpendLimit' => (string) $limit,
                ],
            ]);

            $this->logInfo('AWS SNS spending limit updated', [
                'limit' => $limit,
            ]);

            return true;

        } catch (\Throwable $e) {
            $this->logError('Failed to set AWS SNS spending limit', [
                'limit' => $limit,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Mask phone number for logging.
     */
    protected function maskPhoneNumber(string $phoneNumber): string
    {
        if (strlen($phoneNumber) <= 4) {
            return str_repeat('*', strlen($phoneNumber));
        }

        return substr($phoneNumber, 0, 3) . str_repeat('*', strlen($phoneNumber) - 6) . substr($phoneNumber, -3);
    }
}