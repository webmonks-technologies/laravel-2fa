<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Facades\TwoFactor;

/** The page that asks for a code after sign-in. */
class ChallengeController extends Controller
{
    private const SENT = 'two_factor_code_sent';

    public function show(Request $request)
    {
        $user = $this->user($request);

        // Once per challenge, so a wrong code does not replace the one in the inbox.
        if ($this->sendsCodes($user) && ! $request->session()->has(self::SENT)) {
            $this->send($request, $user);
        }

        return view('two-factor::challenge', ['canResend' => $this->sendsCodes($user)]);
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        if (! $this->sendsCodes($user) || ! $this->send($request, $user)) {
            return back()->withErrors(['code' => 'We could not send a code. Please try again later.']);
        }

        return back()->with('status', 'We sent you a new code.');
    }

    public function verify(Request $request): RedirectResponse
    {
        $request->validate(['code' => 'required|string|max:64']);
        $user = $this->user($request);
        $guard = $this->guard();
        $code = trim($request->input('code'));

        if (TwoFactor::isRateLimited($user, $guard)) {
            return back()->withErrors(['code' => 'Too many attempts. Please try again later.']);
        }

        if (! TwoFactor::verifyCode($user, $code, null, $guard) && ! TwoFactor::verifyRecoveryCode($user, $code, $guard)) {
            return back()->withErrors(['code' => 'That code is wrong or has expired.']);
        }

        $request->session()->regenerate();
        $request->session()->forget(self::SENT);
        $request->session()->put(
            config('two-factor.session.key', 'two_factor').".{$guard}.{$user->getTwoFactorAuthenticatableId()}",
            ['timestamp' => now(), 'guard' => $guard]
        );

        return redirect()->intended('/');
    }

    private function send(Request $request, TwoFactorAuthenticatable $user): bool
    {
        $sent = TwoFactor::generateCode($user, $user->getPreferredTwoFactorMethod(), $this->guard());
        if ($sent) {
            $request->session()->put(self::SENT, true);
        }

        return $sent;
    }

    private function sendsCodes(TwoFactorAuthenticatable $user): bool
    {
        return in_array($user->getPreferredTwoFactorMethod(), ['email', 'sms'], true);
    }

    private function user(Request $request): TwoFactorAuthenticatable
    {
        $user = $request->user();
        abort_unless($user instanceof TwoFactorAuthenticatable && TwoFactor::isEnabled($user, $this->guard()), 404);

        return $user;
    }

    private function guard(): string
    {
        return auth()->getDefaultDriver();
    }
}
