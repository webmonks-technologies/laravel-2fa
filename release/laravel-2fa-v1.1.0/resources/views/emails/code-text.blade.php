{{ __('two-factor::mail.greeting', ['name' => $user->getTwoFactorDisplayName()]) }}

{{ __('two-factor::mail.message') }}

{{ __('two-factor::mail.code_label') }}: {{ $code }}

{{ __('two-factor::mail.instructions', ['minutes' => $expireMinutes]) }}

{{ __('two-factor::mail.warning_title') }}
{{ __('two-factor::mail.warning_message') }}

{{ __('two-factor::mail.footer', ['app' => $appName]) }}
{{ __('two-factor::mail.no_action') }}