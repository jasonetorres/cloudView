<?php

declare(strict_types=1);

namespace Jasontorres\CloudView\Console;

use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'cloudview:install {--force : Overwrite the published config and assets}';

    protected $description = 'Publish the CloudView config and assets and print the next steps';

    public function handle(): int
    {
        $force = (bool) $this->option('force');

        $config = $this->call('vendor:publish', [
            '--tag' => 'cloudview-config',
            '--force' => $force,
        ]);

        $assets = $this->call('vendor:publish', [
            '--tag' => 'cloudview-assets',
            '--force' => $force ?: true,
        ]);

        if ($config !== self::SUCCESS || $assets !== self::SUCCESS) {
            $this->error('CloudView could not publish its files.');

            return self::FAILURE;
        }

        $path = trim((string) config('cloudview.path', 'cloudview'), '/') ?: 'cloudview';

        $this->newLine();
        $this->info('CloudView is installed.');
        $this->newLine();
        $this->line('Next steps:');
        $this->line('  1. Visit /'.$path.' while APP_ENV=local.');
        $this->line('  2. Outside local, CloudView stays off until CLOUDVIEW_ENABLED=true.');
        $this->line('  3. Define a viewCloudview gate, or set CLOUDVIEW_ALLOWED_EMAILS, before turning it on.');
        $this->line('  4. Connect with a read-only database user. A failed login does not fall back to the default connection.');
        $this->line('  5. Optional: php artisan cloudview:welcome');
        $this->newLine();
        $this->line('CloudView does not read or write cloudview.local.json. Keep database passwords in the environment or type them into the form.');

        return self::SUCCESS;
    }
}
