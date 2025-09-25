<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers\WhatsApp;

use Illuminate\Support\Facades\Http;
use WebMonks\Laravel2FA\Exceptions\WhatsAppProviderException;

/**
 * WhatsApp Business API provider for sending WhatsApp messages.
 */
class WhatsAppBusinessProvider extends AbstractWhatsAppProvider
{
    /**
     * {@inheritdoc}
     */
    public function send(string $to, string $message, array $options = []): bool
    {
        $this->validateConfiguration();

        try {
            $formattedTo = $this->preparePhoneNumber($to);
            // Remove the + from E.164 format for WhatsApp Business API
            $formattedTo = ltrim($formattedTo, '+');
            $preparedMessage = $this->prepareMessage($message);

            $this->logInfo('Sending WhatsApp Business message', [
                'to' => $formattedTo,
                'message_length' => strlen($preparedMessage),
            ]);

            return $this->sendTextMessage($formattedTo, $preparedMessage, $options);

        } catch (\Throwable $e) {
            $this->handleApiError($e, ['to' => $to, 'message_length' => strlen($message)]);
            return false;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function sendTemplate(string $to, string $templateName, array $parameters = [], array $options = []): bool
    {
        $this->validateConfiguration();

        try {
            $formattedTo = $this->preparePhoneNumber($to);
            // Remove the + from E.164 format for WhatsApp Business API
            $formattedTo = ltrim($formattedTo, '+');

            $this->logInfo('Sending WhatsApp Business template message', [
                'to' => $formattedTo,
                'template' => $templateName,
                'parameters' => $parameters,
            ]);

            return $this->sendTemplateMessage($formattedTo, $templateName, $parameters, $options);

        } catch (\Throwable $e) {
            $this->handleApiError($e, [
                'to' => $to,
                'template' => $templateName,
                'parameters' => $parameters,
            ]);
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
            $formattedTo = $this->preparePhoneNumber($to);
            // Remove the + from E.164 format for WhatsApp Business API
            $formattedTo = ltrim($formattedTo, '+');
            $preparedMessage = $this->prepareMessage($message);

            $this->logInfo('Sending WhatsApp Business rich media message', [
                'to' => $formattedTo,
                'message_length' => strlen($preparedMessage),
                'media_count' => count($media),
            ]);

            return $this->sendMediaMessage($formattedTo, $preparedMessage, $media, $options);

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
        return 'whatsapp_business';
    }

    /**
     * {@inheritdoc}
     */
    public function getMaxMessageLength(): int
    {
        return $this->getConfig('max_message_length', 4096);
    }

    /**
     * {@inheritdoc}
     */
    public function getRequiredConfig(): array
    {
        return ['access_token', 'phone_number_id'];
    }

    /**
     * Send a text message via WhatsApp Business API.
     */
    protected function sendTextMessage(string $to, string $message, array $options = []): bool
    {
        $url = $this->getApiUrl('/messages');

        $data = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'text',
            'text' => [
                'body' => $message,
            ],
        ];

        $response = $this->makeApiRequest('POST', $url, $data);

        $this->logInfo('WhatsApp Business text message sent', [
            'message_id' => $response['messages'][0]['id'] ?? null,
            'to' => $to,
        ]);

        return isset($response['messages'][0]['id']);
    }

    /**
     * Send a template message via WhatsApp Business API.
     */
    protected function sendTemplateMessage(string $to, string $templateName, array $parameters = [], array $options = []): bool
    {
        $url = $this->getApiUrl('/messages');

        $templateData = [
            'name' => $templateName,
            'language' => [
                'code' => $options['language'] ?? 'en_US',
            ],
        ];

        if (!empty($parameters)) {
            $templateData['components'] = [
                [
                    'type' => 'body',
                    'parameters' => array_map(function ($param) {
                        return ['type' => 'text', 'text' => (string) $param];
                    }, $parameters),
                ],
            ];
        }

        $data = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'template',
            'template' => $templateData,
        ];

        $response = $this->makeApiRequest('POST', $url, $data);

        $this->logInfo('WhatsApp Business template message sent', [
            'message_id' => $response['messages'][0]['id'] ?? null,
            'to' => $to,
            'template' => $templateName,
        ]);

        return isset($response['messages'][0]['id']);
    }

    /**
     * Send a media message via WhatsApp Business API.
     */
    protected function sendMediaMessage(string $to, string $message, array $media, array $options = []): bool
    {
        // For simplicity, we'll send the first media item
        // In a production system, you might want to send multiple messages
        $firstMedia = $media[0] ?? null;
        if (!$firstMedia) {
            return $this->sendTextMessage($to, $message, $options);
        }

        $url = $this->getApiUrl('/messages');

        // Determine media type based on URL or provided type
        $mediaType = $options['media_type'] ?? $this->guessMediaType($firstMedia);

        $data = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => $mediaType,
            $mediaType => [
                'link' => $firstMedia,
            ],
        ];

        if (!empty($message)) {
            $data[$mediaType]['caption'] = $message;
        }

        $response = $this->makeApiRequest('POST', $url, $data);

        $this->logInfo('WhatsApp Business media message sent', [
            'message_id' => $response['messages'][0]['id'] ?? null,
            'to' => $to,
            'media_type' => $mediaType,
        ]);

        return isset($response['messages'][0]['id']);
    }

    /**
     * Make an API request to WhatsApp Business API.
     */
    protected function makeApiRequest(string $method, string $url, array $data = []): array
    {
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->getConfig('access_token'),
            'Content-Type' => 'application/json',
        ])->send($method, $url, [
            'json' => $data,
        ]);

        if (!$response->successful()) {
            $errorData = $response->json();
            $errorMessage = $errorData['error']['message'] ?? 'Unknown API error';

            throw new \Exception("WhatsApp Business API error: {$errorMessage}");
        }

        return $response->json();
    }

    /**
     * Get the API URL for an endpoint.
     */
    protected function getApiUrl(string $endpoint): string
    {
        $version = $this->getConfig('version', 'v18.0');
        $phoneNumberId = $this->getConfig('phone_number_id');

        return "https://graph.facebook.com/{$version}/{$phoneNumberId}{$endpoint}";
    }

    /**
     * Guess media type from URL.
     */
    protected function guessMediaType(string $url): string
    {
        $extension = pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION);

        return match (strtolower($extension)) {
            'jpg', 'jpeg', 'png', 'webp' => 'image',
            'mp4', '3gp' => 'video',
            'aac', 'm4a', 'amr', 'oga', 'ogg', 'opus' => 'audio',
            'pdf' => 'document',
            default => 'document',
        };
    }
}