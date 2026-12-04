<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('does not fall back to the application connection when credentials fail', function () {
    $appDb = tempnam(sys_get_temp_dir(), 'cloudview-app');
    expect($appDb)->not->toBeFalse();
    $this->sqliteFiles[] = $appDb;

    config()->set('database.default', 'sqlite');
    config()->set('database.connections.sqlite', [
        'driver' => 'sqlite',
        'database' => $appDb,
        'prefix' => '',
    ]);
    DB::purge('sqlite');
    DB::setDefaultConnection('sqlite');

    Schema::create('application_secrets', function (Blueprint $table) {
        $table->increments('id');
        $table->string('title');
    });
    DB::table('application_secrets')->insert(['title' => 'do-not-leak']);

    $before = DB::getDefaultConnection();

    $this->browseLocal()
        ->postJson('/api/cloudview/connect', [
            'driver' => 'sqlite',
            'database' => '/this/path/does/not/exist/cloudview.sqlite',
        ])
        ->assertStatus(422);

    expect(DB::getDefaultConnection())->toBe($before);
    expect(config('database.connections.cloudview'))->toBeNull();
    expect(DB::table('application_secrets')->value('title'))->toBe('do-not-leak');

    $tables = $this->getJson('/api/cloudview/tables');
    $tables->assertStatus(409);
    expect($tables->getContent())->not->toContain('application_secrets');
    expect($tables->getContent())->not->toContain('do-not-leak');
    expect(file_exists(base_path('cloudview.local.json')))->toBeFalse();
});

it('maps the legacy db_host and db_password fields without opening the default database', function () {
    $path = $this->sqliteDatabase([
        'legacy_orders' => [
            'blueprint' => function (Blueprint $table) {
                $table->increments('id');
                $table->string('sku');
            },
            'rows' => [
                ['sku' => 'sku-1'],
            ],
        ],
    ]);

    Schema::create('application_secrets', function (Blueprint $table) {
        $table->increments('id');
        $table->string('title');
    });
    DB::table('application_secrets')->insert(['title' => 'do-not-leak']);

    $this->browseLocal()
        ->postJson('/api/cloudview/connect', [
            'db_connection' => 'sqlite',
            'db_host' => '127.0.0.1',
            'db_port' => '5432',
            'db_database' => $path,
            'db_username' => 'laravel',
            'db_password' => 'not-a-real-password',
        ])
        ->assertOk()
        ->assertJsonPath('connection.driver', 'sqlite')
        ->assertJsonMissingPath('connection.password');

    $tables = $this->getJson('/api/cloudview/tables')->assertOk()->json('tables');

    expect($tables)->toContain('legacy_orders');
    expect($tables)->not->toContain('application_secrets');
    expect(DB::getDefaultConnection())->toBe('sqlite');
});

it('keeps the cloudview session read-only and leaves the application connection writable', function () {
    $path = $this->sqliteDatabase([
        'users' => [
            'blueprint' => function (Blueprint $table) {
                $table->increments('id');
                $table->string('name');
            },
            'rows' => [
                ['name' => 'Ada'],
            ],
        ],
    ]);

    $this->browseLocal();
    $this->connectSqlite($path)->assertOk();

    $thrown = false;

    try {
        DB::connection('cloudview')->table('users')->insert(['name' => 'Eve']);
    } catch (Throwable $e) {
        $thrown = true;
    }

    expect($thrown)->toBeTrue();

    Schema::create('after_connect', function (Blueprint $table) {
        $table->string('title');
    });
    DB::table('after_connect')->insert(['title' => 'still-writable']);

    expect(DB::table('after_connect')->value('title'))->toBe('still-writable');
    expect(DB::getDefaultConnection())->toBe('sqlite');
});

it('refuses the application connection unless it is explicitly enabled', function () {
    $path = $this->sqliteDatabase([
        'visible_orders' => [
            'blueprint' => function (Blueprint $table) {
                $table->increments('id');
            },
            'rows' => [
                ['id' => 1],
            ],
        ],
    ]);

    $this->browseLocal()
        ->postJson('/api/cloudview/connect', [
            'use_application_connection' => true,
            'driver' => 'sqlite',
            'database' => $path,
        ])
        ->assertForbidden();

    $this->getJson('/api/cloudview/tables')->assertStatus(409);
});

it('opens an explicit application connection on its own read-only session', function () {
    $appDb = tempnam(sys_get_temp_dir(), 'cloudview-app');
    expect($appDb)->not->toBeFalse();
    $this->sqliteFiles[] = $appDb;

    config()->set('cloudview.allow_application_connection', true);
    config()->set('database.default', 'sqlite');
    config()->set('database.connections.sqlite', [
        'driver' => 'sqlite',
        'database' => $appDb,
        'prefix' => '',
    ]);
    DB::purge('sqlite');
    DB::setDefaultConnection('sqlite');

    Schema::create('application_orders', function (Blueprint $table) {
        $table->increments('id');
        $table->string('sku');
    });
    DB::table('application_orders')->insert(['sku' => 'app-sku']);

    $this->browseLocal()
        ->postJson('/api/cloudview/connect', [
            'use_application_connection' => true,
        ])
        ->assertOk()
        ->assertJsonPath('connection.driver', 'sqlite');

    expect($this->getJson('/api/cloudview/tables')->assertOk()->json('tables'))->toContain('application_orders');
    expect(DB::getDefaultConnection())->toBe('sqlite');

    DB::table('application_orders')->insert(['sku' => 'written-by-app']);
    expect(DB::table('application_orders')->where('sku', 'written-by-app')->exists())->toBeTrue();
});

it('rejects an in-memory application connection instead of pretending it worked', function () {
    config()->set('cloudview.allow_application_connection', true);
    Schema::create('memory_only', function (Blueprint $table) {
        $table->increments('id');
    });

    $this->browseLocal()
        ->postJson('/api/cloudview/connect', [
            'use_application_connection' => true,
        ])
        ->assertStatus(422);

    $this->getJson('/api/cloudview/tables')->assertStatus(409);
    expect(DB::getDefaultConnection())->toBe('sqlite');
});

it('forgets the connection on disconnect', function () {
    $path = $this->sqliteDatabase([
        'notes' => [
            'blueprint' => function (Blueprint $table) {
                $table->increments('id');
            },
        ],
    ]);

    $this->browseLocal();
    $this->connectSqlite($path)->assertOk();
    $this->postJson('/api/cloudview/disconnect')->assertOk();
    $this->getJson('/api/cloudview/tables')->assertStatus(409);
    $this->getJson('/api/cloudview/session')->assertOk()->assertJsonPath('connected', false);
});
