<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticationProvider;

class TwoFactorDisableCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'two-factor:disable
                           {model : The model class (e.g., App\\Models\\User)}
                           {id : The model ID}
                           {--guard=web : The authentication guard}
                           {--force : Skip confirmation prompt}';

    /**
     * The console command description.
     */
    protected $description = 'Disable two-factor authentication for a user';

    /**
     * Execute the console command.
     */
    public function handle(TwoFactorAuthenticationProvider $twoFactorProvider): int
    {
        $modelClass = $this->argument('model');
        $modelId = $this->argument('id');
        $guard = $this->option('guard');
        $force = $this->option('force');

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

        // Check if two-factor is enabled
        if (!$twoFactorProvider->isEnabled($model, $guard)) {
            $this->warn("Two-factor authentication is not enabled for this user.");
            return self::SUCCESS;
        }

        // Display user information
        $this->displayUserInfo($model, $guard, $twoFactorProvider);

        // Confirmation prompt (unless --force is used)
        if (!$force) {
            if (!$this->confirm('Are you sure you want to disable two-factor authentication for this user?')) {
                $this->info('Operation cancelled.');
                return self::SUCCESS;
            }
        }

        // Disable two-factor authentication
        if ($twoFactorProvider->disable($model, $guard)) {
            $this->info("✅ Two-factor authentication disabled successfully!");
            $this->displayDisabledInfo();
            return self::SUCCESS;
        }

        $this->error('Failed to disable two-factor authentication.');
        return self::FAILURE;
    }

    /**
     * Display user information.
     */
    protected function displayUserInfo(
        TwoFactorAuthenticatable $model,
        string $guard,
        TwoFactorAuthenticationProvider $twoFactorProvider
    ): void {
        $enabledMethods = $twoFactorProvider->getEnabledMethods($model, $guard);

        $this->newLine();
        $this->info('User Information:');
        $this->line("- ID: {$model->getTwoFactorAuthenticatableId()}");
        $this->line("- Name: {$model->getTwoFactorDisplayName()}");
        $this->line("- Email: {$model->getTwoFactorEmail()}");
        $this->line("- Guard: {$guard}");
        $this->line("- Enabled Methods: " . implode(', ', $enabledMethods));

        if (in_array('sms', $enabledMethods)) {
            $this->line("- Phone: {$model->getTwoFactorPhoneNumber()}");
        }
    }

    /**
     * Display information about what was disabled.
     */
    protected function displayDisabledInfo(): void
    {
        $this->newLine();
        $this->info('The following have been disabled/removed:');
        $this->line('- Two-factor authentication status');
        $this->line('- TOTP secret and backup codes');
        $this->line('- Recovery codes');
        $this->line('- Trusted devices');
        $this->line('- Failed attempt counters');

        $this->newLine();
        $this->warn('⚠️  The user will need to set up two-factor authentication again if re-enabled.');
    }
}