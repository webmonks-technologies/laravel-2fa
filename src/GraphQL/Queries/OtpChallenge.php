<?php

namespace WebMonks\Laravel2FA\GraphQL\Queries;

use WebMonks\Laravel2FA\Services\TwoFactorService;
use Illuminate\Support\Str;
use Carbon\Carbon;

class OtpChallenge
{
    /**
     * Resolve the startTwoFactor query.
     *
     * @param  null  $_
     * @param  array $args
     * @return array
     */
    public function resolve($_, array $args): array
    {
        $userId = $args['userId'];
        $channel = $args['channel'] ?? 'email';
        $challengeId = (string) Str::uuid();
        $expiresAt = Carbon::now()->addMinutes(5);

        /** @var TwoFactorService $service */
        $service = app(TwoFactorService::class);

        // Ensure your TwoFactorService supports the following operations or adapt accordingly:
        // - startChallenge(userId, challengeId, channel, expiresAt)
        if (method_exists($service, 'startChallenge')) {
            $service->startChallenge($userId, $challengeId, $channel, $expiresAt);
        } else {
            // Fallback: if your service signature differs, adapt this call.
            $service->createAndSendOtp($userId, $challengeId, $channel, $expiresAt);
        }

        return [
            'id' => $challengeId,
            'userId' => $userId,
            'expiresAt' => $expiresAt->toIso8601String(),
            'channel' => $channel,
        ];
    }
}
