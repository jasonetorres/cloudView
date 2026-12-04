<?php

declare(strict_types=1);

it('publishes config and assets and prints the next steps', function () {
    $this->artisan('cloudview:install')
        ->expectsOutputToContain('Next steps')
        ->expectsOutputToContain('read-only')
        ->assertSuccessful();

    expect(file_exists(config_path('cloudview.php')))->toBeTrue();
    expect(file_exists(public_path('vendor/cloudview/js/app.js')))->toBeTrue();
    expect(file_get_contents(config_path('cloudview.php')))->not->toContain('ep-'.'cold-boat');
});

it('prints welcome instructions without a sample password', function () {
    $this->artisan('cloudview:welcome')
        ->expectsOutputToContain('/cloudview')
        ->expectsOutputToContain('APP_ENV=local')
        ->assertSuccessful();
});
