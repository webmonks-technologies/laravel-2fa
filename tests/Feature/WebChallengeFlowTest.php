<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use WebMonks\Laravel2FA\Facades\TwoFactor;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\User;

/** Runs the setup steps from the README. */
class WebChallengeFlowTest extends TestCase
{
    public function test_a_protected_route_opens_only_after_a_valid_code(): void
    {
        Route::middleware(['web', 'auth', '2fa'])->get('/dashboard', fn () => 'secret');
        Route::middleware(['web', 'auth'])->post('/two-factor/check', function (Request $request) {
            $request->validate(['code' => 'required|string']);
            $user = $request->user();

            if (! TwoFactor::verifyCode($user, $request->code) && ! TwoFactor::verifyRecoveryCode($user, $request->code)) {
                return back()->withErrors(['code' => 'That code is wrong or has expired.']);
            }

            session(['two_factor.web.'.$user->getTwoFactorAuthenticatableId() => ['timestamp' => now()]]);

            return redirect()->intended('/');
        })->name('two-factor.check');

        config(['auth.providers.users.model' => User::class]);
        $user = User::create(['name' => 'Test', 'email' => 'test@example.com', 'password' => 'x']);
        TwoFactor::enable($user, 'email');
        $codes = TwoFactor::generateRecoveryCodes($user);

        $this->actingAs($user)->get('/dashboard')->assertRedirect();
        $this->post('/two-factor/check', ['code' => 'wrong'])->assertSessionHasErrors('code');
        $this->get('/dashboard')->assertRedirect();
        $this->post('/two-factor/check', ['code' => $codes[0]])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk()->assertSee('secret');
    }
}
