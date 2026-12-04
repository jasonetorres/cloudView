<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;

function connectedBrowser(): string
{
    $rows = [];

    for ($i = 1; $i <= 30; $i++) {
        $rows[] = [
            'name' => sprintf('row-%02d', $i),
            'email' => sprintf('row-%02d@example.com', $i),
            'password' => 'super-secret-value',
            'remember_token' => 'remember-me-token',
            'api_token' => 'tok_live_123',
            'secret_note' => 'hush',
            'status' => $i % 2 === 0 ? 'paid' : 'open',
        ];
    }

    $rows[] = [
        'name' => '100%',
        'email' => 'percent@example.com',
        'password' => 'super-secret-value',
        'remember_token' => 'remember-me-token',
        'api_token' => 'tok_live_123',
        'secret_note' => 'hush',
        'status' => 'open',
    ];

    $path = test()->sqliteDatabase([
        'users' => [
            'blueprint' => function (Blueprint $table) {
                $table->increments('id');
                $table->string('name');
                $table->string('email');
                $table->string('password');
                $table->string('remember_token');
                $table->string('api_token');
                $table->string('secret_note');
                $table->string('status');
            },
            'rows' => $rows,
        ],
        'migrations' => [
            'blueprint' => function (Blueprint $table) {
                $table->increments('id');
            },
            'rows' => [
                ['id' => 1],
            ],
        ],
    ]);

    test()->browseLocal();
    test()->connectSqlite($path)->assertOk();

    return $path;
}

it('paginates rows on the server', function () {
    connectedBrowser();

    $response = $this->getJson('/api/cloudview/tables/users?per_page=10&page=2')->assertOk();

    $response->assertJsonPath('meta.current_page', 2);
    $response->assertJsonPath('meta.per_page', 10);
    $response->assertJsonPath('meta.total', 31);
    $response->assertJsonCount(10, 'data');

    $names = array_column($response->json('data'), 'name');
    expect($names)->toHaveCount(10);
    expect($names[0])->toBe('row-11');
    expect($response->json('data'))->not->toHaveCount(31);
});

it('clamps the page size', function () {
    connectedBrowser();

    $this->getJson('/api/cloudview/tables/users?per_page=500')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 100)
        ->assertJsonCount(31, 'data');
});

it('masks likely sensitive columns and leaves ordinary columns visible', function () {
    connectedBrowser();

    $response = $this->getJson('/api/cloudview/tables/users?per_page=100')->assertOk();
    $row = collect($response->json('data'))->firstWhere('name', 'row-01');

    expect($row['name'])->toBe('row-01');
    expect($row['email'])->toBe('row-01@example.com');
    expect($row['password'])->toBe('********');
    expect($row['remember_token'])->toBe('********');
    expect($row['api_token'])->toBe('********');
    expect($row['secret_note'])->toBe('********');
    expect($response->getContent())->not->toContain('super-secret-value');
    expect($response->getContent())->not->toContain('remember-me-token');
    expect($response->getContent())->not->toContain('tok_live_123');

    $masked = collect($response->json('columns'))->firstWhere('name', 'password');
    expect($masked['masked'])->toBeTrue();
});

it('searches and filters visible columns only', function () {
    connectedBrowser();

    $this->getJson('/api/cloudview/tables/users?search='.urlencode('row-30'))
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.name', 'row-30');

    $this->getJson('/api/cloudview/tables/users?search='.urlencode('%'))
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.name', '100%');

    $this->getJson('/api/cloudview/tables/users?search='.urlencode('super-secret-value'))
        ->assertOk()
        ->assertJsonPath('meta.total', 0);

    $this->getJson('/api/cloudview/tables/users?'.http_build_query([
        'filters' => ['status' => 'paid'],
    ]))->assertOk()->assertJsonPath('meta.total', 15);

    $this->getJson('/api/cloudview/tables/users?'.http_build_query([
        'filters' => ['password' => 'super-secret-value'],
    ]))->assertStatus(422);

    $this->getJson('/api/cloudview/tables/users?sort=password')
        ->assertStatus(422);
});

it('hides framework tables', function () {
    connectedBrowser();

    $tables = $this->getJson('/api/cloudview/tables')->assertOk()->json('tables');

    expect($tables)->toContain('users');
    expect($tables)->not->toContain('migrations');

    $this->getJson('/api/cloudview/tables/migrations')->assertNotFound();
});
