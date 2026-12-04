<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    |
    | null keeps CloudView available only when APP_ENV=local.
    | Set CLOUDVIEW_ENABLED=true to turn it on in another environment, then
    | define the viewCloudview gate (or CLOUDVIEW_ALLOWED_EMAILS) so it is
    | not public. Set CLOUDVIEW_ENABLED=false to force it off everywhere.
    |
    */

    'enabled' => env('CLOUDVIEW_ENABLED'),

    /*
    | When true, the viewCloudview gate is checked in the local environment
    | as well. Leave false for the Telescope / Horizon local bypass.
    |
    */

    'authorize_in_local' => (bool) env('CLOUDVIEW_AUTHORIZE_IN_LOCAL', false),

    /*
    | URL prefix for the browser. The JSON API stays on api_prefix.
    |
    */

    'path' => env('CLOUDVIEW_PATH', 'cloudview'),

    'api_prefix' => env('CLOUDVIEW_API_PREFIX', 'api/cloudview'),

    /*
    | Extra middleware, run after the session, the authorizer, and CSRF.
    | CloudView always applies those three itself. Add auth or a throttle
    | here when you enable the package outside local:
    |
    | 'middleware' => ['auth', 'throttle:30,1'],
    |
    */

    'middleware' => [],

    /*
    | Emails allowed by the default viewCloudview gate. Define your own
    | viewCloudview gate to replace this list entirely. The check is
    | case-insensitive. Example: CLOUDVIEW_ALLOWED_EMAILS="you@example.com"
    |
    */

    'allowed_emails' => array_values(array_filter(array_map(
        static fn ($email) => trim((string) $email),
        explode(',', (string) env('CLOUDVIEW_ALLOWED_EMAILS', ''))
    ))),

    'per_page' => (int) env('CLOUDVIEW_PER_PAGE', 25),

    'max_per_page' => (int) env('CLOUDVIEW_MAX_PER_PAGE', 100),

    /*
    | Exports stream matching rows up to this cap. PDF rendering is heavier,
    | so it has a lower cap. Truncated exports send X-CloudView-Truncated.
    |
    */

    'export_max_rows' => (int) env('CLOUDVIEW_EXPORT_MAX_ROWS', 50000),

    'pdf_max_rows' => (int) env('CLOUDVIEW_PDF_MAX_ROWS', 500),

    /*
    | Off by default. When true, the UI can open the application's configured
    | connection on a separate read-only session. CloudView never does this
    | because a connection attempt failed.
    |
    */

    'allow_application_connection' => (bool) env('CLOUDVIEW_ALLOW_APPLICATION_CONNECTION', false),

    /*
    | Optional server-side preset. Credentials stay in the environment and
    | are never sent to the browser. The preset is used only when someone
    | chooses it. It is not a fallback.
    |
    */

    'preset' => [
        'enabled' => (bool) env('CLOUDVIEW_PRESET_ENABLED', false),
        'driver' => env('CLOUDVIEW_DB_CONNECTION', 'pgsql'),
        'host' => env('CLOUDVIEW_DB_HOST'),
        'port' => env('CLOUDVIEW_DB_PORT'),
        'database' => env('CLOUDVIEW_DB_DATABASE'),
        'username' => env('CLOUDVIEW_DB_USERNAME'),
        'password' => env('CLOUDVIEW_DB_PASSWORD'),
    ],

    /*
    | Postgres on Laravel Cloud requires SSL. Use "prefer" only for a local
    | Postgres that does not speak TLS.
    |
    */

    'pgsql_sslmode' => env('CLOUDVIEW_PGSQL_SSLMODE', 'require'),

    'pgsql_schema' => env('CLOUDVIEW_PGSQL_SCHEMA', 'public'),

    'sqlsrv_encrypt' => env('CLOUDVIEW_SQLSRV_ENCRYPT', 'yes'),

    'sqlsrv_trust_server_certificate' => env('CLOUDVIEW_SQLSRV_TRUST_SERVER_CERTIFICATE', 'false'),

    'hidden_tables' => [
        'migrations',
        'failed_jobs',
        'password_reset_tokens',
        'password_resets',
        'personal_access_tokens',
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
    ],

    'hidden_table_prefixes' => [
        'telescope_',
        'horizon_',
    ],

    /*
    | A column is masked when its name contains any of these fragments,
    | case-insensitive. Masked columns are omitted from search, filter, and
    | sort. The package does not read or write cloudview.local.json.
    |
    */

    'mask_columns' => true,

    'masked_column_fragments' => [
        'password',
        'remember_token',
        'secret',
        'token',
        'api_key',
        'private_key',
        'credential',
    ],

    'mask' => '********',

];
