<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class InstallCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'two-factor:install
                           {--force : Overwrite existing files}
                           {--migrations : Publish migrations only}
                           {--config : Publish configuration only}
                           {--views : Publish views only}
                           {--all : Publish all assets}';

    /**
     * The console command description.
     */
    protected $description = 'Install the Laravel 2FA package';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Installing Laravel 2FA...');

        $options = $this->getPublishingOptions();

        if (empty($options)) {
            $this->error('No publishing options specified. Use --all to publish everything.');
            return self::FAILURE;
        }

        foreach ($options as $option) {
            $this->publishAssets($option);
        }

        $this->info('✅ Laravel 2FA installation completed!');
        $this->displayNextSteps();

        return self::SUCCESS;
    }

    /**
     * Get the publishing options based on command arguments.
     */
    protected function getPublishingOptions(): array
    {
        $options = [];

        if ($this->option('all')) {
            return ['config', 'migrations', 'views', 'translations'];
        }

        if ($this->option('config')) {
            $options[] = 'config';
        }

        if ($this->option('migrations')) {
            $options[] = 'migrations';
        }

        if ($this->option('views')) {
            $options[] = 'views';
        }

        // Default to config and migrations if no specific options
        if (empty($options)) {
            $options = ['config', 'migrations'];
        }

        return $options;
    }

    /**
     * Publish specific assets.
     */
    protected function publishAssets(string $type): void
    {
        $force = $this->option('force');

        match ($type) {
            'config' => $this->publishConfig($force),
            'migrations' => $this->publishMigrations($force),
            'views' => $this->publishViews($force),
            'translations' => $this->publishTranslations($force),
            default => null,
        };
    }

    /**
     * Publish the configuration file.
     */
    protected function publishConfig(bool $force): void
    {
        $configPath = config_path('two-factor.php');

        if (File::exists($configPath) && !$force) {
            $this->warn('⚠️  Configuration file already exists. Use --force to overwrite.');
            return;
        }

        $this->call('vendor:publish', [
            '--tag' => 'two-factor-config',
            '--force' => $force,
        ]);

        $this->info('📝 Published configuration file');
    }

    /**
     * Publish the migration files.
     */
    protected function publishMigrations(bool $force): void
    {
        $migrationExists = !empty(glob(database_path('migrations/*_create_two_factor_auth_table.php')));

        if ($migrationExists && !$force) {
            $this->warn('⚠️  Migration files already exist. Use --force to overwrite.');
            return;
        }

        $this->call('vendor:publish', [
            '--tag' => 'two-factor-migrations',
            '--force' => $force,
        ]);

        $this->info('🗃️  Published migration files');
    }

    /**
     * Publish the view files.
     */
    protected function publishViews(bool $force): void
    {
        $viewsPath = resource_path('views/vendor/two-factor');

        if (File::exists($viewsPath) && !$force) {
            $this->warn('⚠️  View files already exist. Use --force to overwrite.');
            return;
        }

        $this->call('vendor:publish', [
            '--tag' => 'two-factor-views',
            '--force' => $force,
        ]);

        $this->info('👀 Published view files');
    }

    /**
     * Publish the translation files.
     */
    protected function publishTranslations(bool $force): void
    {
        $this->call('vendor:publish', [
            '--tag' => 'two-factor-translations',
            '--force' => $force,
        ]);

        $this->info('🌐 Published translation files');
    }

    /**
     * Display next steps for the user.
     */
    protected function displayNextSteps(): void
    {
        $this->newLine();
        $this->info('📋 Next Steps:');
        $this->line('1. Run migrations: php artisan migrate');
        $this->line('2. Add the HasTwoFactorAuthentication trait to your User model');
        $this->line('3. Implement the TwoFactorAuthenticatable contract on your User model');
        $this->line('4. Configure your two-factor settings in config/two-factor.php');
        $this->line('5. Add the 2fa middleware to your routes that require two-factor authentication');

        $this->newLine();
        $this->info('📖 Documentation: https://github.com/webmonks-technologies/laravel-2fa');

        if (!File::exists(config_path('two-factor.php'))) {
            $this->newLine();
            $this->warn('⚠️  Don\'t forget to publish the configuration file:');
            $this->line('   php artisan two-factor:install --config');
        }
    }
}