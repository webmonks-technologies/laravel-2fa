<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Verification code') }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font: 1rem/1.5 system-ui, sans-serif; }
        main { width: min(22rem, calc(100% - 2.5rem)); }
        h1 { font-size: 1.5rem; margin: 0 0 .5rem; }
        label { display: block; font-weight: 600; margin: 1.25rem 0 .35rem; }
        input, button { box-sizing: border-box; font: inherit; padding: .65rem .8rem; border-radius: .5rem; }
        input { width: 100%; border: 1px solid GrayText; }
        .main { width: 100%; margin-top: 1rem; border: 0; font-weight: 600; background: light-dark(#1d3fbb, #a9bcff); color: light-dark(#fff, #10183a); cursor: pointer; }
        .link { border: 0; background: none; padding: .5rem 0; text-decoration: underline; color: inherit; cursor: pointer; }
        [role=alert] { color: light-dark(#b3170d, #ff9d94); margin: .4rem 0 0; }
    </style>
</head>
<body>
<main>
    <h1>{{ __('Enter your code') }}</h1>
    <p>{{ $canResend ?? false ? __('We sent you a code. You can also use a recovery code.') : __('Open your authenticator app, or use a recovery code.') }}</p>
    @if (session('status')) <p role="status">{{ __(session('status')) }}</p> @endif

    <form method="POST" action="{{ route('two-factor.verify') }}">
        @csrf
        <label for="code">{{ __('Verification code') }}</label>
        <input id="code" name="code" autocomplete="one-time-code" autocapitalize="none" required autofocus @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
        @error('code') <p id="code-error" role="alert">{{ __($message) }}</p> @enderror
        <button class="main">{{ __('Verify') }}</button>
    </form>

    @if ($canResend ?? false)
        <form method="POST" action="{{ route('two-factor.resend') }}">
            @csrf
            <button class="link">{{ __('Send a new code') }}</button>
        </form>
    @endif
</main>
</body>
</html>
