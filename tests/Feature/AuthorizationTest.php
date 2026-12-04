<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Gate;
use Jasontorres\CloudView\Http\Middleware\AuthorizeCloudview;

it('returns 404 for the browser and api outside local by default', function () {
    $this->app['env'] = 'production';

    $this->get('/cloudview')->assertNotFound();
    $this->get('/cloudview/assets/js/app.js')->assertNotFound();
    $this->getJson('/api/cloudview/tables')->assertNotFound();
    $this->getJson('/api/cloudview/session')->assertNotFound();
    $this->postJson('/api/cloudview/connect', [
        'driver' => 'sqlite',
        'database' => '/tmp/ignored.sqlite',
    ])->assertNotFound();
});

it('returns 404 when cloudview is forced off even in local', function () {
    config()->set('cloudview.enabled', false);
    $this->app['env'] = 'local';

    $this->get('/cloudview')->assertNotFound();
    $this->postJson('/api/cloudview/disconnect')->assertNotFound();
});

it('allows local access without the gate', function () {
    Gate::define('viewCloudview', fn ($user = null) => false);
    $this->app['env'] = 'local';

    $this->get('/cloudview')
        ->assertOk()
        ->assertSee('id="cloudview-root"', false)
        ->assertSee('csrf-token', false)
        ->assertDontSee('import.meta', false);
});

it('can require the gate in local', function () {
    Gate::define('viewCloudview', fn ($user = null) => false);
    config()->set('cloudview.authorize_in_local', true);
    $this->app['env'] = 'local';

    $this->get('/cloudview')->assertForbidden();
});

it('returns 403 outside local until the gate allows the user', function () {
    config()->set('cloudview.enabled', true);
    config()->set('cloudview.allowed_emails', ['ada@example.com']);
    $this->app['env'] = 'production';

    $this->get('/cloudview')->assertForbidden();
    $this->postJson('/api/cloudview/connect', [])->assertForbidden();

    $this->actingAs(new CloudViewUser('other@example.com'))
        ->get('/cloudview')
        ->assertForbidden();

    $this->actingAs(new CloudViewUser('ada@example.com'))
        ->get('/cloudview')
        ->assertOk();

    $this->actingAs(new CloudViewUser('ada@example.com'))
        ->getJson('/api/cloudview/tables')
        ->assertStatus(409);

    $this->actingAs(new CloudViewUser('ada@example.com'))
        ->getJson('/api/cloudview/session')
        ->assertOk()
        ->assertJsonPath('connected', false);
});

it('rejects a state-changing request without a csrf token', function () {
    $this->app['env'] = 'local';

    $this->postJson('/api/cloudview/connect', [
        'driver' => 'sqlite',
        'database' => '/tmp/ignored.sqlite',
    ])->assertStatus(419);
});

it('accepts a csrf token and still refuses a bad connection', function () {
    $this->browseLocal()
        ->postJson('/api/cloudview/connect', [
            'driver' => 'sqlite',
            'database' => '/this/path/does/not/exist/cloudview.sqlite',
        ])
        ->assertStatus(422)
        ->assertJsonPath('message', 'Could not connect with the supplied credentials.');
});

it('authorizes the request before csrf and starts a session', function () {
    $middleware = app('router')->getRoutes()->getByName('cloudview.connect')->middleware();
    $authorize = array_search(AuthorizeCloudview::class, $middleware, true);
    $csrf = array_search($this->csrfMiddleware(), $middleware, true);

    expect($authorize)->not->toBeFalse();
    expect($csrf)->not->toBeFalse();
    expect($authorize)->toBeLessThan($csrf);
    expect($middleware)->toContain(StartSession::class);
});

class CloudViewUser implements Authenticatable
{
    public function __construct(public string $email) {}

    public function getAuthIdentifierName(): string
    {
        return 'email';
    }

    public function getAuthIdentifier(): string
    {
        return $this->email;
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getRememberToken(): string
    {
        return '';
    }

    public function setRememberToken($value): void {}

    public function getRememberTokenName(): string
    {
        return 'remember_token';
    }
}
