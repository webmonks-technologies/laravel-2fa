<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers\WhatsApp;

use Illuminate\Support\Facades\Http;
use WebMonks\Laravel2FA\Exceptions\WhatsAppProviderException;

/**
 * Twilio WhatsApp provider for sending WhatsApp messages.
 */
class TwilioWhatsAppProvider extends AbstractWhatsAppProvider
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

            // Convert to WhatsApp format
            $whatsappTo = 'whatsapp:' . $formattedTo;
            $whatsappFrom = $this->getConfig('from', 'whatsapp:+14155238886');

            $this->logInfo('Sending WhatsApp message', [
                'to' => $whatsappTo,
                'from' => $whatsappFrom,
                'message_length' => strlen($preparedMessage),
            ]);

            if ($this->isTwilioAvailable()) {
                return $this->sendViaTwilioSDK($whatsappTo, $whatsappFrom, $preparedMessage, $options);
            } else {
                return $this->sendViaHttpApi($whatsappTo, $whatsappFrom, $preparedMessage, $options);
            }

        } catch (\Throwable $e) {
            $this->handleApiError($e, ['to' => $to, 'message_length' => strlen($message)]);
            return false;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function sendRichMessage(string $to, string $message, array $media = [], array $options = []): bool
    {
        if (empty($media)) {
            return $this->send($to, $message, $options);
        }

        $this->validateConfiguration();

        try {
            $formattedTo = 'whatsapp:' . $this->preparePhoneNumber($to);
            $whatsappFrom = $this->getConfig('from', 'whatsapp:+14155238886');
            $preparedMessage = $this->prepareMessage($message);

            $this->logInfo('Sending WhatsApp rich media message', [
                'to' => $formattedTo,
                'from' => $whatsappFrom,
                'message_length' => strlen($preparedMessage),
                'media_count' => count($media),
            ]);

            if ($this->isTwilioAvailable()) {
                return $this->sendRichMessageViaTwilioSDK($formattedTo, $whatsappFrom, $preparedMessage, $media, $options);
            } else {
                return $this->sendRichMessageViaHttpApi($formattedTo, $whatsappFrom, $preparedMessage, $media, $options);
            }

        } catch (\Throwable $e) {
            $this->handleApiError($e, [
                'to' => $to,
                'message_length' => strlen($message),
                'media_count' => count($media),
            ]);
            return false;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getName(): string
    {
        return 'twilio_whatsapp';
    }

    /**
     * {@inheritdoc}
     */
    public function getMaxMessageLength(): int
    {
        return $this->getConfig('max_message_length', 1600);
    }

    /**
     * {@inheritdoc}
     */
    public function getRequiredConfig(): array
    {
        return ['sid', 'token', 'from'];
    }

    /**
     * Check if Twilio SDK is available.
     */
    protected function isTwilioAvailable(): bool
    {
        return class_exists(\Twilio\Rest\Client::class);
    }

    /**
     * Send message using Twilio SDK.
     */
    protected function sendViaTwilioSDK(string $to, string $from, string $message, array $options = []): bool
    {
        $client = new \Twilio\Rest\Client($this->getConfig('sid'), $this->getConfig('token'));

        $messageOptions = [
            'from' => $from,
            'body' => $message,
        ];

        // Add additional options
        if (isset($options['status_callback'])) {
            $messageOptions['statusCallback'] = $options['status_callback'];
        }

        if (isset($options['status_callback_method'])) {
            $messageOptions['statusCallbackMethod'] = $options['status_callback_method'];
        }

        $result = $client->messages->create($to, $messageOptions);

        $this->logInfo('WhatsApp message sent via Twilio SDK', [
            'message_sid' => $result->sid,
            'status' => $result->status,
            'to' => $to,
        ]);

        return in_array($result->status, ['accepted', 'queued', 'sending', 'sent']);
    }

    /**
     * Send rich media message using Twilio SDK.
     */
    protected function sendRichMessageViaTwilioSDK(string $to, string $from, string $message, array $media, array $options = []): bool
    {
        $client = new \Twilio\Rest\Client($this->getConfig('sid'), $this->getConfig('token'));

        $messageOptions = [
            'from' => $from,
            'body' => $message,
            'mediaUrl' => $media,
        ];

        // Add additional options
        if (isset($options['status_callback'])) {
            $messageOptions['statusCallback'] = $options['status_callback'];
        }

        $result = $client->messages->create($to, $messageOptions);

        $this->logInfo('WhatsApp rich media message sent via Twilio SDK', [
            'message_sid' => $result->sid,
            'status' => $result->status,
            'to' => $to,
            'media_count' => count($media),
        ]);

        return in_array($result->status, ['accepted', 'queued', 'sending', 'sent']);
    }

    /**
     * Send message using HTTP API.
     */
    protected function sendViaHttpApi(string $to, string $from, string $message, array $options = []): bool
    {
        $url = sprintf(
            'https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json',
            $this->getConfig('sid')
        );

        $data = [
            'To' => $to,
            'From' => $from,
            'Body' => $message,
        ];

        // Add additional options
        if (isset($options['status_callback'])) {
            $data['StatusCallback'] = $options['status_callback'];
        }

        $response = Http::withBasicAuth($this->getConfig('sid'), $this->getConfig('token'))
            ->asForm()
            ->post($url, $data);

        if (!$response->successful()) {
            throw new \Exception("HTTP request failed: {$response->status()} - {$response->body()}");
        }

        $result = $response->json();

        $this->logInfo('WhatsApp message sent via HTTP API', [
            'message_sid' => $result['sid'] ?? null,
            'status' => $result['status'] ?? null,
            'to' => $to,
        ]);

        return in_array($result['status'] ?? '', ['accepted', 'queued', 'sending', 'sent']);
    }

    /**
     * Send rich media message using HTTP API.
     */
    protected function sendRichMessageViaHttpApi(string $to, string $from, string $message, array $media, array $options = []): bool
    {
        $url = sprintf(
            'https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json',
            $this->getConfig('sid')
        );

        $data = [
            'To' => $to,
            'From' => $from,
            'Body' => $message,
        ];

        // Add media URLs
        foreach ($media as $index => $mediaUrl) {
            $data["MediaUrl{$index}"] = $mediaUrl;
        }

        // Add additional options
        if (isset($options['status_callback'])) {
            $data['StatusCallback'] = $options['status_callback'];
        }

        $response = Http::withBasicAuth($this->getConfig('sid'), $this->getConfig('token'))
            ->asForm()
            ->post($url, $data);

        if (!$response->successful()) {
            throw new \Exception("HTTP request failed: {$response->status()} - {$response->body()}");
        }

        $result = $response->json();

        $this->logInfo('WhatsApp rich media message sent via HTTP API', [
            'message_sid' => $result['sid'] ?? null,
            'status' => $result['status'] ?? null,
            'to' => $to,
            'media_count' => count($media),
        ]);

        return in_array($result['status'] ?? '', ['accepted', 'queued', 'sending', 'sent']);
    }
}