<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Providers\Sms;

use WebMonks\Laravel2FA\Exceptions\SmsProviderException;

class TwilioSmsProvider extends AbstractSmsProvider
{
    /**
     * Twilio client instance.
     */
    protected ?\Twilio\Rest\Client $client = null;

    /**
     * {@inheritdoc}
     */
    public function send(string $to, string $message, array $options = []): bool
    {
        try {
            if (!$this->isConfigured()) {
                throw SmsProviderException::missingConfiguration(
                    $this->getName(),
                    $this->getRequiredConfig()
                );
            }

            $formattedTo = $this->preparePhoneNumber($to);
            $preparedMessage = $this->prepareMessage($message);

            if (!$this->isTwilioAvailable()) {
                throw SmsProviderException::providerNotAvailable(
                    $this->getName(),
                    'Twilio SDK is not installed. Run: composer require twilio/sdk'
                );
            }

            $this->logDebug('Sending SMS', [
                'to' => $formattedTo,
                'message_length' => strlen($preparedMessage),
                'options' => $options,
            ]);

            $client = $this->getTwilioClient();

            $messageOptions = array_merge([
                'from' => $this->getConfig('from'),
                'body' => $preparedMessage,
            ], $this->prepareTwilioOptions($options));

            $twilioMessage = $client->messages->create($formattedTo, $messageOptions);

            $this->logInfo('SMS sent successfully', [
                'to' => $formattedTo,
                'sid' => $twilioMessage->sid,
                'status' => $twilioMessage->status,
            ]);

            return true;

        } catch (SmsProviderException $e) {
            $this->logError('SMS provider error', [
                'to' => $to ?? 'unknown',
                'error' => $e->getMessage(),
                'context' => $e->getContext(),
            ]);
            throw $e;

        } catch (\Twilio\Exceptions\TwilioException $e) {
            $this->logError('Twilio API error', [
                'to' => $to ?? 'unknown',
                'error' => $e->getMessage(),
                'code' => $e->getCode(),
            ]);

            // Convert specific Twilio errors to SMS provider exceptions
            if ($e->getCode() === 21211) {
                throw SmsProviderException::invalidPhoneNumber($to, $this->getName());
            }

            if ($e->getCode() === 20429) {
                throw SmsProviderException::rateLimited($this->getName());
            }

            $this->handleApiError($e, ['to' => $to]);

        } catch (\Throwable $e) {
            $this->logError('Unexpected error', [
                'to' => $to ?? 'unknown',
                'error' => $e->getMessage(),
                'exception' => get_class($e),
            ]);

            $this->handleApiError($e, ['to' => $to]);
        }

        return false;
    }

    /**
     * {@inheritdoc}
     */
    public function getName(): string
    {
        return 'twilio';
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
     *
     * @return bool True if Twilio SDK is available
     */
    public function isTwilioAvailable(): bool
    {
        return class_exists('\Twilio\Rest\Client');
    }

    /**
     * Get Twilio client instance.
     *
     * @return \Twilio\Rest\Client
     * @throws SmsProviderException
     */
    protected function getTwilioClient(): \Twilio\Rest\Client
    {
        if ($this->client === null) {
            if (!$this->isTwilioAvailable()) {
                throw SmsProviderException::providerNotAvailable(
                    $this->getName(),
                    'Twilio SDK is not available'
                );
            }

            try {
                $this->client = new \Twilio\Rest\Client(
                    $this->getConfig('sid'),
                    $this->getConfig('token')
                );

                // Test configuration with account info
                if ($this->getConfig('test_connection', false)) {
                    $this->client->api->v2010->accounts($this->getConfig('sid'))->fetch();
                    $this->logDebug('Twilio connection test successful');
                }

            } catch (\Twilio\Exceptions\TwilioException $e) {
                throw SmsProviderException::apiError(
                    $this->getName(),
                    "Failed to initialize Twilio client: {$e->getMessage()}",
                    ['code' => $e->getCode()]
                );
            }
        }

        return $this->client;
    }

    /**
     * Prepare Twilio-specific options.
     *
     * @param array $options Options from the send method
     * @return array Twilio-formatted options
     */
    protected function prepareTwilioOptions(array $options): array
    {
        $twilioOptions = [];

        // Map common options to Twilio parameters
        if (isset($options['callback_url'])) {
            $twilioOptions['statusCallback'] = $options['callback_url'];
        }

        if (isset($options['callback_events'])) {
            $twilioOptions['statusCallbackEvent'] = $options['callback_events'];
        }

        // Messaging service SID (for branded sending)
        if (isset($options['messaging_service_sid'])) {
            $twilioOptions['messagingServiceSid'] = $options['messaging_service_sid'];
            unset($twilioOptions['from']); // Can't use both
        }

        // Media URLs for MMS
        if (isset($options['media_urls']) && is_array($options['media_urls'])) {
            $twilioOptions['mediaUrl'] = $options['media_urls'];
        }

        // Delivery attempt timeout
        if (isset($options['attempt_timeout'])) {
            $twilioOptions['attemptTimeout'] = (int) $options['attempt_timeout'];
        }

        // Validity period
        if (isset($options['validity_period'])) {
            $twilioOptions['validityPeriod'] = (int) $options['validity_period'];
        }

        // Smart encoding
        if (isset($options['smart_encoding'])) {
            $twilioOptions['smartEncoded'] = (bool) $options['smart_encoding'];
        }

        // Alpha sender (for some countries)
        if (isset($options['alpha_sender'])) {
            $twilioOptions['from'] = $options['alpha_sender'];
        }

        return $twilioOptions;
    }

    /**
     * Validate Twilio-specific configuration.
     *
     * @throws SmsProviderException
     */
    protected function validateConfiguration(): void
    {
        parent::validateConfiguration();

        // Only perform strict validation in production or when explicitly enabled
        $strictValidation = $this->getConfig('strict_validation', false);

        // If not explicitly set, check environment if possible
        if ($strictValidation === false && function_exists('app') && function_exists('config')) {
            try {
                $strictValidation = !app()->environment(['testing', 'local']) && !config('app.debug', false);
            } catch (\Throwable) {
                // Fallback to false for testing environments
                $strictValidation = false;
            }
        }

        if (!$strictValidation) {
            return;
        }

        // Validate SID format
        $sid = $this->getConfig('sid');
        if ($sid && !preg_match('/^AC[a-fA-F0-9]{32}$/', $sid)) {
            throw new SmsProviderException(
                "Invalid Twilio Account SID format",
                $this->getName(),
                ['sid' => $sid]
            );
        }

        // Validate token format
        $token = $this->getConfig('token');
        if ($token && strlen($token) !== 32) {
            throw new SmsProviderException(
                "Invalid Twilio Auth Token format",
                $this->getName()
            );
        }

        // Validate from number format
        $from = $this->getConfig('from');
        if ($from) {
            // Twilio from can be a phone number or alpha sender
            if (preg_match('/^\+\d+$/', $from)) {
                // Phone number format
                if (!$this->isValidPhoneNumber($from)) {
                    throw new SmsProviderException(
                        "Invalid Twilio from phone number format",
                        $this->getName(),
                        ['from' => $from]
                    );
                }
            } elseif (strlen($from) > 11) {
                // Alpha sender too long
                throw new SmsProviderException(
                    "Twilio alpha sender ID cannot exceed 11 characters",
                    $this->getName(),
                    ['from' => $from]
                );
            }
        }
    }

    /**
     * Get available Twilio regions.
     *
     * @return array Available regions
     */
    public function getAvailableRegions(): array
    {
        return [
            'us1' => 'US East Coast (Default)',
            'au1' => 'Australia',
            'dublin' => 'Europe (Dublin)',
            'singapore' => 'Asia Pacific (Singapore)',
            'sydney' => 'Australia (Sydney)',
            'tokyo' => 'Asia Pacific (Tokyo)',
        ];
    }

    /**
     * Set Twilio region.
     *
     * @param string $region Region code
     * @return void
     */
    public function setRegion(string $region): void
    {
        $this->config['region'] = $region;
        $this->client = null; // Reset client to apply new region
    }

    /**
     * Get Twilio account info.
     *
     * @return array Account information
     * @throws SmsProviderException
     */
    public function getAccountInfo(): array
    {
        try {
            $client = $this->getTwilioClient();
            $account = $client->api->v2010->accounts($this->getConfig('sid'))->fetch();

            return [
                'sid' => $account->sid,
                'friendly_name' => $account->friendlyName,
                'status' => $account->status,
                'type' => $account->type,
                'date_created' => $account->dateCreated?->format('Y-m-d H:i:s'),
            ];

        } catch (\Twilio\Exceptions\TwilioException $e) {
            throw SmsProviderException::apiError(
                $this->getName(),
                "Failed to fetch account info: {$e->getMessage()}",
                ['code' => $e->getCode()]
            );
        }
    }
}