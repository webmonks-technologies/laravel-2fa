<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticationProvider;

class TwoFactorEnableCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'two-factor:enable
                           {model : The model class (e.g., App\\Models\\User)}
                           {id : The model ID}
                           {--method= : The two-factor method to enable (email, sms, totp)}
                           {--guard=web : The authentication guard}
                           {--phone= : Phone number for SMS method}';

    /**
     * The console command description.
     */
    protected $description = 'Enable two-factor authentication for a user';

    /**
     * Execute the console command.
     */
    public function handle(TwoFactorAuthenticationProvider $twoFactorProvider): int
    {
        $modelClass = $this->argument('model');
        $modelId = $this->argument('id');
        $method = $this->option('method');
        $guard = $this->option('guard');
        $phone = $this->option('phone');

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

        // Check if two-factor is already enabled
        if ($twoFactorProvider->isEnabled($model, $guard)) {
            $this->warn("Two-factor authentication is already enabled for this user.");
            return self::SUCCESS;
        }

        // Get available methods
        $availableMethods = $twoFactorProvider->getAvailableMethods($guard);

        if (empty($availableMethods)) {
            $this->error("No two-factor authentication methods are available for guard '{$guard}'.");
            return self::FAILURE;
        }

        // Prompt for method if not provided
        if (!$method) {
            $method = $this->choice(
                'Select two-factor authentication method:',
                $availableMethods,
                array_search(config('two-factor.default_method'), $availableMethods)
            );
        }

        // Validate method
        if (!in_array($method, $availableMethods)) {
            $this->error("Method '{$method}' is not available for guard '{$guard}'.");
            $this->line('Available methods: ' . implode(', ', $availableMethods));
            return self::FAILURE;
        }

        // Handle SMS method phone number requirement
        if ($method === 'sms') {
            if (!$phone) {
                $phone = $this->ask('Enter phone number for SMS authentication:');
            }

            if (!$phone) {
                $this->error('Phone number is required for SMS two-factor authentication.');
                return self::FAILURE;
            }

            // Set phone number
            $twoFactorProvider->setPhoneNumber($model, $phone, $guard);
            $this->info("Phone number set to: {$phone}");
        }

        // Enable two-factor authentication
        if ($twoFactorProvider->enable($model, $method, $guard)) {
            $this->info("✅ Two-factor authentication enabled successfully!");
            $this->displayUserInfo($model, $method, $guard, $twoFactorProvider);

            // Handle TOTP setup
            if ($method === 'totp') {
                $this->handleTotpSetup($model, $guard, $twoFactorProvider);
            }

            // Generate recovery codes if enabled
            if (in_array('recovery_codes', $availableMethods)) {
                $this->handleRecoveryCodes($model, $guard, $twoFactorProvider);
            }

            return self::SUCCESS;
        }

        $this->error('Failed to enable two-factor authentication.');
        return self::FAILURE;
    }

    /**
     * Display user information.
     */
    protected function displayUserInfo(
        TwoFactorAuthenticatable $model,
        string $method,
        string $guard,
        TwoFactorAuthenticationProvider $twoFactorProvider
    ): void {
        $this->newLine();
        $this->info('User Information:');
        $this->line("- ID: {$model->getTwoFactorAuthenticatableId()}");
        $this->line("- Name: {$model->getTwoFactorDisplayName()}");
        $this->line("- Email: {$model->getTwoFactorEmail()}");
        $this->line("- Guard: {$guard}");
        $this->line("- Method: {$method}");

        if ($method === 'sms') {
            $this->line("- Phone: {$model->getTwoFactorPhoneNumber()}");
        }
    }

    /**
     * Handle TOTP setup.
     */
    protected function handleTotpSetup(
        TwoFactorAuthenticatable $model,
        string $guard,
        TwoFactorAuthenticationProvider $twoFactorProvider
    ): void {
        $this->newLine();
        $this->info('TOTP Setup:');

        // Generate TOTP secret
        $secret = $twoFactorProvider->generateTotpSecret($model, $guard);
        $this->line("Secret: {$secret}");

        // Generate QR code URL
        $qrCodeUrl = $twoFactorProvider->getTotpQrCodeUrl($model, $guard);
        $this->line("QR Code URL: {$qrCodeUrl}");

        $this->newLine();
        $this->warn('⚠️  The user needs to scan the QR code and confirm setup with a TOTP code.');
        $this->line('Use the two-factor:status command to check confirmation status.');
    }

    /**
     * Handle recovery codes generation.
     */
    protected function handleRecoveryCodes(
        TwoFactorAuthenticatable $model,
        string $guard,
        TwoFactorAuthenticationProvider $twoFactorProvider
    ): void {
        if ($this->confirm('Generate recovery codes?', true)) {
            $recoveryCodes = $twoFactorProvider->generateRecoveryCodes($model, $guard);

            $this->newLine();
            $this->info('Recovery Codes:');
            foreach ($recoveryCodes as $code) {
                $this->line("- {$code}");
            }

            $this->newLine();
            $this->warn('⚠️  Store these recovery codes safely. They will not be shown again.');
        }
    }
}