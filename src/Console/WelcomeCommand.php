<?php

declare(strict_types=1);

namespace Jasontorres\CloudView\Console;

use Illuminate\Console\Command;
use Jasontorres\CloudView\Cloudview;

class WelcomeCommand extends Command
{
    protected $signature = 'cloudview:welcome';

    protected $description = 'Show how to open CloudView and how its access rules work';

    public function handle(): int
    {
        $path = '/'.(trim((string) config('cloudview.path', 'cloudview'), '/') ?: 'cloudview');
        $enabled = Cloudview::isEnabled() ? 'yes' : 'no';

        $this->info('CloudView');
        $this->line('Table browser for this Laravel app.');
        $this->newLine();
        $this->line('Open '.$path.' in the browser.');
        $this->line('Enabled right now: '.$enabled.'.');
        $this->line('It is on automatically only when APP_ENV=local. Set CLOUDVIEW_ENABLED=true to opt in elsewhere, and define the viewCloudview gate so it is not public.');
        $this->line('Use a read-only database user. CloudView does not fall back to the application connection when credentials fail.');
        $this->line('Passwords typed into the form are encrypted into the session. They are not written to a credential file.');

        return self::SUCCESS;
    }
}
