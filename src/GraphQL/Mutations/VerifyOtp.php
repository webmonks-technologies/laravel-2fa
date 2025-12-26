<?php

namespace WebMonks\Laravel2FA\GraphQL\Mutations;

use WebMonks\Laravel2FA\Services\TwoFactorService;

class VerifyOtp
{
    /**
     * Resolve verifyOtp mutation.
     *
     * @param  null  $_
     * @param  array $args
     * @return array
     */
    public function resolve($_, array $args): array
    {
        $challengeId = $args['challengeId'];
        $code = $args['code'];

        /** @var TwoFactorService $service */
        $service = app(TwoFactorService::class);

        // Ensure your TwoFactorService supports verifyChallenge($challengeId, $code)
        $ok = false;
        if (method_exists($service, 'verifyChallenge')) {
            $ok = $service->verifyChallenge($challengeId, $code);
        } else {
            // adapt to your implementation if different
            $ok = $service->validateOtpForChallenge($challengeId, $code);
        }

        return [
            'success' => (bool) $ok,
            'message' => $ok ? 'Verified' : 'Invalid code',
            'accessToken' => $ok && method_exists($service, 'issueAccessTokenForChallenge')
                ? $service->issueAccessTokenForChallenge($challengeId)
                : null,
        ];
    }
}
