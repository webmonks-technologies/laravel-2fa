<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Types\Enums;

use Rebing\GraphQL\Support\EnumType;

class AnalyticsEventTypeEnum extends EnumType
{
    protected $attributes = [
        'name' => 'AnalyticsEventType',
        'description' => 'Types of analytics events tracked by the system',
        'values' => [
            'TWO_FACTOR_ENABLED' => [
                'value' => 'two_factor_enabled',
                'description' => 'User enabled two-factor authentication',
            ],
            'TWO_FACTOR_DISABLED' => [
                'value' => 'two_factor_disabled',
                'description' => 'User disabled two-factor authentication',
            ],
            'TWO_FACTOR_VERIFIED' => [
                'value' => 'two_factor_verified',
                'description' => 'Successful 2FA verification',
            ],
            'TWO_FACTOR_FAILED' => [
                'value' => 'two_factor_failed',
                'description' => 'Failed 2FA verification attempt',
            ],
            'RECOVERY_CODE_USED' => [
                'value' => 'recovery_code_used',
                'description' => 'Recovery code was used',
            ],
            'RECOVERY_CODES_REGENERATED' => [
                'value' => 'recovery_codes_regenerated',
                'description' => 'Recovery codes were regenerated',
            ],
            'WEBAUTHN_REGISTERED' => [
                'value' => 'webauthn_registered',
                'description' => 'WebAuthn credential was registered',
            ],
            'WEBAUTHN_REMOVED' => [
                'value' => 'webauthn_removed',
                'description' => 'WebAuthn credential was removed',
            ],
            'WEBAUTHN_USED' => [
                'value' => 'webauthn_used',
                'description' => 'WebAuthn credential was used for authentication',
            ],
            'SMS_SENT' => [
                'value' => 'sms_sent',
                'description' => 'SMS OTP was sent',
            ],
            'EMAIL_SENT' => [
                'value' => 'email_sent',
                'description' => 'Email OTP was sent',
            ],
            'VOICE_CALL_INITIATED' => [
                'value' => 'voice_call_initiated',
                'description' => 'Voice call OTP was initiated',
            ],
            'WHATSAPP_SENT' => [
                'value' => 'whatsapp_sent',
                'description' => 'WhatsApp OTP was sent',
            ],
            'PUSH_NOTIFICATION_SENT' => [
                'value' => 'push_notification_sent',
                'description' => 'Push notification was sent',
            ],
            'API_KEY_CREATED' => [
                'value' => 'api_key_created',
                'description' => 'API key was created',
            ],
            'API_KEY_REVOKED' => [
                'value' => 'api_key_revoked',
                'description' => 'API key was revoked',
            ],
            'API_KEY_ROTATED' => [
                'value' => 'api_key_rotated',
                'description' => 'API key was rotated',
            ],
            'WEBHOOK_CREATED' => [
                'value' => 'webhook_created',
                'description' => 'Webhook was created',
            ],
            'WEBHOOK_UPDATED' => [
                'value' => 'webhook_updated',
                'description' => 'Webhook was updated',
            ],
            'WEBHOOK_DELETED' => [
                'value' => 'webhook_deleted',
                'description' => 'Webhook was deleted',
            ],
            'WEBHOOK_TRIGGERED' => [
                'value' => 'webhook_triggered',
                'description' => 'Webhook was triggered',
            ],
            'RATE_LIMIT_EXCEEDED' => [
                'value' => 'rate_limit_exceeded',
                'description' => 'Rate limit was exceeded',
            ],
            'TENANT_CREATED' => [
                'value' => 'tenant_created',
                'description' => 'Tenant was created',
            ],
            'TENANT_UPDATED' => [
                'value' => 'tenant_updated',
                'description' => 'Tenant was updated',
            ],
        ],
    ];
}