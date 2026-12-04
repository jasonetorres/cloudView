<?php

declare(strict_types=1);

namespace Jasontorres\CloudView\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Jasontorres\CloudView\CloudviewServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /** @var list<string> */
    protected array $sqliteFiles = [];

    protected function getPackageProviders($app): array
    {
        return [CloudviewServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('session.driver', 'array');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->sqliteFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    protected function browseLocal(): static
    {
        $this->app['env'] = 'local';

        return $this->withCsrf();
    }

    protected function withCsrf(): static
    {
        return $this->withSession(['_token' => 'cloudview-test-token'])
            ->withHeader('X-CSRF-TOKEN', 'cloudview-test-token')
            ->withHeader('X-Requested-With', 'XMLHttpRequest');
    }

    /**
     * @param  array<string, array{blueprint: callable(Blueprint): void, rows?: list<array<string, mixed>>}>  $tables
     */
    protected function sqliteDatabase(array $tables): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cloudview');

        if ($path === false) {
            $this->fail('Could not create a SQLite file.');
        }

        $this->sqliteFiles[] = $path;

        config()->set('database.connections.fixture', [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        DB::purge('fixture');

        foreach ($tables as $name => $spec) {
            Schema::connection('fixture')->create($name, $spec['blueprint']);

            foreach (array_chunk($spec['rows'] ?? [], 40) as $chunk) {
                DB::connection('fixture')->table($name)->insert($chunk);
            }
        }

        return $path;
    }

    protected function connectSqlite(string $path)
    {
        return $this->postJson('/api/cloudview/connect', [
            'driver' => 'sqlite',
            'database' => $path,
        ]);
    }

    protected function csrfMiddleware(): string
    {
        return ValidateCsrfToken::class;
    }
}
