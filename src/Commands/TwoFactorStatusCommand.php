<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticationProvider;

class TwoFactorStatusCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'two-factor:status
                           {model? : The model class (e.g., App\\Models\\User)}
                           {id? : The model ID}
                           {--guard=web : The authentication guard}
                           {--all : Show status for all users}';

    /**
     * The console command description.
     */
    protected $description = 'Show two-factor authentication status';

    /**
     * Execute the console command.
     */
    public function handle(TwoFactorAuthenticationProvider $twoFactorProvider): int
    {
        if ($this->option('all')) {
            return $this->showAllUsersStatus($twoFactorProvider);
        }

        $modelClass = $this->argument('model');
        $modelId = $this->argument('id');

        if (!$modelClass || !$modelId) {
            $this->error('Model class and ID are required. Use --all to show status for all users.');
            return self::FAILURE;
        }

        return $this->showUserStatus($modelClass, $modelId, $twoFactorProvider);
    }

    /**
     * Show status for a specific user.
     */
    protected function showUserStatus(
        string $modelClass,
        string $modelId,
        TwoFactorAuthenticationProvider $twoFactorProvider
    ): int {
        $guard = $this->option('guard');

        // Validate model class
        if (!class_exists($modelClass)) {
            $this->error("Model class '{$modelClass}' not found.");
            return self::FAILURE;
        }

        // Find the model
        try {
            $model = $modelClass::findOrFail($modelId);
        } catch (ModelNotFoundException) {
            $this->error("Model with ID '{$modelId}' not found.");
            return self::FAILURE;
        }

        // Check if model implements TwoFactorAuthenticatable
        if (!$model instanceof TwoFactorAuthenticatable) {
            $this->error("Model must implement TwoFactorAuthenticatable contract.");
            return self::FAILURE;
        }

        $this->displayUserStatus($model, $guard, $twoFactorProvider);

        return self::SUCCESS;
    }

    /**
     * Show status for all users (simplified overview).
     */
    protected function showAllUsersStatus(TwoFactorAuthenticationProvider $twoFactorProvider): int
    {
        $this->info('Two-Factor Authentication System Status:');
        $this->newLine();

        // Show configuration status
        $this->showConfigurationStatus();

        $this->newLine();
        $this->warn('⚠️  Use specific model class and ID for detailed user status.');
        $this->line('Example: php artisan two-factor:status "App\\Models\\User" 1');

        return self::SUCCESS;
    }

    /**
     * Display detailed status for a specific user.
     */
    protected function displayUserStatus(
        TwoFactorAuthenticatable $model,
        string $guard,
        TwoFactorAuthenticationProvider $twoFactorProvider
    ): void {
        $isEnabled = $twoFactorProvider->isEnabled($model, $guard);
        $enabledMethods = $twoFactorProvider->getEnabledMethods($model, $guard);
        $availableMethods = $twoFactorProvider->getAvailableMethods($guard);

        // Basic Information
        $this->info('User Information:');
        $this->line("- ID: {$model->getTwoFactorAuthenticatableId()}");
        $this->line("- Name: {$model->getTwoFactorDisplayName()}");
        $this->line("- Email: {$model->getTwoFactorEmail()}");
        $this->line("- Guard: {$guard}");

        // Two-Factor Status
        $this->newLine();
        $status = $isEnabled ? '✅ Enabled' : '❌ Disabled';
        $this->info("Two-Factor Authentication: {$status}");

        if ($isEnabled) {
            $this->line("- Enabled Methods: " . (empty($enabledMethods) ? 'None' : implode(', ', $enabledMethods)));
            $this->line("- Preferred Method: " . ($model->getPreferredTwoFactorMethod() ?? 'Not set'));

            // Method-specific information
            $this->displayMethodStatus($model, $enabledMethods, $guard, $twoFactorProvider);

            // Security Information
            $this->displaySecurityStatus($model, $guard, $twoFactorProvider);
        }

        // Available Methods
        $this->newLine();
        $this->info('Available Methods for Guard:');
        foreach ($availableMethods as $method) {
            $enabled = in_array($method, $enabledMethods) ? '✅' : '❌';
            $canUse = $model->canUseTwoFactorMethod($method) ? '✓' : '✗';
            $this->line("- {$method}: {$enabled} (Can use: {$canUse})");
        }
    }

    /**
     * Display method-specific status information.
     */
    protected function displayMethodStatus(
        TwoFactorAuthenticatable $model,
        array $enabledMethods,
        string $guard,
        TwoFactorAuthenticationProvider $twoFactorProvider
    ): void {
        $this->newLine();
        $this->info('Method Details:');

        foreach ($enabledMethods as $method) {
            match ($method) {
                'email' => $this->displayEmailStatus($model),
                'sms' => $this->displaySmsStatus($model),
                'totp' => $this->displayTotpStatus($model),
                'recovery_codes' => $this->displayRecoveryCodesStatus($model),
                default => null,
            };
        }
    }

    /**
     * Display email method status.
     */
    protected function displayEmailStatus(TwoFactorAuthenticatable $model): void
    {
        $verified = $model->hasTwoFactorEmailVerified() ? '✅' : '❌';
        $this->line("- Email: {$model->getTwoFactorEmail()} (Verified: {$verified})");
    }

    /**
     * Display SMS method status.
     */
    protected function displaySmsStatus(TwoFactorAuthenticatable $model): void
    {
        $phone = $model->getTwoFactorPhoneNumber();
        $verified = $model->hasTwoFactorPhoneVerified() ? '✅' : '❌';
        $this->line("- SMS: {$phone} (Verified: {$verified})");
    }

    /**
     * Display TOTP method status.
     */
    protected function displayTotpStatus(TwoFactorAuthenticatable $model): void
    {
        $twoFactorAuth = $model->twoFactorAuth;
        $confirmed = $twoFactorAuth?->isTotpConfirmed() ? '✅' : '❌';
        $this->line("- TOTP: Confirmed {$confirmed}");

        if ($confirmed) {
            $confirmedAt = $twoFactorAuth->totp_confirmed_at?->format('Y-m-d H:i:s');
            $this->line("  Confirmed at: {$confirmedAt}");
        }
    }

    /**
     * Display recovery codes status.
     */
    protected function displayRecoveryCodesStatus(TwoFactorAuthenticatable $model): void
    {
        $twoFactorAuth = $model->twoFactorAuth;
        $hasRecoveryCodes = $twoFactorAuth?->hasRecoveryCodes() ?? false;
        $status = $hasRecoveryCodes ? '✅' : '❌';

        if ($hasRecoveryCodes) {
            $remaining = $twoFactorAuth->getRemainingRecoveryCodesCount();
            $this->line("- Recovery Codes: {$status} ({$remaining} remaining)");
        } else {
            $this->line("- Recovery Codes: {$status}");
        }
    }

    /**
     * Display security-related status information.
     */
    protected function displaySecurityStatus(
        TwoFactorAuthenticatable $model,
        string $guard,
        TwoFactorAuthenticationProvider $twoFactorProvider
    ): void {
        $twoFactorAuth = $model->twoFactorAuth;

        if (!$twoFactorAuth) {
            return;
        }

        $this->newLine();
        $this->info('Security Information:');

        // Rate limiting
        $isRateLimited = $twoFactorProvider->isRateLimited($model, $guard);
        $remainingAttempts = $twoFactorProvider->getRemainingAttempts($model, $guard);
        $rateLimitStatus = $isRateLimited ? '🔒 Rate Limited' : '✅ Normal';

        $this->line("- Rate Limit Status: {$rateLimitStatus}");
        $this->line("- Remaining Attempts: {$remainingAttempts}");
        $this->line("- Failed Attempts: {$twoFactorAuth->failed_attempts}");

        if ($twoFactorAuth->locked_until) {
            $lockedUntil = $twoFactorAuth->locked_until->format('Y-m-d H:i:s');
            $this->line("- Locked Until: {$lockedUntil}");
        }

        // Trusted devices
        $trustedDevices = $twoFactorProvider->getTrustedDevices($model, $guard);
        $this->line("- Trusted Devices: " . count($trustedDevices));

        // Last usage
        if ($twoFactorAuth->last_used_at) {
            $lastUsed = $twoFactorAuth->last_used_at->format('Y-m-d H:i:s');
            $lastMethod = $twoFactorAuth->last_used_method ?? 'Unknown';
            $this->line("- Last Used: {$lastUsed} ({$lastMethod})");
        }
    }

    /**
     * Show configuration status.
     */
    protected function showConfigurationStatus(): void
    {
        $this->info('Configuration Status:');

        $enabledMethods = array_filter(config('two-factor.enabled_methods', []));
        $this->line('- Enabled Methods: ' . implode(', ', array_keys($enabledMethods)));

        $defaultMethod = config('two-factor.default_method');
        $this->line("- Default Method: {$defaultMethod}");

        $enabledGuards = array_filter(
            config('two-factor.guards', []),
            fn ($guard) => $guard['enabled'] ?? false
        );
        $this->line('- Enabled Guards: ' . implode(', ', array_keys($enabledGuards)));

        $routesEnabled = config('two-factor.routes.enabled', false) ? 'Yes' : 'No';
        $this->line("- Routes Enabled: {$routesEnabled}");

        $rateLimitingEnabled = config('two-factor.rate_limiting.enabled', false) ? 'Yes' : 'No';
        $this->line("- Rate Limiting: {$rateLimitingEnabled}");
    }
}