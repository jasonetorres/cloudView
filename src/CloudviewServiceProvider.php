<?php

declare(strict_types=1);

namespace Jasontorres\CloudView;

use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Jasontorres\CloudView\Console\InstallCommand;
use Jasontorres\CloudView\Console\WelcomeCommand;
use Jasontorres\CloudView\Http\Controllers\AssetController;
use Jasontorres\CloudView\Http\Controllers\CloudviewController;
use Jasontorres\CloudView\Http\Middleware\AuthorizeCloudview;

class CloudviewServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cloudview.php', 'cloudview');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'cloudview');
        $this->registerGate();
        $this->registerRoutes();
        $this->registerPublishing();

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallCommand::class,
                WelcomeCommand::class,
            ]);
        }
    }

    private function registerGate(): void
    {
        $this->app->booted(function () {
            if (Gate::has('viewCloudview')) {
                return;
            }

            Gate::define('viewCloudview', function ($user = null) {
                $emails = array_map(
                    static fn ($email) => strtolower(trim((string) $email)),
                    config('cloudview.allowed_emails', [])
                );
                $email = is_object($user) && isset($user->email)
                    ? strtolower(trim((string) $user->email))
                    : '';

                return $email !== '' && in_array($email, $emails, true);
            });
        });
    }

    private function registerRoutes(): void
    {
        $middleware = $this->middlewareStack();
        $path = $this->prefix((string) config('cloudview.path', 'cloudview'), 'cloudview');
        $api = $this->prefix((string) config('cloudview.api_prefix', 'api/cloudview'), 'api/cloudview');

        Route::middleware($middleware)
            ->prefix($path)
            ->group(function () {
                Route::get('/', [CloudviewController::class, 'index'])->name('cloudview.index');
                Route::get('assets/{path}', [AssetController::class, 'show'])
                    ->where('path', '.*')
                    ->name('cloudview.asset');
            });

        Route::middleware($middleware)
            ->prefix($api)
            ->group(function () {
                Route::post('connect', [CloudviewController::class, 'connect'])->name('cloudview.connect');
                Route::post('disconnect', [CloudviewController::class, 'disconnect'])->name('cloudview.disconnect');
                Route::get('session', [CloudviewController::class, 'session'])->name('cloudview.session');
                Route::get('tables', [CloudviewController::class, 'tables'])->name('cloudview.tables');
                Route::get('tables/{table}', [CloudviewController::class, 'rows'])
                    ->where('table', '[A-Za-z_][A-Za-z0-9_]*')
                    ->name('cloudview.rows');
                Route::get('tables/{table}/export/{format}', [CloudviewController::class, 'export'])
                    ->where('table', '[A-Za-z_][A-Za-z0-9_]*')
                    ->where('format', 'csv|json|xlsx|pdf')
                    ->name('cloudview.export');
            });
    }

    /**
     * @return list<string>
     */
    private function middlewareStack(): array
    {
        $csrf = class_exists(ValidateCsrfToken::class)
            ? ValidateCsrfToken::class
            : VerifyCsrfToken::class;

        $stack = [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            AuthorizeCloudview::class,
            $csrf,
            SubstituteBindings::class,
        ];

        $extra = config('cloudview.middleware', []);

        if (is_array($extra)) {
            foreach ($extra as $middleware) {
                if (is_string($middleware) && $middleware !== '' && $middleware !== 'web') {
                    $stack[] = $middleware;
                }
            }
        }

        return array_values(array_unique($stack));
    }

    private function prefix(string $prefix, string $fallback): string
    {
        $prefix = trim($prefix, '/');

        if ($prefix === '' || preg_match('#^[A-Za-z0-9_/-]+$#', $prefix) !== 1) {
            return $fallback;
        }

        return $prefix;
    }

    private function registerPublishing(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/cloudview.php' => config_path('cloudview.php'),
        ], 'cloudview-config');

        $this->publishes([
            __DIR__.'/../public' => public_path('vendor/cloudview'),
        ], 'cloudview-assets');
    }
}
