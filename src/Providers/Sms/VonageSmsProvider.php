<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers\Sms;

use Illuminate\Support\Facades\Http;
use WebMonks\Laravel2FA\Exceptions\SmsProviderException;

/**
 * Vonage (formerly Nexmo) SMS provider.
 */
class VonageSmsProvider extends AbstractSmsProvider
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

            $this->logInfo('Sending SMS via Vonage', [
                'to' => $this->maskPhoneNumber($formattedTo),
                'message_length' => strlen($preparedMessage),
            ]);

            if ($this->isVonageSDKAvailable()) {
                return $this->sendViaSDK($formattedTo, $preparedMessage, $options);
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
        return 'vonage';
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
        return ['api_key', 'api_secret', 'from'];
    }

    /**
     * Check if Vonage SDK is available.
     */
    protected function isVonageSDKAvailable(): bool
    {
        return class_exists(\Vonage\Client::class);
    }

    /**
     * Send SMS via Vonage SDK.
     */
    protected function sendViaSDK(string $to, string $message, array $options = []): bool
    {
        $basic = new \Vonage\Client\Credentials\Basic(
            $this->getConfig('api_key'),
            $this->getConfig('api_secret')
        );

        $client = new \Vonage\Client($basic);

        $messageData = [
            'to' => $to,
            'from' => $this->getConfig('from'),
            'text' => $message,
        ];

        // Add optional parameters
        if (isset($options['type'])) {
            $messageData['type'] = $options['type'];
        }

        if (isset($options['callback'])) {
            $messageData['callback'] = $options['callback'];
        }

        if (isset($options['client_ref'])) {
            $messageData['client-ref'] = $options['client_ref'];
        }

        $result = $client->sms()->send(new \Vonage\SMS\Message\SMS($to, $this->getConfig('from'), $message));

        $this->logInfo('SMS sent via Vonage SDK', [
            'to' => $this->maskPhoneNumber($to),
            'message_id' => $result->getMessageId(),
            'status' => $result->getStatus(),
        ]);

        return $result->getStatus() === 0; // 0 means success in Vonage
    }

    /**
     * Send SMS via HTTP API.
     */
    protected function sendViaHttpApi(string $to, string $message, array $options = []): bool
    {
        $url = 'https://rest.nexmo.com/sms/json';

        $data = [
            'api_key' => $this->getConfig('api_key'),
            'api_secret' => $this->getConfig('api_secret'),
            'to' => $to,
            'from' => $this->getConfig('from'),
            'text' => $message,
        ];

        // Add optional parameters
        if (isset($options['type'])) {
            $data['type'] = $options['type'];
        }

        if (isset($options['callback'])) {
            $data['callback'] = $options['callback'];
        }

        if (isset($options['client_ref'])) {
            $data['client-ref'] = $options['client_ref'];
        }

        $response = Http::asForm()->post($url, $data);

        if (!$response->successful()) {
            throw new \Exception("HTTP request failed: {$response->status()} - {$response->body()}");
        }

        $result = $response->json();

        // Check if there are any messages in the response
        if (empty($result['messages'])) {
            throw new \Exception('No messages in response');
        }

        $firstMessage = $result['messages'][0];
        $status = (int) ($firstMessage['status'] ?? -1);

        $this->logInfo('SMS sent via Vonage HTTP API', [
            'to' => $this->maskPhoneNumber($to),
            'message_id' => $firstMessage['message-id'] ?? null,
            'status' => $status,
            'error_text' => $firstMessage['error-text'] ?? null,
        ]);

        if ($status !== 0) {
            $errorText = $firstMessage['error-text'] ?? 'Unknown error';
            throw new \Exception("Vonage API error (status: {$status}): {$errorText}");
        }

        return true;
    }

    /**
     * Get account balance (if SDK is available).
     */
    public function getBalance(): ?array
    {
        if (!$this->isVonageSDKAvailable()) {
            return null;
        }

        try {
            $basic = new \Vonage\Client\Credentials\Basic(
                $this->getConfig('api_key'),
                $this->getConfig('api_secret')
            );

            $client = new \Vonage\Client($basic);
            $balance = $client->account()->getBalance();

            return [
                'balance' => $balance->getBalance(),
                'auto_reload' => $balance->getAutoReload(),
            ];

        } catch (\Throwable $e) {
            $this->logError('Failed to get Vonage balance', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Get pricing information for a country.
     */
    public function getPricing(string $countryCode): ?array
    {
        if (!$this->isVonageSDKAvailable()) {
            return null;
        }

        try {
            $basic = new \Vonage\Client\Credentials\Basic(
                $this->getConfig('api_key'),
                $this->getConfig('api_secret')
            );

            $client = new \Vonage\Client($basic);
            $pricing = $client->account()->getPricing('sms', $countryCode);

            return [
                'country_code' => $countryCode,
                'country_name' => $pricing->getCountryName(),
                'default_price' => $pricing->getDefaultPrice(),
                'currency' => $pricing->getCurrency(),
            ];

        } catch (\Throwable $e) {
            $this->logError('Failed to get Vonage pricing', [
                'country_code' => $countryCode,
                'error' => $e->getMessage(),
            ]);
            return null;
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