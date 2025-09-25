<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers\Voice;

use Illuminate\Support\Facades\Http;
use WebMonks\Laravel2FA\Exceptions\VoiceProviderException;

/**
 * Twilio Voice provider for making voice calls.
 */
class TwilioVoiceProvider extends AbstractVoiceProvider
{
    /**
     * {@inheritdoc}
     */
    public function call(string $to, string $message, array $options = []): bool
    {
        $this->validateConfiguration();

        try {
            $formattedTo = $this->preparePhoneNumber($to);
            $preparedMessage = $this->prepareMessage($message);
            $voiceSettings = $this->prepareVoiceSettings($options);

            // Create repeated message for clarity
            $finalMessage = $this->createRepeatedMessage($preparedMessage, $voiceSettings['repeat_count']);

            $this->logInfo('Making voice call via Twilio', [
                'to' => $this->maskPhoneNumber($formattedTo),
                'message_length' => strlen($finalMessage),
                'language' => $voiceSettings['language'],
                'voice' => $voiceSettings['voice'],
            ]);

            if ($this->isTwilioAvailable()) {
                return $this->callViaTwilioSDK($formattedTo, $finalMessage, $voiceSettings, $options);
            } else {
                return $this->callViaHttpApi($formattedTo, $finalMessage, $voiceSettings, $options);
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
        return 'twilio_voice';
    }

    /**
     * {@inheritdoc}
     */
    public function getMaxMessageLength(): int
    {
        return $this->getConfig('max_message_length', 4000);
    }

    /**
     * {@inheritdoc}
     */
    public function getRequiredConfig(): array
    {
        return ['sid', 'token', 'from'];
    }

    /**
     * {@inheritdoc}
     */
    public function getSupportedLanguages(): array
    {
        return [
            'en-US' => 'English (US)',
            'en-GB' => 'English (UK)',
            'es-ES' => 'Spanish (Spain)',
            'es-MX' => 'Spanish (Mexico)',
            'fr-FR' => 'French (France)',
            'de-DE' => 'German (Germany)',
            'it-IT' => 'Italian (Italy)',
            'pt-BR' => 'Portuguese (Brazil)',
            'ja-JP' => 'Japanese (Japan)',
            'ko-KR' => 'Korean (South Korea)',
            'zh-CN' => 'Chinese (Simplified)',
            'ru-RU' => 'Russian',
            'ar' => 'Arabic',
            'hi-IN' => 'Hindi (India)',
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function getSupportedVoices(): array
    {
        return [
            'woman' => 'Woman (Polly.Joanna)',
            'man' => 'Man (Polly.Matthew)',
            'alice' => 'Alice (Enhanced TTS)',
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function getCallStatus(string $callId): ?array
    {
        if (!$this->isTwilioAvailable()) {
            return $this->getCallStatusViaHttpApi($callId);
        }

        try {
            $client = new \Twilio\Rest\Client($this->getConfig('sid'), $this->getConfig('token'));
            $call = $client->calls($callId)->fetch();

            return [
                'sid' => $call->sid,
                'status' => $call->status,
                'direction' => $call->direction,
                'duration' => $call->duration,
                'price' => $call->price,
                'price_unit' => $call->priceUnit,
                'start_time' => $call->startTime?->format('Y-m-d H:i:s'),
                'end_time' => $call->endTime?->format('Y-m-d H:i:s'),
            ];

        } catch (\Throwable $e) {
            $this->logError('Failed to get call status', [
                'call_id' => $callId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Check if Twilio SDK is available.
     */
    protected function isTwilioAvailable(): bool
    {
        return class_exists(\Twilio\Rest\Client::class);
    }

    /**
     * Make call using Twilio SDK.
     */
    protected function callViaTwilioSDK(string $to, string $message, array $voiceSettings, array $options = []): bool
    {
        $client = new \Twilio\Rest\Client($this->getConfig('sid'), $this->getConfig('token'));

        // Create TwiML for the call
        $twiml = $this->createTwiML($message, $voiceSettings);

        $callOptions = [
            'to' => $to,
            'from' => $this->getConfig('from'),
            'twiml' => $twiml,
        ];

        // Add optional parameters
        if (isset($options['timeout'])) {
            $callOptions['timeout'] = (int) $options['timeout'];
        }

        if (isset($options['status_callback'])) {
            $callOptions['statusCallback'] = $options['status_callback'];
            $callOptions['statusCallbackEvent'] = ['answered', 'completed'];
        }

        if (isset($options['machine_detection'])) {
            $callOptions['machineDetection'] = $options['machine_detection'];
        }

        $result = $client->calls->create($callOptions);

        $this->logInfo('Voice call initiated via Twilio SDK', [
            'call_sid' => $result->sid,
            'status' => $result->status,
            'to' => $this->maskPhoneNumber($to),
        ]);

        return in_array($result->status, ['queued', 'ringing', 'in-progress']);
    }

    /**
     * Make call using HTTP API.
     */
    protected function callViaHttpApi(string $to, string $message, array $voiceSettings, array $options = []): bool
    {
        $url = sprintf(
            'https://api.twilio.com/2010-04-01/Accounts/%s/Calls.json',
            $this->getConfig('sid')
        );

        // Create TwiML for the call
        $twiml = $this->createTwiML($message, $voiceSettings);

        $data = [
            'To' => $to,
            'From' => $this->getConfig('from'),
            'Twiml' => $twiml,
        ];

        // Add optional parameters
        if (isset($options['timeout'])) {
            $data['Timeout'] = (int) $options['timeout'];
        }

        if (isset($options['status_callback'])) {
            $data['StatusCallback'] = $options['status_callback'];
            $data['StatusCallbackEvent'] = 'answered completed';
        }

        if (isset($options['machine_detection'])) {
            $data['MachineDetection'] = $options['machine_detection'];
        }

        $response = Http::withBasicAuth($this->getConfig('sid'), $this->getConfig('token'))
            ->asForm()
            ->post($url, $data);

        if (!$response->successful()) {
            throw new \Exception("HTTP request failed: {$response->status()} - {$response->body()}");
        }

        $result = $response->json();

        $this->logInfo('Voice call initiated via HTTP API', [
            'call_sid' => $result['sid'] ?? null,
            'status' => $result['status'] ?? null,
            'to' => $this->maskPhoneNumber($to),
        ]);

        return in_array($result['status'] ?? '', ['queued', 'ringing', 'in-progress']);
    }

    /**
     * Get call status via HTTP API.
     */
    protected function getCallStatusViaHttpApi(string $callId): ?array
    {
        try {
            $url = sprintf(
                'https://api.twilio.com/2010-04-01/Accounts/%s/Calls/%s.json',
                $this->getConfig('sid'),
                $callId
            );

            $response = Http::withBasicAuth($this->getConfig('sid'), $this->getConfig('token'))->get($url);

            if (!$response->successful()) {
                return null;
            }

            $result = $response->json();

            return [
                'sid' => $result['sid'] ?? null,
                'status' => $result['status'] ?? null,
                'direction' => $result['direction'] ?? null,
                'duration' => $result['duration'] ?? null,
                'price' => $result['price'] ?? null,
                'price_unit' => $result['price_unit'] ?? null,
                'start_time' => $result['start_time'] ?? null,
                'end_time' => $result['end_time'] ?? null,
            ];

        } catch (\Throwable $e) {
            $this->logError('Failed to get call status via HTTP API', [
                'call_id' => $callId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Create TwiML for the voice call.
     */
    protected function createTwiML(string $message, array $voiceSettings): string
    {
        $voice = $this->mapVoiceToTwilio($voiceSettings['voice']);
        $language = $voiceSettings['language'];

        $twiml = '<?xml version="1.0" encoding="UTF-8"?>';
        $twiml .= '<Response>';
        $twiml .= '<Say voice="' . htmlspecialchars($voice) . '" language="' . htmlspecialchars($language) . '">';
        $twiml .= htmlspecialchars($message);
        $twiml .= '</Say>';

        // Add a pause and repeat if configured
        if ($voiceSettings['repeat_count'] > 1) {
            $twiml .= '<Pause length="1"/>';
            $twiml .= '<Say voice="' . htmlspecialchars($voice) . '" language="' . htmlspecialchars($language) . '">';
            $twiml .= 'Again, ' . htmlspecialchars($message);
            $twiml .= '</Say>';
        }

        $twiml .= '</Response>';

        return $twiml;
    }

    /**
     * Map our voice types to Twilio voices.
     */
    protected function mapVoiceToTwilio(string $voice): string
    {
        return match ($voice) {
            'woman' => 'Polly.Joanna',
            'man' => 'Polly.Matthew',
            'alice' => 'alice',
            default => 'Polly.Joanna',
        };
    }

    /**
     * Get available Twilio voices for a language.
     */
    public function getAvailableVoicesForLanguage(string $language): array
    {
        // This is a subset of available voices - in production you might want to call Twilio API
        $voiceMap = [
            'en-US' => ['Polly.Joanna', 'Polly.Matthew', 'Polly.Kimberly', 'Polly.Justin', 'alice'],
            'en-GB' => ['Polly.Emma', 'Polly.Brian', 'Polly.Amy'],
            'es-ES' => ['Polly.Conchita', 'Polly.Enrique'],
            'es-MX' => ['Polly.Mia'],
            'fr-FR' => ['Polly.Celine', 'Polly.Mathieu'],
            'de-DE' => ['Polly.Marlene', 'Polly.Hans'],
            'it-IT' => ['Polly.Carla', 'Polly.Giorgio'],
            'pt-BR' => ['Polly.Vitoria', 'Polly.Ricardo'],
            'ja-JP' => ['Polly.Mizuki', 'Polly.Takumi'],
            'ko-KR' => ['Polly.Seoyeon'],
        ];

        return $voiceMap[$language] ?? ['Polly.Joanna'];
    }
}