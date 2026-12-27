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

    private function signIn(string $method = 'email'): User
    {
        Route::middleware(['web', 'auth', '2fa'])->get('/dashboard', fn () => 'secret');
        config(['auth.providers.users.model' => User::class]);
        $user = User::create(['name' => 'Test', 'email' => 'test@example.com', 'password' => 'x']);
        TwoFactor::enable($user, $method);
        $this->actingAs($user);

        return $user;
    }

    public function test_the_built_in_page_checks_the_code(): void
    {
        $codes = TwoFactor::generateRecoveryCodes($this->signIn());

        $this->get('/dashboard')->assertRedirect('/two-factor/challenge');
        $this->get('/two-factor/challenge')->assertOk()->assertSee('Verification code')->assertSee('Send a new code');

        $this->from('/two-factor/challenge')->post('/two-factor/verify', ['code' => 'wrong'])
            ->assertRedirect('/two-factor/challenge')->assertSessionHasErrors('code');
        $this->get('/dashboard')->assertRedirect('/two-factor/challenge');

        $this->post('/two-factor/verify', ['code' => $codes[0]])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk()->assertSee('secret');
    }

    public function test_the_page_sends_one_code_until_a_new_one_is_asked_for(): void
    {
        $this->signIn();
        $sent = 0;
        TwoFactor::partialMock()->shouldReceive('generateCode')->andReturnUsing(function () use (&$sent) {
            $sent++;

            return true;
        });

        $this->get('/two-factor/challenge')->assertOk();
        $this->get('/two-factor/challenge')->assertOk();
        $this->assertSame(1, $sent);

        $this->post('/two-factor/resend')->assertSessionHas('status');
        $this->assertSame(2, $sent);
    }

    public function test_guessing_is_blocked(): void
    {
        $codes = TwoFactor::generateRecoveryCodes($this->signIn());

        for ($i = 0; $i < 20; $i++) {
            $this->post('/two-factor/verify', ['code' => "wrong{$i}"])->assertSessionHasErrors('code');
        }

        $this->post('/two-factor/verify', ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->get('/dashboard')->assertRedirect('/two-factor/challenge');
    }

    public function test_users_without_two_factor_have_no_challenge(): void
    {
        config(['auth.providers.users.model' => User::class]);
        $this->actingAs(User::create(['name' => 'Test', 'email' => 'test@example.com', 'password' => 'x']));

        $this->get('/two-factor/challenge')->assertNotFound();
        $this->post('/two-factor/verify', ['code' => '123456'])->assertNotFound();
    }
}
