<?php

declare(strict_types=1);

it('does not keep leaked credentials, plaintext credential files, or the broken frontend build', function () {
    $root = dirname(__DIR__, 2);
    $forbidden = [
        'ep-'.'cold-boat',
        'n'.'pg_',
        'np'.'111',
        'aws-'.'us-east-2',
    ];
    $allowedHost = 'your-instance.region.'.'pg.'.'laravel.cloud';
    $hostMarker = 'pg.'.'laravel.cloud';
    $skip = ['vendor', 'node_modules', '.git', '.phpunit.cache', '.phpunit.result.cache'];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        $path = $file->getPathname();
        $relative = substr($path, strlen($root) + 1);

        foreach (explode(DIRECTORY_SEPARATOR, $relative) as $part) {
            if (in_array($part, $skip, true)) {
                continue 2;
            }
        }

        if (! $file->isFile()) {
            continue;
        }

        $extension = strtolower($file->getExtension());

        if (in_array($extension, ['png', 'woff', 'woff2', 'ttf', 'eot', 'gif', 'ico', 'zip', 'sqlite', 'pdf'], true)) {
            continue;
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            continue;
        }

        $stripped = str_replace($allowedHost, '', $contents);

        expect($stripped)->not->toContain($hostMarker);

        foreach ($forbidden as $fragment) {
            expect($contents)->not->toContain($fragment);
        }
    }

    $gitignore = file_get_contents($root.'/.gitignore');
    expect($gitignore)->toContain('/vendor');
    expect($gitignore)->toContain('/node_modules');
    expect($gitignore)->toContain('.DS_Store');
    expect($gitignore)->toContain('cloudview.local.json');

    $composer = file_get_contents($root.'/composer.json');
    expect($composer)->not->toContain('carbonphp/carbon-doctrine-types');
    expect($composer)->not->toContain('"replace"');
    expect($composer)->toContain('^13.0');

    $javascript = file_get_contents($root.'/resources/js/App.jsx')
        .file_get_contents($root.'/resources/js/api.js')
        .file_get_contents($root.'/resources/js/bootstrap.jsx');
    expect($javascript)->not->toContain('import.meta');

    $built = file_get_contents($root.'/public/js/app.js');
    expect($built)->not->toBeFalse();
    expect($built)->not->toContain('import.meta');

    $package = file_get_contents($root.'/package.json');
    expect($package)->not->toContain('xlsx');
    expect($package)->not->toContain('jspdf');
    expect($package)->not->toContain('laravel-mix');

    $css = file_get_contents($root.'/public/css/app.css');
    expect($css)->toContain('JetBrains Mono');

    expect(is_file($root.'/cloudviewreadme.md'))->toBeFalse();
    expect(is_file($root.'/webpack.mix.js'))->toBeFalse();

    $tracked = shell_exec('git -C '.escapeshellarg($root).' ls-files');
    expect($tracked)->not->toContain('vendor/');
    expect($tracked)->not->toContain('node_modules/');
    expect($tracked)->not->toContain('.DS_Store');
    expect($tracked)->not->toContain('cloudviewreadme.md');
});

it('serves the built browser without import.meta', function () {
    $this->app['env'] = 'local';

    $javascript = $this->get('/cloudview/assets/js/app.js');
    $javascript->assertOk();
    expect($javascript->headers->get('content-type'))->toContain('javascript');
    expect(file_get_contents($javascript->baseResponse->getFile()->getPathname()))->not->toContain('import.meta');

    $css = $this->get('/cloudview/assets/css/app.css');
    $css->assertOk();
    expect(file_get_contents($css->baseResponse->getFile()->getPathname()))->toContain('JetBrains Mono');

    $this->get('/cloudview/assets/../composer.json')->assertNotFound();
    $this->get('/cloudview/assets/../../composer.json')->assertNotFound();
});
