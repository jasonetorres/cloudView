# CloudView

CloudView is a read-only database table browser for Laravel. Laravel Cloud does not ship a table browser; the official docs send you to a desktop client over a public database endpoint. CloudView gives you that browser inside the app, at `/cloudview`, with CSV, Excel, JSON, and PDF export.

It is disabled outside the `local` environment unless you opt in.

## Install

```bash
composer require jasontorres/cloud-view
php artisan cloudview:install
```

`cloudview:install` publishes `config/cloudview.php` and the built CSS and JavaScript, then prints the next steps. The UI is also served by the package, so a missed asset publish does not leave a blank page.

Open `/cloudview` while `APP_ENV=local`.

```bash
php artisan cloudview:welcome
```

`cloudview:welcome` prints the same access rules in the terminal. It does not run on `composer install`.

Requires PHP 8.2+ and Laravel 11, 12, or 13.

## Access

| `CLOUDVIEW_ENABLED` | Result |
| --- | --- |
| unset | On only when `APP_ENV=local` |
| `true` | On in every environment, still behind the `viewCloudview` gate |
| `false` | Off everywhere |

Outside `local`, an anonymous request gets **404** when the package is off and **403** when it is on but the gate denies the user. In `local`, the gate is skipped unless `CLOUDVIEW_AUTHORIZE_IN_LOCAL=true`. That matches Telescope and Horizon.

The package always starts a session, runs `AuthorizeCloudview` before CSRF, and verifies the CSRF token on POST. Connect and disconnect are POST. Reading tables is GET. Add `auth` or a rate limiter in the published config:

```php
'middleware' => ['auth', 'throttle:30,1'],
```

### Gate

Define `viewCloudview` in `App\Providers\AppServiceProvider::boot()`. The package registers a default gate only when you have not defined one.

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewCloudview', function ($user = null) {
    return $user !== null && in_array($user->email, [
        'you@example.com',
    ], true);
});
```

Or set `CLOUDVIEW_ALLOWED_EMAILS="you@example.com,other@example.com"` and keep the default gate. The comparison is case-insensitive.

Do not enable CloudView on a public host without that gate.

## Connect a database

The form accepts MySQL, PostgreSQL, SQLite, and SQL Server. SQLite needs a file path on the Laravel server. Host, database, and username are required for the other drivers. The port defaults to 3306, 5432, or 1433.

Passwords are encrypted with `APP_KEY` and stored in the session. CloudView does not write `cloudview.local.json` or any other credential file. If you create that file yourself, it is gitignored and the package ignores it.

A failed login returns an error. CloudView does not open the application's default connection to fill the gap, and it never calls `setDefaultConnection()` to point the rest of the request at the browser database.

`CLOUDVIEW_ALLOW_APPLICATION_CONNECTION=true` adds a button that opens the configured application connection on a **separate** read-only session. In-memory SQLite cannot be shared that way. Leave the flag off unless you want that button.

`CLOUDVIEW_PRESET_ENABLED=true` plus `CLOUDVIEW_DB_HOST`, `CLOUDVIEW_DB_PORT`, `CLOUDVIEW_DB_DATABASE`, `CLOUDVIEW_DB_USERNAME`, and `CLOUDVIEW_DB_PASSWORD` adds a preset button. Those values stay on the server.

When you turn the package on outside local, set `SESSION_ENCRYPT=true` so the session store is encrypted as well.

### Laravel Cloud, read-only

Create a read-only Postgres user and use it in the form. Do not use the primary Laravel Cloud password.

```sql
CREATE ROLE cloudview_readonly WITH LOGIN PASSWORD 'replace-with-a-long-random-password';
GRANT CONNECT ON DATABASE your_database TO cloudview_readonly;
GRANT USAGE ON SCHEMA public TO cloudview_readonly;
GRANT SELECT ON ALL TABLES IN SCHEMA public TO cloudview_readonly;
ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT ON TABLES TO cloudview_readonly;
```

Placeholder connection:

- Driver: `pgsql`
- Host: `your-instance.region.pg.laravel.cloud`
- Port: `5432`
- Database: `main`
- Username: `cloudview_readonly`
- Password: `replace-with-a-long-random-password`

Laravel Cloud Postgres requires SSL. `CLOUDVIEW_PGSQL_SSLMODE` defaults to `require`. Set it to `prefer` only for a local Postgres without TLS.

CloudView also sets the database session to read-only (`PRAGMA query_only`, Postgres `default_transaction_read_only`, MySQL `transaction_read_only`) on its own connection. The browser only lists base tables and runs SELECT queries. There is no arbitrary SQL box.

## What you can do in the UI

- Pick a table. Framework tables such as `migrations`, `sessions`, and `jobs` are hidden, and so are `telescope_*` and `horizon_*` tables.
- Page through rows on the server. The default page size is 25 and the maximum is 100 (`CLOUDVIEW_PER_PAGE`, `CLOUDVIEW_MAX_PER_PAGE`).
- Search visible text columns, or filter one column. `%` and `_` are literal characters, not wildcards.
- Sort by a column header.
- Export the filtered rows as CSV, XLSX, JSON, or PDF.

CSV is written with `fputcsv`, so commas, quotes, and newlines stay inside one field. CSV and Excel prefix a leading `=`, `+`, `@`, or tab so a spreadsheet does not treat the cell as a formula. Exports stop at `CLOUDVIEW_EXPORT_MAX_ROWS` (50000) or `CLOUDVIEW_PDF_MAX_ROWS` (500) and send `X-CloudView-Truncated: 1` when they do. PDF cells are shortened to 500 characters.

### Masked columns

Column names that contain `password`, `remember_token`, `secret`, `token`, `api_key`, `private_key`, or `credential` are replaced with `********` in the browser and in every export. Those columns are left out of search, filter, and sort. Turn the behavior off with `mask_columns` in the published config only if you accept the risk. Change the fragments with `masked_column_fragments`.

## Config

Publish it with `php artisan vendor:publish --tag=cloudview-config`. Every key lives in `config/cloudview.php`:

| Key | Purpose |
| --- | --- |
| `enabled` | `null` local-only, `true` opt in, `false` force off |
| `authorize_in_local` | Also check `viewCloudview` when `APP_ENV=local` |
| `path` | Browser path, default `cloudview` |
| `api_prefix` | JSON API path, default `api/cloudview` |
| `middleware` | Extra middleware after session, authorization, and CSRF |
| `allowed_emails` | Default gate allow list |
| `per_page`, `max_per_page` | Server-side pagination |
| `export_max_rows`, `pdf_max_rows` | Export caps |
| `allow_application_connection` | Opt-in button for the app database |
| `preset` | Opt-in server-side credentials |
| `pgsql_sslmode`, `pgsql_schema` | Postgres SSL and schema, default `require` and `public` |
| `hidden_tables`, `hidden_table_prefixes` | Tables left out of the list |
| `mask_columns`, `masked_column_fragments`, `mask` | Column redaction |

## Credential history

Older commits of this repository include a Laravel Cloud Postgres host and password in the README. Those values are gone from the current tree and replaced with placeholders. They are still in git history. Rotate that database password. This package does not rewrite history.

## Development

The UI is React, built with Vite to a single classic script and stylesheet. The bundle does not use `import.meta.env` (the old Mix build crashed on that). JetBrains Mono is the UI font and is bundled with the CSS.

```bash
npm install
npm run build
composer test
```

Commit the files in `public/js` and `public/css` after a build. Application installs do not need Node.

`vendor/`, `node_modules/`, `.DS_Store`, and `cloudview.local.json` are gitignored.

## Tests

Feature tests use Pest and Orchestra Testbench. CI runs them on PHP 8.2 / Laravel 11, PHP 8.3 / Laravel 12, and PHP 8.3 / Laravel 13. They cover the local-only 404, gate 403, CSRF on POST, no default-connection fallback, pagination, search, column masking, and CSV escaping.
