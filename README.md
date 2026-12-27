# Laravel 2FA

Two-factor authentication for Laravel with email codes, authenticator apps, recovery codes and trusted devices.

[![Version](https://img.shields.io/packagist/v/webmonks/laravel-2fa.svg?style=flat-square)](https://packagist.org/packages/webmonks/laravel-2fa)
[![Downloads](https://img.shields.io/packagist/dt/webmonks/laravel-2fa.svg?style=flat-square)](https://packagist.org/packages/webmonks/laravel-2fa)
[![Stars](https://img.shields.io/github/stars/webmonks-technologies/laravel-2fa?style=flat-square&label=stars)](https://github.com/webmonks-technologies/laravel-2fa)
![Laravel](https://img.shields.io/badge/Laravel-10%20to%2013-ff2d20?style=flat-square)
![PHP](https://img.shields.io/badge/PHP-%5E8.1-777bb4?style=flat-square)

**[Open the interactive guide](https://webmonks-technologies.github.io/laravel-2fa/)** to pick your Laravel version and copy the matching steps.

## Versions

| Laravel | PHP that Laravel supports | This package |
|---|---|---|
| 13 | 8.3 to 8.5 | Tested on PHP 8.5 |
| 12 | 8.2 to 8.5 | Tested on PHP 8.4 |
| 11 | 8.2 to 8.4 | Allowed, not tested |
| 10 | 8.1 to 8.3 | Tested on PHP 8.1 |

Package PHP requirement: `^8.1`. "Tested" covers all migrations, the core service and the `TwoFactorAuth` model and the code page. See the feature status under "Good to know".

## Setup

### 1. Install

```bash
composer require webmonks/laravel-2fa
php artisan migrate
```

### 2. Prepare the user model

```php
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Traits\HasTwoFactorAuthentication;

class User extends Authenticatable implements TwoFactorAuthenticatable
{
    use HasTwoFactorAuthentication;
}
```

### 3. Protect routes

Users who turned 2FA on are sent to `/two-factor/challenge`. The page sends the code by email or SMS when that is their method, checks it and returns them to where they were going. It also takes recovery codes.

```php
Route::middleware(['auth', '2fa'])->group(function () {
    Route::get('/dashboard', DashboardController::class);
});
```

## Usage

<details>
<summary><strong>Change the code page</strong></summary>

Then edit `resources/views/vendor/two-factor/challenge.blade.php`.

```bash
php artisan vendor:publish --tag=two-factor-views
```

</details>

<details>
<summary><strong>Email codes</strong></summary>

```php
TwoFactor::enable($user, 'email');
TwoFactor::generateCode($user, 'email');   // sends the email
TwoFactor::verifyCode($user, $code, 'email');
```

</details>

<details>
<summary><strong>Authenticator app</strong></summary>

```php
$secret = TwoFactor::generateTotpSecret($user);
$url    = TwoFactor::getTotpQrCodeUrl($user);   // turn this into a QR code

TwoFactor::confirmTotpSetup($user, $code);
```

</details>

<details>
<summary><strong>Recovery codes</strong></summary>

```php
$codes = TwoFactor::generateRecoveryCodes($user);   // show them once

TwoFactor::verifyRecoveryCode($user, $code);
```

</details>

<details>
<summary><strong>Trusted devices</strong></summary>

```php
TwoFactor::trustDevice($user, $fingerprint);
TwoFactor::isDeviceTrusted($user, $fingerprint);
TwoFactor::removeTrustedDevice($user, $fingerprint);
```

</details>

<details>
<summary><strong>Manage a user from the terminal</strong></summary>

```bash
php artisan two-factor:enable "App\Models\User" 1 --method=email
php artisan two-factor:status "App\Models\User" 1
php artisan two-factor:disable "App\Models\User" 1
```

</details>

## Good to know

- **Tested:** email codes, authenticator codes, recovery codes, trusted devices, rate limiting and session expiry.
- **Not verified:** SMS, WhatsApp, voice and push. Many of their tests fail at the moment, so test them with your own provider account before you rely on them.
- **Incomplete:** WebAuthn, SSO, GraphQL, webhooks, API v2 and multi-tenant billing. Their code refers to classes that are not in this repository.
- A passed challenge lasts 60 minutes. Change `two-factor.session.timeout_minutes` to adjust it.
- The earlier, longer documentation is in [docs/REFERENCE.md](docs/REFERENCE.md). It also describes the unverified and incomplete features.

## About WebMonks Technologies

<a href="https://webmonks.in"><img src="docs/webmonks-technologies.png" alt="WebMonks Technologies" height="48"></a>

[WebMonks Technologies](https://webmonks.in) has built web apps, mobile apps and SaaS products since 2015, from Ahmedabad, India. Need help with a Laravel project? [Get in touch](https://webmonks.in) or email [info@webmonks.in](mailto:info@webmonks.in).

Our other Laravel packages: [Laravel Log Viewer](https://github.com/damku999/LaraLogViewer), [Exception Email](https://github.com/damku999/excptionemail), [Exception Notifier](https://github.com/damku999/exception-notifier), [Laravel Odoo](https://github.com/damku999/laravelodoo), [Webmonks Support](https://github.com/damku999/support), [Laravel API Modules](https://github.com/damku999/laravel-api-modules), [India Toolkit](https://github.com/webmonks-technologies/india-toolkit), [Laravel Document Numbers](https://github.com/webmonks-technologies/laravel-document-numbers), [Laravel Activity Log](https://github.com/webmonks-technologies/laravel-activitylog), [Laravel Encrypted API Logs](https://github.com/webmonks-technologies/laravel-encrypted-api-logs).

## License

MIT. See [LICENSE](LICENSE).
